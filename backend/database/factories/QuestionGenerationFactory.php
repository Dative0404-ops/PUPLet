<?php

namespace Database\Factories;

use App\Enums\QuestionGenerationStatus;
use App\Enums\QuestionType;
use App\Models\Document;
use App\Models\QuestionGeneration;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuestionGeneration>
 */
class QuestionGenerationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'subject_id' => Subject::factory(),
            // Optional by design — a batch can target a subject without a topic.
            'topic_id' => null,
            'page_from' => 1,
            'page_to' => fake()->numberBetween(1, 20),
            'count' => 5,
            'difficulty' => null,
            'question_type' => QuestionType::Standard,
            'bloom_level' => null,
            // Left to the caller: the requester is whoever asked for the batch.
            'requested_by' => null,
        ];
    }

    /**
     * `status` and its two satellite columns are a state machine, not plain
     * attributes: they are absent from `$fillable`, so every status goes through
     * `QuestionGeneration::setStatus()` after the row exists — the same reason
     * `DocumentFactory` uses `afterCreating()`.
     */
    public function queued(): static
    {
        return $this->afterCreating(
            fn (QuestionGeneration $generation) => $generation->setStatus(QuestionGenerationStatus::Queued)
        );
    }

    /** The provider call is in flight. */
    public function processing(): static
    {
        return $this->afterCreating(
            fn (QuestionGeneration $generation) => $generation->setStatus(QuestionGenerationStatus::Processing)
        );
    }

    /** Finished, with however many items it produced. */
    public function completed(int $generatedCount = 0): static
    {
        return $this->afterCreating(
            fn (QuestionGeneration $generation) => $generation->setStatus(
                QuestionGenerationStatus::Completed,
                generatedCount: $generatedCount,
            )
        );
    }

    /** Failed, with a reason recorded. */
    public function failed(string $reason = 'The AI service could not draft questions from these pages.'): static
    {
        return $this->afterCreating(
            fn (QuestionGeneration $generation) => $generation->setStatus(
                QuestionGenerationStatus::Failed,
                $reason,
            )
        );
    }

    /** A batch grounded on a particular document. */
    public function forDocument(Document $document): static
    {
        return $this->state(fn (array $attributes) => ['document_id' => $document->id]);
    }

    /** A batch filed against a subject and, optionally, one of its topics. */
    public function targeting(Subject $subject, ?Topic $topic = null): static
    {
        return $this->state(fn (array $attributes) => [
            'subject_id' => $subject->id,
            'topic_id' => $topic?->id,
        ]);
    }
}
