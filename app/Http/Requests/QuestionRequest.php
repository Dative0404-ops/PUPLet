<?php

namespace App\Http\Requests;

use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared validation for creating and updating a question. Used by both
 * Admin\QuestionController::store and ::update so the rules live in one place.
 */
class QuestionRequest extends FormRequest
{
    /**
     * Access is already settled by the admin route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The validation rules for a submitted question.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The topic must exist.
            'topic_id' => ['required', 'integer', 'exists:topics,id'],
            // Question text, up to 2000 characters.
            'prompt' => ['required', 'string', 'max:2000'],
            // Between 2 and 6 answer choices.
            'options' => ['required', 'array', 'min:2', 'max:6'],
            // A single choice may be blank; blank rows are dropped further down.
            'options.*' => ['nullable', 'string', 'max:1000'],
            // Index of the correct choice.
            'correct_option' => ['required', 'integer', 'min:0'],
            'explanation' => ['nullable', 'string', 'max:2000'],
            'reference' => ['nullable', 'string', 'max:500'],
            'source' => ['nullable', 'string', 'max:150'],
            // Must be a known question status.
            'status' => ['required', Rule::in(array_keys(Question::STATUS_LABELS))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
