<?php

use App\Enums\DocumentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Turn the placeholder `documents` table into a real upload pipeline.
     *
     * The original table only carried enough to satisfy question provenance
     * (title/description/url/page_count/uploaded_by). A PDF that arrives through
     * the SPA needs to know which subject it belongs to, what the file was
     * called, where the bytes live on disk, and how far the extraction has got —
     * so four columns are added here rather than a second table being created.
     *
     * `status` is a plain string with a mirrored default, exactly like
     * `questions.status`: allowed values are enforced by the model cast and at
     * the edge, so the column can be altered without a type migration.
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // Optional: a document can be filed before the taxonomy settles, and
            // deleting a subject must not delete the material that cites it.
            $table->foreignId('subject_id')->nullable()->after('title')->constrained()->nullOnDelete();

            // What the reviewer actually picked from their machine, kept apart
            // from `title` so rename never rewrites provenance.
            $table->string('original_name')->nullable()->after('subject_id');

            // Path on the private `local` disk. Nullable because the seeded
            // provenance-only rows never had bytes behind them.
            $table->string('path', 2048)->nullable()->after('original_name');

            // uploaded|processing|ready|failed. Default mirrors the model so a
            // freshly created row reports the state the database stored.
            $table->string('status', 16)->default(DocumentStatus::Uploaded->value)->after('path');

            // The subject/topic the extractor guessed, kept beside the real
            // choice rather than overwriting it: a suggestion is advice.
            $table->foreignId('suggested_subject_id')->nullable()->after('status')->constrained('subjects')->nullOnDelete();
            $table->foreignId('suggested_topic_id')->nullable()->after('suggested_subject_id')->constrained('topics')->nullOnDelete();

            // Why extraction failed, if it did. Cleared when it succeeds.
            $table->string('failure_reason', 500)->nullable()->after('suggested_topic_id');

            $table->index('status');
            $table->index('subject_id');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subject_id');
            $table->dropConstrainedForeignId('suggested_subject_id');
            $table->dropConstrainedForeignId('suggested_topic_id');
            $table->dropColumn(['original_name', 'path', 'status', 'failure_reason']);
        });
    }
};
