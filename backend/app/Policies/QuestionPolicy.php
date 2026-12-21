<?php

namespace App\Policies;

use App\Models\Question;
use App\Models\User;

/**
 * Authorization for the admin question bank.
 *
 * Auto-discovered by Laravel: `App\Models\Question` maps to
 * `App\Policies\QuestionPolicy`.
 */
class QuestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Question $question): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Question $question): bool
    {
        return $user->isAdmin();
    }

    /**
     * Signing an item off or sending it back. Both are the same reviewer
     * permission — only `verify` records a name against the question.
     */
    public function review(User $user, Question $question): bool
    {
        return $user->isAdmin();
    }

    /** Retiring an item from the bank, and putting it back again. */
    public function archive(User $user, Question $question): bool
    {
        return $user->isAdmin();
    }
}
