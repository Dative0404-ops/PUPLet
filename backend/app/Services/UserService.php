<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;

/**
 * Account management.
 *
 * Privilege writes go through the model's own methods, which use `forceFill`.
 * Nothing here (and nothing that calls here) can set `role` or `suspended_at`
 * from request input, because neither column is mass assignable.
 */
class UserService
{
    /**
     * Update the signed-in user's own profile.
     *
     * @param  array{name: string, email: string}  $data
     */
    public function updateProfile(User $user, array $data, bool $emailChanged): User
    {
        $user->fill($data);

        if ($emailChanged) {
            // `email_verified_at` is not fillable either; a new address has to be
            // proven before it unlocks the paid-for features.
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return $user;
    }

    public function changeRole(User $user, Role $role): User
    {
        if ($user->role !== $role) {
            $user->changeRole($role);
        }

        return $user;
    }

    public function suspend(User $user): User
    {
        if (! $user->isSuspended()) {
            $user->suspend();
        }

        return $user;
    }

    public function unsuspend(User $user): User
    {
        if ($user->isSuspended()) {
            $user->unsuspend();
        }

        return $user;
    }
}
