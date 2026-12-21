<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubjectResource;
use App\Models\Subject;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SubjectController extends Controller
{
    /**
     * The whole taxonomy, subjects with their topics nested.
     *
     * This exists to feed the question list's subject and topic filters. It is
     * deliberately unpaginated — the LET has a fixed set of subjects, and a
     * dropdown that pages is worse than a long dropdown.
     */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Subject::class);

        return SubjectResource::collection(
            Subject::query()
                ->with(['topics' => fn ($query) => $query->orderBy('name')])
                ->orderBy('category')
                ->orderBy('name')
                ->get(),
        );
    }
}
