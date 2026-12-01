<?php

namespace Tests\Base\WithoutDemo;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Tests\Base\WithoutDemo\Fixtures\DemoEnvironmentKernel;

/**
 * The `demo` environment without omnibridge/demo (omnibase 8.0): the package is the switch, as a debug bundle is. The
 * host boots and answers in `demo` as in any other environment, with nothing of a demonstration - no note on the
 * sign-in page, no banner, no noindex header, no one-click route, no subscriber (its e-mails leave, its back office
 * opens as usual), no demo:reset, no « Démonstration » screen nor menu entry (omnipack/admin), no `base.demo` option.
 */
class WithoutDemoPackageTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return DemoEnvironmentKernel::class;
    }

    protected function setUp(): void
    {
        if (class_exists('Base\\Demo\\DemoMode')) {
            self::markTestSkipped('omnibridge/demo is installed: its own tests say what the demonstration does.');
        }
        if (!class_exists('App\\Kernel') || !class_exists('App\\Entity\\User')) {
            self::markTestSkipped('Requires the host application kernel (the omnibase harness, or an application\'s suite).');
        }
        $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] ??= 'phpunit';
        self::bootKernel(['environment' => 'demo', 'debug' => false]);
    }

    public function testTheDemoEnvironmentBootsWithNothingOfADemonstration(): void
    {
        $container = static::getContainer();
        self::assertSame('demo', $container->getParameter('kernel.environment'));
        self::assertFalse($container->hasParameter('base.demo.admin_roles'), 'no `base.demo` option');

        $response = static::$kernel->handle(Request::create('/login'));
        $html = (string) $response->getContent();
        self::assertSame(200, $response->getStatusCode());
        self::assertStringNotContainsString('data-demo-notice', $html, 'no note on the sign-in page');
        self::assertNotSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'), 'no header of a demonstration');

        $twig = $container->get('twig');
        self::assertFalse($twig->getLoader()->exists('@Base/demo/_banner.html.twig'), 'no banner');
        self::assertNull($twig->getFunction('demo_mode'));

        $routes = $container->get('router')->getRouteCollection();
        self::assertNull($routes->get('security_loginDemo'), 'no one-click sign-in');
        self::assertNull($routes->get('admin_demo'), 'no « Démonstration » screen');

        // Neither the safeguards (e-mails, the back office) nor the account lock are listening.
        foreach (['Base\\Subscriber\\DemoSubscriber', 'Base\\Subscriber\\DemoBackOfficeSubscriber', 'Base\\DatabaseSubscriber\\DemoAccountLockSubscriber', 'Base\\Console\\Command\\DemoResetCommand'] as $id) {
            self::assertFalse($container->has($id), $id);
        }
        $console = new Application(static::$kernel);
        self::assertFalse($console->has('demo:reset'));
    }
}
