<?php

namespace App\Enums;

/**
 * What the study assistant was asked to do with a turn.
 *
 * Not a stored state like `DocumentStatus` — a mode is a property of one
 * request, carried to the AI service and echoed back on the answer it produced
 * (`ConversationMessage::mode`). The three values are the three behaviours the
 * assistant offers: answer a question from the sources, explain a concept, or
 * summarise a whole document.
 */
enum ChatMode: string
{
    case Answer = 'answer';
    case Explain = 'explain';
    case Summarize = 'summarize';

    public function label(): string
    {
        return match ($this) {
            self::Answer => 'Question',
            self::Explain => 'Explanation',
            self::Summarize => 'Summary',
        };
    }

    /**
     * Every backing value, for use in validation rules.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $mode): string => $mode->value, self::cases());
    }
}
