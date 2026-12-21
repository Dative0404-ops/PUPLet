<?php

namespace App\Enums;

/**
 * The kinds of entry a document's history can contain.
 *
 * Deliberately a closed vocabulary: the timeline renders an icon and a label per
 * type, so an unknown value would have nothing to draw.
 */
enum DocumentEventType: string
{
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    case Extracted = 'extracted';
    case Failed = 'failed';
    case Renamed = 'renamed';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded => 'Uploaded',
            self::Processing => 'Extraction started',
            self::Extracted => 'Extraction finished',
            self::Failed => 'Extraction failed',
            self::Renamed => 'Renamed',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
