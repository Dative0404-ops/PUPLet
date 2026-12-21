<?php

namespace App\Http\Requests\Admin;

use App\Enums\BloomLevel;
use App\Enums\Difficulty;
use App\Enums\QuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a request to draft a batch of AI questions.
 *
 * `subject_id` is required rather than optional: the drafted items are
 * questions, a question cannot exist without a subject, and asking for one up
 * front means the batch never has to be rejected half-written for lack of one.
 */
class GenerateQuestionsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'document_id' => ['required', 'integer', 'exists:documents,id'],
            // The inclusive page window the drafting is grounded on.
            'page_from' => ['required', 'integer', 'min:1'],
            'page_to' => ['required', 'integer', 'min:1', 'gte:page_from'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            // The topic has to live under the chosen subject, or the batch would
            // claim items belong to a topic its subject never had.
            'topic_id' => [
                'nullable',
                'integer',
                Rule::exists('topics', 'id')->where('subject_id', $this->input('subject_id')),
            ],
            'count' => ['required', 'integer', 'min:1', 'max:20'],
            'difficulty' => ['nullable', Rule::enum(Difficulty::class)],
            'question_type' => ['required', Rule::enum(QuestionType::class)],
            'bloom_level' => ['nullable', Rule::enum(BloomLevel::class)],
        ];
    }
}
