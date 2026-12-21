<?php

namespace App\Enums;

/**
 * Why a question was flagged.
 *
 * The vocabulary is closed and stored as a stable string so the moderation queue
 * can filter on it and the counts stay meaningful over time, the same way every
 * other state in the project is stored.
 */
enum ReportReason: string
{
    case IncorrectAnswer = 'incorrect_answer';
    case Ambiguous = 'ambiguous';
    case Typo = 'typo';
    case Duplicate = 'duplicate';
    case OffSyllabus = 'off_syllabus';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::IncorrectAnswer => 'Incorrect answer key',
            self::Ambiguous => 'Ambiguous or unclear',
            self::Typo => 'Typo or formatting',
            self::Duplicate => 'Duplicate question',
            self::OffSyllabus => 'Off the LET syllabus',
            self::Other => 'Other',
        };
    }

    /**
     * Every backing value, for use in validation rules.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $reason): string => $reason->value, self::cases());
    }
}
