<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exam\SaveAttemptAnswersRequest;
use App\Http\Requests\Exam\SubmitAttemptRequest;
use App\Http\Resources\AttemptResultResource;
use App\Http\Resources\AttemptSummaryResource;
use App\Http\Resources\ExamAttemptResource;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\ExamAttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The sitting: start, read, autosave, submit, review, retake.
 *
 * Every read and write goes through the service, which is where the server-side
 * clock lives — an attempt whose deadline has passed is scored before the
 * response is built, so the client can never answer past the deadline.
 *
 * Authorisation is by `App\Policies\ExamAttemptPolicy`.
 */
class ExamAttemptController extends Controller
{
    public function __construct(private readonly ExamAttemptService $attempts)
    {
    }

    /** The signed-in candidate's own history. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ExamAttempt::class);

        $attempts = ExamAttempt::query()
            ->with('exam')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return AttemptSummaryResource::collection($attempts);
    }

    /** Begin a sitting of the given exam. */
    public function start(Request $request, Exam $exam): JsonResponse
    {
        $this->authorize('create', [ExamAttempt::class, $exam]);

        $attempt = $this->attempts->start($request->user(), $exam);

        return (new ExamAttemptResource($attempt))->response()->setStatusCode(201);
    }

    /** The exam-taking payload: the questions in display order, no answers. */
    public function show(ExamAttempt $attempt): ExamAttemptResource
    {
        $this->authorize('view', $attempt);

        $attempt = $this->attempts->freshIfExpired($attempt);

        return new ExamAttemptResource($attempt->load(['exam', 'answers.question']));
    }

    /** Autosave the candidate's choices and flags. */
    public function saveAnswers(SaveAttemptAnswersRequest $request, ExamAttempt $attempt): ExamAttemptResource
    {
        $this->authorize('update', $attempt);

        return new ExamAttemptResource(
            $this->attempts->saveAnswers($attempt, $request->answers()),
        );
    }

    /** Close the sitting and score it. Idempotent. */
    public function submit(SubmitAttemptRequest $request, ExamAttempt $attempt): AttemptResultResource
    {
        $this->authorize('submit', $attempt);

        return new AttemptResultResource(
            $this->attempts->submit($attempt, $request->answers()),
        );
    }

    /** The scored outcome, with the correct/incorrect review and explanations. */
    public function results(ExamAttempt $attempt): AttemptResultResource
    {
        $this->authorize('view', $attempt);

        $attempt = $this->attempts->freshIfExpired($attempt);

        return new AttemptResultResource($attempt->load(['exam', 'answers.question']));
    }

    /** Sit the same exam again, from a clean slate. */
    public function retake(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $this->authorize('retake', $attempt);

        $attempt = $this->attempts->retake($request->user(), $attempt);

        return (new ExamAttemptResource($attempt))->response()->setStatusCode(201);
    }
}
