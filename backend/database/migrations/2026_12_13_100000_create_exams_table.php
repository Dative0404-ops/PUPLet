<?php

use App\Enums\ExamMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An exam definition.
     *
     * A row here is a *blueprint*: it says which questions to draw (the scope
     * columns), how many, whether the sitting is timed, and how it is scored.
     * The questions themselves are chosen — and randomized — per attempt, so
     * two candidates (or two retakes) never see the same order.
     *
     * Scope columns are intentionally nullable and compose: any subset narrows
     * the pool. `area` is the GenEd/ProfEd/Major split, `subject_id`/`topic_id`
     * the topic-based drills, `difficulty` the difficulty-based ones.
     */
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('mode', 16)->index()->default(ExamMode::Practice->value);
            // Timing is a switch plus its value: `timed` decides whether
            // `expires_at` is stamped on an attempt at all.
            $table->boolean('timed')->default(false);
            $table->unsignedInteger('duration_minutes')->nullable();
            // Scope.
            $table->string('area', 32)->nullable()->index();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('difficulty', 16)->nullable();
            // How many items to draw, and the pass mark as a whole percentage.
            $table->unsignedInteger('question_count');
            $table->unsignedTinyInteger('passing_percentage')->default(75);
            $table->boolean('is_published')->default(false)->index();
            // Provenance, not privilege: the account that authored the blueprint.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('subject_id');
            $table->index('topic_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exams');
    }
};
