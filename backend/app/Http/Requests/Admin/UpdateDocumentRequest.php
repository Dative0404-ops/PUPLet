<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a rename.
 *
 * Only `title` moves. `original_name` and `path` describe where the file came
 * from and where it is, so a rename must not rewrite either.
 */
class UpdateDocumentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
        ];
    }
}
