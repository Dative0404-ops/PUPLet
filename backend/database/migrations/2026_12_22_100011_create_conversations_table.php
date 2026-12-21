<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One resumable study-assistant chat.
     *
     * History is kept on the server rather than in the browser, so a chat can be
     * closed and picked up later, and the assistant gets real multi-turn context
     * on every request. A conversation remembers the scope it was opened in —
     * a subject (or nothing for "all subjects") and, for summarisation, one
     * document — because retrieval is grounded on that scope.
     */
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            // The chat belongs to the student who opened it, so deleting the
            // account takes their chats with it.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // The retrieval scope: a subject, or nothing for "all subjects".
            // Deleting the source must not delete the chat, so it is nulled.
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            // The document a summary is about, if this chat was opened to
            // summarise one. Null for question/explanation chats.
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();

            // Shown in the chat list, taken from the first thing the student
            // asked. Null until the first message lands.
            $table->string('title')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
