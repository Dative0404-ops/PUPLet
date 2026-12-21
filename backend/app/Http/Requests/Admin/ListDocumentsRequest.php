<?php

namespace App\Http\Requests\Admin;

use App\Enums\DocumentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the admin document list's filter set.
 *
 * An unknown filter value is a 422 rather than a silently ignored parameter: a
 * typo like `?status=redy` would otherwise return the whole library and look
 * exactly like a broken filter.
 */
class ListDocumentsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject' => ['sometimes', 'nullable', 'integer', 'exists:subjects,id'],
            'status' => ['sometimes', 'nullable', Rule::enum(DocumentStatus::class)],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * The validated filters, with blanks dropped — same contract as
     * `ListQuestionsRequest::filters()`.
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $filters = $this->validated();
        unset($filters['page']);

        return array_filter($filters, static fn (mixed $value): bool => filled($value));
    }
}
