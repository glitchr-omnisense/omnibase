---
title: The demo environment
order: 45
---

# The `demo` environment

Since omnibase 7.4 the demonstration is a package of its own, **omnibridge/demo**: a site that is shown to the
public as a demonstration installs it (and only such a site), the others have nothing of it - no `demo` behaviour, no sign-in note, no
`security_loginDemo` route, no `demo:reset`, no `base.demo` option.

```sh
composer require omnibridge/demo
```

Its classes keep omnibase's names - `Base\Demo\*` (the mode, the declared accounts, their registry and factory,
the guard, the secrets, the switches, the safeguards, the one-click sign-in's rule), `Base\Auth\DemoPasswords`,
`Base\View\Demo`, `Base\Twig\Extension\DemoTwigExtension`, `Base\Console\Task\DemoReset`,
`Base\Exception\DemoRefusedException` -, and so do its templates (`@Base/demo/_notice.html.twig`, `_accounts`,
`_banner`, rewritten under `templates/bundles/BaseBundle/demo/`), its catalogue (the `demo` domain) and its options
(`base.demo.*`, read by the core's schema where the package is installed). omnibridge/symfony and
omnibridge/laravel hook it where it is: what each framework answers stays the bridge's.

The package is the switch, as a debug bundle is: the demonstration is on where omnibridge/demo is installed and the
site runs `APP_ENV=demo`, and nowhere else; `composer remove omnibridge/demo` turns it off - in `demo` too, the site
then behaves as any other. Install it only where a demonstration is wanted.

What remains here is the core's side of a demonstration account: `SecurityPolicy::isDemoAccount()` (false without
the package), and what the core's own pages refuse it - its password, its address, its second factor, closing it
([Account security](account-security.md#in-the-demo-environment)).

The whole documentation - declaring the accounts, the sign-in page, the banner, the back office, the reset - is
omnibridge/demo's `docs/demo.md`; what a site adds, [Scaffolding a site](../scaffold.md#demo).
