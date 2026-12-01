<?php

namespace Tests\Base\Database;

use Base\Database\NullUnitOfWork;
use Base\Database\Repository\Finders;
use Base\Database\Repository\NullFinders;
use Base\Repository\Users;
use Base\Service\SettingBagInterface;
use Base\Testing\PackageKernel;
use Base\Testing\WithoutPackages;
use Omnibridge\Exception\PersistenceException;
use Omnibridge\Persistence\UnitOfWork;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * No persistence installed (docs/20-architecture/without-persistence.md): neither omnibridge/doctrine nor
 * omnibridge/eloquent loadable in the process (WithoutPackages), omnibase on Symfony boots - its container valid
 * (lint:container), its unit of work and Finders the null ones (Base\Discovery's fallbacks) -, serves a page and its
 * 404, records no page view on kernel.terminate, reads no setting stored, refuses a read or a write aloud. (cache:clear: its
 * command is omnibridge/symfony's, which reads Doctrine's entity manager unguarded until its next release.)
 */
final class NoPersistenceTest extends TestCase
{
    /**
     * The annotations for PHPUnit 9.6 (the harness), the attributes for 10 and later.
     *
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOmnibaseServesPagesWithoutPersistence(): void
    {
        if (!class_exists(\Base\BaseBundle::class) || !class_exists(\Symfony\Bundle\TwigBundle\TwigBundle::class)) {
            self::markTestSkipped('Needs omnibridge/symfony and symfony/twig-bundle.');
        }
        WithoutPackages::install([...WithoutPackages::DOCTRINE, 'Omnibridge\\Eloquent\\', 'Illuminate\\', 'App\\'], ['App\\']);
        self::assertSame([], \Omnibridge\Persistence\Persistences::installed());

        $kernel = new PackageKernel([], ['base' => ['persistence' => null]], static function (RoutingConfigurator $routes): void {
            $routes->add('home', '/')
                ->controller(\Symfony\Bundle\FrameworkBundle\Controller\TemplateController::class)
                ->defaults(['template' => 'home.html.twig']);
        }, name: 'no-persistence-test');
        putenv('DATABASE_URL');
        unset($_ENV['DATABASE_URL'], $_SERVER['DATABASE_URL']);
        $kernel->clean();
        file_put_contents($kernel->getProjectDir().'/templates/home.html.twig', '<!DOCTYPE html><html><body><h1>Home</h1></body></html>');
        $kernel->boot();

        $container = $kernel->getContainer();
        self::assertNull($container->getParameter('base.persistence'));
        $console = static function (array $input) use ($kernel): array {
            $application = new Application($kernel);
            $application->setAutoExit(false);
            $output = new BufferedOutput();

            return [$application->run(new ArrayInput($input), $output), $output->fetch()];
        };
        [$status, $output] = $console(['command' => 'lint:container']);
        self::assertSame(0, $status, $output);

        $request = Request::create('/');
        $response = $kernel->handle($request);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('<h1>Home</h1>', (string) $response->getContent());
        // The page views: Analytics::track() on kernel.terminate, nothing to record in.
        $kernel->terminate($request, $response);
        $missing = $kernel->handle(Request::create('/missing'));
        self::assertSame(404, $missing->getStatusCode());

        // The services of a test container (public or not): the null ones bound, the repositories built on them.
        $services = $container->has('test.service_container') ? $container->get('test.service_container') : $container;
        $unitOfWork = $services->get(UnitOfWork::class);
        self::assertInstanceOf(NullUnitOfWork::class, $unitOfWork);
        self::assertFalse($unitOfWork->isOpen());
        self::assertInstanceOf(NullFinders::class, $services->get(Finders::class));
        self::assertNull($services->get(SettingBagInterface::class)->getScalar('base.settings.title'));
        try {
            $unitOfWork->persist(new \Base\Entity\Layout\Setting('base.settings.title', 'A title'));
            self::fail('A write without persistence is refused.');
        } catch (PersistenceException $e) {
            self::assertStringContainsString('composer require omnibridge/doctrine', $e->getMessage());
        }
        try {
            $services->get(Users::class)->findOneBy(['email' => 'anne@example.org']);
            self::fail('A read without persistence is refused.');
        } catch (PersistenceException $e) {
            self::assertStringContainsString('No persistence is installed', $e->getMessage());
        }

        self::assertSame([], array_filter(get_declared_classes(), static fn (string $class): bool => str_starts_with($class, 'Doctrine\\ORM\\') || str_starts_with($class, 'Omnibridge\\Eloquent\\')));

        $kernel->shutdown();
        $kernel->clean();
    }
}
