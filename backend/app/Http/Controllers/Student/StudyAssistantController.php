<?php

namespace App\Http\Controllers\Student;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Study\ChatRequest;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\StudyDocumentResource;
use App\Http\Resources\SubjectResource;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\Subject;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The study assistant: what it may search, the chats it has answered, and the
 * streaming turn itself.
 *
 * Retrieval is grounded on the source library, so the client needs to know what
 * there is to be grounded on — the ready documents and the subjects they belong
 * to. That is the whole of `sources`; a student never browses the admin library,
 * only the ready corner of it the assistant can actually read.
 */
class StudyAssistantController extends Controller
{
    public function __construct(private readonly ChatService $chats)
    {
    }

    /**
     * What the scope picker is filled from: the subjects that have at least one
     * ready document, and those documents for the summarise picker.
     *
     * A subject with nothing retrievable is left out rather than offered and
     * found empty — the picker should only promise what the assistant can read.
     */
    public function sources(): JsonResponse
    {
        $documents = Document::query()
            ->where('status', DocumentStatus::Ready->value)
            ->with('subject')
            ->orderBy('title')
            ->get();

        $subjects = Subject::query()
            ->whereIn('id', $documents->pluck('subject_id')->filter()->unique())
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => [
                'subjects' => SubjectResource::collection($subjects)->resolve(),
                'documents' => StudyDocumentResource::collection($documents)->resolve(),
            ],
        ]);
    }

    /** The candidate's chats, most recently used first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Conversation::class);

        return ConversationResource::collection(
            Conversation::query()
                ->where('user_id', $request->user()->id)
                ->with('subject')
                ->latest('updated_at')
                ->limit(50)
                ->get(),
        );
    }

    /** One chat, with its turns, so it can be resumed where it was left. */
    public function show(Conversation $conversation): ConversationResource
    {
        $this->authorize('view', $conversation);

        return new ConversationResource(
            $conversation->load(['subject', 'document', 'messages']),
        );
    }

    /**
     * Answer a turn and stream it back.
     *
     * The reply is `text/event-stream`; the chat is opened here if the request
     * does not name one, and every turn is written down server-side, so the
     * client can drop the stream and pick the conversation up later.
     */
    public function chat(ChatRequest $request): StreamedResponse
    {
        $user = $request->user();
        $mode = $request->mode();

        $conversation = null;

        if ($request->filled('conversation_id')) {
            $conversation = Conversation::query()->findOrFail($request->integer('conversation_id'));

            $this->authorize('view', $conversation);
        }

        $conversation = $this->chats->open(
            $user,
            $conversation,
            $mode,
            $request->filled('subject_id') ? $request->integer('subject_id') : null,
            $request->filled('document_id') ? $request->integer('document_id') : null,
        );

        return $this->chats->stream($conversation, $mode, $request->string('message')->trim()->value());
    }
}
