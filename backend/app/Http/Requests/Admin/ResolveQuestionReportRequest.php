<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the note a moderator leaves when settling a report.
 *
 * The note is optional: a report can be resolved or dismissed without an
 * explanation, and the endpoint's own state machine records who settled it and
 * when regardless. When one is written, it is capped at the column's length.
 */
class ResolveQuestionReportRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'resolution_note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * The trimmed note, or null when none was given.
     *
     * A blank string is treated as no note, so the form clearing its textarea
     * does not store an empty explanation.
     */
    public function note(): ?string
    {
        $note = $this->validated()['resolution_note'] ?? null;

        return filled($note) ? trim((string) $note) : null;
    }
}
