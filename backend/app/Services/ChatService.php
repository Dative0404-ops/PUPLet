<?php

namespace App\Services;

use App\Enums\ChatMode;
use App\Enums\ChatRole;
use App\Models\AiUsageLog;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\User;
use Closure;
use Generator;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The study assistant's turn pipeline.
 *
 * A turn arrives as a request, is grounded by the AI service's `/chat`, and is
 * answered *as it is written*: the service streams `text/event-stream` frames and
 * this class turns each one around to the browser without waiting for the
 * answer to finish. The frames are the AI service's own wire contract — see
 * `App\...\rag.py::stream_chat` — so nothing is translated on the way through,
 * with one addition: a lead-in `conversation` frame naming the chat and the turn
 * the message landed in, so a first message can be attached to a chat the client
 * did not know the id of yet.
 *
 * History lives on the server (the four-decision note in the migration), so the
 * question is written down before the stream opens and the answer once it
 * closes. A dropped connection therefore loses the reply, never the question.
 */
class ChatService
{
    /**
     * How many stored turns are replayed so a follow-up reads in context.
     *
     * The AI service trims this again; the cap here keeps a very long chat from
     * being sent whole only to be discarded at the far end.
     */
    private const HISTORY_LIMIT = 40;

    /** How many bytes are pulled off the stream at a time. */
    private const READ_BYTES = 8192;

    /** A grounded answer streams, so the call is allowed the long side of slow. */
    private const TIMEOUT = 300;

    /**
     * The chat the next turn belongs to: the one the student named, or a new one
     * opened in the scope they picked.
     *
     * A returning chat keeps the scope it was opened with rather than the one in
     * this request: the scope is what its history was grounded on, and moving it
     * mid-conversation would make the earlier answers incoherent.
     */
    public function open(
        User $user,
        ?Conversation $conversation,
        ChatMode $mode,
        ?int $subjectId,
        ?int $documentId,
    ): Conversation {
        if ($conversation !== null) {
            return $conversation;
        }

        return Conversation::create([
            'user_id' => $user->id,
            // The picker's scope: a subject, or null for "all subjects".
            'subject_id' => $subjectId,
            // A summary is about one document; every other mode searches.
            'document_id' => $mode === ChatMode::Summarize ? $documentId : null,
        ]);
    }

    /**
     * Answer one turn, streaming the reply to the client as it is written and
     * filing both turns away for the next one.
     */
    public function stream(Conversation $conversation, ChatMode $mode, string $message): StreamedResponse
    {
        $userTurn = $this->recordUserTurn($conversation, $message);

        return response()->stream(
            $this->forward(
                $conversation,
                $mode,
                $message,
                $this->historyFor($conversation, $userTurn),
                $userTurn,
            ),
            200,
            [
                'Content-Type' => 'text/event-stream',
                'Cache-Control' => 'no-cache',
            ],
        );
    }

    /**
     * The generator behind the streamed response.
     *
     * Returned as a closure rather than a generator instance because
     * `response()->stream()` only recognises a callback that *is* a generator
     * function — that is what makes it install the wrapper that flushes each
     * frame to the client as it is yielded.
     *
     * @param  list<array{role: string, content: string}>  $history
     */
    private function forward(
        Conversation $conversation,
        ChatMode $mode,
        string $message,
        array $history,
        ConversationMessage $userTurn,
    ): Closure {
        return function () use ($conversation, $mode, $message, $history, $userTurn): Generator {
            // Sent first so the client learns which chat this turn belongs to
            // before a single word of the answer arrives.
            yield $this->frame([
                'type' => 'conversation',
                'conversation_id' => $conversation->id,
                'message_id' => $userTurn->id,
                'title' => $conversation->title,
            ]);

            try {
                $response = Http::withOptions(['stream' => true])
                    ->timeout(self::TIMEOUT)
                    ->acceptJson()
                    ->post(rtrim((string) config('services.ai.url'), '/').'/chat', [
                        'mode' => $mode->value,
                        'message' => $message,
                        'subject_id' => $conversation->subject_id,
                        'document_id' => $conversation->document_id,
                        'history' => $history,
                    ]);
            } catch (Throwable) {
                yield $this->frame([
                    'type' => 'error',
                    'message' => 'The study assistant is unavailable right now. Please try again.',
                ]);

                return;
            }

            // A stream only ever starts on 2xx; anything else is a plain error
            // body the client is told about directly.
            if ($response->failed()) {
                yield $this->frame(['type' => 'error', 'message' => $this->reasonFrom($response)]);

                return;
            }

            try {
                yield from $this->consume($response, $conversation, $mode);
            } catch (Throwable) {
                yield $this->frame([
                    'type' => 'error',
                    'message' => 'The answer stream ended before it was finished.',
                ]);
            }
        };
    }

