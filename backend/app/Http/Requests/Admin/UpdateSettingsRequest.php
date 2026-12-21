<?php

namespace App\Http\Requests\Admin;

use App\Services\SettingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/**
 * Validates the settings screen's Save.
 *
 * The rules are built from `SettingService`'s own registry rather than written
 * by hand, so a setting's declared type and the rule that guards it can never
 * disagree — add a key there and it is validated here for free. Every field is
 * `sometimes`, so a caller may patch one setting without restating the rest.
 *
 * Setting keys are dotted (`exam.default_passing_percentage`), and a dot in a
 * rule key means "a path into a nested array" to Laravel. The screen sends each
 * key flat, so `prepareForValidation` mirrors the known ones into the nested
 * shape the validator resolves against; the keys themselves never change, and
 * `settings()` gives them back flat for the service to write.
 */
class UpdateSettingsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $input = $this->all();
        $nested = [];

        foreach (array_keys(app(SettingService::class)->definitions()) as $key) {
            if (array_key_exists($key, $input)) {
                Arr::set($nested, $key, $input[$key]);
            }
        }

        $this->merge($nested);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [];

        foreach (app(SettingService::class)->definitions() as $key => $definition) {
            $rules[$key] = match ($definition['type']) {
                'bool' => ['sometimes', 'boolean'],
                'int' => array_values(array_filter([
                    'sometimes',
                    'integer',
                    isset($definition['min']) ? 'min:'.$definition['min'] : null,
                    isset($definition['max']) ? 'max:'.$definition['max'] : null,
                ])),
                'float' => array_values(array_filter([
                    'sometimes',
                    'numeric',
                    isset($definition['min']) ? 'min:'.$definition['min'] : null,
                ])),
                default => ['sometimes', 'string', 'max:255'],
            };
        }

        return $rules;
    }

    /**
     * The validated settings back in their flat, dotted form.
     *
     * `validated()` hands them back nested (because that is how the rules were
     * resolved), so one `Arr::dot` returns the exact keys `SettingService` knows.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return Arr::dot($this->validated());
    }
}
