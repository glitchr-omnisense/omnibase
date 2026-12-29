# Changelog

## 7.6.0

- Passkeys work with nothing to write in a site. The sign-in page and the settings showed their buttons and asked for a
  `webauthn` script that only an application could bring: the core now ships it (`assets/webauthn.js`, the Encore entry
  `webauthn`; an application's own entry of that name still takes its place). It says a failure in the page's language,
  leads to an address of the site only after a sign-in, as the form does, and shows no button in a browser without
  passkeys. `tests/js/webauthn.test.mjs`.
  With omnibridge/symfony 3.6 and web-auth/webauthn-symfony-bundle 5.4, the pages behind the buttons are served without
  the bundle's `webauthn:` firewall nor its profiles, which it deprecates: `docs/20-architecture/account-security.md` says
  which lines a site takes out. A site that keeps them has the bundle's own pages as before; its buttons, which did
  nothing, now ask them, and the bundle's refuses to add a passkey ("Unable to find the user entity") until its firewall's
  `webauthn:` is taken out. `PasskeyHttpTest`.
  A site with a sign-in page of its own puts the button under `security_policy.arePasskeysAvailable` and includes
  `@Base/security/_passkey_messages.html.twig` before the entry, as the core's page does.

- The settings say when a passkey was last used: the date was never written on a sign-in through WebauthnBundle.

- The core's sign-in page shows no passkey button where the administrator offers none
  (`base.settings.security.passkeys`), and prints the script's translated sentences, as the settings do.

- The page that requires a second factor no longer proposes a passkey, which is none: it came back, asking still. The
  offer made after a sign-in from an unknown browser keeps it. `TwoFactorRequiredRolesHttpTest`.

## 7.5.3

- Enter on a button is that button. In a form of two buttons, `form.js` pressed the one beside it: "Refuse" with the
  focus on "Accept", "Pay later" on "Pay"; only the clicks, the taps and the space bar were right. The browser now
  presses the button that has the focus, whatever it is (`button`, `input` of type submit, image, button, reset). And
  Enter in a line of text no longer presses a button of another form printed inside this one (`form="..."`). Elsewhere
  in a line of text nothing changes: the button beside it, else the only one of the form. `form-defer` rebuilt;
  `tests/js/forms.test.mjs`.

- Enter that ends the conversion of a word being typed (Japanese, Chinese, Korean) no longer sends the form. `form.js`
  took it as any Enter and pressed the form's button with the word unconverted; the next Enter sends, as everywhere. And
  Enter on a file or a colour field opens its chooser instead of sending the form. `form-defer` rebuilt;
  `tests/js/forms.test.mjs`.

- The password a member chooses is kept. A plain password is no column: `User::setPlainPassword()` moves `updatedAt`, so
  that the account is written and `#[Hashify]` runs. The date is stored to the second and Doctrine (ORM 3.8) compares it
  as it is stored: given in the second the account's row was written - a sign-in writes it -, it was no change, nothing
  was written, and the page said the password had changed. The date is now always later than the row's one, wherever the
  password comes from (first sign-in, link, profile, back office, sign-up), under any persistence; `#[Timestamp]` still
  writes the time of the update. And an account given no password (`null` or an empty one) is no longer written for it.
  `Thread::poke()` had the same defect, and a scheduled thread could miss the run that publishes it.
  `WrittenInTheSameSecondTest`, `ChosenPasswordHttpTest`.

- Security: an administrator no longer edits the profile of an account above theirs. `/profile/{id}/edit/` gives an
  account its e-mail and its password, and any `ROLE_ADMIN` could open it for anybody: they gave a super-administrator a
  password and signed in as them. `ProfileAccess::edit()` now asks the administrator to hold every role of the account,
  those of its groups and of the hierarchy included (omnisense/omnibridge's `Roles`, given by both hosts); one's own
  profile stays one's own. A role a site keeps beside the hierarchy is above an administrator, not above a
  super-administrator. The profile's page prints no link to an editor that refuses. `ProfileOfAnotherHttpTest`,
  `tests/Auth/Account/account-without-framework.php`.

- A password refused says what is asked. The length and the strength of what was typed were in the sentence instead of
  the ones needed: "at least 2 characters" for a password of 2 where 8 are. `PasswordMessagesTest`.
  Under a field each sentence is said once: a password is checked by its field and by the account, and both answers were
  printed. `ErrorsRenderTest`.

## 7.5.2

- Who puts the site under maintenance can end it. The maintenance page let the editors through only (`ROLE_EDITOR`),
  the switch is on the settings page an administrator opens: once ticked and saved, they were signed out like any
  visitor, `/rescue` signed them in for one page, and the box could only be cleared in the database. An administrator
  (`ROLE_ADMIN`, and what contains it) now goes on with the banner, as an editor does (`MaintenancePage`).

- Enter in a textarea or in an editable element makes a new line. In the forms whose fields `form.js` binds, it was
  taken as in a line of text: the form was submitted, or the focus moved to another field and the rest was written
  there. Nothing changes for the other fields. `form-defer` rebuilt; `tests/js/forms.test.mjs`.

- An element added to a collection or an array is initialised alone. `load.form_type` started every field of the page
  over from what the server had rendered: a list went back to its first choice, an amount of 1 234,50 became 1,50. The
  event now tells the element that was added (`detail.added`) and each `form-type-*.js` reads it; an event that tells
  none covers the whole page, as before: `detail.added.querySelectorAll()` finds the new elements and what they hold,
  a password that is the whole entry as well as an entry of several elements. The form bundles are rebuilt;
  `tests/js/forms.test.mjs`.

- An array adds and deletes its entries. "Add an item" called jQuery's `collapse`, which the array's bundle has not:
  the entry appeared, its fields were not started and its delete button did nothing. And an entry whose field has
  buttons of its own (a number, a stock, a switch, a date, a file, an image, a slug) came apart in the page, its delete
  button outside of it: the entry's header was a button around the field, it is an element now, of the same class
  (`accordion-button`). `form-defer` and `form-defer.array` rebuilt; `EntriesRenderTest`, `tests/js/forms.test.mjs`.

- The preview of an image in an entry added to a collection is shown, and that of the photo chosen for it. It waited
  for the page's lazy loading, which looks for its images once, when the page loads, and stayed hidden.
  `form-defer.dropzone` rebuilt; `tests/js/forms.test.mjs`.

- Enter in a line of text no longer adds an entry to the collection of the form. `form.js` presses the only button it
  finds in a form whose submit button is elsewhere on the page, and that was "Add an item". The buttons a collection
  and an array print carry `data-enter-ignore`, and Enter on a button that carries it is that button. `form-defer`
  rebuilt; `EntriesRenderTest`, `tests/js/forms.test.mjs`.

- `HostSettingsFromEnvTest`: a site's `HTTP_REDUCTION` and `HTTP_PORT` are read from `$_ENV`, where symfony/dotenv
  8.1.14 leaves them, and a request header of the same name is not the site's setting (omnibridge/symfony 3.5.1).

## 7.5.1

- Dates show the calendar year: `yyyy`, not ICU's `YYYY` (the year of the ISO week, a year off in the last days of
  December and the first days of January - the 29th of December 2025 printed "2026"). In the `datetime` filter's
  default pattern (`Base\View\Dates::datetime()`, the Twig filter), the launch banner (`LaunchPage`) and the
  account's templates: the new-device e-mail, the thread search, the profile (shown and edited) and the settings
  (passkeys, sessions). `DatePatternsTest` keeps `YYYY` out of the templates' `datetime()` patterns.

- `base-async` built on @glitchr/lightbox2 1.0.23 and @glitchr/flowjs 1.6.6. The lightbox's image counter is a live
  region only while the lightbox is open, and the cookie question is none any more: its countdown was read out at every
  second. Safari's accessibility audit counted both on every page. flowjs comes from npm again, where 7.1.2 had pinned
  its tag on GitHub.

## 7.5.0

- A chime for "it is done" moments: `assets/chime.js`, Encore entry `chime` (`/bundles/base/chime.*.js`), sets
  `window.omnibaseChime` - `play()` (two soft notes made by Web Audio, no file; silent until the page's first click or
  key), `notify({title, body, url, tag})` (the chime, plus a system notification when the tab is hidden and the browser
  allows it - through the site's service worker when one is registered, else a page notification that brings the tab
  forward), `ask()`, `permission()`, `muted(bool?)` (kept in the browser). notifications-defer bundles it: new toasts
  chime and, from a hidden tab, show as a system notification (`data-chime="off"` on the bell's root: silent).

- `AttributeReader` takes the contracts' `EventDispatcherInterface` (symfony/event-dispatcher-contracts), whose autowiring alias Symfony 8.2 keeps; the component's dispatcher still fits, as it extends it.

- The CI harness follows the latest Symfony again (the 8.1 hold of 7.4.2 lifted): the family runs on Symfony 8.2.

- Symfony 8.2.1 takes null for an integer or float option whose default is null (`base.obfuscator.encoding: ~`):
  the options' cases say so, and omnisense/omnibridge 2.1.2 validates them alike under Laravel. The recorded
  notifications pages name the rebuilt `notifications-defer` script.

## 7.4.2

- PHPStan on Symfony 8.2: the new violations fixed (WebpackTagRenderer's array_filter, EntityFields' reflection type), the bridges' baseline brought to their current messages.

- An entity's aliases are read beside an attribute whose class is not installed (`Thread`'s and `User`'s
  `#[ApiResource]` without API Platform): `EntityFields::aliases()` looks at each attribute on its own. PHP's
  `IS_INSTANCEOF` filter loaded every attribute's class, and Symfony's `cache:warmup` stopped there ("Class
  "ApiPlatform\Metadata\ApiResource" not found", through the Doctrine metadata warmer).
- The CI harness (docker/Dockerfile) is held on Symfony 8.1 for now: its skeleton is `symfony/skeleton:8.1.*`, whose
  Flex restriction keeps every symfony/* package on 8.1.*. A temporary hold until the family runs on Symfony 8.2; the
  core's own constraints are unchanged.
- The CI harness, for Symfony 8.2: symfony/browser-kit installed (the installed Symfony's), whose `test.client` keeps
  `mailer.message_logger_listener` from 8.2 on, as on every site; `demo test` leaves the packs' PackageKernel tests
  (`WithoutDoctrineTest`) to each pack's own CI unless a `--filter` is given (no application, no Doctrine there).
- `HandBuiltEntityManagerTest` finds the packages' enumerations as a host without a kernel does
  (`Base\Discovery::packages()`, each one's `src/Enum` in `Mapping::register()`'s `enumerations`), no longer through
  `doctrine.dbal.types` (omnipack/marketplace 4); docs/20-architecture/doctrine.md says so.

## 7.4.1

- The release of 7.4.0's changes below: the tag v7.4.0 stopped at PHPStan, which analyses the core without
  omnibridge/demo (its classes, named where the core reads the demonstration, ignored as omnibridge/eloquent's are; the
  framework-less scripts' baseline entries follow their lines).

## 7.4.0

The database becomes optional: omnisense/omnibase is the one package an application needs; Doctrine or Eloquent, and
the database under them (SQLite, MariaDB/MySQL, PostgreSQL...), are added when it stores something. omnisense/skeleton
is the example of the smallest application, without one. The demonstration, a particular case for the sites shown to
visitors, becomes a package of its own, omnibridge/demo.

Needs omnibridge/symfony 3.4 / omnibridge/laravel 2.2 (a conflict with the earlier ones, which named the demonstration's
classes unguarded). A site that shows a demonstration adds omnibridge/demo as it moves to 7.4.

omnibase without persistence (docs/20-architecture/without-persistence.md): neither omnibridge/doctrine nor
omnibridge/eloquent installed, an application boots and serves its pages, no database (what omnisense/skeleton needs to
run bare). A persistence installed later brings everything back, nothing else to change.

- **`Base\Database\Nullable\UnitOfWork` and `Base\Database\Nullable\Repository\Finders`**, bound to
  `Omnibridge\Persistence\UnitOfWork` and `Base\Database\Repository\Finders` by `Base\Discovery`'s `fallbacks` where no
  persistence binds them (as `NullTrading` for the rates): every service taking a unit of work or a repository is built,
  so `lint:container` no longer stops at `CollabRoomResolver` ("non-existent service
  Omnibridge\Persistence\UnitOfWork") - nor at omnibridge/symfony's own `AutocompleteController`, `RecordArguments`,
  `UserChecker`. Closed (`isOpen()` false), nothing contained, nothing to flush; a row read or written is refused aloud,
  `Omnibridge\Exception\PersistenceException` saying what to install, never dropped. The entities are described all
  the same (`UnitOfWorks::shapes()`: the description of step F7a over `Discovery::entities()`).
- **What runs on every page does nothing without persistence**: `Analytics::track()` (kernel.terminate's page views,
  which wrote `analytics_page_view`) records nothing - `Analytics` takes the unit of work, an optional fifth argument -;
  `SettingBag` reads no setting stored, the defaults and the configuration answering; the notifier's administrators are
  none, its configured recipients only.
- **cache:clear on a database whose schema is not created yet** (a persistence installed, `omnibridge:schema:create` not
  run): the technical recipient's check skips the accounts' table (`TableNotFound`, the neutral exception, caught beside
  DBAL's), and any failure of that check is a warning, never the clear's end.

The demonstration out of the core (breaking; a decision of Marco's): **omnibridge/demo**, a package a site installs
or not. Without it the core has nothing of a demonstration - no `demo` behaviour, no sign-in note, no
`security_loginDemo` route, no `demo:reset`, no `base.demo` option.

- **Moved to omnibridge/demo 1.0, under the same names** (`Base\` + `App\`, autoloaded from the package):
  `Base\Demo\*` (`DemoMode`, `DemoAccount`, `DemoAccountProviderInterface`, `DemoAccountRegistry`,
  `DemoAccountFactory`, `DemoAccountLock`, `DemoGuard`, `DemoSecrets`, `DemoSwitches`, `DemoSafeguards`,
  `DemoSignIn`), `Base\Auth\DemoPasswords`, `Base\View\Demo`, `Base\Twig\Extension\DemoTwigExtension`,
  `Base\Console\Task\{DemoReset, DemoResetInput}`, `Base\Exception\DemoRefusedException`; the templates
  `@Base/demo/*` (still under `@Base`, which omnibridge/symfony 3.4 and omnibridge/laravel give the package's folder), the
  `demo` catalogue, the `demo` section of the options, the definitions of the group "demo" and the Twig extension's,
  `tests/Demo` and `docs/20-architecture/demo.md` (a page here says where it went). A site that runs a demonstration
  adds `composer require omnibridge/demo`; nothing else changes for it.
- What stays, read by name where the package is installed: the group "demo" of `Base\Services` (its
  `src/Resources/services/demo.php` returns the package's list, none without it), the `demo` section of the schema
  (`src/Resources/options.php`, likewise), the autoconfiguration of `DemoAccountProviderInterface` (`requires` it),
  `@Base/demo/_accounts.html.twig` included by the sign-in page with `ignore_missing`, and the core's side of a
  demonstration account: `SecurityPolicy::isDemoAccount()` - its arguments `$demoMode` and `$demoAccounts` keep the
  package's types, null without it, so false - and what the core's pages refuse such an account.
- `composer.json` suggests omnibridge/demo; `symfony/lock` and `doctrine/doctrine-fixtures-bundle`, which only
  demo:reset used, are its suggestions now.
- Tests: tests/Foundation.php -17 classes, tests/Agnostic.php -16 (moved); the framework-less scripts lose
  demo:reset's refusals and the one-click sign-in (omnibridge/demo's `DemoSwitchTest` and kernel tests now), and
  `pages-without-framework.php` asks the core's refusals of a demonstration account through `SecurityPolicy` alone;
  `ContractAdaptersTest` and the options' cases use the core's own catalogues and options instead of the `demo` ones.

## 7.3.1

- The release of 7.3.0's changes below: the tag v7.3.0 was checked against omnibridge/symfony 3.2 before 3.3 was out, and
  stopped there. Also: FinderParityTest's helper typed for PHPStan.

## 7.3.0

- The sign-in form's password field no longer throws as it is typed in where sign-in by link is off (no `#btn-link-token`).
- `base.demo.identifier_passwords` (`DEMO_IDENTIFIER_PASSWORDS`, off by default): in the demo environment the back
  office's accounts - the super-administrator's too - sign in with their own identifier as password where their
  secret (`base.demo.superadmin_password`, `base.demo.admin_password`) is not set, as the public accounts do
  (`Base\Demo\DemoSecrets`). Anyone shown the demonstration then opens the back office: for demonstrations kept
  private.
- `Base\Demo\DemoSecrets::for($account)`: what an account signs in with in a demonstration - its tier's secret, its
  identifier, none (`null`), or its own stored password (`false`) -, the one rule `Auth\DemoPasswords` (omniauth) and
  omnibridge/symfony 3.3's `DemoBackOfficeSubscriber` (Symfony's sign-in form) both ask; `DemoPasswords` takes it in
  place of the registry and the two secrets.
- `Base\Demo\DemoSwitches` (`isOpen()`, `open()`, `all()`): which demonstration accounts may sign in, switched in
  omnipack/admin's « Démonstration » screen and kept in `base.demo.switches_file` (`var/demo/switches.json`), outside
  the database that demo:reset reloads. The public accounts open by default, the back office's closed unless
  `base.demo.identifier_passwords` is on; an account of the back office open signs in with its identifier (its secret
  still first), a public one closed is neither offered nor signed in. `DemoSecrets`, `DemoSignIn` and the carousel
  ask it.
- `Base\Demo\DemoSafeguards`: what a demonstration keeps from its visitors, decided once for every host - `headers()`
  (`X-Robots-Tag: noindex, nofollow` on every response), `refusesMail()` (no e-mail leaves it), `refusesBackOffice($user)`
  (the back office to its own accounts alone). omnibridge/symfony 3.3's subscribers and omnibridge/laravel hook it.
- The sign-in page's demonstration panel is a note, « Mode démonstration » (`@Base/demo/_notice.html.twig`;
  `@Base/demo/_accounts.html.twig`, which the sites include, is it now): a sheet pinned askew beside the sign-in card
  (the nearest `.card`, `.login-card` or `[data-demo-anchor]` holding the password field, on the side with room), a pen
  arrow drawn in the main colour (inline SVG) to the form's identifier; in the flow, straight and without the arrow,
  under 56rem or without room. On it the title, the player (‹ dots ›), then one slide for each role - the
  super-administrator (fixture "superadmin") and the back office's accounts where their password is their identifier,
  then the accounts offered -: its identifier, its password, « Cliquer pour remplir ». The whole note is the button
  (`role="button"`, Enter, Space; its arrows and dots aside): it fills the sign-in form with the current account and
  focuses the password, the visitor sends it. The role names the slide and its dot (read aloud, a dot's title), no line
  of its own. A secret is never shown. No « Se connecter », no button on a slide: `demo.sign_in.go` and
  `demo.sign_in.fill` removed, `demo.sign_in.click` added; `View\Demo::signInAccounts()` gives no `one_click` any
  more. The route `security_loginDemo` (`DemoSignIn`) stays, for a site's page of its own. Twig:
  `demo_sign_in_accounts()`, `demo_identifier_passwords()`; `View\Demo::signInAccounts()`. Outside the sign-in form.

## 7.2.1

- `LocaleSwitch::remember()`: the notice is written in the language chosen, with that language's own name ("Il sito è
  ora in italiano"); it was written in the language being left, so a visitor moving to Italian read "The website is
  now displayed in italiano". German and Italian versions of the message (`controllers.locale_changeto.action`).
- `Embeds::known()` reads a player's own address: `https://www.youtube-nocookie.com/embed/<id>` and
  `https://player.vimeo.com/video/<id>` are YouTube's and Vimeo's frames, as their page addresses are. A film stored
  once resolved (omnipack/video's sources, as the musicians' sites keep them) went unrecognised, so omnipack/music
  played the player's page in a `<video>` element, which played nothing.

## 7.2.0

Doctrine dispensable for a package's entities (additive; Phase A of the plan "Doctrine optional in every omnipack"):

- **Entities discovered.** A new `Base\Discovery` kind, `entities` (`'directories' => ['%package%/src/Entity',
  '%kernel.project_dir%/src/Entity']`, `'requires' => 'omnisense/omnibase'`): the mapped classes of the core, of every
  package and of the application, whichever persistence and host. `Discovery::packages()` reads Composer's
  `vendor/composer/installed.json` for the packages that require the core (folder => the PSR-4 namespace of its
  `src/`), what a host without bundles gives; omnibridge/symfony gives its registered omnibase bundles.
  `Discovery::entities()` gives the folders with their namespaces (Doctrine's prefixes), `Discovery::targets()` the
  packages' interfaces carrying `#[ResolveTargetEntity]`, and `Discovery::enumerations()` takes the packages too: a
  package's `src/Enum` is a column type wherever it is installed. omnibridge/symfony 3.2 feeds the same discovery to
  DoctrineBundle, so a package needs no `prependExtensionConfig('doctrine', ...)` for its `src/Entity` or its
  enumerations.
- **`#[Base\Database\Attribute\ResolveTargetEntity(class)]`** on an interface an association targets: the package's
  default target, read by `TargetRule` (every description) and given to Doctrine's `resolve_target_entities` by
  omnibridge/symfony; the application's `resolve_target_entities` prevails.
- **`base.entity_folders`** (`include`: folder => namespace, `exclude`: files and folders), the folders a package adds
  or leaves out by configuration (a profession's entities, a feature that is off) or an application names - *a name
  proposed, to be approved before release*. `EntitySchema`'s options `packages` and `exclude` read them: an excluded
  class is never loaded.
- **`Base\Testing\WithoutPackages`** (omnipack/forge's helper, promoted): namespaces made absent from a test's process
  (`DOCTRINE` by default: doctrine/orm, dbal, persistence, the bundles, symfony/doctrine-bridge, omnibridge/doctrine;
  not doctrine/collections). **`Base\Testing\PackageKernel`**: a package's bundles on the core alone - framework,
  security, Twig, `BaseBundle`, omnibridge/eloquent on SQLite, `createSchema()` through `omnibridge:schema:create`
  (tests/Testing/PackageKernelTest: a fixture package without Doctrine, discovered, a feature left out unloaded).
- `src/Resources/schema.php` (the plain-PHP `omnibridge-schema-create`) describes the Composer packages' entities too.
- `Base\Service\TimeMachine` is declared where DoctrineBundle's registry is installed as well as backup-manager: its
  dumps go through it, and a container without Doctrine did not compile with backup-manager installed.

## 7.1.2

- `base-async` built on @glitchr/flowjs 1.6.4 (it was 1.3.1, no longer on npm, so the bundle could not be built again):
  the scroll position is read as the scroll event comes, not in the frame, where it made the browser lay the page out
  again after the page's own frame work - a scroll that lagged on a busy machine. The package's build dependency is
  the tagged flowjs on GitHub until 1.6.4 is on npm.
- The demonstration's sign-in panel (`@Base/demo/_accounts.html.twig`) prints, under each account's button, the
  identifier and the password it types in the ordinary form (`data-demo-credentials`; `@demo.accounts.identifier`
  and `@demo.accounts.password` in English and French). A visitor shown a site - in a frame, in a presentation - can
  type them as well as click.
- `Finders::sql()` is no longer `@internal`: `DoctrineFinders` implements it (a DebugClassLoader deprecation).
- `DemoAccountRegistry::missingRoles()` takes an account the site left out (`base.demo.exclude`) as a choice, not a gap:
  its roles are no longer asked for, and `demo:reset` no longer warns about them. A real business whose every
  account is approved by hand can offer none.
- `docs/20-architecture/demo.md` and `base.demo.admin_roles`' description: a real business keeps its own management
  roles (a shop's `ROLE_STAFF`) out of its demonstration by listing them there.

## 7.1.1

- `Icons::iconify()` with no adapter knowing a name, not even its question mark (no adapter, or its metadata not
  installed): nothing to draw in the shape the caller asked for, an empty list when wrapped and an empty string
  inside an associative map. It returned an empty list in both cases, so a template reading one icon of a map of
  states (`|first`, `|second`) got an array and failed with "Array to string conversion".

## 7.1.0

omnibridge/doctrine 4.0 (and omnibridge/eloquent 2.1) read the `datetime`, `datetimetz` and `utc_datetime` columns as
`\DateTimeImmutable`, in UTC; the core takes such a value wherever it took a `\DateTime`. require-dev:
omnibridge/doctrine ^4.0, omnibridge/symfony ^3.1, doctrine/dbal ^4.6, doctrine/orm ^3.8 (the CI's harness on
omnibridge/doctrine 4.x).
- `Base\Entity\User\Complaint`: `createdAt` and `handledAt` are `\DateTimeInterface` (property, `getCreatedAt()`,
  `setCreatedAt()`, `getHandledAt()`; they were `\DateTime`), made as `\DateTimeImmutable`.
- Widened to `\DateTimeInterface` (a parameter, no BC break): `FunctionTwigExtension::datetime()`, `countdown()` and
  `progress()` (`|datetime` takes an immutable moment), `Thread::isPublished()`, `TrashRecorder::entry()`,
  `DateTimePickerField::setDefault()`, `TimeMachine::setTimeLimit()`, `Launcher::yearsSince()`,
  `IntlDateTime::__construct()` and `createFromDateTime()`, and the helpers `cast_datetime()` (a mutable copy of
  any moment, as the clone it made), `daydiff()`, `ceil_datetime()`, `floor_datetime()`, `round_datetime()`,
  `datetime_is_between()`, `date_is_between()`, `time_is_between()`.
- `CacheableTrait::__toKey()` keys an immutable moment by its timestamp too (it was left out of the key);
  `Launcher::date()` reads a stored immutable launch date; `#[Timestamp(immutable: true)]`'s value no longer breaks
  `getValue()` (typed `\DateTime`, it returned a `\DateTimeImmutable`).
- Tests: the types are read from the connection's type provider (`Omnibridge\Doctrine\Omnibase\Types::provider()`,
  `registerEnumerations($registry, ...)`), no longer from DBAL's static registry or `Types::register()`
  (SchemaManagerTest, PasskeyTypesTest, passkey-without-webauthn.php, AppEnumerationsTest, CompiledEnumerationsTest,
  UtcDateTimeTypeRegistrationTest, SchemaDescriptionTest); SchemaManagerTest builds its columns by type name
  (DBAL 4.6); UtcDateTimeTypeTest reads `utc_datetime` as a `\DateTimeImmutable`.

## 7.0.4

- `cache:clear`'s automatic second clear ran while the first still held the cache folder's lock: the second process
  skipped ("Another cache:clear is already running"), so on a fresh tree one `cache:clear` left the clear counter at
  one and made none of the public folder's links (`public/uploads`, `images`, `wysiwyg`); a local upload then had no
  public address until a second manual `cache:clear`. The lock is released before the second clear starts.

## 7.0.3

- No `extra.branch-alias` any more (the ensemble has none, foundation Q4): the release workflow no longer checks the
  tag against one (`branch-alias: false`); the branch 7.x is Composer's 7.x-dev as it is.
- The harness image installs omnibridge/eloquent beside omnibridge/doctrine (`Base\Testing\Engines`, the parity tests
  of the core and the plugins) and its application names its persistence (`base.persistence: doctrine`).
- Tests: BareTest accepts the src/Base a persistence bridge declares under `Base\` (omnibridge/doctrine 3.0); the
  recorded Doctrine metadata and finder parse follow the 7.0 ensemble (forge's seat listener is a neutral lifecycle
  listener, TimeEntry and Wishlist\Reservation name their repositories, the filters are omnibridge/doctrine's,
  a finder asked of `Base\Entity\User` queries that class, `ServiceEntityParser` is `DqlCompiler`).

## 7.0.2

- `Base\Database\Repository\EntityRepositories`: its PHPDoc takes any repository, `ServiceEntityRepository<covariant
  object>` (`register()`, `repositoryClass()`, the registry): 7.0.1's `ServiceEntityRepository<object>` refused a
  repository of a given entity (`Base\Repository\ThreadRepository`, `ServiceEntityRepository<Thread>`), as
  omnibridge/eloquent's PHPStan reported.
- The harness image (docker/Dockerfile) no longer requires `omnibridge/doctrine:1.x-dev` among its bundles, which
  conflicted with the 3.x it requires and with the 2.0 bundles: the release's harness job built no image.

## 7.0.1

`Base\Mapping\OrderBy`'s value is documented as `array<string, string|\UnitEnum>`: a direction may be an enumeration
(`SortDirection::Ascending`), as omnibase/mailbox writes it; 7.0.0's PHPDoc took strings only, and an application's
PHPStan reported the enumeration.

## 7.0.0

omnisense/omnibase: the core of omnibase sites under the agnostic `Base\` namespace (an application overrides
`Base\X` by `App\X`, the same path), on any framework and persistence: the entities (written in `Base\Mapping`), the
agnostic repositories (`Base\Repository\*` over `Base\Database\Repository\ServiceEntityRepository`: the finder
language, `findBy()`'s criteria array, `count()`, `findValuesBy()`, `updateBy()`, `deleteBy()`, `lockOneBy()`, `sql()`: every
query written once; the same classes on
Doctrine and on Eloquent, the engine given by `Finders`), one `Base\Service\Paginator` (a repository with criteria and
an order, a finder's result, or rows), the behaviour attributes (`Base\Database\Attribute\*`) on the neutral
lifecycle, the generic contracts of omnisense/omnibridge under `Base\Contract\*`, the options (`base.*`), the
services, templates, translations and assets. The framework and ORM glue lives in the omnibridge/* bridges, which
add their classes under `Base\` too; a site or a bundle names only `Base\` and `App\`.
