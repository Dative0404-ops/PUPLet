<?php

namespace App\Enums;

/**
 * Question difficulty.
 *
 * Backed by a string, matching `Role`: the value is stable and readable in the
 * database, in JSON, and in tests. The column is NOT NULL and indexed, and
 * `Rule::enum(Difficulty::class)` rejects anything else at the edge, so the
 * three cases below are the only values that can exist.
 */
enum Difficulty: string
{
    case Easy = 'easy';
    case Medium = 'medium';
    case Hard = 'hard';

    public function label(): string
    {
        return match ($this) {
            self::Easy => 'Easy',
            self::Medium => 'Medium',
            self::Hard => 'Hard',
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
