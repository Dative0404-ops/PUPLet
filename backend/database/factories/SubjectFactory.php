<?php

namespace Database\Factories;

use App\Enums\SubjectCategory;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'code' => Str::upper(Str::slug($name, '-')),
            'name' => Str::title($name),
            'category' => SubjectCategory::Major,
            'description' => fake()->sentence(),
        ];
    }

    /** A General Education subject. */
    public function genEd(): static
    {
        return $this->state(fn (array $attributes) => [
            'category' => SubjectCategory::GenEd,
        ]);
    }

    /** A Professional Education subject. */
    public function profEd(): static
    {
        return $this->state(fn (array $attributes) => [
            'category' => SubjectCategory::ProfEd,
        ]);
    }

    /** A Major area subject — the default. */
    public function major(): static
    {
        return $this->state(fn (array $attributes) => [
            'category' => SubjectCategory::Major,
        ]);
    }
}
