<?php

namespace App\Http\Requests;

use App\Models\Subject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared validation for creating and updating a subject. Subject names must
 * stay unique inside their LET coverage area.
 */
class SubjectRequest extends FormRequest
{
    /**
     * Access is already settled by the admin route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The validation rules for a submitted subject.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Area must be one of the known LET areas.
            'area' => ['required', Rule::in(array_keys(Subject::AREA_LABELS))],
            'name' => [
                // Required text, up to 120 characters, unique within the area.
                'required',
                'string',
                'max:120',
                Rule::unique('subjects', 'name')
                    ->where(fn ($query) => $query->where('area', $this->input('area')))
                    // Skip this row on update so a subject can keep its own name.
                    ->ignore($this->route('subject')?->id),
            ],
            // Optional position within the area.
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
