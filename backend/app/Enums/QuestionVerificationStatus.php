<?php

namespace App\Enums;

/**
 * Where an AI review of a question is in the verification pipeline.
 *
 * The mirror of `QuestionGenerationStatus`: the state decides whether the
 * verdict columns are meaningful, so it is absent from `$fillable` and every
 * change goes through `QuestionVerification::setStatus()` — see the model.
 */
enum QuestionVerificationStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Processing => 'Reviewing',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
        };
    }

    /** A finished review: the SPA can stop polling and show the verdict. */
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
