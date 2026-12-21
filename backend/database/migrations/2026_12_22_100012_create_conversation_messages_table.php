<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The turns of a study-assistant chat.
     *
     * One row per turn, in order. A user turn is the question; an assistant turn
     * is the answer, and carries the citations it was grounded on as JSON so the
     * chips can be re-rendered when a chat is reopened. `mode` records which
     * assistant behaviour produced the answer (answer/explain/summarize), and is
     * null on user turns.
     */
    public function up(): void
    {
        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            // user|assistant.
            $table->string('role', 16);
            // answer|explain|summarize, on assistant turns only.
            $table->string('mode', 16)->nullable();
            $table->text('content');
            // The citations an answer was grounded on: [{chunk_id, document_id,
            // document_title, page_number, excerpt, similarity}, ...]. Null on
            // user turns and on any answer that found nothing.
            $table->json('sources')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_messages');
    }
};
