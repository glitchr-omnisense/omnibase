---
title: Account security
order: 40
---

# Account security

`Base\Service\SecurityPolicy` is the one place that says what an account may
change about its own security; the settings page (`/settings`), the actions
behind its buttons and the enrolment prompt all ask it. In a template it is
the global `security_policy`.

## What the administrator sets

Settings, saved in the back office (each has its own default while unsaved):

| Setting | Default | |
|---|---|---|
| `base.settings.security.two_factor` | on | a second factor (one-time code, code by email) is offered |
| `base.settings.security.two_factor.mandatory` | off | **every** account must have one |
| `base.settings.security.passkeys` | on | passkeys are offered as a sign-in method |
| `base.settings.security.new_device_email` | off | a sign-in from an unknown browser is confirmed by email |
| `base.settings.security.new_device_prompt` | off | that sign-in offers, once, to set up a one-time code |

## A second factor for some roles

"Mandatory" in the settings is for everyone or no one. An application that
requires a second factor of some accounts only - the staff of a practice, not
its patients - says which roles:

```yaml
# config/packages/base.yaml
base:
    security:
        two_factor:
            required_roles: [ROLE_STAFF]   # held directly or through security.role_hierarchy
            postpone: true                 # false: no "not now" on the enrolment prompt
```

The list is one value: defined again - in the file's `when@dev` or
`when@test` block, or in another file - the later definition **replaces** it
(Symfony would append the items of a list; this one opts out), so an
environment can require it of other roles, or of none:

```yaml
when@test:
    base:
        security:
            two_factor:
                required_roles: []         # nobody is sent to the enrolment page in the tests
```

A definition that does not name `required_roles` (only `postpone`, say) keeps
the list as it was.

An account holding one of these roles and no second factor is sent to
`/settings/security-required` (`user_settings_enrolment`) by
`SecurityEnrolmentSubscriber` - on a plain page load only: a form post, an
XHR, a download are never interrupted, nor the settings, sign-in and sign-out
pages. It cannot switch its last factor off afterwards. Every other account
stays free to choose. While `base.settings.security.two_factor` is off,
nothing is required of anyone.

`postpone: true` (the default) keeps the prompt's "not now": the answer lasts
the session, and the prompt returns at the next sign-in. With `false` the
button is gone and the account is sent back to the prompt on every page until
it has a second factor. An administrator impersonating the account is never
the one asked to enrol.

```php
$policy->isTwoFactorMandatory();        // for the whole site (the administrator's setting)
$policy->isTwoFactorMandatory($user);   // for this account: the setting, or one of its roles
$policy->isTwoFactorRequiredByRole($user);
$policy->needsEnrolment($user);         // mandatory for it, and it has none
$policy->canDisableTwoFactor($user);
$policy->canSkipEnrolment($user);
```

A passkey replaces the password; it is not counted as a second factor.

## Passkeys

With web-auth/webauthn-symfony-bundle (5.4 or later) registered, a member adds a passkey from the settings and signs in
with it. On the core's own pages, a site writes nothing for it but its domain:

```dotenv
RELYING_PARTY_ID=example.org   # the domain the passkeys are made for; without it, the request's host
```

omnibridge/symfony serves the four addresses the buttons ask:

| Address | |
|---|---|
| `POST /login/passkey/options`, `POST /login/passkey` | signing in, on the visitors' firewall (`Base\Security\PasskeyAuthenticator`) |
| `POST /settings/passkeys/register/options`, `POST /settings/passkeys/register` | adding one to the account signed in |

Signing in with a passkey is a sign-in as the form's: an account that is banned, locked or disabled is refused, the
tries are limited (`login_throttling`), the site's "remember me" holds where it is always on, and the account is brought
up to date. No code is asked after it: the device verifies the person (fingerprint, face, its own code), which the site
requires at both steps. Nobody adds a passkey to another's account: not an administrator who took their place, not a
visitor of a demonstration account. Turned off in the back office (`base.settings.security.passkeys`), the four
addresses answer 404.

A page of the site's own (its sign-in page, most often) shows the button and loads the script and its sentences:

```twig
{% if security_policy.arePasskeysAvailable %}
    <button type="button" data-passkey-login="{{ target }}">…</button>
{% endif %}

{% block javascripts %}
    {{ parent() }}
    {% include '@Base/security/_passkey_messages.html.twig' %}
    {{ encore_entry_script_tags('webauthn') }}
{% endblock %}
```

(`data-passkey-register` for the button that adds one.) The script is the core's `webauthn` entry; an Encore entry of
that name in the application takes its place. A browser without passkeys is shown no button. After a sign-in the page
goes to `data-passkey-login` when it is an address of the site, to `/` otherwise.

