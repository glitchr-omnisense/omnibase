<?php

namespace Tests\Base\Demo;

use Base\Demo\DemoAccountFactory;
use Base\Demo\DemoSignIn;
use Base\Security\SignInGuard;
use Doctrine\ORM\EntityManagerInterface;
use Omnibridge\Contract\Tokens;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\Base\Database\Backend\HostPersistence;
use Tests\Base\Demo\Fixtures\DemoTestKernel;

/**
 * The host application booted in `demo` or in `prod` (Fixtures\DemoTestKernel)
 * and asked whole requests, cookies kept from one to the next as a browser
 * keeps them: the sign-in page read, the one-click route posted to, the next page asked.
 * The accounts are written and removed through the persistence the host chose
 * (HostPersistence): DemoAccountFactory persists them in its unit of work.
 */
abstract class DemoKernelTestCase extends KernelTestCase
{
    use HostPersistence;

    /** @var array<string, string> */
    private array $cookies = [];

    /** @var object[] */
    private array $created = [];

    /** Whether this test booted a kernel already (its first boot forgets the sign-in failures of its address). */
    private bool $afresh = false;

    protected static function getKernelClass(): string
    {
        return DemoTestKernel::class;
    }

    protected function bootIn(string $environment): void
    {
        if (!class_exists('App\\Kernel') || !class_exists('App\\Entity\\User')) {
            self::markTestSkipped('Requires the host application kernel (the omnibase harness, or an application\'s suite).');
        }

        // What omnibase's UserTracker reads from PHP's globals on a signed-in request.
        $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] ??= 'phpunit';

        self::bootKernel(['environment' => $environment, 'debug' => false]);
        $this->cookies = [];

        // Each test starts with no failed sign-in from its address, as a visitor at another address
        // would: the suite's own refused sign-ins all come from one address (Request::create()'s
        // 127.0.0.1) and SignInGuard counts them in cache.app, kept between tests and between runs
        // (a quarter of an hour), so from base.guard.sign_in_after of them on (3) a host whose guard
        // has a captcha (omnisense/omnishield: lesringostars) asked it of the tests that then sign in
        // with the right password, and refused them. Within a test, the failures still count.
        if (!$this->afresh && static::getContainer()->has(SignInGuard::class)) {
            static::getContainer()->get(SignInGuard::class)->forget('127.0.0.1');
        }
        $this->afresh = true;
    }

    protected function tearDown(): void
    {
        if (static::$booted && $this->created) {
            $unitOfWork = $this->hostUnitOfWork();
            $this->hostClear();
            $metadata = static::getContainer()->has('doctrine') ? static::getContainer()->get('doctrine')->getManager() : null;
            $rows = [];
            foreach ($this->created as $entity) {
                if ($entity->getId() && ($managed = $this->hostFind($entity::class, $entity->getId()))) {
                    $metadata && $rows[] = [$metadata->getClassMetadata($entity::class)->getTableName(), $entity->getId()];
                    $unitOfWork->remove($managed);
                }
            }
            $unitOfWork->flush();
            // A joined subclass's own row goes with its parent's through the foreign key - which SQLite
            // (the harness) does not enforce: the row stayed, and its unique username with it.
            foreach ($rows as [$table, $id]) {
                $this->hostPdo()->prepare('DELETE FROM '.$table.' WHERE id = ?')->execute([$id]);
            }
        }
        $this->created = [];
        $this->afresh = false;
        unset($_SERVER['DEMO_IDENTIFIER_PASSWORDS'], $_ENV['DEMO_IDENTIFIER_PASSWORDS'], $_SERVER['DEMO_SUPERADMIN_PASSWORD'], $_ENV['DEMO_SUPERADMIN_PASSWORD'], $_SERVER['DEMO_ADMIN_PASSWORD'], $_ENV['DEMO_ADMIN_PASSWORD'], $_SERVER['DEMO_TEST_PRODUCTION_DATABASE'], $_ENV['DEMO_TEST_PRODUCTION_DATABASE']);

        parent::tearDown();
    }

    protected function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }

    /** The declared accounts as rows, as the fixtures create them. @return array<string, object> */
    protected function loadDemoAccounts(): array
    {
        $users = static::getContainer()->get(DemoAccountFactory::class)->load();
        $this->hostUnitOfWork()->flush();
        foreach ($users as $user) {
            $this->created[] = $user;
        }

        return $users;
    }

    /** @param string[] $roles */
    protected function createUser(string $email, array $roles, string $password): object
    {
        $class = 'App\\Entity\\User';
        $user = new $class();
        if (method_exists($user, 'setUsername')) {
            $user->setUsername(strstr($email, '@', true));
        }
        $user->setEmail($email);
        $user->setPlainPassword($password);
        $user->setRoles($roles);
        $this->hostUnitOfWork()->persist($user);
        $this->hostUnitOfWork()->flush();

        return $this->created[] = $user;
    }

    /** @param array<string, mixed> $parameters */
    protected function browse(string $path, string $method = 'GET', array $parameters = []): Response
    {
        $request = Request::create($path, $method, $parameters, $this->cookies);
        $response = static::$kernel->handle($request);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    }

    /**
     * The sign-in page's form, sent as a browser sends it: under its name, with
     * its CSRF token when the page prints one (an application signing in through
     * omniauth checks it; the harness's blank page prints none, and its
     * LoginFormAuthenticator reads the same fields without).
     */
    protected function signIn(string $identifier, string $password): Response
    {
        $fields = ['identifier' => $identifier, 'password' => $password];
        $page = (string) $this->browse('/login')->getContent();
        if (preg_match('~name="_base_security_login\[_csrf_token\]"[^>]*value="([^"]*)"~', $page, $token)
            || preg_match('~value="([^"]*)"[^>]*name="_base_security_login\[_csrf_token\]"~', $page, $token)) {
            $fields['_csrf_token'] = html_entity_decode($token[1]);
        }

        return $this->browse('/login', 'POST', ['_base_security_login' => $fields]);
    }

    /**
     * What a controller of the application's own does while it handles a
     * request - a form saved, a row deleted: the request stack holds a
     * request with a session, as the firewall leaves it.
     *
     * @return string[] the warnings flashed meanwhile
     */
    protected function duringARequest(string $path, \Closure $work): array
    {
        $request = Request::create($path, 'POST');
        $request->setSession(static::getContainer()->get('session.factory')->createSession());
        $stack = static::getContainer()->get('request_stack');
        $stack->push($request);
        try {
            $work();
        } finally {
            $stack->pop();
        }

        return $request->getSession()->getFlashBag()->get('warning');
    }

    /**
     * What a page of a site's own posts to sign in as $identifier in one click (security_loginDemo): the route's
     * address, the account and a CSRF token of intent `demo_login` written in this browser's session - the carousel
     * prints no such form since 7.3 (« Remplir » alone), the route stays. @return array<string, string>
     */
    protected function demoForm(string $identifier): array
    {
        $container = static::getContainer();
        $session = $container->get('session.factory')->createSession();
        if (isset($this->cookies[$session->getName()])) {
            $session->setId($this->cookies[$session->getName()]);
        }
        $request = Request::create('/login');
        $request->setSession($session);
        $stack = $container->get('request_stack');
        $stack->push($request);
        try {
            $token = $container->get(Tokens::class)->csrf(DemoSignIn::TOKEN);
            $session->save();
        } finally {
            $stack->pop();
        }
        $this->cookies[$session->getName()] = $session->getId();

        return ['@action' => $container->get('router')->generate('security_loginDemo'), '_token' => $token, 'account' => $identifier];
    }
}
