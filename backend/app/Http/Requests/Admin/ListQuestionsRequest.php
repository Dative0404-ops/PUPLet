<?php

namespace App\Http\Requests\Admin;

use App\Enums\Difficulty;
use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the admin question list's filter set.
 *
 * An unknown filter value is a 422 rather than a silently ignored parameter: a
 * typo like `?difficulty=easyy` would otherwise return the whole bank and look
 * exactly like a broken filter.
 */
class ListQuestionsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject' => ['sometimes', 'nullable', 'integer', 'exists:subjects,id'],
            'topic' => ['sometimes', 'nullable', 'integer', 'exists:topics,id'],
            'difficulty' => ['sometimes', 'nullable', Rule::enum(Difficulty::class)],
            'status' => ['sometimes', 'nullable', Rule::enum(QuestionStatus::class)],
            'origin' => ['sometimes', 'nullable', Rule::enum(QuestionOrigin::class)],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * The validated filters, with blanks dropped.
     *
     * The SPA resets a filter by clearing it, which arrives as an empty string;
     * dropping those here keeps "no filter" and "empty filter" the same thing to
     * the service, so the query never has to special-case either.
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
