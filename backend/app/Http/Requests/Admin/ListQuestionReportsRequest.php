<?php

namespace App\Http\Requests\Admin;

use App\Enums\QuestionReportStatus;
use App\Enums\ReportReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the moderation queue's filter set.
 *
 * An unknown value is a 422 rather than a silently ignored parameter, the same
 * discipline the question list follows: a typo like `?reason=typoo` would
 * otherwise return the whole queue and look exactly like a broken filter.
 */
class ListQuestionReportsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'nullable', Rule::enum(QuestionReportStatus::class)],
            'reason' => ['sometimes', 'nullable', Rule::enum(ReportReason::class)],
            'escalated' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * The validated filters, with blanks dropped.
     *
     * `escalated` is kept even when false, because "off" is a real instruction
     * and only an absent filter means "no opinion" — hence `filled()` rather
     * than a bare `array_filter`.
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
