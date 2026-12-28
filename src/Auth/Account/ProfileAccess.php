<?php

namespace Base\Auth\Account;

use Base\Entity\User;
use Base\Enum\UserRole;
use Base\Repository\Users;
use Omnibridge\Contract\Access;
use Omnibridge\Contract\Roles;

/**
 * Whose profile a page shows or edits, written once for every host (plan "omnibase agnostic", step F5e, slice 5;
 * formerly UserProfileController::Show() and Edit(), and the twin's AccountPages::profileEdit() again): an id,
 * that account (no such account: no such page); none (-1), the account signed in, kept - else the members'
 * search; another's profile is edited by an administrator only, who holds every role of that account - the
 * editor gives an e-mail and a password: whoever edits an account can sign in to it.
 */
final class ProfileAccess
{
    public const SEARCH_ROUTE = 'user_search';

    /** @param Roles|null $roles the host's role hierarchy; without one, the accounts' own roles */
    public function __construct(private readonly Access $access, private readonly Users $users, private readonly ?Roles $roles = null)
    {
    }

    public function show(int $id = -1): User|Outcome
    {
        if ($id > 0) {
            return $this->users->oneById($id) ?? Outcome::missing('User not found.');
        }

        $user = $this->access->getUser();

        return $user instanceof User && $user->isPersistent() ? $user : Outcome::route(self::SEARCH_ROUTE);
    }

    public function edit(int $id = -1): User|Outcome
    {
        $user = $this->show($id);
        if ($user instanceof User && $user !== $this->access->getUser() && (!$this->access->isGranted(UserRole::ADMIN) || $this->isAbove($user))) {
            return Outcome::denied();
        }

        return $user;
    }

    /**
     * Does this account hold a role the one signed in does not, those the hierarchy reaches included? A role beside
     * the hierarchy (a site's own, no administrator holds it) is above an administrator, not above a super-administrator:
     * for them, only an account that is one itself can be.
     */
    private function isAbove(User $user): bool
    {
        $held = $this->reach($this->access->getUser());
        $theirs = $this->reach($user);

        // ROLE_USER is everybody's, a host's hierarchy may not say it.
        return [] !== array_diff($theirs, $held, [UserRole::USER])
            && (!\in_array(UserRole::SUPERADMIN, $held, true) || \in_array(UserRole::SUPERADMIN, $theirs, true));
    }

    /** @return list<string> */
    private function reach(?object $user): array
    {
        $roles = null !== $user && method_exists($user, 'getRoles') ? array_values($user->getRoles()) : [];
        $roles = array_map(static fn ($role) => $role instanceof \BackedEnum ? (string) $role->value : (string) $role, $roles);

        return $this->roles?->reachable($roles) ?? $roles;
    }
}
