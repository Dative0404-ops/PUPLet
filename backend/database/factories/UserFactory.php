<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * An administrator.
     *
     * `role` is not mass assignable by design, so it cannot be passed as a
     * factory attribute — `new $model($attributes)` goes through `fill()` and
     * would silently drop it. It therefore has to be written through the model's
     * own privilege method, after the row exists.
     */
    public function admin(): static
    {
        return $this->afterCreating(fn (User $user) => $user->changeRole(Role::Admin));
    }

    /** A suspended account. */
    public function suspended(): static
    {
        return $this->afterCreating(fn (User $user) => $user->suspend());
    }
}
