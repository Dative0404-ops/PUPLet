<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListQuestionReportsRequest;
use App\Http\Requests\Admin\ResolveQuestionReportRequest;
use App\Http\Resources\QuestionReportResource;
use App\Models\QuestionReport;
use App\Services\QuestionReportService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The moderation queue for reported questions.
 *
 * A report is evidence, never a verdict: triaging one here records a moderator's
 * decision but never moves the question itself. Taking an item out of the
 * examinable pool stays the job of the ordinary review endpoints, the same
 * advisory discipline the AI verdicts follow.
 */
class QuestionReportController extends Controller
{
    public function __construct(private readonly QuestionReportService $reports)
    {
    }

    /**
     * The queue, filtered and paginated.
     *
     * `escalation_threshold` rides along in the pagination meta so the queue can
     * badge a question that has collected enough open reports, without shipping
     * the settings registry to a screen that does not edit it.
     */
    public function index(ListQuestionReportsRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', QuestionReport::class);

        return QuestionReportResource::collection(
            $this->reports->paginate($request->filters()),
        )->additional(['meta' => ['escalation_threshold' => $this->reports->threshold()]]);
    }

    /** Settle a report as resolved, recording who did it and their note. */
    public function resolve(ResolveQuestionReportRequest $request, QuestionReport $report): QuestionReportResource
    {
        $this->authorize('update', $report);

        return new QuestionReportResource(
            $this->reports->resolve($report, $request->user(), $request->note()),
        );
    }

    /** Dismiss a report as not actionable, recording who did it and why. */
    public function dismiss(ResolveQuestionReportRequest $request, QuestionReport $report): QuestionReportResource
    {
        $this->authorize('update', $report);

        return new QuestionReportResource(
            $this->reports->dismiss($report, $request->user(), $request->note()),
        );
    }
}
