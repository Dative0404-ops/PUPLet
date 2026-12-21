<?php

namespace App\Policies;

use App\Models\Subject;
use App\Models\User;

/**
 * Authorization for the subject/topic taxonomy.
 *
 * Auto-discovered by Laravel: `App\Models\Subject` maps to
 * `App\Policies\SubjectPolicy`.
 */
class SubjectPolicy
{
    /**
     * The admin question list reads subjects to build its filter dropdowns, so
     * this is the only ability the taxonomy needs today.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
