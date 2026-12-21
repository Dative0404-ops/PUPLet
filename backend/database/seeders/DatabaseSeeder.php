<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * The two demo accounts are the ones the README documents. Both are created
     * verified so they can be signed into immediately; the admin role is applied
     * through `changeRole()` because `role` is not mass assignable.
     *
     * Order matters: the question bank cites documents and belongs to subjects,
     * and both the documents and the questions attribute an uploader or reviewer,
     * so the accounts have to exist first.
     */
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@pup.edu.ph'],
            [
                'name' => 'Prof. Maria Santos',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ],
        );

        if (! $admin->isAdmin()) {
            $admin->changeRole(Role::Admin);
        }

        $student = User::firstOrCreate(
            ['email' => 'student@pup.edu.ph'],
            [
                'name' => 'Juan Dela Cruz',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ],
        );

        if ($student->role !== Role::Student) {
            $student->changeRole(Role::Student);
        }

        $this->call([
            SettingSeeder::class,
            SubjectSeeder::class,
            TopicSeeder::class,
            DocumentSeeder::class,
            DocumentPageSeeder::class,
            QuestionSeeder::class,
            QuestionReportSeeder::class,
            ExamSeeder::class,
            StudyGoalSeeder::class,
        ]);
    }
}
