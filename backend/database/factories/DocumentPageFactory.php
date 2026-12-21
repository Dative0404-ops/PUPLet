<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\DocumentPage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentPage>
 */
class DocumentPageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'page_number' => fake()->unique()->numberBetween(1, 500),
            'text' => fake()->paragraphs(3, true),
            'used_ocr' => false,
        ];
    }

    /** A scanned page that had to go through OCR. */
    public function ocr(): static
    {
        return $this->state(fn (array $attributes) => ['used_ocr' => true]);
    }

    /** A page neither the text layer nor OCR could read. */
    public function blank(): static
    {
        return $this->state(fn (array $attributes) => ['text' => null]);
    }
}
