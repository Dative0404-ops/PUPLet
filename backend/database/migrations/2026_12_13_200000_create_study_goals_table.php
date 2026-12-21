<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One candidate's study goal — the targets the dashboard measures them against.
     *
     * A goal is a singleton per candidate: `user_id` is unique, so a reviewer has
     * exactly one set of weekly targets and there is no "which goal is current"
     * question to answer. The three targets are counts, not derived values, so
     * they are plain columns; everything the dashboard charts against them is
     * computed live from the attempt history.
     */
    public function up(): void
    {
        Schema::create('study_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            // Sittings the candidate means to finish each week.
            $table->unsignedSmallInteger('weekly_exams')->default(3);
            // Minutes of reviewing each week.
            $table->unsignedSmallInteger('weekly_minutes')->default(180);
            // The readiness score they are working towards, as a percentage.
            $table->unsignedTinyInteger('target_readiness')->default(75);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_goals');
    }
};
