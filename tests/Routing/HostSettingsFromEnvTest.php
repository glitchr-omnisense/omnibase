<?php

namespace Tests\Base\Routing;

use Base\Routing\AdvancedRouterInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * A site's host settings (HTTP_REDUCTION, HTTP_PORT of its .env files) are read
 * where Dotenv puts them: $_ENV. Since symfony/dotenv 8.1.14 they are no longer
 * copied into $_SERVER, where an HTTP_* name is a request header. The router read
 * them there (omnibridge/symfony up to 3.5.0): no site reduced its address to its
 * fallback host any more, and a client's "Reduction:" or "Port:" header passed
 * for the site's own setting.
 */
class HostSettingsFromEnvTest extends KernelTestCase
{
    /** @var array<string, mixed> */
    private array $server = [];
    /** @var array<string, mixed> */
    private array $env = [];

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->env = $_ENV;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_ENV = $this->env;
        parent::tearDown();
    }

    private function router(): AdvancedRouterInterface
    {
        if (!class_exists('App\\Kernel')) {
            self::markTestSkipped('Requires the host application kernel (the omnibase harness, or an application\'s suite).');
        }
        self::bootKernel();

        $router = static::getContainer()->get(AdvancedRouterInterface::class);
        if (!$router->useAdvancedFeatures()) {
            self::markTestSkipped('The advanced router is needed.');
        }

        // As symfony/dotenv 8.1.14 leaves them: in $_ENV alone.
        unset($_SERVER['HTTP_REDUCTION'], $_SERVER['HTTP_PORT'], $_SERVER['HTTPS_PORT']);
        $_SERVER['HTTP_HOST'] = 'localhost';
        unset($_SERVER['HTTPS'], $_SERVER['REQUEST_SCHEME'], $_SERVER['USE_HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);

        return $router;
    }

    public function testTheReductionIsReadFromDotenv(): void
    {
        $router = $this->router();

        $_ENV['HTTP_REDUCTION'] = 'true';
        $this->assertTrue($router->reducesOnFallback(), 'the site reduces its address');

        $_ENV['HTTP_REDUCTION'] = 'false';
        $this->assertFalse($router->reducesOnFallback(), 'the site does not');
    }

    public function testARequestHeaderIsNotTheSitesReduction(): void
    {
        $router = $this->router();

        $_ENV['HTTP_REDUCTION'] = 'false';
        $_SERVER['HTTP_REDUCTION'] = 'true'; // what a client's "Reduction: true" header sets
        $this->assertFalse($router->reducesOnFallback());
    }

    public function testThePortsAreReadFromDotenv(): void
    {
        $router = $this->router();

        $_ENV['HTTP_PORT'] = '[8081]';
        unset($_ENV['HTTPS_PORT']);
        $_ENV['HTTP_REDUCTION'] = 'true';

        $stack = static::getContainer()->get('request_stack');
        $stack->push(Request::create('http://localhost:9999/login'));
        try {
            $this->assertSame(8081, $router->getPort(), 'the port the site declares, not the one asked');
        } finally {
            $stack->pop();
        }
    }
}
