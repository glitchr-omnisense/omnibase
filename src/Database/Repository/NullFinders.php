<?php

namespace Base\Database\Repository;

use Base\Database\Mapping\EntityShapes;
use Base\Database\NullUnitOfWork;
use Base\Database\UnitOfWorks;

/**
 * The repositories' persistence where none is installed (NullUnitOfWork's companion, bound to Finders by Base\Discovery's
 * `fallbacks` where no persistence binds one): the repositories - the core's, a bundle's, App\Repository\* - are still
 * built, so that every service taking one is; asking one for a row is refused aloud with what to install, as its unit
 * of work refuses a write. A service that reads on every page without being asked (the settings, the page views)
 * asks whether its unit of work is a NullUnitOfWork first, and reads and writes nothing (docs/20-architecture/
 * without-persistence.md). The entities' shapes are answered: described without a persistence (NullUnitOfWork's).
 */
final class NullFinders implements Finders
{
    private ?NullUnitOfWork $unitOfWork = null;

    public function of(string $class): Finder
    {
        throw NullUnitOfWork::refusal(sprintf('finding a %s', $class));
    }

    /** The entities described without a persistence (NullUnitOfWork's). */
    public function shapes(): EntityShapes
    {
        return UnitOfWorks::shapes($this->unitOfWork());
    }

    public function unitOfWork(): NullUnitOfWork
    {
        return $this->unitOfWork ??= new NullUnitOfWork();
    }

    /** No persistence: no name. */
    public function backend(): string
    {
        return '';
    }

    public function sql(string $sql, array $parameters = [], array $selections = []): array|int
    {
        throw NullUnitOfWork::refusal('a statement');
    }

    public function platform(): string
    {
        throw NullUnitOfWork::refusal('a database');
    }
}
