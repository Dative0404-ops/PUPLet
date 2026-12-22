<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared validation for creating and updating a topic. Topic names must stay
 * unique inside their parent subject.
 */
class TopicRequest extends FormRequest
{
    /**
     * Access is already settled by the admin route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The validation rules for a submitted topic.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The parent subject must exist in the subjects table.
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'name' => [
                // Required text, up to 120 characters, unique within the subject.
                'required',
                'string',
                'max:120',
                Rule::unique('topics', 'name')
                    ->where(fn ($query) => $query->where('subject_id', $this->input('subject_id')))
                    // Skip this row on update so a topic can keep its own name.
                    ->ignore($this->route('topic')?->id),
            ],
            // Optional position within the subject.
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
