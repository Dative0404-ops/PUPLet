<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A concern raised against a question in the bank.
     *
     * Reports are evidence, not a verdict: this table records who flagged what
     * and why, and a moderator dismisses or resolves each one. A resolved report
     * never moves the question on its own — a question leaves the examinable
     * pool through the ordinary review endpoints — the same advisory discipline
     * the AI verdicts follow.
     *
     * `reported_by` and `resolved_by` are `nullOnDelete`: the trail has to outlive
     * the account that wrote it, and the seeder creates demo reports with no
     * reporter at all. `question_id` cascades, because a report about a deleted
     * question is about nothing.
     *
     * `status` is a plain string with a mirrored default, exactly like
     * `questions.status` and `documents.status`, so the column can be widened
     * without a type migration; it is absent from `$fillable` and written only
     * through `QuestionReport::setStatus()`.
     */
    public function up(): void
    {
        Schema::create('question_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 32);
            $table->text('detail')->nullable();
            $table->string('status', 16)->default('open');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->timestamps();

            $table->index('question_id');
            // The moderation queue reads open reports and counts them per
            // question, so status leads the composite and question_id follows.
            $table->index(['status', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_reports');
    }
};
