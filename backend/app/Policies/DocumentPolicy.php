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

    /**
     * Who may read one document — including its stored bytes.
     *
     * The document library itself is an admin surface, so `viewAny` stays
     * admin-only. A single document is different: the study assistant cites
     * pages, and a candidate has to be able to open the page a citation points
     * at. That read is granted only for a `ready` document, so a candidate never
     * sees half-extracted or failed material through a citation chip.
     */
    public function view(User $user, Document $document): bool
    {
        return $user->isAdmin() || ($user->isStudent() && $document->isReady());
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
