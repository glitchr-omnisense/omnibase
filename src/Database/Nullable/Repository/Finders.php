<?php

namespace Base\Database\Nullable\Repository;

use Base\Database\Mapping\EntityShapes;
use Base\Database\Nullable\UnitOfWork;
use Base\Database\Repository\Finder;
use Base\Database\Repository\Finders as RepositoryFinders;
use Base\Database\UnitOfWorks;

/**
 * The repositories' persistence where none is installed (the nullable UnitOfWork's companion, bound to
 * Base\Database\Repository\Finders by Base\Discovery's `fallbacks` where no persistence binds one): the repositories -
 * the core's, a bundle's, App\Repository\* - are still built, so that every service taking one is; asking one for a
 * row is refused aloud with what to install, as its unit of work refuses a write. A service that reads on every page
 * without being asked (the settings, the page views) asks whether its unit of work is the nullable one first, and reads
 * and writes nothing (docs/20-architecture/without-persistence.md). The entities' shapes are answered: described
 * without a persistence (the nullable unit of work's).
 */
final class Finders implements RepositoryFinders
{
    private ?UnitOfWork $unitOfWork = null;

    public function of(string $class): Finder
    {
        throw UnitOfWork::refusal(sprintf('finding a %s', $class));
    }

    /** The entities described without a persistence (the nullable unit of work's). */
    public function shapes(): EntityShapes
    {
        return UnitOfWorks::shapes($this->unitOfWork());
    }

    public function unitOfWork(): UnitOfWork
    {
        return $this->unitOfWork ??= new UnitOfWork();
    }

    /** No persistence: no name. */
    public function backend(): string
    {
        return '';
    }

    public function sql(string $sql, array $parameters = [], array $selections = []): array|int
    {
        throw UnitOfWork::refusal('a statement');
    }

    public function platform(): string
    {
        throw UnitOfWork::refusal('a database');
    }
}
