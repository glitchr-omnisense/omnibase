<?php

namespace Tests\Base\Security;

use Base\Entity\User;
use Base\Entity\User\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\Base\Http\HttpTestTrait;
use Tests\Base\Http\MovesTheClockTrait;

/**
 * Whoever edits a profile (/profile/{id}/edit/) gives the account its e-mail and its password: an administrator edits
 * the accounts whose every role they hold, not a super-administrator's - they signed in as one that way -, and is given
 * no link to an editor that refuses them.
 */
final class ProfileOfAnotherHttpTest extends KernelTestCase
{
    use HttpTestTrait;
    use MovesTheClockTrait;

    /** @var array<string, string> */
    private array $cookies = [];

    private ?int $group = null;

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
        if (null !== $this->group && $group = $this->entityManager()->find(Group::class, $this->group)) {
            $this->entityManager()->remove($group);
            $this->entityManager()->flush();
        }

        parent::tearDown();
    }

    public function testAnAdministratorEditsNoAccountAboveTheirs(): void
    {
        $admin = $this->person(['ROLE_ADMIN']);
        $above = [
            'a super-administrator' => $this->person(['ROLE_ADMIN', 'ROLE_SUPERADMIN']),
            'an editor' => $this->person(['ROLE_ADMIN', 'ROLE_SUPERADMIN', 'ROLE_EDITOR']),
            'a member whose group is above' => $this->inAGroup($this->person(), ['ROLE_SUPERADMIN']),
        ];
        $this->signIn($admin);

        foreach ($above as $who => $user) {
            $before = [$user->getEmail(), $user->getPassword()];
            self::assertSame(403, $this->browse($this->editor($user))->getStatusCode(), $who.': the page');

            // The form a member's page prints, sent to the other account's address.
            [$fields, $email] = $this->fields($this->browse($this->editor($admin)), $admin);
            $answer = $this->browse($this->editor($user), [$email => 'taken'.bin2hex(random_bytes(3)).'@example.org'] + $fields);
            self::assertSame(403, $answer->getStatusCode(), $who.': the form sent');
            self::assertSame($before, $this->account($user), $who.': their address and their password');

            $profile = $this->browse('/profile/'.$user->getId());
            self::assertSame(200, $profile->getStatusCode(), $who.': the profile');
            self::assertStringNotContainsString($this->editor($user), (string) $profile->getContent(), $who.': no link to the editor');
        }
    }

    public function testAnAdministratorEditsTheOthersAsBefore(): void
    {
        $admin = $this->person(['ROLE_ADMIN']);
        $member = $this->person();
        $colleague = $this->person(['ROLE_ADMIN']);
        $this->signIn($admin);

        foreach (['a member' => $member, 'another administrator' => $colleague, 'their own' => $admin] as $who => $user) {
            self::assertStringContainsString($this->editor($user), (string) $this->browse('/profile/'.$user->getId())->getContent(), $who.': the link to the editor');
            [$fields, $email] = $this->fields($this->browse($this->editor($user)), $user);
            // As stored now: a sign-in hashes the password again where the host asks for another cost.
            $password = $this->account($user)[1];
            $address = 'corrected'.bin2hex(random_bytes(3)).'@example.org';
            $this->takeTheTimeAPersonTakes();
            $answer = $this->browse($this->editor($user), [$email => $address] + $fields);
            self::assertTrue($answer->isRedirect(), $who.': '.$answer->getStatusCode());
            self::assertSame([$address, $password], $this->account($user), $who.': corrected, the password kept');
        }
    }

    /** @param list<string> $roles */
    private function person(array $roles = ['ROLE_USER']): User
    {
        $user = $this->createUser($roles);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    /** @param list<string> $roles */
    private function inAGroup(User $user, array $roles): User
    {
        $group = (new Group())->setRoles($roles);
        $group->setName('Above');
        $user->addGroup($group);
        $this->entityManager()->persist($group);
        $this->entityManager()->flush();
        $this->group = $group->getId();

        return $user;
    }

    private function editor(User $user): string
    {
        return '/profile/'.$user->getId().'/edit/';
    }

    /** @return array{0: array<string, string>, 1: string} the form's fields as the page prints them, the address's one */
    private function fields(Response $page, User $user): array
    {
        self::assertSame(200, $page->getStatusCode(), 'the editor of '.$user->getEmail());
        preg_match_all('/<input[^>]*name="([^"]+)"[^>]*>/', (string) $page->getContent(), $inputs, \PREG_SET_ORDER);
        $fields = [];
        foreach ($inputs as [$tag, $name]) {
            if (!preg_match('/type="(checkbox|radio|file|submit|search)"/', $tag) && str_contains($name, '[')) {
                $fields[$name] = preg_match('/value="([^"]*)"/', $tag, $value) ? html_entity_decode($value[1]) : '';
            }
        }
        $email = array_values(array_filter(array_keys($fields), static fn (string $name) => str_ends_with($name, '[email]')))[0] ?? self::fail('no address in the form');

        return [$fields, $email];
    }

    /** @return array{0: string, 1: string} what the database holds: the address, the password */
    private function account(User $user): array
    {
        $this->entityManager()->clear();
        $stored = $this->entityManager()->find($user::class, $user->getId());

        return [$stored->getEmail(), $stored->getPassword()];
    }

    private function signIn(User $user): void
    {
        $this->cookies = [];
        $answer = $this->browse('/login', ['security_login[identifier]' => $user->getEmail(), 'security_login[password]' => 'test-'.explode('@', (string) $user->getEmail())[0]]);
        self::assertTrue($answer->isRedirect(), 'signed in');
    }

    /** @param array<string, string>|null $post the fields by their full names */
    private function browse(string $path, ?array $post = null): Response
    {
        parse_str(http_build_query($post ?? []), $body);
        $request = Request::create($path, null === $post ? 'GET' : 'POST', $body);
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