    /**
     * Read the AI service's frames off the wire and pass each one on.
     *
     * The body is read incrementally — `stream => true` on the request is what
     * makes that possible — and split on the blank line that ends an event, so a
     * frame is forwarded the moment it is complete rather than after the whole
     * answer. As the frames pass, the answer, its citations and what the turn
     * cost are accumulated for the write that follows.
     */
    private function consume(Response $response, Conversation $conversation, ChatMode $mode): Generator
    {
        $body = $response->toPsrResponse()->getBody();
        $buffer = '';
        $answer = '';
        $sources = [];
        $provider = null;
        $model = null;
        $usage = null;

        while (! $body->eof()) {
            $buffer .= $body->read(self::READ_BYTES);

            while (($end = strpos($buffer, "\n\n")) !== false) {
                $block = substr($buffer, 0, $end);
                $buffer = substr($buffer, $end + 2);

                $frame = $this->decode($block);

                if ($frame === null) {
                    continue;
                }

                yield $this->frame($frame);

                switch ($frame['type'] ?? null) {
                    case 'sources':
                        $sources = is_array($frame['sources'] ?? null) ? $frame['sources'] : [];
                        break;

                    case 'delta':
                        $answer .= (string) ($frame['text'] ?? '');
                        break;

                    // Retrieval found nothing, so the model was never called:
                    // the reply is the service's own wording and cites nothing.
                    case 'no_answer':
                        $answer = (string) ($frame['message'] ?? '');
                        $sources = [];
                        break;

                    case 'done':
                        $provider = (string) ($frame['provider'] ?? 'unknown');
                        $model = (string) ($frame['model'] ?? 'unknown');
                        $usage = is_array($frame['usage'] ?? null) ? $frame['usage'] : [];
                        break;
                }
            }
        }

        $this->recordAssistantTurn($conversation, $mode, $answer, $sources, $provider, $model, $usage);
    }

    /**
     * Write the student's turn, and name the chat after the first one.
     *
     * Runs before the stream opens so the question survives a dropped
     * connection, and the title is set here because it is the first question
     * that gives a chat its name.
     */
    private function recordUserTurn(Conversation $conversation, string $message): ConversationMessage
    {
        return DB::transaction(function () use ($conversation, $message): ConversationMessage {
            $turn = $conversation->messages()->create([
                'role' => ChatRole::User,
                'content' => $message,
            ]);

            if (blank($conversation->title)) {
                $conversation->fill(['title' => Str::limit($message, 80)])->save();
            }

            return $turn;
        });
    }

    /**
     * File the answer and log what the turn cost.
     *
     * Only a turn that produced text is written down: a stream that failed before
     * a single delta would otherwise leave an empty reply in the history. The
     * ledger row is written whenever the service reported usage, which includes
     * the no-answer path — that turn still paid for the retrieval embedding.
     *
     * @param  list<array<string, mixed>>  $sources
     * @param  array<string, mixed>|null  $usage
     */
    private function recordAssistantTurn(
        Conversation $conversation,
        ChatMode $mode,
        string $answer,
        array $sources,
        ?string $provider,
        ?string $model,
        ?array $usage,
    ): void {
        if ($answer === '') {
            return;
        }

        try {
            DB::transaction(function () use ($conversation, $mode, $answer, $sources, $provider, $model, $usage): void {
                $conversation->messages()->create([
                    'role' => ChatRole::Assistant,
                    'mode' => $mode,
                    'content' => $answer,
                    'sources' => $sources,
                ]);

                if ($usage !== null) {
                    AiUsageLog::create([
                        'conversation_id' => $conversation->id,
                        'provider' => $provider ?? 'unknown',
                        'model' => $model ?? 'unknown',
                        'prompt_tokens' => (int) ($usage['prompt_tokens'] ?? 0),
                        'completion_tokens' => (int) ($usage['completion_tokens'] ?? 0),
                        'total_tokens' => (int) ($usage['total_tokens'] ?? 0),
                        'cost_usd' => (float) ($usage['cost_usd'] ?? 0),
                    ]);
                }

                $conversation->touch();
            });
        } catch (Throwable) {
            // The answer is already on the wire; a ledger failure must not turn
            // a delivered reply into an error.
        }
    }

    /**
     * The stored turns before this one, oldest first, as the AI service receives
     * them.
     *
     * Built off the query rather than `$conversation->messages()` because that
     * relation carries a reading-order `orderBy` the `latest()` here would only
     * sit behind.
     *
     * @return list<array{role: string, content: string}>
     */
    private function historyFor(Conversation $conversation, ConversationMessage $current): array
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '<', $current->id)
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->reverse()
            ->map(fn (ConversationMessage $turn): array => [
                'role' => $turn->role->value,
                'content' => $turn->content,
            ])
            ->values()
            ->all();
    }

    /**
     * One server-sent event. The AI service writes frames this same shape, so a
     * forwarded frame is byte-for-byte the one it received.
     *
     * @param  array<string, mixed>  $payload
     */
    private function frame(array $payload): string
    {
        return 'data: '.json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
    }

    /**
     * Decode one `data:` event block back into a frame, or null if it carries no
     * payload (a comment, a keep-alive).
     *
     * @return array<string, mixed>|null
     */
    private function decode(string $block): ?array
    {
        $data = '';

        foreach (preg_split('/\r?\n/', $block) ?: [] as $line) {
            if (str_starts_with($line, 'data:')) {
                $data .= ltrim(substr($line, 5));
            }
        }

        if ($data === '') {
            return null;
        }

        $decoded = json_decode($data, true);

        return is_array($decoded) ? $decoded : null;
    }

    /** The provider's own message when it sent one, otherwise the status. */
    private function reasonFrom(Response $response): string
    {
        $detail = $response->json('detail');

        return is_string($detail) && $detail !== ''
            ? $detail
            : "The study assistant answered {$response->status()}.";
    }
}
