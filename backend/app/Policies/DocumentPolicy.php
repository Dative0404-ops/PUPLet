<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

/**
 * Authorization for the document library.
 *
 * Auto-discovered by Laravel: `App\Models\Document` maps to
 * `App\Policies\DocumentPolicy`.
 */
class DocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Document $document): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Rename, and anything else that rewrites the row. */
    public function update(User $user, Document $document): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Document $document): bool
    {
        return $user->isAdmin();
    }
}
