<?php

namespace Database\Factories;

use App\Enums\DocumentEventType;
use App\Models\Document;
use App\Models\DocumentEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentEvent>
 */
class DocumentEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'type' => DocumentEventType::Uploaded,
            'message' => null,
            'user_id' => null,
        ];
    }

    public function ofType(DocumentEventType $type, ?string $message = null): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => $type,
            'message' => $message,
        ]);
    }
}
