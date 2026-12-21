<?php

namespace App\Services;

use App\Enums\QuestionReportStatus;
use App\Models\QuestionReport;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The moderation queue: the reports filed against questions, and the two ways a
 * moderator settles one.
 *
 * `status` is a state machine rather than an attribute, so nothing here reaches
 * it directly — resolving or dismissing goes through `QuestionReport::setStatus()`,
 * which writes the resolution columns in step with the state. A resolved report
 * never touches the question itself: the question leaves the examinable pool
 * through the ordinary review endpoints, the same advisory discipline the AI
 * verdicts follow.
 */
class QuestionReportService
{
    private const PER_PAGE = 20;

    public function __construct(private readonly SettingService $settings)
    {
    }

    /**
     * The filtered moderation queue.
     *
     * Every filter is optional and they compose. `escalated` is the one that is
     * not a column: it selects the reports whose question has at least as many
     * open reports as the configured threshold, so a question that keeps getting
     * flagged rises to the top of a moderator's attention.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return QuestionReport::query()
            ->with($this->relations())
            ->when(
                filled($filters['status'] ?? null),
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->when(
                filled($filters['reason'] ?? null),
                fn (Builder $query) => $query->where('reason', $filters['reason']),
            )
            ->when(
                (bool) ($filters['escalated'] ?? false),
                fn (Builder $query) => $this->applyEscalated($query),
            )
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /** Settle a report as resolved, recording who did it and their note. */
    public function resolve(QuestionReport $report, User $moderator, ?string $note): QuestionReport
    {
        if ($report->status !== QuestionReportStatus::Resolved) {
            $report->setStatus(QuestionReportStatus::Resolved, $moderator->id, $note);
        }

        return $report->load($this->relations());
    }

    /** Dismiss a report as not actionable, recording who did it and why. */
    public function dismiss(QuestionReport $report, User $moderator, ?string $note): QuestionReport
    {
        if ($report->status !== QuestionReportStatus::Dismissed) {
            $report->setStatus(QuestionReportStatus::Dismissed, $moderator->id, $note);
        }

        return $report->load($this->relations());
    }

    /**
     * How many open reports a single question needs before the queue flags it.
     */
    public function threshold(): int
    {
        return max(1, (int) $this->settings->get('reports.escalation_threshold'));
    }

    /**
     * The relations every report payload carries.
     *
     * The question is loaded with `openReports` counted, because that count is
     * what the escalation badge is drawn from; its subject and topic give the
     * row enough context to be triaged without opening it.
     *
     * @return array<string, mixed>
     */
    private function relations(): array
    {
        return [
            'question' => fn ($query) => $query->withCount('openReports')->with(['subject', 'topic']),
            'reporter',
            'resolver',
        ];
    }

    /**
     * Restrict the queue to questions that have crossed the escalation threshold.
     *
     * The count is taken in a grouped subquery over the same table rather than a
     * correlated `has()`, so the comparison is explicit and behaves the same on
     * Postgres and on the SQLite test connection.
     *
     * @param  Builder<QuestionReport>  $query
     */
    private function applyEscalated(Builder $query): void
    {
        $query->where('status', QuestionReportStatus::Open->value)
            ->whereIn('question_id', function ($sub): void {
                $sub->select('question_id')
                    ->from('question_reports')
                    ->where('status', QuestionReportStatus::Open->value)
                    ->groupBy('question_id')
                    ->havingRaw('count(*) >= ?', [$this->threshold()]);
            });
    }
}
