<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a batch upload.
 *
 * PDFs only, with a size ceiling: the AI service parses whatever arrives, and an
 * unbounded upload is the easiest way to take it down. `files` is an array so
 * the dropzone can send a whole selection in one request — the service fans it
 * out into one document per file.
 *
 * `subject_id` is optional. Filing a document under a subject is useful, but a
 * reviewer who is uploading a stack before sorting them should not be blocked on
 * a choice they have not made yet — and the extractor offers a suggestion once
 * the text is in.
 */
class StoreDocumentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', 'file', 'mimes:pdf', 'max:51200'],
            'subject_id' => ['sometimes', 'nullable', 'integer', 'exists:subjects,id'],
        ];
    }

    /**
     * @return list<\Illuminate\Http\UploadedFile>
     */
    public function files(): array
    {
        /** @var list<\Illuminate\Http\UploadedFile> $files */
        $files = $this->file('files', []);

        return array_values($files);
    }
}
