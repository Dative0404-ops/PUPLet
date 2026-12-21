<?php

namespace App\Policies;

use App\Models\User;

/**
 * Authorization for study goals.
 *
 * A goal is a singleton owned by one candidate and is only ever addressed through
 * `/study-goal`, which has no id in it — the caller's own goal is the only one
 * reachable. There is therefore no "someone else's goal" to guard against, and
 * the abilities reduce to "is this a signed-in candidate", which the route
 * middleware has already established. They exist so authorisation stays in one
 * place rather than being an implicit fact about the URL.
 */
class StudyGoalPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function update(User $user): bool
    {
        return true;
    }
}
