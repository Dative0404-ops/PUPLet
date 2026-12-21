<?php

use App\Enums\Difficulty;
use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The question bank.
     *
     * Written so every item is traceable: `source_document_id` + `source_page`
     * point at where the content came from, `origin` says whether a human typed
     * it or the AI service drafted it, and the `status`/`verified_by`/`verified_at`
     * trio records who signed off on it. The three enum-backed columns are plain
     * strings — allowed values are enforced by `Rule::enum()` at the edge and by
     * the model casts, which keeps the columns alterable without a type migration.
     */
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            // Optional: an item can be authored before the taxonomy settles, and
            // deleting a topic must not delete the questions that used it.
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            // Exactly four choices, as a JSON array of strings. jsonb on Postgres;
            // SQLite stores it as text and the `array` cast is driver-agnostic.
            $table->jsonb('options');
            // 0-based pointer into `options`.
            $table->unsignedTinyInteger('correct_index');
            $table->text('explanation')->nullable();
            $table->string('difficulty', 16)->index()->default(Difficulty::Medium->value);
            $table->string('bloom_level', 32)->nullable();
            // Provenance: the document and page this item was lifted from.
            $table->foreignId('source_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->unsignedInteger('source_page')->nullable();
            $table->string('origin', 16)->default(QuestionOrigin::Manual->value);
            $table->string('status', 16)->index()->default(QuestionStatus::Draft->value);
            // Audit trail. Kept in step with `status` by Question::setReviewStatus().
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            // Postgres does not index foreign keys for you, and every filter the
            // admin list offers starts with one of these two columns.
            $table->index('subject_id');
            $table->index('topic_id');
        });

        $this->createSearchIndex();
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }

    /**
     * Trigram index backing the free-text search filter.
     *
     * `pg_trgm` is created here rather than in docker/postgres/init, which only
     * provisions pgvector — a fresh database outside Docker would otherwise miss
     * it. SQLite (the test connection) has no GIN indexes, so the whole block is
     * gated on the driver: tests run without it, Postgres gets a real index that
     * makes `body ILIKE '%term%'` an index scan instead of a sequential one.
     */
    private function createSearchIndex(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX questions_body_trgm_index ON questions USING gin (body gin_trgm_ops)');
    }
};
