<?php

namespace App\Http\Requests\StudyGoal;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Updates a candidate's weekly study targets.
 *
 * Every field is optional — a goal can be adjusted one target at a time — and the
 * bounds are the ones the columns can hold, so a target can never overflow them.
 * `user_id` is deliberately absent: the goal always belongs to the caller, and
 * that is set from the session, not from the request.
 */
class UpdateStudyGoalRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'weekly_exams' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'weekly_minutes' => ['sometimes', 'integer', 'min:15', 'max:2400'],
            'target_readiness' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
