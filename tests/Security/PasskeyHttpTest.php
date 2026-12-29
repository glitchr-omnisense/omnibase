<?php

namespace Tests\Base\Security;

use Base\Entity\User;
use Base\Entity\User\Passkey;
use Base\Service\SecurityPolicy;
use Base\Service\SettingBagInterface;
use Omniauth\WebAuthn\Testing\SoftwareAuthenticator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Tests\Base\Http\HttpTestTrait;

/**
 * A passkey, from the settings page that adds it to the sign-in it opens, by the addresses the sites' script asks
 * (assets/webauthn.js) and with a key that answers as a device does: on a site that writes nothing of WebauthnBundle's
 * firewall nor of its profiles, omnibridge/symfony serves both pages.
 *
 * Signing in with a passkey is a sign-in as the form's: an account the form refuses is refused, whatever its key.
 */
final class PasskeyHttpTest extends KernelTestCase
{
    use HttpTestTrait;

    private const PASSWORD = 'the-password-of-this-test';

    /** @var array<string, string> */
    private array $cookies = [];

    private bool $offered = true;

    protected function setUp(): void
    {
        $this->bootHost();
        $routes = static::getContainer()->get('router')->getRouteCollection();
        if (null === $routes->get('security_passkey') || null === $routes->get('user_settings_passkey_register')) {
            self::markTestSkipped('The host serves the passkeys\' pages itself, or without WebauthnBundle.');
        }
        if (!class_exists(SoftwareAuthenticator::class)) {
            self::markTestSkipped('omniauth/webauthn\'s software authenticator is not installed.');
        }
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
        $this->bootHost();
        foreach ($this->createdUsers as $user) {
            $this->entityManager()->getConnection()->executeStatement('DELETE FROM userPasskey WHERE userHandle = ?', [(string) $user->getId()]);
        }
        $this->removeUsers();

        parent::tearDown();
    }

    public function testAMemberAddsAPasskeyThenSignsInWithIt(): void
    {
        $member = $this->member();
        $key = $this->keyOf($member);

        $kept = $this->passkeys($member);
        self::assertCount(1, $kept);
        self::assertSame($key->credentialId, $kept[0]->publicKeyCredentialId);
        self::assertNull($kept[0]->getLastUsedAt());

        $this->cookies = [];
        self::assertNull($this->signedIn(), 'nobody is signed in');
        $answer = $this->signInWith($key);
        self::assertSame([201, ['status' => 'ok', 'errorMessage' => '']], [$answer->getStatusCode(), self::json($answer)]);

        self::assertSame($member->getUserIdentifier(), $this->signedIn()?->getUserIdentifier());
        self::assertNotNull($this->passkeys($member)[0]->getLastUsedAt(), 'the settings say when it was used');
    }

    public function testAnAccountTheFormRefusesIsRefused(): void
    {
        $member = $this->member();
        $key = $this->keyOf($member);

        foreach (['banned' => static fn (User $user, bool $state) => $user->ban($state), 'locked' => static fn (User $user, bool $state) => $user->lock($state)] as $why => $state) {
            $this->change($member, static fn (User $user) => $state($user, true));
            $this->cookies = [];
            $answer = $this->signInWith($key);
            self::assertSame(401, $answer->getStatusCode(), $why);
            self::assertSame('error', self::json($answer)['status']);
            self::assertNotSame('', self::json($answer)['errorMessage'], $why.': they are told why');
            self::assertNull($this->signedIn(), $why.': and not signed in');
            $this->change($member, static fn (User $user) => $state($user, false));
        }

        $this->cookies = [];
        self::assertSame(201, $this->signInWith($key)->getStatusCode(), 'the account opened again');
    }

    /**
     * The device verified the person: the code of the second factor is not asked after it. The token says so to
     * scheb/2fa, here by its flag: a host without `two_factor` on its firewall asks no code of anybody.
     */
    public function testNoSecondFactorIsAskedAfterAPasskey(): void
    {
        $member = $this->member();
        $key = $this->keyOf($member);
        $this->change($member, static function (User $user): void {
            $user->setTotpSecret('JBSWY3DPEHPK3PXP');
        });

        $this->cookies = [];
        self::assertSame(201, $this->signInWith($key)->getStatusCode());
        self::assertSame($member->getUserIdentifier(), $this->signedIn()?->getUserIdentifier());
        self::assertTrue($this->token()?->getAttribute('2fa_complete'));
    }

    public function testNobodyElseAddsAPasskey(): void
    {
        $member = $this->member();

        foreach (['/settings/passkeys/register/options', '/settings/passkeys/register'] as $page) {
            $this->cookies = [];
            self::assertContains($this->post($page)->getStatusCode(), [302, 401, 403], $page.': nobody is signed in');
        }

        // Asked by one account, answered by another in the same browser: the session still holds the options.
        $this->signIn($member);
        $options = self::json($this->post('/settings/passkeys/register/options'));
        $other = $this->member();
        $this->signIn($other, false);
        self::assertSame($other->getUserIdentifier(), $this->signedIn()?->getUserIdentifier());
        $refused = $this->post('/settings/passkeys/register', (new SoftwareAuthenticator(self::origin($options)))->create($options));
        self::assertSame([400, 'error'], [$refused->getStatusCode(), self::json($refused)['status']]);
        self::assertSame([[], []], [$this->passkeys($member), $this->passkeys($other)]);
    }

