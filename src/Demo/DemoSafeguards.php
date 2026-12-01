<?php

namespace Base\Demo;

/**
 * What a demonstration (the `demo` environment) keeps from its visitors, decided once for every host - each bridge
 * only hooks it where its framework answers a page, sends an e-mail or signs someone in:
 *
 *  - no page is indexed: every response carries headers() (`X-Robots-Tag: noindex, nofollow`);
 *  - no e-mail leaves it: refusesMail(), whatever the mailer's transport (a visitor signed in as "patient" types any
 *    address in a form, and a demonstration must not write to it);
 *  - the back office opens to its own accounts alone (base.demo.admin_roles): refusesBackOffice() for anyone else
 *    signed in, whatever their roles give them elsewhere (the kitchen's ROLE_STAFF reading the orders under /admin).
 *    Which page belongs to the back office is the host's to say (its routes).
 *
 * What an account signs in with is DemoSecrets'.
 */
final class DemoSafeguards
{
    public function __construct(private readonly DemoAccountRegistry $accounts)
    {
    }

    /** @return array<string, string> the headers every response of a demonstration carries */
    public function headers(): array
    {
        return ['X-Robots-Tag' => 'noindex, nofollow'];
    }

    /** Whether an e-mail is refused: always, in a demonstration. */
    public function refusesMail(): bool
    {
        return true;
    }

    /** Whether a page of the back office is refused to this account; a visitor not signed in is the sign-in's to ask. */
    public function refusesBackOffice(?object $user): bool
    {
        return null !== $user && !$this->accounts->isAdministrator($user);
    }
}
