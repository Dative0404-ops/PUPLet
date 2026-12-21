<?php

use App\Enums\QuestionGenerationStatus;
use App\Enums\QuestionType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One AI drafting batch.
     *
     * The request is queued, so the HTTP response cannot carry the questions: it
     * carries *this row*, and the SPA polls it until the status moves to
     * `completed` or `failed`. Keeping the request parameters here is what lets a
     * reviewer see what was asked for alongside what came back.
     *
     * `status` is a plain string with a mirrored default, exactly like
     * `documents.status`: allowed values are enforced by the model cast and at
     * the edge, so the column can be altered without a type migration.
     */
    public function up(): void
    {
        Schema::create('question_generations', function (Blueprint $table) {
            $table->id();
            // The material the batch is grounded on. Deleting it takes the batch
            // with it — a generation has no meaning without its source.
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();

            // The taxonomy the batch targets. Subject is required by the request
            // (a question cannot exist without one); the topic is optional, the
            // same way it is on a question.
            $table->foreignId('subject_id')->constrained()->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();

            // The inclusive page window the drafting is grounded on.
            $table->unsignedInteger('page_from');
            $table->unsignedInteger('page_to');

            // What was asked for...
            $table->unsignedSmallInteger('count');
            $table->string('difficulty', 16)->nullable();
            $table->string('question_type', 32)->default(QuestionType::Standard->value);
            $table->string('bloom_level', 32)->nullable();

            // queued|processing|completed|failed. Default mirrors the model so a
            // freshly created row reports the state the database stored.
            $table->string('status', 16)->default(QuestionGenerationStatus::Queued->value);

            // ...and what was delivered. `count` is the ask; this is the number of
            // items that actually landed in the bank, which the model can refuse.
            $table->unsignedSmallInteger('generated_count')->default(0);

            // Why the run failed, if it did. Cleared when it succeeds.
            $table->string('failure_reason', 500)->nullable();

            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('document_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_generations');
    }
};
