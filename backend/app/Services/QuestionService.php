<?php

namespace App\Services;

use App\Enums\QuestionStatus;
use App\Models\Question;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The question bank's read and write paths.
 *
 * `status` is a state machine rather than an attribute, so nothing here ever
 * lets request input reach it directly: `create()` and `update()` only accept
 * the states `QuestionStatus::assignable()` lists, and every transition goes
 * through `Question::setReviewStatus()`, which keeps the audit columns in step.
 */
class QuestionService
{
    private const PER_PAGE = 20;

    /**
     * The filtered admin list.
     *
     * Every filter is optional and they compose, so the SPA can send any subset.
     * Blank values are already dropped by the Form Request; `filled()` guards
     * against a caller passing an empty string straight through.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return Question::query()
            ->with(['subject', 'topic', 'latestVerification'])
            ->when(
                filled($filters['subject'] ?? null),
                fn (Builder $query) => $query->where('subject_id', $filters['subject']),
            )
            ->when(
                filled($filters['topic'] ?? null),
                fn (Builder $query) => $query->where('topic_id', $filters['topic']),
            )
            ->when(
                filled($filters['difficulty'] ?? null),
                fn (Builder $query) => $query->where('difficulty', $filters['difficulty']),
            )
            ->when(
                filled($filters['status'] ?? null),
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->when(
                filled($filters['origin'] ?? null),
                fn (Builder $query) => $query->where('origin', $filters['origin']),
            )
            ->when(
                filled($filters['search'] ?? null),
                fn (Builder $query) => $this->applySearch($query, (string) $filters['search']),
            )
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Question
    {
        $status = $this->requestedStatus($data['status'] ?? null);
        unset($data['status']);

        // Omitted `status` falls through to the model's mirrored column default,
        // so a new question is a draft unless the author explicitly queues it.
        $question = Question::create($data);

        if ($status !== null && $status !== QuestionStatus::Draft) {
            $question->setReviewStatus($status);
        }

        return $question;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Question $question, array $data): Question
    {
        $status = $this->requestedStatus($data['status'] ?? null);
        unset($data['status']);

        $question->fill($data)->save();

        if ($status !== null && $status !== $question->status) {
            // An authoring transition claims no reviewer, so any earlier
            // verification is cleared — the item has to be signed off again.
            $question->setReviewStatus($status);
        }

        return $question;
    }

    /** Sign off on an item, recording who did it and when. */
    public function verify(Question $question, User $reviewer): Question
    {
        if ($question->status !== QuestionStatus::Verified) {
            $question->setReviewStatus(QuestionStatus::Verified, $reviewer->id);
        }

        return $question;
    }

    public function reject(Question $question): Question
    {
        if ($question->status !== QuestionStatus::Rejected) {
            $question->setReviewStatus(QuestionStatus::Rejected);
        }

        return $question;
    }

    /** Retire an item from the bank. Nothing is deleted: exams may cite it. */
    public function archive(Question $question): Question
    {
        if ($question->status !== QuestionStatus::Archived) {
            $question->setReviewStatus(QuestionStatus::Archived);
        }

        return $question;
    }

    /** Put an archived item back in the authoring pool. */
    public function restore(Question $question): Question
    {
        if ($question->status === QuestionStatus::Archived) {
            // Back to `draft`, not to `verified`: the sign-off was cleared when
            // the item was archived, so it has to be earned again.
            $question->setReviewStatus(QuestionStatus::Draft);
        }

        return $question;
    }

    /**
     * The authoring state the request asked for, if it asked for one.
     *
     * The Form Request has already proved the value is one of
     * `QuestionStatus::assignable()`; this turns it into the enum the state
     * machine needs. `verified` and `archived` can never arrive here, which is
     * what keeps `verified_by`/`verified_at`/`archived_at` consistent with
     * `status`.
     */
    private function requestedStatus(mixed $value): ?QuestionStatus
    {
        return $value === null ? null : QuestionStatus::from((string) $value);
    }

    /**
     * Free-text match on the question body.
     *
     * `ILIKE` on Postgres, because that is both case-insensitive and the
     * operator the `gin_trgm_ops` index on `body` was built to serve — wrapping
     * the column in `lower()` would be portable but would defeat the index.
     * SQLite's `LIKE` is already case-insensitive for ASCII, which is what the
     * test connection runs on.
     *
     * LIKE wildcards in the user's term are escaped, so a search for "50%"
     * matches the literal text instead of everything.
     */
    private function applySearch(Builder $query, string $term): void
    {
        $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query->whereRaw(
            "body {$operator} ? escape '\\'",
            ['%'.addcslashes($term, '\\%_').'%'],
        );
    }
}
