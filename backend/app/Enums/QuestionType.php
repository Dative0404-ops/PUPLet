<?php

namespace App\Enums;

/**
 * How a generated item is phrased.
 *
 * Not stored on the question itself — it is a directive to the generator rather
 * than a property of the finished item — but kept as an enum so the column and
 * the validation rule share one vocabulary, the same way `Difficulty` does.
 */
enum QuestionType: string
{
    case Standard = 'standard';
    case ScenarioBased = 'scenario_based';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'Standard',
            self::ScenarioBased => 'Scenario-based',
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
