<?php

namespace Tests\Base\WithoutDemo\Fixtures;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\RouteCollection;

/**
 * The host application (the harness, or the application whose suite this runs in) booted in the `demo` environment
 * without omnibridge/demo: what a site that removed the package runs. A kernel of its own rather than a child of
 * App\Kernel, as omnibridge/demo's DemoTestKernel is: an application may list the environments it allows.
 */
final class DemoEnvironmentKernel extends Kernel
{
    use MicroKernelTrait {
        configureContainer as private configureHostContainer;
        loadRoutes as private loadHostRoutes;
    }

    /**
     * omnibase's own sign-in pages before any other bundle's page at the same
     * address: the harness carries HWIOAuthBundle's recipe, whose /login
     * comes first there. Nothing changes in an application, where
     * security_login is already the route of /login.
     */
    public function loadRoutes(LoaderInterface $loader): RouteCollection
    {
        $collection = $this->loadHostRoutes($loader);
        foreach ($collection->all() as $name => $route) {
            if (str_starts_with($name, 'security_')) {
                $collection->add($name, $route, 1);
            }
        }

        return $collection;
    }

    public function getProjectDir(): string
    {
        // The host application's folder: the root package Composer installed (App\\Kernel's dirname(2) before).
        return (string) realpath(\Composer\InstalledVersions::getRootPackage()['install_path']);
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir().'/var/cache/'.$this->environment.'_without_demo_test';
    }

    private function configureContainer(ContainerConfigurator $container, LoaderInterface $loader, ContainerBuilder $builder): void
    {
        // MicroKernelTrait's configureContainer() takes the configurator alone under Symfony 8, the loader and the builder too before.
        $arguments = [$container, $loader, $builder];
        $this->configureHostContainer(...\array_slice($arguments, 0, (new \ReflectionMethod($this, 'configureHostContainer'))->getNumberOfParameters()));

        $container->extension('framework', [
            'test' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        ]);
    }
}
