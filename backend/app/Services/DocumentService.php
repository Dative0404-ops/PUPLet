<?php

namespace App\Services;

use App\Enums\DocumentEventType;
use App\Enums\DocumentStatus;
use App\Jobs\EmbedDocumentJob;
use App\Jobs\ExtractDocumentJob;
use App\Models\AiUsageLog;
use App\Models\Document;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The document library's read and write paths.
 *
 * A document is uploaded here, extracted by the AI service, and then read back
 * page by page. `status` is a state machine rather than an attribute, so nothing
 * in this class lets request input reach it: upload always starts at `uploaded`,
 * and every other value is written by the pipeline through
 * `Document::setStatus()`, which keeps `failure_reason` and the history in step.
 */
class DocumentService
{
    private const PER_PAGE = 20;

    /** Where the uploaded bytes live. Private on purpose — see the controller. */
    private const DISK = 'local';

    private const DIRECTORY = 'documents';

    /**
     * The filtered admin list.
     *
     * Every filter is optional and they compose. Blank values are already
     * dropped by the Form Request; `filled()` guards against a caller passing an
     * empty string straight through.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return Document::query()
            ->with(['subject', 'uploader', 'suggestedSubject', 'suggestedTopic'])
            ->when(
                filled($filters['subject'] ?? null),
                fn (Builder $query) => $query->where('subject_id', $filters['subject']),
            )
            ->when(
                filled($filters['status'] ?? null),
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->when(
                filled($filters['search'] ?? null),
                fn (Builder $query) => $this->applySearch($query, (string) $filters['search']),
            )
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Store a batch of uploads and queue each one for extraction.
     *
     * The file is written first and the row second: a row that points at bytes
     * which were never stored is worse than an orphaned file, because the queue
     * would hand the pipeline a path that does not exist. Each file becomes its
     * own document, so one bad PDF in a batch cannot fail the rest.
     *
     * @param  list<UploadedFile>  $files
     * @return Collection<int, Document>
     */
    public function upload(User $uploader, array $files, ?int $subjectId): Collection
    {
        return DB::transaction(function () use ($uploader, $files, $subjectId): Collection {
            $documents = new Collection();

            foreach ($files as $file) {
                $originalName = $file->getClientOriginalName();
                $path = $file->store(self::DIRECTORY, self::DISK);

                $document = Document::create([
                    'title' => $this->titleFrom($originalName),
                    'subject_id' => $subjectId,
                    'original_name' => $originalName,
                    'path' => $path,
                    'uploaded_by' => $uploader->id,
                ]);

                $document->recordEvent(
                    DocumentEventType::Uploaded,
                    "Uploaded as {$originalName}.",
                    $uploader->id,
                );

                ExtractDocumentJob::dispatch($document);

                $documents->push($document);
            }

            return $documents;
        });
    }

    /** Rename a document. `original_name` is left alone — provenance is not a title. */
    public function rename(Document $document, string $title, User $user): Document
    {
        $previous = $document->title;

        $document->fill(['title' => $title])->save();

        if ($previous !== $title) {
            $document->recordEvent(
                DocumentEventType::Renamed,
                "Renamed from \"{$previous}\" to \"{$title}\".",
                $user->id,
            );
        }

        return $document;
    }

    /** Delete a document, its stored file, and (by cascade) its pages and history. */
    public function delete(Document $document): void
    {
        if (filled($document->path) && Storage::disk(self::DISK)->exists($document->path)) {
            Storage::disk(self::DISK)->delete($document->path);
        }

        $document->delete();
    }

    /**
     * Ask the AI service to extract a document's text, then record the result.
     *
     * This is what the queued job calls. The status flips to `processing` before
     * the call so a poller sees movement immediately, and to `ready`/`failed`
     * once the answer is in. A failure is recorded rather than rethrown: the
     * document is left in a terminal, visible state instead of being retried
     * into the same wall.
     */
    public function extract(Document $document): void
    {
        $document->setStatus(DocumentStatus::Processing);

        try {
            $response = Http::timeout(120)
                ->acceptJson()
                ->attach('file', $this->fileContents($document), $document->original_name ?? 'document.pdf')
                ->post(rtrim((string) config('services.ai.url'), '/').'/extract');

            if ($response->failed()) {
                $this->fail($document, "The AI service answered {$response->status()}.");

                return;
            }

            $payload = $response->json();

            $this->applyExtraction(
                $document,
                is_array($payload['pages'] ?? null) ? $payload['pages'] : [],
                (int) ($payload['page_count'] ?? 0),
            );
        } catch (Throwable $exception) {
            $this->fail($document, $exception->getMessage());
        }
    }

