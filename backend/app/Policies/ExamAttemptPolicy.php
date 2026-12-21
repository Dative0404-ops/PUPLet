<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;

/**
 * Authorization for sittings.
 *
 * Auto-discovered by Laravel: `App\Models\ExamAttempt` maps to
 * `App\Policies\ExamAttemptPolicy`.
 *
 * A sitting belongs to exactly one candidate, and only that candidate (or an
 * admin, for support) may read it. Writing is further limited to an attempt
 * that is still in progress — once it is scored, it is a record, not a draft.
 */
class ExamAttemptPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Whether this candidate may sit this exam: a published one is open to all,
     * their own practice blueprint to themselves, and an admin to anything.
     */
    public function create(User $user, Exam $exam): bool
    {
        return $exam->is_published
            || $user->isAdmin()
            || $exam->created_by === $user->id;
    }

    public function view(User $user, ExamAttempt $attempt): bool
    {
        return $user->isAdmin() || $attempt->user_id === $user->id;
    }

    /** Autosaving is only legal while the sitting is still open. */
    public function update(User $user, ExamAttempt $attempt): bool
    {
        return $attempt->user_id === $user->id && $attempt->isInProgress();
    }

    /**
     * Submitting is allowed even on a finished attempt: the service treats it
     * as a no-op, so a double click or an autosubmit that races the timer does
     * not fail — it simply returns the already-scored result.
     */
    public function submit(User $user, ExamAttempt $attempt): bool
    {
        return $attempt->user_id === $user->id;
    }

    public function retake(User $user, ExamAttempt $attempt): bool
    {
        return $attempt->user_id === $user->id;
    }
}
