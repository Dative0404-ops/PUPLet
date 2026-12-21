<?php

namespace App\Policies;

use App\Models\QuestionReport;
use App\Models\User;

/**
 * Authorization for question moderation.
 *
 * Reports are handled inside the admin area, so every action here is admin-only.
 * A report never changes a question on its own, so there is no "delete the
 * question" permission to grant — resolving or dismissing a report is the whole
 * vocabulary.
 */
class QuestionReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, QuestionReport $report): bool
    {
        return $user->isAdmin();
    }
}
