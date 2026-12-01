<?php

namespace Base\Auth;

use Base\Demo\DemoSecrets;
use Omniauth\Contract\Passwords;

/**
 * The passwords in a demonstration (the `demo` environment, plan "omniauth"
 * AU7), where omniauth checks the password: an account of the back office
 * signs in with what Base\Demo\DemoSecrets gives it (its tier's secret, or its
 * identifier with base.demo.identifier_passwords), never with the password
 * the database holds (a copy of the production's); without one it has no
 * password at all. Every other account's is its own (the store this
 * decorates). A secret is never written in place of a password.
 */
class DemoPasswords implements Passwords
{
    /** @var array<string, string> a secret => its hash, drawn once */
    private array $hashes = [];

    public function __construct(
        protected readonly Passwords $inner,
        protected readonly DemoSecrets $secrets,
    ) {
    }

    public function hash(object $account): ?string
    {
        $secret = $this->secrets->for($account);
        if (false === $secret) {
            return $this->inner->hash($account);
        }
        if (null === $secret) {
            return null;
        }

        // bcrypt at cost 13, Symfony's "auto": the hasher checks it as it checks any password, and never rehashes it.
        return $this->hashes[$secret] ??= password_hash($secret, \PASSWORD_BCRYPT, ['cost' => 13]);
    }

    public function update(object $account, string $hash): void
    {
        if (false === $this->secrets->for($account)) {
            $this->inner->update($account, $hash);
        }
    }
}
