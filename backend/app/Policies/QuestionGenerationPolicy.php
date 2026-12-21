<?php

namespace App\Policies;

use App\Models\QuestionGeneration;
use App\Models\User;

/**
 * Authorization for AI question drafting.
 *
 * Auto-discovered by Laravel: `App\Models\QuestionGeneration` maps to
 * `App\Policies\QuestionGenerationPolicy`. Generating is an authoring action, so
 * it is gated the same way the question bank is — admin only.
 */
class QuestionGenerationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, QuestionGeneration $generation): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }
}
