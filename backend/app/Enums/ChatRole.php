<?php

namespace App\Enums;

/**
 * Who spoke a turn in a study-assistant chat.
 *
 * `user` is the candidate's message; `assistant` is the grounded reply, and is
 * the only kind that carries citations. The vocabulary is deliberately the one
 * the AI service's chat contract uses (`role` on every message it receives), so
 * a stored turn can be replayed to it without translation.
 */
enum ChatRole: string
{
    case User = 'user';
    case Assistant = 'assistant';

    public function label(): string
    {
        return match ($this) {
            self::User => 'You',
            self::Assistant => 'Assistant',
        };
    }

    /**
     * Every backing value, for use in validation rules.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
