<?php

namespace App\Http\Requests\Admin;

use App\Enums\BloomLevel;
use App\Enums\Difficulty;
use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuestionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            // The topic has to live under the chosen subject, or the taxonomy
            // ends up claiming an item belongs to a topic its subject never had.
            'topic_id' => [
                'nullable',
                'integer',
                Rule::exists('topics', 'id')->where('subject_id', $this->input('subject_id')),
            ],
            'body' => ['required', 'string', 'max:5000'],
            'options' => ['required', 'array', 'size:4'],
            'options.*' => ['required', 'string', 'max:1000'],
            // `options` is exactly four long, so the only valid answers are 0-3.
            'correct_index' => ['required', 'integer', 'between:0,3'],
            'explanation' => ['nullable', 'string', 'max:5000'],
            'difficulty' => ['required', Rule::enum(Difficulty::class)],
            'bloom_level' => ['nullable', Rule::enum(BloomLevel::class)],
            'source_document_id' => ['nullable', 'integer', 'exists:documents,id'],
            'source_page' => ['nullable', 'integer', 'min:1'],
            'origin' => ['sometimes', Rule::enum(QuestionOrigin::class)],
            // Only the authoring states may be requested. `verified` and
            // `archived` claim a reviewer or an archive timestamp, so they are
            // reachable only through their own endpoints.
            'status' => ['sometimes', Rule::in(QuestionStatus::assignableValues())],
        ];
    }
}