### A site that configured WebauthnBundle itself

The bundle deprecates, and removes in its 6.0, what a site wrote until then: the `webauthn:` of a firewall, and the
`creation_profiles`, `request_profiles` and `controllers` of `webauthn.yaml`. As long as a firewall has its `webauthn:`,
the bundle's own endpoints answer and none of omnibridge/symfony's four is there; with `controllers` alone, the settings'
two are left to the bundle. The bundle's endpoint for adding a passkey, under a firewall, refuses every account.
To move to omnibridge/symfony's, at the same addresses and with the passkeys already kept, take out:

- `webauthn:` from the firewall, in `config/packages/security.yaml`;
- `config/packages/webauthn.yaml`, when it holds nothing but the profiles and the controllers;
- `config/routes/webauthn_routes.yaml` (`type: webauthn`), which has no route left.

A site that signs in through omniauth signs in with a passkey there (`omniauth.yaml`: `passkey`), and adds one in the
settings by these pages once `webauthn.yaml` has no `controllers`.

## In the demo environment

A declared demonstration account ([The demo environment](demo.md)) is shared
by every visitor: nothing above is required of it - not the second factor of
its roles, not "mandatory for everyone" - and it changes none of its
credentials (`isDemoAccount($user)`, `canChangeCredentials($user)`,
`canEnableTwoFactor($user)`). Every other account, and every environment
other than `demo`, is as described here.

## Under omniauth (`Base\Auth\`)

