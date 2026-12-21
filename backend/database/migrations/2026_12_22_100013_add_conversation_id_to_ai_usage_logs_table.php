<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Link a ledger row to the chat that paid for it.
     *
     * A study-assistant turn makes up to two provider calls — the retrieval
     * embedding and the grounded answer — and records them the same way drafting
     * and review do: one row per call in `ai_usage_logs`. The link mirrors
     * `question_verification_id` exactly, including `nullOnDelete`, so the record
     * of what was spent outlives the chat it recorded.
     */
    public function up(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();

            $table->index('conversation_id');
        });
    }

    public function down(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conversation_id');
        });
    }
};
