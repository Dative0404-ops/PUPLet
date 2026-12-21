<?php

namespace App\Policies;

use App\Models\User;

/**
 * Authorization for the admin user-management screen.
 *
 * Auto-discovered by Laravel: `App\Models\User` maps to `App\Policies\UserPolicy`.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Only an admin may change a role, and never their own — otherwise an admin
     * could demote themselves and lock everyone out of the panel.
     */
    public function updateRole(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->is($target);
    }

    public function suspend(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->is($target);
    }

    public function unsuspend(User $actor, User $target): bool
    {
        return $actor->isAdmin() && ! $actor->is($target);
    }
}
