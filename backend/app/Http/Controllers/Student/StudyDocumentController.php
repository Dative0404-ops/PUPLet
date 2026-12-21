<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The one read a candidate has of a study document: the file itself.
 *
 * Citation chips point at a page of a document, and the chip can only open that
 * page if the browser can fetch the PDF. `preview` hands over the bytes inline,
 * under App\Policies\DocumentPolicy::view — which grants a student only a `ready`
 * document, so a chip never opens half-extracted material.
 */
class StudyDocumentController extends Controller
{
    /** Uploaded bytes live on the same private disk the admin preview reads. */
    private const DISK = 'local';

    public function preview(Document $document): StreamedResponse
    {
        $this->authorize('view', $document);

        abort_unless(
            filled($document->path) && Storage::disk(self::DISK)->exists($document->path),
            404,
            'This document has no stored file.',
        );

        return Storage::disk(self::DISK)->response(
            $document->path,
            $document->original_name ?? 'document.pdf',
            ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline'],
        );
    }
}
