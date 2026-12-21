<?php

namespace App\Http\Requests\Study;

use App\Enums\ChatMode;
use App\Enums\DocumentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates one turn of a study-assistant chat.
 *
 * The scope is the student's picker: `subject_id` narrows retrieval to a subject
 * (null searches every ready document), and `document_id` names the document a
 * summary is about — required for that mode, because a summary of nothing is not
 * a request the assistant can honour, and constrained to a `ready` document
 * because anything else has no retrievable text yet.
 */
class ChatRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['nullable', Rule::enum(ChatMode::class)],
            'message' => ['required', 'string', 'min:1', 'max:2000'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'document_id' => [
                'nullable',
                'integer',
                Rule::exists('documents', 'id')->where('status', DocumentStatus::Ready->value),
                'required_if:mode,summarize',
            ],
            // A named chat is continued; an omitted one is opened fresh.
            'conversation_id' => ['nullable', 'integer', 'exists:conversations,id'],
        ];
    }

    /** The behaviour this turn asks for, defaulting to a grounded answer. */
    public function mode(): ChatMode
    {
        $mode = $this->input('mode');

        return is_string($mode) ? ChatMode::from($mode) : ChatMode::Answer;
    }
}
