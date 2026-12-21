<?php

namespace App\Http\Requests\Exam;

use App\Enums\Difficulty;
use App\Enums\SubjectCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Authors a practice blueprint.
 *
 * Only the configuration a candidate is allowed to choose lives here: the mode
 * is forced to practice by the service, and the blueprint can never be
 * published, so a candidate cannot mint a public mock board through this route.
 */
class StoreExamRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'timed' => ['sometimes', 'boolean'],
            // A duration only makes sense on a timed sitting, and a timed one
            // must have one, so the two fields are tied together here.
            'duration_minutes' => [
                'nullable',
                'integer',
                'min:1',
                'max:600',
                Rule::requiredIf(fn (): bool => $this->boolean('timed')),
            ],
            'area' => ['nullable', Rule::enum(SubjectCategory::class)],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'topic_id' => [
                'nullable',
                'integer',
                Rule::exists('topics', 'id')->where('subject_id', $this->input('subject_id')),
            ],
            'difficulty' => ['nullable', Rule::enum(Difficulty::class)],
            'question_count' => ['required', 'integer', 'min:1', 'max:200'],
            'passing_percentage' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
