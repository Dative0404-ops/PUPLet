<?php

namespace App\Http\Requests\Exam;

use App\Enums\ExamMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the exam catalogue's filter set.
 *
 * Mirrors the admin list: an unknown value is a 422 rather than a silently
 * ignored parameter, so a typo cannot masquerade as a working filter.
 */
class ListExamsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['sometimes', 'nullable', Rule::enum(ExamMode::class)],
        ];
    }

    /**
     * The validated filters, with blanks dropped.
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return array_filter(
            $this->validated(),
            static fn (mixed $value): bool => filled($value),
        );
    }
}
