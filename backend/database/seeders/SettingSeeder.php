<?php

namespace Database\Seeders;

use App\Services\SettingService;
use Illuminate\Database\Seeder;

/**
 * Writes down the settings the platform ships with.
 *
 * `settings` is a sparse override store: a key with no row falls back to the
 * default in `SettingService`. Seeding nothing would therefore be correct, but
 * the exam pass mark is written here explicitly so a fresh `migrate:fresh --seed`
 * demonstrates a populated settings screen — and, more usefully, pins the value
 * a deployment was installed with, so changing the code default later cannot
 * silently move a live instance's pass mark.
 */
class SettingSeeder extends Seeder
{
    public function run(): void
    {
        app(SettingService::class)->put([
            'exam.default_passing_percentage' => 75,
        ]);
    }
}
