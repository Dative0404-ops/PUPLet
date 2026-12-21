<?php

namespace App\Enums;

/**
 * Where a document is in the extraction pipeline.
 *
 * Like `QuestionStatus`, this is NOT a plain attribute: the state decides
 * whether `failure_reason` is meaningful and which job is in flight, so it is
 * absent from `$fillable` and every change goes through
 * `Document::setStatus()` — see the model.
 */
enum DocumentStatus: string
{
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded => 'Uploaded',
            self::Processing => 'Processing',
            self::Ready => 'Ready',
            self::Failed => 'Failed',
        };
    }

    /**
     * The states the pipeline can still move through. Used by the list filter
     * and by the SPA's status badges.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
