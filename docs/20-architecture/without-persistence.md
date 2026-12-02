---
title: Without persistence
order: 32
---

# Without persistence

The persistence is optional and chosen by what is installed: none, omnibridge/doctrine (SQLite, MySQL/MariaDB,
PostgreSQL...) or omnibridge/eloquent (omnisense/omnibridge's `Persistences`; the option `base.persistence` names
one where both are). With none, omnibase boots and serves its pages: no database, no `DATABASE_URL`, no schema to
create. It is a mode of its own, not a failure to recover from: what needs no stored row works as it does with one.

## What binds the absence

Two services stand where no persistence binds them, through `Base\Discovery`'s `fallbacks` (as `NullTrading` stands
for the currency rates without florianv/swap), on every host - Symfony's container, Laravel's, `Omnibridge\Container`:

| Contract | Without persistence |
|---|---|
| `Omnibridge\Persistence\UnitOfWork` | `Base\Database\Nullable\UnitOfWork`: closed (`isOpen()` false), contains nothing, nothing to flush |
| `Base\Database\Repository\Finders` | `Base\Database\Nullable\Repository\Finders`: the repositories are built, a row asked of one is refused |

The entities are described all the same, without an ORM (`UnitOfWorks::shapes()`: the description of step F7a over
`Discovery::entities()`, the core's, the installed packages' and the application's folders); a package whose association
targets an interface nothing resolves without a persistence's configuration leaves the core's and the application's
alone. Every service taking a unit of work or a repository is therefore built (`lint:container` passes), and nothing of
Doctrine or of a driver is assumed. A persistence installed later binds its own: the nullable ones are never registered,
and everything comes back without another change. Under Laravel, omnibridge/laravel (2.x) binds the fallbacks after the
list (`Definitions::discover()` after `bind()`): a service of the list that takes a unit of work is left unbound there,
until the bridge binds the fallbacks first.

## What a page does

- The settings (`SettingBag`) read none stored: the defaults and the configuration answer.
- The page views (`Analytics::track()`, on `kernel.terminate`) record nothing.
- The notifier knows no account: its configured recipients only; `cache:clear` says the technical recipient as
  configured.
- No account signs in (there is none to read); the routes of a feature that keeps rows answer, and the first read or
  write refuses aloud: `Omnibridge\Exception\PersistenceException` - "No persistence is installed, keeping a
  App\Entity\Message needs one: composer require omnibridge/doctrine (...) or omnibridge/eloquent (...)". Nothing is
  dropped silently.

A service of an application that reads or writes on its own, on every page, does as the core's: it looks at its unit
of work (`$unitOfWork instanceof Base\Database\Nullable\UnitOfWork`) and does nothing.

## Adding a database

```sh
composer require omnibridge/doctrine          # Doctrine (doctrine/doctrine-bundle under Symfony)
# DATABASE_URL="sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db"
# DATABASE_URL="mysql://app:password@127.0.0.1:3306/app?serverVersion=11.4.2-MariaDB&charset=utf8mb4"
# DATABASE_URL="postgresql://app:password@127.0.0.1:5432/app?serverVersion=16&charset=utf8"
composer require omnibridge/eloquent          # or Eloquent
php bin/console omnibridge:schema:create      # omnibase's tables (php artisan omnibridge:schema:create under Laravel)
```

`cache:clear` runs on a database whose schema is not created yet as well: what it reads there (the technical
recipient's accounts) is skipped with a warning.
