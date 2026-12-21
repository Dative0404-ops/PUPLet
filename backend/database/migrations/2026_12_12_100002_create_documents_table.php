<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Placeholder for the source-document feature.
     *
     * Every question is meant to be traceable to the page of a document it came
     * from (`questions.source_document_id` + `source_page`), which is what makes
     * a reviewer trust an AI-generated item. The extraction/upload pipeline is
     * not built yet, so this table exists to hold the reference and nothing more.
     */
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('url', 2048)->nullable();
            $table->unsignedInteger('page_count')->nullable();

            // Who put it there. Nullable so removing a staff account does not
            // delete the document a hundred questions cite.
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
