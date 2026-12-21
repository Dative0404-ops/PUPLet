<?php

namespace Database\Factories;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // A free-form key: the interesting keys are owned by
            // `SettingService`, and a test that wants one of those overrides the
            // key itself rather than relying on the faker.
            'key' => fake()->unique()->slug(2),
            'value' => (string) fake()->numberBetween(0, 100),
        ];
    }
}
