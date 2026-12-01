<?php

namespace Base\View;

use Base\Demo\DemoAccount;
use Base\Demo\DemoAccountFactory;
use Base\Demo\DemoAccountRegistry;
use Base\Demo\DemoMode;
use Base\Demo\DemoSecrets;

/**
 * The demonstration in a page (plan "omnibase agnostic", step F4; docs/20-architecture/demo.md):
 * whether it runs (the `demo` environment, and no other) and the declared accounts a visitor may
 * sign in as - DemoTwigExtension's demo_mode() and demo_accounts() under Twig, the same code for
 * Blade and a React page's props. A host that runs no demonstration gives the mode alone - never
 * active, no account.
 */
final class Demo
{
    public function __construct(
        private readonly DemoMode $mode,
        private readonly ?DemoAccountRegistry $registry = null,
        private readonly ?DemoAccountFactory $factory = null,
        private readonly ?DemoSecrets $secrets = null,
    ) {
    }

    public function active(): bool
    {
        return $this->mode->isActive();
    }

    /**
     * The declared accounts that exist and may be signed in as - none outside `demo`, and never
     * one that opens the back office (base.demo.admin_roles; the super-administrator's roles reach
     * them).
     *
     * @return DemoAccount[]
     */
    public function accounts(): array
    {
        if (!$this->mode->isActive() || null === $this->registry || null === $this->factory) {
            return [];
        }

        $accounts = [];
        foreach ($this->registry->offered() as $identifier => $account) {
            try {
                $user = $this->factory->find($identifier);
            } catch (\Throwable) {
                return []; // no database yet: the page still answers
            }

            // Closed in the back office's « Démonstration » screen (DemoSwitches): not offered.
            if (null !== $user && null !== $this->secrets && null === $this->secrets->for($user)) {
                continue;
            }
            // Declared as a plain account, promoted since (in the back office): not offered either.
            if ($user && !$this->registry->isSuperAdmin($user) && !$this->registry->isAdministrator($user)) {
                $accounts[] = $account;
            }
        }

        return $accounts;
    }

    /**
     * Every account a visitor may type in the sign-in form, one for each role, highest first, with its password: the
     * super-administrator (its fixture named after its role, "superadmin") and the declared accounts that open the
     * back office where their password is their identifier (base.demo.identifier_passwords, their secret not set:
     * DemoSecrets decides), then the accounts offered (accounts()) with theirs. A secret is never listed: an account
     * that signs in with one is left out. None outside `demo`.
     *
     * @return list<array{identifier: string, password: string, label: string, one_click: bool}> the label a translation
     *                                                                                          key; one_click: an
     *                                                                                          account offered, signed
     *                                                                                          in at a click
     */
    public function signInAccounts(): array
    {
        if (!$this->mode->isActive() || null === $this->registry || null === $this->factory) {
            return [];
        }

        $accounts = [];
        if (null !== $this->secrets) {
            $candidates = [self::SUPER_ADMIN => '@demo.sign_in.super_admin'];
            foreach (array_diff_key($this->registry->all(), $this->registry->offered()) as $identifier => $account) {
                $candidates[(string) $identifier] = $account->label;
            }
            foreach ($candidates as $identifier => $label) {
                try {
                    $user = $this->factory->find($identifier);
                } catch (\Throwable) {
                    return []; // no database yet: the page still answers
                }
                if (null !== $user && $identifier === $this->secrets->for($user)) {
                    $accounts[] = ['identifier' => $identifier, 'password' => $identifier, 'label' => $label, 'one_click' => false];
                }
            }
        }
        foreach ($this->accounts() as $account) {
            $accounts[] = ['identifier' => $account->identifier, 'password' => $account->getPassword(), 'label' => $account->label, 'one_click' => true];
        }

        return $accounts;
    }

    /** The super-administrator's identifier in the fixtures: named after its role, as every demonstration account is. */
    private const SUPER_ADMIN = 'superadmin';
}
