<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What each AI call cost.
     *
     * Deliberately a pure ledger: one row per provider call, with the token
     * counts and the price the AI service computed from them. It is linked to
     * the batch it paid for, but the link is nullable and `nullOnDelete` — the
     * point of a ledger is that it survives the thing it recorded, so deleting a
     * document must not erase the record of what was spent drafting from it.
     */
    public function up(): void
    {
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_generation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32);
            $table->string('model', 64);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('total_tokens')->default(0);
            // USD, priced from the token counts at the rates the AI service
            // reports. Six decimal places, because a small call costs a fraction
            // of a cent.
            $table->decimal('cost_usd', 12, 6)->default(0);
            $table->timestamps();

            $table->index('question_generation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
    }
};
