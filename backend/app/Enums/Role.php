<?php

namespace App\Enums;

/**
 * Account role. Backed by a string so the value is stable and readable in the
 * database, in JSON, and in tests.
 *
 * `role` is a privilege field: it is deliberately absent from `User::$fillable`
 * and is only ever written through the explicit methods on the model
 * (`changeRole`) or by the seeder.
 */
enum Role: string
{
    case Student = 'student';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Student => 'Student',
            self::Admin => 'Admin',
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
