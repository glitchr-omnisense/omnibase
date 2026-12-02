<?php

namespace Base\Database\Nullable;

use Base\Database\Attribute\Backend\Backends;
use Base\Database\Mapping\DescriptionShapes;
use Base\Database\Mapping\EntityShapes;
use Base\Database\Schema\EntitySchema;
use Base\Discovery;
use Base\Service\Locator;
use Omnibridge\Exception\PersistenceException;
use Omnibridge\Persistence\UnitOfWork as PersistenceUnitOfWork;

/**
 * The unit of work of an application with no persistence installed - neither omnibridge/doctrine nor
 * omnibridge/eloquent, nor one an application registers (Omnibridge\Persistence\Persistences): bound to
 * omnisense/omnibridge's UnitOfWork by Base\Discovery's `fallbacks` where no persistence binds one, as NullTrading is
 * where florianv/swap is absent. Every host's container is then complete (Symfony's compiles, Laravel's and
 * Omnibridge\Container's resolve), and the site serves its pages without a database (docs/20-architecture/
 * without-persistence.md); a persistence installed later binds its own, and this one is never built.
 *
 * It keeps nothing and manages nothing: closed (isOpen() false), no entity contained, nothing to flush; a service that
 * reads or writes on its own on every page (the settings, the page views) asks whether its unit of work is this one and
 * does nothing. What would keep or read a row is refused aloud with what to install (a PersistenceException), never
 * dropped: a form saved without a database says so.
 * The entities are described all the same (Base\Database\UnitOfWorks::shapes(): the core's description of step F7a, the entities'
 * folders of Base\Discovery - the core's, the packages', the application's -, no ORM asked).
 */
final class UnitOfWork implements PersistenceUnitOfWork
{
    /** What a refusal says: the persistences to choose from. */
    public const INSTALL = 'composer require omnibridge/doctrine (Doctrine: SQLite, MySQL/MariaDB, PostgreSQL) or omnibridge/eloquent (Eloquent)';

    public function __construct()
    {
        // Its shapes, described when first asked (Backends: one per unit of work).
        if (!Backends::has($this, EntityShapes::class)) {
            Backends::register(self::class, EntityShapes::class, static function (): EntityShapes {
                $projectDir = Locator::getProjectDir();
                $packages = Discovery::packages();
                try {
                    $description = EntitySchema::describe(array_keys(Discovery::entities($projectDir, $packages)), ['project_dir' => $projectDir, 'packages' => $packages]);
                } catch (\LogicException) {
                    // A package's association to an interface that nothing resolves without a persistence's configuration
                    // (no #[ResolveTargetEntity] on it, no resolve_target_entities): the core's and the application's
                    // entities alone.
                    $description = EntitySchema::describe(EntitySchema::directories($projectDir), ['project_dir' => $projectDir]);
                }

                return new DescriptionShapes($description);
            });
        }
    }

    public static function refusal(string $what): PersistenceException
    {
        return new PersistenceException(sprintf('No persistence is installed, %s needs one: %s.', $what, self::INSTALL));
    }

    public function persist(object $entity): void
    {
        throw self::refusal(sprintf('keeping a %s', $entity::class));
    }

    public function remove(object $entity): void
    {
        throw self::refusal(sprintf('removing a %s', $entity::class));
    }

    /** Nothing was persisted: nothing to write. */
    public function flush(): void
    {
    }

    public function refresh(object $entity): void
    {
        throw self::refusal(sprintf('reading a %s again', $entity::class));
    }

    public function contains(object $entity): bool
    {
        return false;
    }

    public function reference(string $class, mixed $id): object
    {
        throw self::refusal(sprintf('a reference to a %s', $class));
    }

    public function transactional(callable $work): mixed
    {
        throw self::refusal('a transaction');
    }

    /** Never kept: every entity is new. */
    public function isNew(object $entity): bool
    {
        return true;
    }

    public function identifier(object $entity): mixed
    {
        throw self::refusal(sprintf('the identifier of a %s', $entity::class));
    }

    public function className(object $entity): string
    {
        return $entity::class;
    }

    public function changes(object $entity): array
    {
        return [];
    }

    public function recompute(object $entity): void
    {
    }

    public function clear(): void
    {
    }

    /** Closed: there is nothing to write in. */
    public function isOpen(): bool
    {
        return false;
    }
}
