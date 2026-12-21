<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The stored question vectors behind duplicate detection.
     *
     * Duplicate detection is a vector search rather than a model's opinion: a
     * question is embedded, its vector is written here, and the nearest stored
     * vectors are compared by cosine distance. The write is an upsert keyed on
     * the question id, so re-checking an item refreshes its vector rather than
     * piling up rows.
     *
     * The table is created on every driver, but the `embedding` column is a
     * pgvector `vector` and therefore Postgres-only — the same gating the
     * `pg_trgm` index uses in the questions migration. SQLite (the test
     * connection) gets the row shape without the vector, which is enough for the
     * Laravel tests: they fake the AI service, so nothing ever writes a vector.
     * The AI service is the only writer of `embedding`, and it only ever runs
     * against Postgres.
     */
    public function up(): void
    {
        Schema::create('question_embeddings', function (Blueprint $table) {
            $table->id();
            // One vector per question, so the id is both the key and the target
            // of the upsert the AI service performs.
            $table->foreignId('question_id')->unique()->constrained()->cascadeOnDelete();
            // The model that produced the vector, so a bank embedded under an
            // older model is identifiable.
            $table->string('model', 64);
            $table->timestamps();
        });

        $this->addVectorColumn();
    }

    public function down(): void
    {
        Schema::dropIfExists('question_embeddings');
    }

    /**
     * Add the pgvector column and its approximate-nearest-neighbour index.
     *
     * The dimension is fixed to `text-embedding-3-small`'s 1536, because a
     * vector column and an HNSW index both need to know it up front. Changing
     * `embedding_model` to one of a different width is therefore a migration, not
     * a config change.
     */
    private function addVectorColumn(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
        DB::statement('ALTER TABLE question_embeddings ADD COLUMN embedding vector(1536)');
        // Cosine distance is what the AI service orders by (`<=>`), so the index
        // is built for that operator class.
        DB::statement(
            'CREATE INDEX question_embeddings_embedding_index ON question_embeddings USING hnsw (embedding vector_cosine_ops)'
        );
    }
};
