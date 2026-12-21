<?php

namespace Database\Factories;

use App\Enums\QuestionReportStatus;
use App\Enums\ReportReason;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuestionReport>
 */
class QuestionReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'question_id' => Question::factory(),
            // Anonymous by default: the seeder files reports with no reporter,
            // and a test that wants a name passes one.
            'reported_by' => null,
            'reason' => fake()->randomElement(ReportReason::values()),
            'detail' => fake()->sentence(),
        ];
    }

    /** The reporter is a real account. */
    public function reportedBy(User $user): static
    {
        return $this->state(fn (array $attributes): array => ['reported_by' => $user->id]);
    }

    /**
     * Already settled. `status` is a state machine, absent from `$fillable`, so
     * the state has to be written through `setStatus()` after the row exists —
     * the same reason `DocumentFactory` uses `afterCreating()`.
     */
    public function resolved(): static
    {
        return $this->afterCreating(
            fn (QuestionReport $report) => $report->setStatus(QuestionReportStatus::Resolved, null, 'Handled.')
        );
    }

    /** Closed without action. */
    public function dismissed(): static
    {
        return $this->afterCreating(
            fn (QuestionReport $report) => $report->setStatus(QuestionReportStatus::Dismissed, null, 'Not reproducible.')
        );
    }
}