With `omnisense/omniauth` installed (the core suggests it, its identity
providers included, and its method packages `omniauth/webauthn` and
`omniauth/otp` - formerly `omniauth/passkey` and `omniauth/totp`; Google is
`omniauth/google`), `Base\Auth\` fills its
contracts on omnibase's own tables - the same rows Symfony's sign-in reads
today, so an account signs in the same way under any host. Nothing is wired
by the core itself: a host bridge (omnibridge/symfony, omnibridge/laravel)
mounts them.

| omniauth's store | `Base\Auth\` | What it reads and writes |
|---|---|---|
| `Accounts` | `UserAccounts` | `user` (and the application's table): by address, then by the application's identifier field; the id as the handle; `check()` refuses `restricted`, `banned`, `locked`, `disabled` (`@notifications.login.<reason>`) |
| `Passwords` | `UserPasswords` | `user.password` |
| `LinkTokens`, `PlainLinkTokens` | `UserLinkTokens` | `userToken` "login-token": the link's SHA-256, used once; the links sent before in clear until their deadline |
| `TotpSecrets` | `UserTotpSecrets` | `user.secret`: sealed at rest (`otp:v1:...`, omniauth/otp's `SodiumSecretBox`) when `omniauth.yaml` sets `totp.secret_key` - the bridge wraps the store, and the settings' enrolment and QR code go through it |
| `EmailCodes` | `UserEmailCodes` | `user.emailAuthEnabled`, `user.emailAuthCode` (the code's keyed hash) |
| `BackupCodes` | `UserBackupCodes` | `user.backupCodes` |
| `TrustedVersion` | `UserTrustedVersion` | `user.trustedTokenVersion` |
| `Passkeys` | `UserPasskeys` | `userPasskey` |
| `Identities` | `UserIdentities` | `userIdentity`: provider, subject, the account, the address then and whether it was vouched for, created, last used |

**The TOTP secrets at rest** (Marco's decision QA5). A site turns sealing on with
`totp: { secret_key: '%env(OMNIAUTH_TOTP_KEY)%' }` in `omniauth.yaml` (its Laravel twin:
`'secret_key' => env('OMNIAUTH_TOTP_KEY')` in `config/omniauth.php`, the same key): base64 of
32 bytes, from the secrets vault in production, `.env.local` in development, a fixed key of
the test environment's own in `.env.test` - never a committed real key. The settings page
(`UserSettingsController`) writes the enrolled secret through omniauth's `TotpSecrets` and opens
it only to draw the QR code; the sign-in opens it only to verify a code. The secrets written in
clear before are read as they are until the site's migration rewrites them (lesringostars:
`Version20261023120000`, up seals, down opens, idempotent); the column (`VARCHAR(255)`) holds
the 130 characters of a sealed secret unchanged. Rotating the key: omniauth/otp's
`docs/otp.md`.

`Base\Auth\Policy` is this page's rule on omniauth's second-factor rule: a
demonstration account is never asked for one; an account a second factor is
required of and that has none is signed in, then sent to enrol
(`needsEnrolment()`); turning off the last second factor of such an account is
refused (`onRevoking()`, reason `two-factor-mandatory`), any credential of a
demonstration account too (`demo-account`); and an account that has a second
factor or an administration role (`SecurityPolicy::isAdministrator()`) is
never linked to an identity provider by its address alone
(`allowsEmailLinking()`, through `PolicyLinking`).

The listeners, `Base\Auth\Listener\*`, each say which events they take
(`events()`): `GuardSignIn` (the captcha after failures from an address,
`SignInGuard`), `TrackConnections` (the browsers' connections), `WarnNewDevice`
(the e-mail and the offer of a new device), `UpdateAccount` (unknown roles,
time zone, language, kick, at each sign-in) and `WelcomeBack` (the e-mail of a
disabled account).

## The account's pages, written once (`Base\Auth\Account\`)

The decisions of the account's pages are the core's (plan "omnibase agnostic", step F5e, slice 5a); each host's
controller or route keeps the forms, the firewall and the authenticator, and turns the rule's
`Base\Auth\Account\Outcome` into its response.

| Page | Rule |
|---|---|
| `/login`, `/login/token/{token}` | `SignIn::page()`, `link()`, `linkRequested()` |
| `/logout` | `SignOutPage::confirms()` (omnibridge/laravel's sign-out page asks it too), `left()`, `after()` |
| `/register`, `/reset-password` | `AlreadySignedIn::check()` (the twin's sign-up asks it too) |
| `/verify-email`, `/verify-email/{token}`, `/admin-approval` | `Verification::request()`, `tokenOwner()`, `confirm()`, `approval()` |
| `/account-goodbye`, `/welcome-back/{token}` | `Closing::close()`, `welcomeBack()` |
| `/reset-password/{token}`, `/change-password` | `Passwords::resetRequested()`, `resetToken()`, `reset()`, `changeToken()`, `change()` |
| `/m`, the launch, pending and approval pages | `WaitingPages` |
| `/profile/{id}`, `/profile/{id}/edit/` | `ProfileAccess::show()`, `edit()` (the twin's editor asks it too) |
| `/rescue` | `RescuePage` |
| `/login/demo` | `Base\Demo\DemoSignIn::decide()` |
| `/locale/{_locale}` | `Base\Request\LocaleSwitch` (omnibridge/laravel's `Http\SwitchLocale` asks it too) |
| `/settings`, its passkeys and sessions | `Devices::sessions()`, `renamePasskey()`, `deletePasskey()`, `signOut()` (slice 5b) |
| `/settings/2fa`, `/settings/2fa/disable`, `/settings/2fa/qr-code`, `/members/qr/totp` | `SecondFactor::enrolment()`, `pending()`, `confirm()`, `invalidCode()`, `disable()`, `waiting()`, `enabled()`, `png()` |
| `/search/user` | `MemberSearch::find()` |
| `/timezone/{_timezone}` | `Base\Request\TimezoneSwitch` |

### The other pages (slice 5b)

The rest of omnibridge/symfony's controllers ask the core the same way; a page that answers JSON gets a
`Base\Screen\Json` (its data and its status), a download a `Base\Screen\File`.

| Page | Rule |
|---|---|
| `/notifications`, `/push/config`, `/push/subscribe`, `/push/unsubscribe`, `/sw.js` | `Base\Notifier\NotificationCenter` |
| `/api/thread/{slug}/{publish, hide, follow, unfollow, like, unlike}` | `Base\Thread\ThreadActions` (the `api_thread` token, who may act, the writes, the flash) |
| `/search` | `Base\Thread\ThreadSearch::find()` |
| `/contact` | `Base\Notifier\ContactMessage::send()` |
| `/_profiler/email`, `/_profiler/email/send` | `Base\Notifier\TestRecipient::recipient()` |
| the error page | `Base\Request\ErrorPage::choose()` (the debug page, else the back office's or the site's template) |
| `s.<host>/{slug}` | `Base\Request\ShortLinkRedirect::follow()` |
| `/attachment/{slug}` | `Base\Request\AttachmentDownload::file()` |
| `/sitemap.{xml,txt}` | `Base\Request\SitemapPage::build()` |
| `/` without a page of the site's | `Base\Screen\Welcome::html()` |
| `/ux/validation/{hashid}` | `Base\Field\Validation\Autovalidate::answer()` |
| `/ux/autocomplete/currency/{source}/{target}/{data}` | `Base\Field\Search\ExchangeRate::rate()` |

Each is decided under `bare --strict` (tests/Request/Pages/pages-without-framework.php and its expected result).

