<?php

namespace App\Enums;

/**
 * Where a question report sits in the moderation queue.
 *
 * A state machine, like `QuestionStatus`: `status` is absent from
 * `QuestionReport::$fillable` and is written only through `setStatus()`, so the
 * resolution columns (`resolved_by`, `resolved_at`, `resolution_note`) can never
 * drift out of step with the state that gives them meaning.
 */
enum QuestionReportStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Resolved => 'Resolved',
            self::Dismissed => 'Dismissed',
        };
    }

    /**
     * Whether the report is still awaiting a moderator's attention.
     */
    public function isOpen(): bool
    {
        return $this === self::Open;
    }

    /**
     * Every backing value, for use in validation rules.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
