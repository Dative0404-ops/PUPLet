<?php

namespace App\Enums;

/**
 * The lifecycle of an exam attempt.
 *
 * An attempt is only ever edited while `in_progress`; `submitted` means the
 * candidate (or the timer) closed it, and `expired` records that the server's
 * clock — not the client — ended it. Both finished states are scored, and the
 * distinction is kept so a results page can say which happened.
 */
enum AttemptStatus: string
{
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'In progress',
            self::Submitted => 'Submitted',
            self::Expired => 'Timed out',
        };
    }

    /** A finished attempt can no longer be answered, only reviewed. */
    public function isFinished(): bool
    {
        return $this !== self::InProgress;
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