    public function testTheOptionsSayNothingOfTheAccounts(): void
    {
        $member = $this->member();
        $this->keyOf($member);
        $this->cookies = [];

        $known = self::json($this->post('/login/passkey/options', ['username' => $member->getUserIdentifier()]));
        $unknown = self::json($this->post('/login/passkey/options', ['username' => 'nobody']));
        self::assertNotSame($known['challenge'], $unknown['challenge']);
        unset($known['challenge'], $unknown['challenge']);
        self::assertSame($known, $unknown);
        self::assertSame(['ok', 'required'], [$known['status'], $known['userVerification']]);
    }

    /** base.settings.security.passkeys, off in the back office. */
    public function testNoneOfItWhereTheAdministratorOffersNoPasskeys(): void
    {
        $member = $this->member();
        $key = $this->keyOf($member);
        $this->cookies = [];
        $options = self::json($this->post('/login/passkey/options'));

        $this->offered = false;
        self::assertSame(404, $this->post('/login/passkey', $key->get($options))->getStatusCode());
        self::assertSame(404, $this->post('/login/passkey/options')->getStatusCode());
        $this->signIn($member);
        self::assertSame(404, $this->post('/settings/passkeys/register/options')->getStatusCode());
        self::assertSame(404, $this->post('/settings/passkeys/register')->getStatusCode());
    }

    private function member(): User
    {
        $user = $this->createUser();
        $user->setPlainPassword(self::PASSWORD);
        $this->entityManager()->flush();

        return $user;
    }

    /** A key added to this account by its holder, signed in with their password. */
    private function keyOf(User $member): SoftwareAuthenticator
    {
        $this->signIn($member);
        $options = $this->post('/settings/passkeys/register/options');
        self::assertSame(200, $options->getStatusCode(), (string) $options->getContent());
        $options = self::json($options);
        $key = new SoftwareAuthenticator(self::origin($options));
        $answer = $this->post('/settings/passkeys/register', $key->create($options));
        self::assertSame([201, ['status' => 'ok', 'errorMessage' => '']], [$answer->getStatusCode(), self::json($answer)]);

        return $key;
    }

    /** @param bool $afresh in a browser that holds nothing yet */
    private function signIn(User $member, bool $afresh = true): void
    {
        if ($afresh) {
            $this->cookies = [];
        }
        $answer = $this->browse('/login', ['security_login' => ['identifier' => $member->getEmail(), 'password' => self::PASSWORD]]);
        self::assertTrue($answer->isRedirect(), 'signed in with their password: '.$answer->getStatusCode());
    }

    /** Who the browser is signed in as, at its next page: a host may show the settings to a visitor, empty. */
    private function signedIn(): ?UserInterface
    {
        return $this->token()?->getUser();
    }

    private function token(): ?TokenInterface
    {
        $this->browse('/settings');

        return static::getContainer()->get('security.token_storage')->getToken();
    }

    private function signInWith(SoftwareAuthenticator $key): Response
    {
        return $this->post('/login/passkey', $key->get(self::json($this->post('/login/passkey/options'))));
    }

    /** @param array<string, mixed> $options */
    private static function origin(array $options): string
    {
        return 'https://'.($options['rp']['id'] ?? $options['rpId']);
    }

    private function change(User $member, \Closure $change): void
    {
        self::ensureKernelShutdown();
        $this->bootHost();
        $change($this->entityManager()->find($member::class, $member->getId()));
        $this->entityManager()->flush();
    }

    /** @return list<Passkey> */
    private function passkeys(User $member): array
    {
        self::ensureKernelShutdown();
        $this->bootHost();

        return $this->entityManager()->getRepository(Passkey::class)->findBy(['userHandle' => (string) $member->getId()]);
    }

    /** @return array<string, mixed> */
    private static function json(Response $answer): array
    {
        return json_decode((string) $answer->getContent(), true, 512, \JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed>|null $body */
    private function post(string $path, ?array $body = null): Response
    {
        return $this->visit(Request::create($path, 'POST', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: null === $body ? '{}' : json_encode($body, \JSON_THROW_ON_ERROR)));
    }

    /** @param array<string, mixed>|null $post */
    private function browse(string $path, ?array $post = null): Response
    {
        return $this->visit(Request::create($path, null === $post ? 'GET' : 'POST', $post ?? []));
    }

    private function visit(Request $request): Response
    {
        foreach ($this->cookies as $name => $value) {
            $request->cookies->set($name, $value);
        }
        self::ensureKernelShutdown();
        $this->bootHost();
        if (!$this->offered) {
            $settings = $this->createStub(SettingBagInterface::class);
            $settings->method('getScalar')->willReturnCallback(static fn (string $path): ?string => SecurityPolicy::PASSKEYS === $path ? '0' : null);
            static::getContainer()->set(SecurityPolicy::class, new SecurityPolicy($settings));
        }
        $response = static::$kernel->handle($request);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    }
}
