<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListQuestionsRequest;
use App\Http\Requests\Admin\StoreQuestionRequest;
use App\Http\Requests\Admin\UpdateQuestionRequest;
use App\Http\Resources\QuestionResource;
use App\Models\Question;
use App\Services\QuestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class QuestionController extends Controller
{
    public function __construct(private readonly QuestionService $questions)
    {
    }

    public function index(ListQuestionsRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Question::class);

        return QuestionResource::collection(
            $this->questions->paginate($request->filters()),
        );
    }

    public function store(StoreQuestionRequest $request): JsonResponse
    {
        $this->authorize('create', Question::class);

        $question = $this->questions->create($request->validated())->load(['subject', 'topic']);

        return (new QuestionResource($question))->response()->setStatusCode(201);
    }

    public function show(Question $question): QuestionResource
    {
        $this->authorize('view', $question);

        return new QuestionResource($question->load(['subject', 'topic']));
    }

    public function update(UpdateQuestionRequest $request, Question $question): QuestionResource
    {
        $this->authorize('update', $question);

        return new QuestionResource(
            $this->questions->update($question, $request->validated())->load(['subject', 'topic']),
        );
    }

    /**
     * Retiring an item keeps it: exams may already cite it, and the provenance
     * trail is the reason it was written down in the first place.
     */
    public function archive(Question $question): QuestionResource
    {
        $this->authorize('archive', $question);

        return new QuestionResource($this->questions->archive($question));
    }

    public function restore(Question $question): QuestionResource
    {
        $this->authorize('archive', $question);

        return new QuestionResource($this->questions->restore($question));
    }

    public function verify(Request $request, Question $question): QuestionResource
    {
        $this->authorize('review', $question);

        return new QuestionResource(
            $this->questions->verify($question, $request->user()),
        );
    }

    public function reject(Question $question): QuestionResource
    {
        $this->authorize('review', $question);

        return new QuestionResource($this->questions->reject($question));
    }
}
