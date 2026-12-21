<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The candidate's answer to one question within one attempt.
     *
     * The rows are created up-front, when the attempt starts, so each item has
     * a home for its choice, its "mark for review" flag and its autosaved state
     * before the candidate touches it.
     *
     * `option_order` is the shuffle: a list mapping each *display* position to
     * the *original* index in `questions.options`. `selected_index` is the
     * display position the candidate picked. Keeping the mapping makes scoring
     * independent of the shuffle — the correct display position is wherever
     * `questions.correct_index` landed — and lets the review screen re-render
     * the exact order the candidate saw.
     */
    public function up(): void
    {
        Schema::create('attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            // The question's slot in the attempt's randomized order.
            $table->unsignedInteger('position');
            // Display position → original option index.
            $table->jsonb('option_order');
            // The choice made, in display space. Null means unanswered.
            $table->unsignedTinyInteger('selected_index')->nullable();
            $table->boolean('flagged_for_review')->default(false);
            // Written once at scoring; null while the attempt is open.
            $table->boolean('is_correct')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            // One answer per question per attempt.
            $table->unique(['exam_attempt_id', 'question_id']);
            $table->index(['exam_attempt_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attempt_answers');
    }
};
