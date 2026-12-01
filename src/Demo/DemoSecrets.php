<?php

namespace Base\Demo;

/**
 * What an account signs in with in a demonstration (the `demo` environment), written once for every host: the
 * super-administrator with base.demo.superadmin_password, an account that opens the back office (base.demo.admin_roles)
 * with base.demo.admin_password - never with the password the database holds (a copy of the production's). While a
 * tier's secret is not set its accounts have no password at all, unless base.demo.identifier_passwords is on: then
 * their own identifier, as the public accounts have. Read by Base\Auth\DemoPasswords (omniauth) and by
 * omnibridge/symfony's DemoBackOfficeSubscriber (Symfony's sign-in form).
 */
final class DemoSecrets
{
    public function __construct(
        private readonly DemoAccountRegistry $accounts,
        #[\SensitiveParameter] private readonly ?string $superAdminSecret = null,
        #[\SensitiveParameter] private readonly ?string $adminSecret = null,
        private readonly bool|string|null $identifierPasswords = null,
    ) {
    }

    /**
     * The password this account signs in with: a string; null when it cannot sign in at all; false when it is no
     * account of the back office (its own stored password, then).
     */
    public function for(object $account): string|null|false
    {
        $secret = match (true) {
            $this->accounts->isSuperAdmin($account) => $this->superAdminSecret,
            $this->accounts->isAdministrator($account) => $this->adminSecret,
            default => false,
        };
        if (false === $secret || (null !== $secret && '' !== $secret)) {
            return $secret;
        }
        if (!filter_var($this->identifierPasswords, \FILTER_VALIDATE_BOOL)) {
            return null;
        }
        try {
            $identifier = (string) $account->getUserIdentifier();
        } catch (\Throwable) {
            return null; // an account being built, with no identifier yet
        }

        return '' === $identifier ? null : $identifier;
    }
}
