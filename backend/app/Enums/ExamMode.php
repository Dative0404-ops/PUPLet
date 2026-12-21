<?php

namespace App\Enums;

/**
 * What a sitting of an exam is for.
 *
 * `practice` is an untimed drill the candidate configures themselves;
 * `mock_board` is a curated, exam-like sitting published by a reviewer. The
 * other dimensions the brief calls "modes" — timed/untimed, topic-, difficulty-
 * and area-scoped — are configuration columns on the exam itself, not cases
 * here, because they combine (a timed, topic-based drill is both).
 */
enum ExamMode: string
{
    case Practice = 'practice';
    case MockBoard = 'mock_board';

    public function label(): string
    {
        return match ($this) {
            self::Practice => 'Practice',
            self::MockBoard => 'Mock Board Exam',
        };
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
