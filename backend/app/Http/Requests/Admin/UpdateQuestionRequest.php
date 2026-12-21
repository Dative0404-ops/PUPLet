<?php

namespace App\Http\Requests\Admin;

use App\Enums\BloomLevel;
use App\Enums\Difficulty;
use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A partial edit.
 *
 * Every field is `sometimes`, so the SPA can patch a single attribute — which is
 * what the row actions do when they move a question between authoring states.
 */
class UpdateQuestionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject_id' => ['sometimes', 'integer', 'exists:subjects,id'],
            'topic_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('topics', 'id')->where('subject_id', $this->subjectId()),
            ],
            'body' => ['sometimes', 'string', 'max:5000'],
            'options' => ['sometimes', 'array', 'size:4'],
            'options.*' => ['required', 'string', 'max:1000'],
            'correct_index' => ['sometimes', 'integer', 'between:0,3'],
            'explanation' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'difficulty' => ['sometimes', Rule::enum(Difficulty::class)],
            'bloom_level' => ['sometimes', 'nullable', Rule::enum(BloomLevel::class)],
            'source_document_id' => ['sometimes', 'nullable', 'integer', 'exists:documents,id'],
            'source_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'origin' => ['sometimes', Rule::enum(QuestionOrigin::class)],
            'status' => ['sometimes', Rule::in(QuestionStatus::assignableValues())],
        ];
    }

    /**
     * The subject the question will belong to once this request is applied.
     *
     * A topic is validated against the *new* subject when one is being set, and
     * against the question's current subject otherwise — so moving a question to
     * another subject cannot leave its topic stranded under the old one.
     */
    private function subjectId(): ?int
    {
        $subjectId = $this->input('subject_id');

        if ($subjectId !== null) {
            return (int) $subjectId;
        }

        $question = $this->route('question');

        return $question instanceof Question ? $question->subject_id : null;
    }
}
