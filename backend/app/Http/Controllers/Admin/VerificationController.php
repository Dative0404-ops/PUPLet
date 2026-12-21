<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\QuestionVerificationResource;
use App\Models\Question;
use App\Models\QuestionVerification;
use App\Services\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    public function __construct(private readonly VerificationService $verifications)
    {
    }

    /**
     * Queue an AI review of one question.
     *
     * Answers 202 with the review row, not the verdict: the check runs on the
     * queue, so the SPA polls `show` until the review reaches a terminal state.
     * The verdict it eventually carries is advisory — it is shown beside the
     * manual Approve/Reject buttons and never moves the item on its own.
     */
    public function store(Request $request, Question $question): JsonResponse
    {
        $this->authorize('create', QuestionVerification::class);

        $verification = $this->verifications->start($request->user(), $question);

        return (new QuestionVerificationResource($verification))
            ->response()
            ->setStatusCode(202);
    }

    /**
     * The verdict, polled while the review is still `queued` or `processing`.
     */
    public function show(QuestionVerification $verification): QuestionVerificationResource
    {
        $this->authorize('view', $verification);

        return new QuestionVerificationResource($verification->load('question'));
    }
}