    /**
     * Persist the extracted pages and close the pipeline.
     *
     * Pages are upserted on `[document_id, page_number]` inside one transaction,
     * so a retry replaces the previous run instead of appending to it. The
     * document is only marked `ready` after the text is committed — a poller that
     * sees `ready` can trust the pages are already there.
     *
     * @param  list<array{page_number?: int, text?: string|null, used_ocr?: bool}>  $pages
     */
    public function applyExtraction(Document $document, array $pages, int $pageCount): void
    {
        DB::transaction(function () use ($document, $pages, $pageCount): void {
            $document->pages()->delete();

            foreach ($pages as $index => $page) {
                $document->pages()->create([
                    'page_number' => (int) ($page['page_number'] ?? $index + 1),
                    'text' => $page['text'] ?? null,
                    'used_ocr' => (bool) ($page['used_ocr'] ?? false),
                ]);
            }

            $document->forceFill(['page_count' => $pageCount > 0 ? $pageCount : count($pages)])->save();

            $this->suggest($document);
        });

        $document->setStatus(DocumentStatus::Ready);

        // Extraction has filled `document_pages`; retrieval needs the
        // finer-grained vectors, so the AI service is asked to chunk and embed
        // them next. Queued behind extraction rather than run inline: it is
        // another provider call, and the document is already readable without
        // it — only its retrievability waits.
        EmbedDocumentJob::dispatch($document);
    }

    /**
     * Ask the AI service to chunk and vectorise the document's extracted pages.
     *
     * The write lands in `document_chunks`, which Laravel never touches — the AI
     * service is its only author. A failure is reported rather than recorded,
     * because a document that could not be embedded is still a readable
     * document; only its retrieval is missing, and there is no status to move.
     * `documents:embed` is how it is retried.
     */
    public function embed(Document $document): bool
    {
        try {
            $response = Http::timeout(200)
                ->acceptJson()
                ->post(rtrim((string) config('services.ai.url'), '/').'/embed-document', [
                    'document_id' => $document->id,
                ]);
        } catch (Throwable) {
            return false;
        }

        if ($response->failed()) {
            return false;
        }

        $payload = $response->json();
        $payload = is_array($payload) ? $payload : [];
        $usage = is_array($payload['usage'] ?? null) ? $payload['usage'] : [];

        AiUsageLog::create([
            'provider' => (string) ($payload['provider'] ?? 'unknown'),
            'model' => (string) ($payload['model'] ?? 'unknown'),
            'prompt_tokens' => (int) ($usage['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($usage['completion_tokens'] ?? 0),
            'total_tokens' => (int) ($usage['total_tokens'] ?? 0),
            'cost_usd' => (float) ($usage['cost_usd'] ?? 0),
        ]);

        return true;
    }

    /**
     * Record a failed run and its reason.
     *
     * Kept public alongside `extract()` so the job's `failed()` hook — the last
     * attempt, after retries are exhausted — can close the same way.
     */
    public function fail(Document $document, string $reason): void
    {
        $document->setStatus(DocumentStatus::Failed, Str::limit($reason, 500, ''));
    }

    /**
     * Offer a subject and topic the extractor thinks the document is about.
     *
     * Deliberately naive — a case-insensitive count of each subject and topic
     * name in the extracted text — because the point is a suggestion the admin
     * can accept or ignore, not a classifier. The real `subject_id` is never
     * touched: a suggestion is advice, and advice that overwrites a decision is
     * not advice.
     */
    private function suggest(Document $document): void
    {
        $text = Str::lower((string) $document->pages()->whereNotNull('text')->pluck('text')->implode(' '));

        if ($text === '') {
            return;
        }

        $subject = $this->bestMatch($text, Subject::query()->pluck('name', 'id'));

        if ($subject === null) {
            return;
        }

        // The topic search is scoped to the suggested subject, so the pair is
        // always consistent — a topic that belongs to another subject would be
        // rejected by the admin form anyway.
        $topics = Topic::query()->where('subject_id', $subject)->pluck('name', 'id');
        $topic = $this->bestMatch($text, $topics);

        $document->forceFill([
            'suggested_subject_id' => $subject,
            'suggested_topic_id' => $topic,
        ])->save();
    }

    /**
     * The id whose name appears most often in the text, or null if none does.
     *
     * @param  \Illuminate\Support\Collection<int, string>  $names
     */
    private function bestMatch(string $text, $names): ?int
    {
        $best = null;
        $bestScore = 0;

        foreach ($names as $id => $name) {
            $needle = Str::lower(trim($name));

            if ($needle === '') {
                continue;
            }

            $score = substr_count($text, $needle);

            // A tie keeps the earlier (lower-id) row, so the suggestion is
            // stable across runs rather than depending on collection order.
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = (int) $id;
            }
        }

        return $best;
    }

    private function fileContents(Document $document): string
    {
        return (string) Storage::disk(self::DISK)->get((string) $document->path);
    }

    /** A human title from a file name: `let-reviewer-2024.pdf` → `Let Reviewer 2024`. */
    private function titleFrom(string $originalName): string
    {
        return Str::of($originalName)
            ->beforeLast('.')
            ->replace(['-', '_'], ' ')
            ->squish()
            ->title()
            ->value();
    }

    /**
     * Free-text match on the title or the original file name.
     *
     * `ILIKE` on Postgres for the same reason the question search uses it; SQLite's
     * `LIKE` is already case-insensitive for ASCII, which is what tests run on.
     * Wildcards in the term are escaped, so a search for "50%" is literal.
     */
    private function applySearch(Builder $query, string $term): void
    {
        $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $escaped = '%'.addcslashes($term, '\\%_').'%';

        $query->where(function (Builder $inner) use ($operator, $escaped): void {
            $inner->whereRaw("title {$operator} ? escape '\\'", [$escaped])
                ->orWhereRaw("original_name {$operator} ? escape '\\'", [$escaped]);
        });
    }
}
