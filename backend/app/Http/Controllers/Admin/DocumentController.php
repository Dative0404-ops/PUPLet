<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListDocumentsRequest;
use App\Http\Requests\Admin\StoreDocumentRequest;
use App\Http\Requests\Admin\UpdateDocumentRequest;
use App\Http\Resources\DocumentEventResource;
use App\Http\Resources\DocumentPageResource;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Services\DocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    /**
     * Uploaded bytes live on a private disk, so this is the disk the controller
     * reads back from. Nothing here is ever served by URL: preview and download
     * stream through this class, behind the policy.
     */
    private const DISK = 'local';

    public function __construct(private readonly DocumentService $documents)
    {
    }

    public function index(ListDocumentsRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Document::class);

        return DocumentResource::collection(
            $this->documents->paginate($request->filters()),
        );
    }

    /**
     * Accept a batch of PDFs.
     *
     * Answers with the created documents, one per file, all in `uploaded` state:
     * the extraction happens on the queue, and the SPA watches for the status to
     * move rather than waiting on this request.
     */
    public function store(StoreDocumentRequest $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('create', Document::class);

        $documents = $this->documents->upload(
            $request->user(),
            $request->files(),
            $request->filled('subject_id') ? (int) $request->input('subject_id') : null,
        );

        return DocumentResource::collection($documents)
            ->additional(['message' => 'Upload received; extraction has been queued.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Document $document): DocumentResource
    {
        $this->authorize('view', $document);

        return new DocumentResource(
            $document->load(['subject', 'uploader', 'suggestedSubject', 'suggestedTopic'])
                ->loadCount('pages'),
        );
    }

    public function update(UpdateDocumentRequest $request, Document $document): DocumentResource
    {
        $this->authorize('update', $document);

        return new DocumentResource(
            $this->documents->rename($document, $request->string('title')->trim()->value(), $request->user())
                ->load(['subject']),
        );
    }

    public function destroy(Document $document): Response
    {
        $this->authorize('delete', $document);

        $this->documents->delete($document);

        return response()->noContent();
    }

    /**
     * The per-page extracted text.
     *
     * Separated from `show` because a 400-page document would otherwise make
     * every list-row detail fetch enormous; the SPA asks for pages only when it
     * actually opens the reader.
     */
    public function pages(Document $document): AnonymousResourceCollection
    {
        $this->authorize('view', $document);

        return DocumentPageResource::collection(
            $document->pages()->get(),
        );
    }

    /** The document's activity trail, newest first. */
    public function history(Document $document): AnonymousResourceCollection
    {
        $this->authorize('view', $document);

        return DocumentEventResource::collection(
            $document->events()->with('user')->get(),
        );
    }

    /**
     * Stream the PDF for in-browser preview.
     *
     * `inline` rather than `attachment`, so the browser renders it; the SPA
     * fetches this with credentials and shows the result in a viewer.
     */
    public function preview(Request $request, Document $document): StreamedResponse
    {
        $this->authorize('view', $document);

        return $this->stream($document, 'inline');
    }

    /** Stream the PDF as a download, under the name the reviewer uploaded. */
    public function download(Request $request, Document $document): StreamedResponse
    {
        $this->authorize('view', $document);

        return $this->stream($document, 'attachment');
    }

    /**
     * Both preview and download are the same read; only the disposition differs.
     * A document whose bytes are missing (a seeded provenance-only row) answers
     * 404 rather than an empty file, so the SPA can say so plainly.
     */
    private function stream(Document $document, string $disposition): StreamedResponse
    {
        abort_unless(
            filled($document->path) && Storage::disk(self::DISK)->exists($document->path),
            404,
            'This document has no stored file.',
        );

        return Storage::disk(self::DISK)->response(
            $document->path,
            $document->original_name ?? 'document.pdf',
            ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition],
        );
    }
}
