<?php

namespace Tests\Base\Security;

use Base\Entity\User;
use Base\Entity\User\Token;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\Base\Http\HttpTestTrait;
use Tests\Base\Http\MovesTheClockTrait;

/**
 * The password a member chooses is the one that signs them in, however soon their account was written before: at the
 * first sign-in (user:create's token), then by the link of "forgotten password". Chosen in the second the account was
 * written in, it was lost without a word, and the one they had replaced went on signing them in.
 */
final class ChosenPasswordHttpTest extends KernelTestCase
{
    use HttpTestTrait;
    use MovesTheClockTrait;

    /** @var array<string, string> */
    private array $cookies = [];

    protected function setUp(): void
    {
        $this->bootHost();
    }

    protected function tearDown(): void
    {
        $this->putTheClockBack();
        self::ensureKernelShutdown();
        $this->bootHost();
        $this->removeUsers();

        parent::tearDown();
    }

    public function testThePasswordChosenAtTheFirstSignIn(): void
    {
        [$user, $former] = $this->member('change-password');

        self::assertTrue($this->signsIn($user, $former));
        $this->choose('/change-password', $user, 'the-chosen-password');

        self::assertTrue($this->signsIn($user, 'the-chosen-password'), 'the password chosen signs in');
        self::assertFalse($this->signsIn($user, $former), 'the former one no longer does');
    }

    public function testThePasswordChosenByTheLink(): void
    {
        [$user, $former, $token] = $this->member('reset-password');

        $this->choose('/reset-password/'.$token, $user, 'the-chosen-password');

        self::assertTrue($this->signsIn($user, 'the-chosen-password'), 'the password chosen signs in');
        self::assertFalse($this->signsIn($user, $former), 'the former one no longer does');
    }

    /** @return array{0: User, 1: string, 2: string} the account, its password, the value of its token of that name */
    private function member(string $token): array
    {
        $user = $this->createUser();
        $token = (new Token($token, 3600))->setUser($user);
        $this->entityManager()->flush();
        // Read and written once more, as an account in use.
        $this->entityManager()->clear();
        $this->entityManager()->find($user::class, $user->getId());
        $this->entityManager()->flush();

        return [$user, 'test-'.explode('@', (string) $user->getEmail())[0], $token->get()];
    }

    /** The page read, its form sent with the password twice, in the second the account's row was written. */
    private function choose(string $path, User $user, string $password): void
    {
        $page = $this->browse($path);
        self::assertSame(200, $page->getStatusCode(), $path);
        preg_match_all('/<input[^>]*name="([^"]+)"[^>]*>/', (string) $page->getContent(), $inputs, \PREG_SET_ORDER);
        $fields = [];
        foreach ($inputs as [$tag, $name]) {
            if (str_contains($tag, 'type="password"')) {
                $fields[$name] = $password;
            } elseif (str_contains($tag, 'type="hidden"')) {
                $fields[$name] = preg_match('/value="([^"]*)"/', $tag, $value) ? html_entity_decode($value[1]) : '';
            }
        }
        self::assertCount(2, array_keys($fields, $password, true), 'the password, and again');
        $this->takeTheTimeAPersonTakes();
        parse_str(http_build_query($fields), $post);

        time_sleep_until(ceil(microtime(true)) + 0.01);
        $metadata = $this->entityManager()->getClassMetadata(User::class);
        $connection = $this->entityManager()->getConnection();
        $connection->update($connection->quoteSingleIdentifier($metadata->getTableName()), [$metadata->getColumnName('updatedAt') => gmdate('Y-m-d H:i:s')], ['id' => $user->getId()]);
        $this->entityManager()->clear();
        $answer = $this->browse($path, $post);

        self::assertTrue($answer->isRedirect(), 'chosen: '.$answer->getStatusCode());
    }

    /** By a visitor of their own, at the sign-in page. */
    private function signsIn(User $user, string $password): bool
    {
        $this->cookies = [];
        $answer = $this->browse('/login', ['security_login' => ['identifier' => $user->getEmail(), 'password' => $password]]);

        return $answer->isRedirect() && !str_contains((string) $answer->headers->get('Location'), '/login');
    }

    /** @param array<string, mixed>|null $post */
    private function browse(string $path, ?array $post = null): Response
    {
        $request = Request::create($path, null === $post ? 'GET' : 'POST', $post ?? []);
        foreach ($this->cookies as $name => $value) {
            $request->cookies->set($name, $value);
        }
        self::ensureKernelShutdown();
        $this->bootHost();
        $response = static::$kernel->handle($request);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    }
}
