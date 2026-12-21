<?php

namespace App\Http\Requests\Exam;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The autosave payload: the choices and flags the candidate has changed.
 *
 * Nothing here identifies which attempt is being written to — that comes from
 * the route — and a question id that is not part of the attempt is ignored by
 * the service rather than rejected, so an autosave can never 422.
 */
class SaveAttemptAnswersRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'answers' => ['required', 'array'],
            'answers.*.question_id' => ['required', 'integer'],
            // `sometimes` + `nullable` lets a row carry only a flag change, or
            // clear a choice by sending null.
            'answers.*.selected_index' => ['sometimes', 'nullable', 'integer', 'between:0,3'],
            'answers.*.flagged_for_review' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The answer rows, ready for the service.
     *
     * `exists` is deliberately absent from `question_id`: the route already
     * scopes the write to one attempt, and the service ignores ids outside it,
     * so validating existence here would only add a query per row.
     *
     * @return list<array<string, mixed>>
     */
    public function answers(): array
    {
        return $this->validated('answers');
    }
}
