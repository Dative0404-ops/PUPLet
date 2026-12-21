<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateQuestionsRequest;
use App\Http\Resources\QuestionGenerationResource;
use App\Models\QuestionGeneration;
use App\Services\GenerationService;
use Illuminate\Http\JsonResponse;

class GenerationController extends Controller
{
    public function __construct(private readonly GenerationService $generations)
    {
    }

    /**
     * Queue a batch of AI questions.
     *
     * Answers 202 with the batch row, not the questions: drafting runs on the
     * queue, so the SPA polls `show` until the batch reaches a terminal state.
     */
    public function store(GenerateQuestionsRequest $request): JsonResponse
    {
        $this->authorize('create', QuestionGeneration::class);

        $generation = $this->generations
            ->start($request->user(), $request->validated())
            ->load(['document', 'subject', 'topic']);

        return (new QuestionGenerationResource($generation))
            ->response()
            ->setStatusCode(202);
    }

    /**
     * The batch and everything it produced — the payload the preview screen
     * renders. Polled while the batch is still `queued` or `processing`.
     */
    public function show(QuestionGeneration $generation): QuestionGenerationResource
    {
        $this->authorize('view', $generation);

        return new QuestionGenerationResource(
            $generation->load(['document', 'subject', 'topic', 'questions', 'usageLogs']),
        );
    }
}
