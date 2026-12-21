<?php

namespace App\Enums;

/**
 * Which part of the LET a subject belongs to.
 *
 * The LET is sat in three parts, and a reviewer studies for them separately:
 * the two general parts everyone takes (GenEd, ProfEd) and the major the
 * candidate is specialising in.
 */
enum SubjectCategory: string
{
    case GenEd = 'gen_ed';
    case ProfEd = 'prof_ed';
    case Major = 'major';

    public function label(): string
    {
        return match ($this) {
            self::GenEd => 'General Education',
            self::ProfEd => 'Professional Education',
            self::Major => 'Major Area',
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
