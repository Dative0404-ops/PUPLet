<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Enums\Difficulty;
use App\Enums\QuestionStatus;
use App\Enums\SubjectCategory;
use App\Http\Resources\AttemptSummaryResource;
use App\Models\AttemptAnswer;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\StudyGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Decision support: turning a candidate's history into what to do next.
 *
 * Everything here is derived from one input — the answers the candidate gave in
 * sittings they actually finished. `in_progress` attempts are excluded on
 * purpose: an open sitting is a draft, and its unanswered items would read as
 * ignorance the candidate has not yet had the chance to correct.
 *
 * The service is stateless apart from a per-candidate cache of those answers, so
 * one instance can answer every question the dashboard asks without re-reading
 * the same rows four times. It holds no state between requests.
 */
class DssService
{
    /**
     * How much of the LET each area accounts for, used to blend the readiness
     * score. The two general components are compulsory for every candidate; the
     * major is the one they specialise in.
     */
    public const AREA_WEIGHTS = [
        'gen_ed' => 0.30,
        'prof_ed' => 0.40,
        'major' => 0.30,
    ];

    /** Mastery bands. Under 60% a topic is a liability; at 80% it is an asset. */
    public const WEAK_BELOW = 60.0;

    public const STRONG_AT = 80.0;

    /** The LET is passed at 75%; readiness is graded against that and a floor below it. */
    public const READY_AT = 75.0;

    public const APPROACHING_AT = 60.0;

    /**
     * The answer rows every figure is computed from, keyed by candidate id so a
     * single instance answers a whole dashboard from one query.
     *
     * @var array<int, Collection<int, AttemptAnswer>>
     */
    private array $answers = [];

    /*
    |--------------------------------------------------------------------------
    | Mastery
    |--------------------------------------------------------------------------
    */

    /**
     * Mastery per topic — the grain the study plan is built on.
     *
     * Ordered weakest first, so the head of the list is what to study next.
     * Items without a topic are left out: mastery is only meaningful for a topic
     * a question can be filed under, and those rows still count towards the
     * subject and readiness figures below.
     *
     * @return list<array<string, mixed>>
     */
    public function topicMastery(User $user): array
    {
        return $this->answers($user)
            ->filter(fn (AttemptAnswer $answer): bool => $answer->question->topic_id !== null
                && $answer->question->topic !== null)
            ->groupBy(fn (AttemptAnswer $answer): int => $answer->question->topic_id)
            ->map(function (Collection $rows): array {
                $question = $rows->first()->question;

                return $this->band([
                    'topic_id' => $question->topic_id,
                    'topic' => $question->topic->name,
                    'subject_id' => $question->subject_id,
                    'subject' => $question->subject->name,
                    'area' => $question->subject->category->value,
                ], $rows);
            })
            ->sortBy('mastery')
            ->values()
            ->all();
    }

    /**
     * Mastery per subject, weakest first.
     *
     * @return list<array<string, mixed>>
     */
    public function subjectMastery(User $user): array
    {
        return $this->answers($user)
            ->groupBy(fn (AttemptAnswer $answer): int => $answer->question->subject_id)
            ->map(function (Collection $rows): array {
                $subject = $rows->first()->question->subject;

                return $this->band([
                    'subject_id' => $subject->id,
                    'subject' => $subject->name,
                    'area' => $subject->category->value,
                ], $rows);
            })
            ->sortBy('mastery')
            ->values()
            ->all();
    }

    /**
     * The topics most worth studying next, weakest first.
     *
     * Mastery decides the order; a tie is broken by how many answers stand
     * behind it, because a topic measured over twenty items is a firmer signal
     * than one measured over two. Each row carries a 1-based `priority` so the
     * ranking is explicit rather than implied by array position.
     *
     * @return list<array<string, mixed>>
     */
    public function priorityTopics(User $user, int $limit = 5): array
    {
        return collect($this->topicMastery($user))
            ->sortBy([['mastery', 'asc'], ['answered', 'desc']])
            ->take($limit)
            ->values()
            ->map(fn (array $topic, int $index): array => $topic + [
                'priority' => $index + 1,
                'recommended_difficulty' => $this->recommendedDifficulty($topic['mastery'])->value,
            ])
            ->all();
    }

