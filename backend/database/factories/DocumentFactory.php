<?php

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = Str::title(fake()->words(3, true));

        return [
            'title' => $title,
            'subject_id' => Subject::factory(),
            'original_name' => Str::slug($title).'.pdf',
            'path' => 'documents/'.Str::uuid().'.pdf',
            'description' => fake()->sentence(),
            'url' => null,
            'page_count' => fake()->numberBetween(20, 400),
            // Left to the caller: the uploader is whoever uploaded it.
            'uploaded_by' => null,
            // A suggestion is advice, so it defaults to nothing.
            'suggested_subject_id' => null,
            'suggested_topic_id' => null,
        ];
    }

    /**
     * Just uploaded — the pipeline has not run yet. This is the model default,
     * written as a state so a test can be explicit about the starting point.
     *
     * `status` is a state machine, not an attribute: it is absent from
     * `$fillable`, so every status goes through `Document::setStatus()` after the
     * row exists — the same reason `QuestionFactory` uses `afterCreating()`.
     */
    public function uploaded(): static
    {
        return $this->afterCreating(
            fn (Document $document) => $document->setStatus(DocumentStatus::Uploaded)
        );
    }

    /** Waiting on the AI service. */
    public function processing(): static
    {
        return $this->afterCreating(
            fn (Document $document) => $document->setStatus(DocumentStatus::Processing)
        );
    }

    /** Extraction finished; per-page text is available. */
    public function ready(): static
    {
        return $this->afterCreating(
            fn (Document $document) => $document->setStatus(DocumentStatus::Ready)
        );
    }

    /** Extraction failed, with a reason recorded. */
    public function failed(string $reason = 'The AI service could not read this file.'): static
    {
        return $this->afterCreating(
            fn (Document $document) => $document->setStatus(DocumentStatus::Failed, $reason)
        );
    }

    /** A document filed against a particular subject. */
    public function forSubject(Subject $subject): static
    {
        return $this->state(fn (array $attributes) => ['subject_id' => $subject->id]);
    }

    /** With a subject/topic the extractor is offering as a suggestion. */
    public function suggesting(Subject $subject, ?Topic $topic = null): static
    {
        return $this->state(fn (array $attributes) => [
            'suggested_subject_id' => $subject->id,
            'suggested_topic_id' => $topic?->id,
        ]);
    }
}
