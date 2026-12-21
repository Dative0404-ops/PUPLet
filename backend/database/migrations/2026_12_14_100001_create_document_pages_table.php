<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The extracted text of a document, one row per page.
     *
     * The AI service returns the text; Laravel owns the schema, so the writes
     * happen here and not in Python. `text` is nullable on purpose — a scanned
     * page that neither the text layer nor OCR could read is a real page with no
     * text, and dropping the row would lose the page count.
     *
     * The unique pair makes re-extraction idempotent: a retry upserts the same
     * pages instead of doubling them.
     */
    public function up(): void
    {
        Schema::create('document_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->text('text')->nullable();
            // Whether the page had no text layer and had to go through OCR.
            $table->boolean('used_ocr')->default(false);
            $table->timestamps();

            $table->unique(['document_id', 'page_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_pages');
    }
};
