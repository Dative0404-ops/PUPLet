<?php

use App\Enums\DocumentEventType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A document's activity trail.
     *
     * `status` says where a document is now; this table says how it got there —
     * uploaded, extraction started, extraction finished, extraction failed,
     * renamed. Append-only, so the history reads top to bottom and nothing has
     * to be reconstructed from timestamps.
     */
    public function up(): void
    {
        Schema::create('document_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32)->default(DocumentEventType::Uploaded->value);
            $table->string('message', 500)->nullable();
            // Who caused it, when a person did. Null for pipeline events.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['document_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_events');
    }
};
