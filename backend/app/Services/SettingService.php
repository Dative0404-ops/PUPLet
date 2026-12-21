<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The platform's editable settings.
 *
 * This class owns the registry of settings — every key, its type, its default
 * and the copy that describes it — while the `settings` table stores only the
 * values an administrator has actually changed. That split is deliberate: a new
 * setting is added by editing this one array, not by shipping a migration and a
 * back-fill, and a default can be corrected in code without a data change.
 *
 * Reads are cached forever and the cache is dropped on every write, so a request
 * that consults a setting several times (a middleware, then the controller that
 * used it) pays for one query, and no caller ever reads a stale value.
 */
class SettingService
{
    private const CACHE_KEY = 'settings.overrides';

    /**
     * Every setting the platform exposes.
     *
     * `type` decides both the validation rule the update endpoint applies and the
     * cast `get()` returns, so the two can never disagree. `group` is only for
     * the settings screen, which renders one card per group.
     *
     * @var array<string, array{
     *     type: 'bool'|'int'|'float'|'string',
     *     default: mixed,
     *     group: string,
     *     label: string,
     *     description: string,
     *     min?: int|float,
     *     max?: int|float
     * }>
     */
    private const DEFINITIONS = [
        'registration.enabled' => [
            'type' => 'bool',
            'default' => true,
            'group' => 'Access',
            'label' => 'Open registration',
            'description' => 'When switched off, POST /auth/register refuses new accounts and no one else can sign up.',
        ],
        'exam.default_passing_percentage' => [
            'type' => 'int',
            'default' => 75,
            'group' => 'Exams',
            'label' => 'Default pass mark (%)',
            'description' => 'Applied to a new practice blueprint when the candidate does not choose a pass mark of their own.',
            'min' => 1,
            'max' => 100,
        ],
        'ai.monthly_cost_cap_usd' => [
            'type' => 'float',
            'default' => 0,
            'group' => 'AI',
            'label' => 'Monthly AI spend cap (USD)',
            'description' => 'Above zero, AI generation, verification and chat are refused once the month-to-date spend reaches this figure. Zero means uncapped.',
            'min' => 0,
        ],
        'reports.escalation_threshold' => [
            'type' => 'int',
            'default' => 3,
            'group' => 'Moderation',
            'label' => 'Flag escalation threshold',
            'description' => 'A question with at least this many open reports is flagged as escalated in the moderation queue.',
            'min' => 1,
        ],
    ];

    /**
     * Every setting, with its current value alongside its metadata — the payload
     * the settings screen renders.
     *
     * @return list<array{key: string, label: string, description: string, group: string, type: string, value: mixed, default: mixed}>
     */
    public function all(): array
    {
        return array_map(
            fn (string $key, array $definition): array => [
                'key' => $key,
                'label' => $definition['label'],
                'description' => $definition['description'],
                'group' => $definition['group'],
                'type' => $definition['type'],
                'value' => $this->get($key),
                'default' => $definition['default'],
            ],
            array_keys(self::DEFINITIONS),
            array_values(self::DEFINITIONS),
        );
    }

    /**
     * The registry itself, for the update endpoint to build its rules from.
     *
     * @return array<string, array{type: string, default: mixed, group: string, label: string, description: string, min?: int|float, max?: int|float}>
     */
    public function definitions(): array
    {
        return self::DEFINITIONS;
    }

    public function isDefined(string $key): bool
    {
        return array_key_exists($key, self::DEFINITIONS);
    }

    /**
     * The current value of one setting, cast to its declared type.
     */
    public function get(string $key): mixed
    {
        $definition = self::DEFINITIONS[$key] ?? null;

        if ($definition === null) {
            return null;
        }

        $stored = $this->stored();

        // `array_key_exists`, not `??`: a stored empty string is a value, and
        // only a missing row falls through to the default.
        $raw = array_key_exists($key, $stored) ? $stored[$key] : $definition['default'];

        return $this->cast($raw, $definition['type']);
    }

    /**
     * Change any subset of the known settings in one write.
     *
     * Unknown keys are ignored rather than written blindly, so the table can
     * never accumulate rows no code reads. The whole set is written inside one
     * transaction, so the screen's Save either lands or does not.
     *
     * @param  array<string, mixed>  $values
     */
    public function put(array $values): void
    {
        DB::transaction(function () use ($values): void {
            foreach ($values as $key => $value) {
                if (! $this->isDefined($key)) {
                    continue;
                }

                Setting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $this->serialize($value, $this->type($key))],
                );
            }
        });

        $this->forget();
    }

    public function type(string $key): string
    {
        return self::DEFINITIONS[$key]['type'] ?? 'string';
    }

    /**
     * The stored overrides, keyed by setting key, read once per cache lifetime.
     *
     * @return array<string, string|null>
     */
    private function stored(): array
    {
        return Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => Setting::query()->pluck('value', 'key')->all(),
        );
    }

    private function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * A stored string back into the type its definition declares. Booleans are
     * written as `1`/`0`, so `FILTER_VALIDATE_BOOLEAN` reads them back exactly.
     */
    private function cast(mixed $raw, string $type): mixed
    {
        return match ($type) {
            'bool' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            'int' => (int) $raw,
            'float' => (float) $raw,
            default => (string) $raw,
        };
    }

    /**
     * The inverse of `cast()`: the type is decided here, not by the caller, so a
     * value can never be stored in a shape `get()` cannot read back.
     */
    private function serialize(mixed $value, string $type): string
    {
        return match ($type) {
            'bool' => $value ? '1' : '0',
            default => (string) $value,
        };
    }
}
