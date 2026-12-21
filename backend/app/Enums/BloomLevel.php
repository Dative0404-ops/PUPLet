<?php

namespace App\Enums;

/**
 * Bloom's revised taxonomy level, used to keep an exam paper balanced across
 * lower- and higher-order thinking. Optional on a question: a draft may be
 * written before anyone classifies it.
 */
enum BloomLevel: string
{
    case Remember = 'remember';
    case Understand = 'understand';
    case Apply = 'apply';
    case Analyze = 'analyze';
    case Evaluate = 'evaluate';
    case Create = 'create';

    public function label(): string
    {
        return match ($this) {
            self::Remember => 'Remember',
            self::Understand => 'Understand',
            self::Apply => 'Apply',
            self::Analyze => 'Analyze',
            self::Evaluate => 'Evaluate',
            self::Create => 'Create',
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
