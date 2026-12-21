<?php

use App\Enums\QuestionVerificationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One AI review of a question.
     *
     * The mirror of `question_generations`: a reviewer runs a check, the work is
     * queued, and this row is the handle the SPA polls until the verdict lands.
     * The verdict is advisory — a reviewer still presses Approve or Reject — so
     * nothing here can move a question into the examinable pool on its own.
     *
     * The columns hold the AI service's own findings, one per check, plus the
     * arithmetic it did over them. Every check is nullable because it is only
     * known once the review completes: a queued, working or failed row has no
     * findings yet, and `false` there would read as a finding rather than "not
     * assessed".
     *
     * The token counts and cost of the call are NOT repeated here: they are one
     * row in `ai_usage_logs` linked by `question_verification_id`, the same
     * ledger the drafting calls write to.
     */
    public function up(): void
    {
        Schema::create('question_verifications', function (Blueprint $table) {
            $table->id();
            // Deleting the question takes its reviews with it — a verdict has no
            // meaning without the item it judged.
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();

            // queued|processing|completed|failed. Default mirrors the model so a
            // freshly created row reports the state the database stored.
            $table->string('status', 16)->default(QuestionVerificationStatus::Queued->value);

            // The provider that produced the verdict, recorded once it lands.
            $table->string('provider', 32)->nullable();
            $table->string('model', 64)->nullable();

            // The five judgements, stored one per column.
            $table->boolean('answer_correct')->nullable();
            $table->boolean('explanation_accurate')->nullable();
            $table->boolean('relevant_to_source')->nullable();
            $table->boolean('ambiguous')->nullable();
            $table->boolean('unsupported_info')->nullable();

            // The choice the model would key instead, and the numbers it scored.
            $table->unsignedTinyInteger('recommended_index')->nullable();
            $table->unsignedTinyInteger('quality_score')->nullable();
            $table->decimal('confidence', 4, 3)->nullable();

            // The evidence behind the verdict: pages cited, near-duplicates found
            // in the bank, and a short list of problems a reviewer should read.
            $table->jsonb('cited_pages')->nullable();
            $table->jsonb('duplicates')->nullable();
            $table->jsonb('issues')->nullable();

            // Whether a source page was available to judge relevance against.
            $table->boolean('source_available')->default(false);

            // Why the review failed, if it did. Cleared when it succeeds.
            $table->string('failure_reason', 500)->nullable();

            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('question_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_verifications');
    }
};
