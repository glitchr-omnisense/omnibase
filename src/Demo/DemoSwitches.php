<?php

namespace Base\Demo;

/**
 * Which demonstration accounts may sign in, switched in the back office's « Démonstration » screen and kept in a
 * file of their own (base.demo.switches_file, var/demo/switches.json by default): outside the demonstration's
 * database, so that the nightly demo:reset leaves them as they were.
 *
 * An account nobody switched keeps its default: the public ones (offered on the sign-in page) open, the back
 * office's and the super-administrator closed unless base.demo.identifier_passwords is on. An account of the back
 * office open signs in with its identifier (DemoSecrets, its tier's secret still first); a public one closed is
 * neither offered nor signed in, by a click or by its password.
 */
final class DemoSwitches
{
    /** @var array<string, bool>|null the file read once a request */
    private ?array $switched = null;

    public function __construct(
        private readonly DemoAccountRegistry $accounts,
        private readonly ?string $file = null,
        private readonly bool|string|null $identifierPasswords = null,
    ) {
    }

    /** Whether this account may sign in: its switch, else its default. */
    public function isOpen(string $identifier): bool
    {
        return $this->all()[$identifier] ?? $this->byDefault($identifier);
    }

    /** Switches an account, kept in the file at once. */
    public function open(string $identifier, bool $open): void
    {
        $switched = $this->all();
        $switched[$identifier] = $open;
        ksort($switched);
        $this->switched = $switched;
        if (null === $this->file || '' === $this->file) {
            return;
        }
        if (!is_dir(\dirname($this->file))) {
            @mkdir(\dirname($this->file), 0775, true);
        }
        $written = tempnam(\dirname($this->file), 'switches');
        if (false === $written || false === file_put_contents($written, json_encode($switched, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR)) || !rename($written, $this->file)) {
            throw new \RuntimeException(\sprintf('The demonstration\'s switches could not be written to "%s".', $this->file));
        }
    }

    /** @return array<string, bool> the accounts switched, by identifier (those left to their default are not in it) */
    public function all(): array
    {
        if (null !== $this->switched) {
            return $this->switched;
        }
        $read = null !== $this->file && '' !== $this->file && is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;
        $switched = [];
        foreach (\is_array($read) ? $read : [] as $identifier => $open) {
            if (\is_bool($open)) {
                $switched[(string) $identifier] = $open;
            }
        }

        return $this->switched = $switched;
    }

    /** An account offered is open; the back office's, or one the registry does not declare (the super-administrator), as base.demo.identifier_passwords says. */
    private function byDefault(string $identifier): bool
    {
        return isset($this->accounts->offered()[$identifier]) || (bool) filter_var($this->identifierPasswords, \FILTER_VALIDATE_BOOL);
    }
}