    /**
     * Classify a mastery figure into a band a reviewer can act on.
     *
     * `null` means there is no evidence yet, which is not the same as weakness —
     * so it reads as `unknown` rather than being folded into `weak`.
     */
    public function classify(?float $mastery): string
    {
        if ($mastery === null) {
            return 'unknown';
        }

        return match (true) {
            $mastery < self::WEAK_BELOW => 'weak',
            $mastery >= self::STRONG_AT => 'strong',
            default => 'developing',
        };
    }

    /**
     * The difficulty a topic's mastery calls for: shore up the weak with easy
     * items, stretch the strong with hard ones, and keep the middle where it is.
     */
    public function recommendedDifficulty(?float $mastery): Difficulty
    {
        return match (true) {
            $mastery === null, $mastery < self::WEAK_BELOW => Difficulty::Easy,
            $mastery >= self::STRONG_AT => Difficulty::Hard,
            default => Difficulty::Medium,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Readiness
    |--------------------------------------------------------------------------
    */

    /**
     * A single 0–100 readiness score, blended across the LET's areas.
     *
     * Each area's accuracy is weighted by how much of the exam it accounts for
     * (GenEd 30 / ProfEd 40 / Major 30). Only areas the candidate has actually
     * practised take part, and the weights are renormalised over them — a
     * reviewer who has drilled one area gets a score for that area rather than
     * being marked down for the two they have not opened yet. The `breakdown`
     * carries the raw per-area accuracy so the dashboard can show the working.
     *
     * @return array{score: float, band: string, breakdown: list<array<string, mixed>>}
     */
    public function examReadiness(User $user): array
    {
        $byArea = $this->answers($user)
            ->groupBy(fn (AttemptAnswer $answer): string => $answer->question->subject->category->value)
            ->map(fn (Collection $rows): float => round(
                $rows->where('is_correct', '===', true)->count() / $rows->count() * 100,
                2,
            ));

        if ($byArea->isEmpty()) {
            return ['score' => 0.0, 'band' => 'not_ready', 'breakdown' => []];
        }

        $weightSum = 0.0;
        $weighted = 0.0;
        $breakdown = [];

        foreach ($byArea as $area => $accuracy) {
            $weight = self::AREA_WEIGHTS[$area] ?? 0.0;
            $weightSum += $weight;
            $weighted += $accuracy * $weight;

            $breakdown[] = [
                'area' => $area,
                'label' => SubjectCategory::from($area)->label(),
                'accuracy' => $accuracy,
                'weight' => $weight,
            ];
        }

        $score = $weightSum > 0.0 ? round($weighted / $weightSum, 2) : 0.0;

        return [
            'score' => $score,
            'band' => $this->readinessBand($score),
            'breakdown' => $breakdown,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | The plan
    |--------------------------------------------------------------------------
    */

    /**
     * The next practice sitting to take, and a week in which to take it.
     *
     * The blueprint is built around the weakest topic the candidate has data for
     * and pitched at the difficulty that mastery calls for; the schedule spreads
     * one session per weak topic across the coming days. With no history at all
     * the plan is a diagnostic drill, which is the honest first move.
     *
     * @return array<string, mixed>
     */
    public function studyPlan(User $user, int $sessions = 3): array
    {
        $focus = $this->priorityTopics($user, $sessions);
        $recommended = $this->recommendedExam($focus[0] ?? null);

        return [
            'recommended_exam' => $recommended,
            'focus_topics' => $focus,
            'schedule' => $this->schedule($focus, $recommended),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | The dashboard
    |--------------------------------------------------------------------------
    */

    /**
     * Everything the dashboard renders, in one payload.
     *
     * Composed rather than computed in one pass so each section stays testable on
     * its own; the answer cache makes the repetition free.
     *
     * @return array<string, mixed>
     */
    public function dashboard(User $user): array
    {
        $finished = ExamAttempt::query()
            ->where('user_id', $user->id)
            ->whereIn('status', $this->finishedStatuses());

        $subjects = $this->subjectMastery($user);
        $readiness = $this->examReadiness($user);

        return [
            'summary' => [
                'total_answered' => (int) (clone $finished)->sum('answered_count'),
                'average_score' => $this->averageScore(clone $finished),
                'completed_exams' => (clone $finished)->count(),
            ],
            'readiness' => $readiness,
            'strongest_subject' => $subjects === [] ? null : $subjects[count($subjects) - 1],
            'weakest_subject' => $subjects[0] ?? null,
            'study_next' => $this->priorityTopics($user),
            'study_plan' => $this->studyPlan($user),
            'subject_mastery' => $subjects,
            'subject_chart' => [
                'labels' => array_column($subjects, 'subject'),
                'values' => array_column($subjects, 'mastery'),
            ],
            'topic_chart' => $this->topicChart($user),
            'recent_results' => AttemptSummaryResource::collection(
                (clone $finished)->with('exam')->orderByDesc('submitted_at')->limit(5)->get(),
            ),
            'activity' => $this->activity($user),
            'goal' => $this->goal($user, $readiness['score']),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Internals
    |--------------------------------------------------------------------------
    */

    /**
     * Every answer the candidate gave in a finished sitting, with its question's
     * subject and topic loaded. Loaded once per candidate.
     *
     * @return Collection<int, AttemptAnswer>
     */
    private function answers(User $user): Collection
    {
        return $this->answers[$user->id] ??= AttemptAnswer::query()
            ->with(['question.subject', 'question.topic'])
            ->whereNotNull('selected_index')
            ->whereHas('attempt', fn (Builder $query): Builder => $query
                ->where('user_id', $user->id)
                ->whereIn('status', $this->finishedStatuses()))
            ->get();
    }

    /**
     * The `status` values that count as a completed sitting.
     *
     * @return list<string>
     */
    private function finishedStatuses(): array
    {
        return [
            AttemptStatus::Submitted->value,
            AttemptStatus::Expired->value,
        ];
    }

    /**
     * Wrap an identity (topic or subject) with the counts and band for a group of
     * answers — the shared arithmetic behind both mastery views.
     *
     * @param  array<string, mixed>  $identity
     * @param  Collection<int, AttemptAnswer>  $rows
     * @return array<string, mixed>
     */
    private function band(array $identity, Collection $rows): array
    {
        $answered = $rows->count();
        $correct = $rows->where('is_correct', '===', true)->count();
        $mastery = $answered > 0 ? round($correct / $answered * 100, 2) : 0.0;

        return $identity + [
            'answered' => $answered,
            'correct' => $correct,
            'mastery' => $mastery,
            'status' => $this->classify($mastery),
        ];
    }

    private function readinessBand(float $score): string
    {
        return match (true) {
            $score >= self::READY_AT => 'ready',
            $score >= self::APPROACHING_AT => 'approaching',
            default => 'not_ready',
        };
    }

    private function averageScore(Builder $finished): float
    {
        $average = $finished->whereNotNull('percentage')->avg('percentage');

        return $average === null ? 0.0 : round((float) $average, 2);
    }

    /**
     * The busiest topics, for the topic chart: a chart of every topic would be
     * unreadable, so only the ones with the most evidence are plotted.
     *
     * @return array{labels: list<string>, values: list<float>}
     */
    private function topicChart(User $user, int $limit = 6): array
    {
        $topics = collect($this->topicMastery($user))
            ->sortByDesc('answered')
            ->take($limit)
            ->values();

        return [
            'labels' => $topics->pluck('topic')->all(),
            'values' => $topics->pluck('mastery')->all(),
        ];
    }

    /**
     * The candidate's recent activity, newest first.
     *
     * One entry per sitting rather than per event: a start and a submit would
     * otherwise show as two rows that say almost the same thing. A finished
     * sitting reads as `completed` and carries its score; an open one reads as
     * `started`, which is what "resume" hangs off.
     *
     * @return list<array<string, mixed>>
     */
    private function activity(User $user, int $limit = 8): array
    {
        return ExamAttempt::query()
            ->with('exam')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (ExamAttempt $attempt): array {
                $finished = $attempt->status->isFinished();

                return [
                    'type' => $finished ? 'completed' : 'started',
                    'attempt_id' => $attempt->id,
                    'exam_title' => $attempt->exam?->title,
                    'status' => $attempt->status->value,
                    'percentage' => $attempt->percentage,
                    'passed' => $attempt->passed,
                    'at' => $finished ? $attempt->submitted_at : $attempt->started_at,
                ];
            })
            ->all();
    }

    /**
     * The candidate's goal and this week's progress against it.
     *
     * The goal is read, never written here: a missing row simply means the
     * candidate has not changed the defaults, and the dashboard reports those.
     *
     * @return array<string, mixed>
     */
    private function goal(User $user, float $readiness): array
    {
        $goal = StudyGoal::query()->where('user_id', $user->id)->first();

        $weekStart = now()->startOfWeek();

        $thisWeek = fn (): Builder => ExamAttempt::query()
            ->where('user_id', $user->id)
            ->whereIn('status', $this->finishedStatuses())
            ->where('submitted_at', '>=', $weekStart);

        $minutes = $thisWeek()
            ->get(['started_at', 'submitted_at'])
            ->sum(fn (ExamAttempt $attempt): int => $attempt->started_at !== null
                && $attempt->submitted_at !== null
                ? (int) $attempt->started_at->diffInMinutes($attempt->submitted_at)
                : 0);

        return [
            'weekly_exams' => $goal?->weekly_exams ?? StudyGoal::DEFAULTS['weekly_exams'],
            'weekly_minutes' => $goal?->weekly_minutes ?? StudyGoal::DEFAULTS['weekly_minutes'],
            'target_readiness' => $goal?->target_readiness ?? StudyGoal::DEFAULTS['target_readiness'],
            'progress' => [
                'weekly_exams' => $thisWeek()->count(),
                'weekly_minutes' => (int) $minutes,
                'readiness' => $readiness,
            ],
        ];
    }

    /**
     * The blueprint to sit next.
     *
     * Built on the weakest topic when there is one, and on nothing in particular
     * when there is not — a diagnostic drill is the right first move for a
     * candidate the system has never seen.
     *
     * @param  array<string, mixed>|null  $weakest
     * @return array<string, mixed>
     */
    private function recommendedExam(?array $weakest): array
    {
        $difficulty = $this->recommendedDifficulty($weakest['mastery'] ?? null);

        if ($weakest === null) {
            return [
                'title' => 'Diagnostic practice drill',
                'area' => null,
                'subject_id' => null,
                'topic_id' => null,
                'difficulty' => $difficulty->value,
                'question_count' => 20,
                'timed' => true,
                'duration_minutes' => 30,
            ];
        }

        return [
            'title' => 'Focused drill — '.$weakest['topic'],
            'area' => $weakest['area'],
            'subject_id' => $weakest['subject_id'],
            'topic_id' => $weakest['topic_id'],
            'difficulty' => $difficulty->value,
            'question_count' => min($this->availableQuestions($weakest), 20),
            'timed' => true,
            'duration_minutes' => 30,
        ];
    }

    /**
     * How many verified items a focus topic can actually draw from.
     *
     * Widens the scope until it finds some — topic, then subject, then area —
     * because a recommended drill that draws zero questions is not a drill.
     *
     * @param  array<string, mixed>  $topic
     */
    private function availableQuestions(array $topic): int
    {
        $verified = fn (): Builder => Question::query()
            ->where('status', QuestionStatus::Verified->value);

        $byTopic = $verified()->where('topic_id', $topic['topic_id'])->count();

        if ($byTopic > 0) {
            return $byTopic;
        }

        $bySubject = $verified()->where('subject_id', $topic['subject_id'])->count();

        if ($bySubject > 0) {
            return $bySubject;
        }

        return $verified()
            ->whereHas('subject', fn (Builder $query): Builder => $query->where('category', $topic['area']))
            ->count();
    }

    /**
     * A session a day for the focus topics, starting tomorrow so today's plan is
     * never "read the plan".
     *
     * @param  list<array<string, mixed>>  $focus
     * @param  array<string, mixed>  $recommended
     * @return list<array<string, mixed>>
     */
    private function schedule(array $focus, array $recommended): array
    {
        if ($focus === []) {
            $date = now()->addDay();

            return [[
                'day' => 1,
                'date' => $date->toDateString(),
                'label' => $date->format('l'),
                'focus' => $recommended['title'],
                'topic_id' => null,
                'subject' => null,
                'minutes' => $recommended['duration_minutes'],
                'difficulty' => $recommended['difficulty'],
            ]];
        }

        return collect($focus)
            ->values()
            ->map(function (array $topic, int $index) use ($recommended): array {
                $date = now()->addDays($index + 1);

                return [
                    'day' => $index + 1,
                    'date' => $date->toDateString(),
                    'label' => $date->format('l'),
                    'focus' => $topic['topic'],
                    'topic_id' => $topic['topic_id'],
                    'subject' => $topic['subject'],
                    'minutes' => $recommended['duration_minutes'],
                    'difficulty' => $topic['recommended_difficulty'],
                ];
            })
            ->all();
    }
}
