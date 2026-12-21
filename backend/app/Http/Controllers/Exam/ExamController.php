<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exam\ListExamsRequest;
use App\Http\Requests\Exam\StoreExamRequest;
use App\Http\Resources\ExamResource;
use App\Http\Resources\SubjectResource;
use App\Models\Exam;
use App\Services\ExamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The exam catalogue and the setup vocabulary.
 *
 * Authorisation is by `App\Policies\ExamPolicy`; the questions themselves are
 * drawn later, when an attempt starts (see ExamAttemptController).
 */
class ExamController extends Controller
{
    public function __construct(private readonly ExamService $exams)
    {
    }

    /**
     * The vocabularies and taxonomy the setup screen renders: the three areas,
     * the difficulties, and every subject with its topics.
     */
    public function setup(): JsonResponse
    {
        $this->authorize('viewAny', Exam::class);

        $setup = $this->exams->setup();

        return response()->json([
            'data' => [
                'categories' => $setup['categories'],
                'difficulties' => $setup['difficulties'],
                'subjects' => SubjectResource::collection($setup['subjects']),
            ],
        ]);
    }

    /** The published catalogue, optionally filtered by mode. */
    public function index(ListExamsRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Exam::class);

        return ExamResource::collection($this->exams->available($request->filters()));
    }

    /**
     * Author a practice blueprint.
     *
     * The mode and the (un)published flag are the service's to set, not the
     * request's, so this endpoint can only ever produce a private drill.
     */
    public function store(StoreExamRequest $request): JsonResponse
    {
        $this->authorize('create', Exam::class);

        $exam = $this->exams->createPractice($request->user(), $request->validated());

        return (new ExamResource($exam->load(['subject', 'topic'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Exam $exam): ExamResource
    {
        $this->authorize('view', $exam);

        return new ExamResource($exam->load(['subject', 'topic']));
    }
}
