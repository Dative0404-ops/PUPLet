<?php

namespace App\Http\Requests\Exam;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Closes a sitting.
 *
 * The answers are optional: a submit with no body simply stops the clock and
 * scores whatever the autosave has already stored, which is what the exam
 * screen does when its countdown reaches zero.
 */
class SubmitAttemptRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'answers' => ['sometimes', 'array'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.selected_index' => ['sometimes', 'nullable', 'integer', 'between:0,3'],
            'answers.*.flagged_for_review' => ['sometimes', 'boolean'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function answers(): array
    {
        return $this->validated('answers') ?? [];
    }
}
