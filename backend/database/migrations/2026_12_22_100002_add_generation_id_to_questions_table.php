<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Provenance for an AI-drafted item: which batch produced it.
     *
     * Nullable because hand-written items have no batch, and `nullOnDelete` so
     * that deleting a batch never deletes the questions a reviewer already kept
     * — the item outlives the process that drafted it.
     */
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('generation_id')->nullable()->after('origin')->constrained('question_generations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('generation_id');
        });
    }
};
