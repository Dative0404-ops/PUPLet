<?php

namespace App\Policies;

use App\Models\QuestionVerification;
use App\Models\User;

/**
 * Authorization for AI question verification.
 *
 * Auto-discovered by Laravel: `App\Models\QuestionVerification` maps to
 * `App\Policies\QuestionVerificationPolicy`. Reviewing is the same reviewer
 * permission the manual Approve/Reject buttons use, so it is gated the same
 * way: admin only.
 */
class QuestionVerificationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, QuestionVerification $verification): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }
}
