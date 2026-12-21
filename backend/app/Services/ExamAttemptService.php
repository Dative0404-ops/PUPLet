<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The lifecycle of a sitting: start, autosave, score.
 *
 * Two things are the candidate's to control — which choice they pick and which
 * items they flag — and everything else is the server's: the order of the
 * questions, the shuffle of the choices, and the clock. That split is why the
 * timer is enforced here (see `freshIfExpired`) rather than trusted from the
 * client.
 */
class ExamAttemptService
{
    public function __construct(private readonly ExamService $exams)
    {
    }

    /**
     * Begin a sitting: draw and shuffle the questions, shuffle each question's
     * choices, and lay down one answer row per item so the candidate has
     * somewhere to autosave into from the first moment.
     */
    public function start(User $user, Exam $exam): ExamAttempt
    {
        $questions = $this->exams->selectQuestions($exam);

        if ($questions->isEmpty()) {
            throw ValidationException::withMessages([
                'exam' => 'There are no questions available for this exam yet.',
            ]);
        }

        return DB::transaction(function () use ($user, $exam, $questions): ExamAttempt {
            $startedAt = now();

            $attempt = ExamAttempt::create([
                'exam_id' => $exam->id,
                'user_id' => $user->id,
                'started_at' => $startedAt,
                // The server's deadline. Null for an untimed sitting.
                'expires_at' => $exam->timed && $exam->duration_minutes !== null
                    ? $startedAt->copy()->addMinutes($exam->duration_minutes)
                    : null,
                'question_order' => $questions->pluck('id')->all(),
                'total_questions' => $questions->count(),
            ]);

            $attempt->answers()->createMany(
                $questions->values()->map(fn (Question $question, int $index): array => [
                    'question_id' => $question->id,
                    'position' => $index,
                    // The shuffle, frozen per attempt.
                    'option_order' => $this->shuffleOptionOrder(),
                    'selected_index' => null,
                    'flagged_for_review' => false,
                ])->all(),
            );

            return $attempt->load(['exam', 'answers.question']);
        });
    }

    /**
     * Autosave: write back the choices and flags the candidate has changed.
     *
     * A write against a finished attempt is a no-op — the timer may have run
     * out while the client was still talking, in which case the attempt is
     * finalised first and returned as-is so the client learns it is over.
     *
     * @param  list<array<string, mixed>>  $answers
     */
    public function saveAnswers(ExamAttempt $attempt, array $answers): ExamAttempt
    {
        $attempt = $this->freshIfExpired($attempt);

        if (! $attempt->isInProgress()) {
            return $attempt->load(['exam', 'answers.question']);
        }

        $byQuestion = $attempt->answers()->get()->keyBy('question_id');

        DB::transaction(function () use ($answers, $byQuestion): void {
            foreach ($answers as $row) {
                $answer = $byQuestion->get($row['question_id']);

                // A question id that is not part of this attempt is ignored
                // rather than rejected: an autosave should never 422.
                if ($answer === null) {
                    continue;
                }

                $hasChoice = array_key_exists('selected_index', $row);

                $answer->fill([
                    'selected_index' => $hasChoice ? $row['selected_index'] : $answer->selected_index,
                    'flagged_for_review' => $row['flagged_for_review'] ?? $answer->flagged_for_review,
                    'answered_at' => $hasChoice && $row['selected_index'] !== null
                        ? now()
                        : $answer->answered_at,
                ])->save();
            }
        });

        return $attempt->fresh(['exam', 'answers.question']);
    }

    /**
     * Close the sitting: apply any final answers, then score.
     *
     * Idempotent — submitting an already-finished attempt (a double click, or a
     * submit that arrives after the timer did the same job) returns the scored
     * attempt instead of failing.
     *
     * @param  list<array<string, mixed>>  $answers
     */
    public function submit(ExamAttempt $attempt, array $answers = []): ExamAttempt
    {
        if ($answers !== []) {
            $attempt = $this->saveAnswers($attempt, $answers);
        }

        $attempt = $this->freshIfExpired($attempt);

        if ($attempt->isInProgress()) {
            return $this->score($attempt, AttemptStatus::Submitted);
        }

        return $attempt->load(['exam', 'answers.question']);
    }

    /**
     * Auto-submit an attempt whose server-side deadline has passed.
     *
     * This is the only place the timer is enforced: it runs on every attempt
     * read or write, so a candidate who closes the tab and comes back later
     * still finds their attempt scored, and cannot answer past the deadline.
     */
    public function freshIfExpired(ExamAttempt $attempt): ExamAttempt
    {
        if ($attempt->isInProgress() && $attempt->hasExpired()) {
            return $this->score(
                $attempt->fresh(['answers.question', 'exam']),
                AttemptStatus::Expired,
            );
        }

        return $attempt;
    }

    /** Sit the same exam again, from a clean slate. */
    public function retake(User $user, ExamAttempt $attempt): ExamAttempt
    {
        return $this->start($user, $attempt->exam);
    }

    /**
     * Score every answer and stamp the outcome.
     *
     * The comparison is `selected_index` against the *display* position of the
     * correct choice — `AttemptAnswer::correctPosition()` finds it through the
     * stored `option_order`. That is what makes scoring survive the shuffle.
     */
    public function score(ExamAttempt $attempt, AttemptStatus $status): ExamAttempt
    {
        $attempt->loadMissing(['answers.question', 'exam']);

        $correct = 0;
        $answered = 0;

        foreach ($attempt->answers as $answer) {
            $isCorrect = $answer->selected_index !== null
                && $answer->correctPosition() === $answer->selected_index;

            $answer->forceFill(['is_correct' => $isCorrect])->save();

            if ($answer->selected_index !== null) {
                $answered++;
            }

            if ($isCorrect) {
                $correct++;
            }
        }

        $total = $attempt->total_questions > 0 ? $attempt->total_questions : $attempt->answers->count();
        $percentage = $total > 0 ? round($correct / $total * 100, 2) : 0.0;
        $passed = $percentage >= $attempt->exam->passing_percentage;

        $attempt->finalize($status, $correct, $answered, $percentage, $passed);

        return $attempt->load(['exam', 'answers.question']);
    }

    /**
     * A fresh display→original permutation for one question's four choices.
     *
     * @return list<int>
     */
    private function shuffleOptionOrder(): array
    {
        $order = range(0, 3);
        shuffle($order);

        return $order;
    }
}
