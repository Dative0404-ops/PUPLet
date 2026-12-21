<?php

use App\Enums\AttemptStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One candidate's sitting of an exam.
     *
     * `question_order` freezes the randomized sequence of question ids the
     * candidate was served, and `expires_at` is the *server's* deadline — the
     * client shows a countdown, but only this column decides when time is up.
     * The score columns are written once, when the attempt is finalised.
     */
    public function up(): void
    {
        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->index()->default(AttemptStatus::InProgress->value);
            $table->timestamp('started_at');
            // Null on an untimed sitting; otherwise started_at + the exam's
            // duration. Auto-submit keys off this, not off client input.
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            // The shuffled question ids, in the order this attempt serves them.
            $table->jsonb('question_order');
            $table->unsignedInteger('total_questions');
            $table->unsignedInteger('answered_count')->default(0);
            $table->unsignedInteger('correct_count')->default(0);
            $table->decimal('percentage', 5, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->timestamps();

            // History and "resume my open attempt" both start here.
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_attempts');
    }
};
