<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\User;

/**
 * Authorization for exam blueprints.
 *
 * Auto-discovered by Laravel: `App\Models\Exam` maps to `App\Policies\ExamPolicy`.
 */
class ExamPolicy
{
    /** The catalogue is open to any signed-in candidate. */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * A published exam is public; an unpublished one is private to its author
     * (which is every practice blueprint), and an admin may inspect either.
     */
    public function view(User $user, Exam $exam): bool
    {
        return $exam->is_published
            || $user->isAdmin()
            || $exam->created_by === $user->id;
    }

    /** Any candidate may author their own practice blueprint. */
    public function create(User $user): bool
    {
        return true;
    }

    /** Only the author or an admin may edit a blueprint. */
    public function update(User $user, Exam $exam): bool
    {
        return $user->isAdmin() || $exam->created_by === $user->id;
    }
}
