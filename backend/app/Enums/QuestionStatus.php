<?php

namespace App\Enums;

/**
 * The editorial state of a question.
 *
 * This is NOT a plain attribute: `status` decides whether the two audit columns
 * (`verified_by`, `verified_at`) and `archived_at` are meaningful, so it is not
 * mass assignable. Every change goes through `Question::setReviewStatus()`,
 * which keeps the four columns in step — see the model.
 */
enum QuestionStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Pending => 'Pending',
            self::Verified => 'Verified',
            self::Rejected => 'Rejected',
            self::Archived => 'Archived',
        };
    }

    /**
     * The states a question may be *authored* into. `verified` claims a named
     * reviewer and `archived` claims an archive timestamp, so neither can be
     * requested directly — they are the result of the `verify` and `archive`
     * endpoints.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return [self::Draft, self::Pending, self::Rejected];
    }

    /**
     * The authoring states, as backing values, for validation rules.
     *
     * @return list<string>
     */
    public static function assignableValues(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::assignable());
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
