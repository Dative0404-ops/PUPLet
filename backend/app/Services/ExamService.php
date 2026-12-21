<?php

namespace App\Services;

use App\Enums\Difficulty;
use App\Enums\ExamMode;
use App\Enums\QuestionStatus;
use App\Enums\SubjectCategory;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Exam definitions: which blueprints exist, and which questions one draws.
 *
 * A blueprint is only ever a description — the questions themselves are chosen
 * here, once, when an attempt starts, and then frozen onto the attempt (see
 * ExamAttemptService). Only *verified* items are ever drawn, and every scope
 * column on the exam narrows the pool, so two blueprints compose cleanly.
 */
class ExamService
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    /**
     * The published exams a candidate may sit, optionally filtered by mode.
     *
     * Practice blueprints are authored on the fly and never listed, so this is
     * the catalogue of mock board exams plus any published drill.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Exam>
     */
    public function available(array $filters): Collection
    {
        return Exam::query()
            ->with(['subject', 'topic'])
            ->where('is_published', true)
            ->when(
                filled($filters['mode'] ?? null),
                fn (Builder $query) => $query->where('mode', $filters['mode']),
            )
            ->orderBy('title')
            ->get();
    }

    /**
     * A practice blueprint, authored by the candidate themselves.
     *
     * Practice sittings are private — never published, always owned by their
     * author — and `mode` is set here rather than accepted from the request, so
     * a candidate can never mint a public mock exam through this endpoint.
     *
     * @param  array<string, mixed>  $data
     */
    public function createPractice(User $user, array $data): Exam
    {
        $timed = (bool) ($data['timed'] ?? false);

        return Exam::create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'mode' => ExamMode::Practice,
            'timed' => $timed,
            'duration_minutes' => $timed ? ($data['duration_minutes'] ?? null) : null,
            'area' => $data['area'] ?? null,
            'subject_id' => $data['subject_id'] ?? null,
            'topic_id' => $data['topic_id'] ?? null,
            'difficulty' => $data['difficulty'] ?? null,
            'question_count' => $data['question_count'],
            // The candidate may set their own pass mark; when they do not, the
            // platform default from Settings applies rather than a literal.
            'passing_percentage' => $data['passing_percentage']
                ?? (int) $this->settings->get('exam.default_passing_percentage'),
            'is_published' => false,
            'created_by' => $user->id,
        ]);
    }

    /**
     * Draw the questions for a sitting: verified items inside the exam's scope,
     * shuffled, capped at the exam's question count.
     *
     * @return Collection<int, Question>
     */
    public function selectQuestions(Exam $exam): Collection
    {
        return Question::query()
            ->where('status', QuestionStatus::Verified)
            ->when(
                $exam->area !== null,
                fn (Builder $query) => $query->whereHas(
                    'subject',
                    fn (Builder $subject) => $subject->where('category', $exam->area->value),
                ),
            )
            ->when(
                $exam->subject_id !== null,
                fn (Builder $query) => $query->where('subject_id', $exam->subject_id),
            )
            ->when(
                $exam->topic_id !== null,
                fn (Builder $query) => $query->where('topic_id', $exam->topic_id),
            )
            ->when(
                $exam->difficulty !== null,
                fn (Builder $query) => $query->where('difficulty', $exam->difficulty->value),
            )
            ->inRandomOrder()
            ->limit($exam->question_count)
            ->get();
    }

    /**
     * The vocabularies and taxonomy the setup screen needs, in one call.
     *
     * @return array<string, mixed>
     */
    public function setup(): array
    {
        return [
            'categories' => array_map(
                static fn (SubjectCategory $category): array => [
                    'value' => $category->value,
                    'label' => $category->label(),
                ],
                SubjectCategory::cases(),
            ),
            'difficulties' => array_map(
                static fn (Difficulty $difficulty): array => [
                    'value' => $difficulty->value,
                    'label' => $difficulty->label(),
                ],
                Difficulty::cases(),
            ),
            'subjects' => Subject::query()->with('topics')->orderBy('name')->get(),
        ];
    }
}
