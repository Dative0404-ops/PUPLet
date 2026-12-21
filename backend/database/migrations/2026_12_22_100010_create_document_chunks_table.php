<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The study-source vectors behind the RAG assistant.
     *
     * Extraction stores one row per page (`document_pages`); retrieval needs
     * finer grain than a page, so the AI service splits those pages into
     * overlapping chunks and stores one vector per chunk here. A chunk keeps its
     * `page_number` so an answer can cite the page it was drawn from, and a
     * document-wide `chunk_index` so the set can be walked in reading order for a
     * summary.
     *
     * The table is created on every driver, but `embedding` is a pgvector
     * `vector` and therefore Postgres-only — the same gating `question_embeddings`
     * uses. SQLite (the test connection) gets the row shape without the vector;
     * the Laravel tests fake the AI service, so nothing ever writes one.
     */
    public function up(): void
    {
        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            // A chunk has no meaning without its document, so deleting the
            // document takes its vectors with it.
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            // The page the chunk came from, and its position within the
            // document — together they are the citation and the reading order.
            $table->unsignedInteger('page_number');
            $table->unsignedInteger('chunk_index');
            $table->text('content');
            // The model that produced the vector, so chunks embedded under an
            // older model are identifiable.
            $table->string('model', 64);
            $table->timestamps();

            // Re-embedding a document deletes and re-inserts its chunks; the
            // unique pair makes that idempotent rather than additive.
            $table->unique(['document_id', 'chunk_index']);
            $table->index('document_id');
            $table->index('page_number');
        });

        $this->addVectorColumn();
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }

    /**
     * Add the pgvector column and its approximate-nearest-neighbour index.
     *
     * The dimension is fixed to `text-embedding-3-small`'s 1536 for the same
     * reason `question_embeddings` is: a vector column and an HNSW index both
     * need the width up front. Changing the embedding model to one of a
     * different width is therefore a migration, not a config change.
     */
    private function addVectorColumn(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
        DB::statement('ALTER TABLE document_chunks ADD COLUMN embedding vector(1536)');
        // Retrieval orders by cosine distance (`<=>`), so the index is built for
        // that operator class.
        DB::statement(
            'CREATE INDEX document_chunks_embedding_index ON document_chunks USING hnsw (embedding vector_cosine_ops)'
        );
    }
};
