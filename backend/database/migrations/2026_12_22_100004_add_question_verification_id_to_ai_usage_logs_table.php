<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Link a ledger row to the review it paid for.
     *
     * A verification makes up to two provider calls — the judgement and the
     * embedding — but records them the same way drafting does: one row per call
     * in `ai_usage_logs`. The link mirrors `question_generation_id` exactly,
     * including the `nullOnDelete`, so the record of what was spent outlives the
     * review it recorded.
     */
    public function up(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->foreignId('question_verification_id')->nullable()->constrained()->nullOnDelete();

            $table->index('question_verification_id');
        });
    }

    public function down(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('question_verification_id');
        });
    }
};
