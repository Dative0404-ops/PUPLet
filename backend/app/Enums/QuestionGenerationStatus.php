<?php

namespace App\Enums;

/**
 * Where a generation batch is in the drafting pipeline.
 *
 * Like `DocumentStatus`, this is NOT a plain attribute: the state decides
 * whether `failure_reason` and `generated_count` are meaningful, so it is absent
 * from `$fillable` and every change goes through
 * `QuestionGeneration::setStatus()` — see the model.
 */
enum QuestionGenerationStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Processing => 'Drafting',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
        };
    }

    /** A finished run: the SPA can stop polling and show the preview. */
    public function isTerminal(): bool
    {
        return $this === self::Completed || $this === self::Failed;
    }

    /**
     * Every backing value, for use in validation rules.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
