<?php

namespace App\Policies;

use App\Models\Setting;
use App\Models\User;

/**
 * Authorization for the platform settings.
 *
 * Auto-discovered: `App\Models\Setting` maps to `App\Policies\SettingPolicy`.
 * Settings decide how registration, exams and the AI budget behave, so both
 * reading and changing them are admin-only.
 */
class SettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user): bool
    {
        return $user->isAdmin();
    }
}
