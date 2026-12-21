<?php

namespace Tests\Feature\Admin;

use App\Enums\DocumentEventType;
use App\Enums\DocumentStatus;
use App\Jobs\ExtractDocumentJob;
use App\Models\Document;
use App\Models\DocumentEvent;
use App\Models\DocumentPage;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use App\Services\DocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentManagementTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Listing and filtering
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_list_documents(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();

        Document::factory()->count(3)->forSubject($subject)->ready()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/documents')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.subject.id', $subject->id);
    }

    public function test_the_subject_filter_is_applied(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();
        $otherSubject = Subject::factory()->create();

        Document::factory()->count(2)->forSubject($subject)->create();
        Document::factory()->forSubject($otherSubject)->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson("/api/admin/documents?subject={$subject->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.subject_id', $subject->id);
    }

    /**
     * The processing status filter the brief calls out, proved end to end: rows
     * are written in different states and the returned page is scoped to one.
     */
    public function test_the_status_filter_is_applied(): void
    {
        $admin = User::factory()->admin()->create();

        Document::factory()->count(2)->ready()->create();
        Document::factory()->processing()->create();
        Document::factory()->failed()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/documents?status=ready')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/documents?status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'failed');
    }

    public function test_the_search_filter_matches_the_title_or_the_original_name(): void
    {
        $admin = User::factory()->admin()->create();

        Document::factory()->create(['title' => 'Let Reviewer 2024', 'original_name' => 'let-reviewer-2024.pdf']);
        Document::factory()->create(['title' => 'Math Notes', 'original_name' => 'math-notes.pdf']);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/documents?search=reviewer')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Let Reviewer 2024');
    }

    public function test_a_filter_must_be_a_known_value(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/documents?status=redy')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_an_admin_can_view_a_single_document(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->ready()->create();
        DocumentPage::factory()->count(2)->for($document)->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson("/api/admin/documents/{$document->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $document->id)
            ->assertJsonPath('data.pages_count', 2);
    }

    /*
    |--------------------------------------------------------------------------
    | Upload
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_upload_multiple_pdfs_at_once(): void
    {
        Storage::fake('local');
        Queue::fake();

        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->post('/api/admin/documents', [
                'files' => [
                    UploadedFile::fake()->create('let-reviewer-2024.pdf', 32, 'application/pdf'),
                    UploadedFile::fake()->create('general-education.pdf', 48, 'application/pdf'),
                ],
                'subject_id' => $subject->id,
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.status', 'uploaded')
            ->assertJsonPath('data.0.subject_id', $subject->id)
            ->assertJsonPath('data.0.uploaded_by', $admin->id);

        $this->assertSame(2, Document::count());

        // The title is derived from the file name, and the bytes are on the disk.
        $document = Document::query()->where('original_name', 'let-reviewer-2024.pdf')->firstOrFail();
        $this->assertSame('Let Reviewer 2024', $document->title);
        Storage::disk('local')->assertExists($document->path);

        // One job per file, so a single bad PDF cannot fail the batch.
        Queue::assertPushed(ExtractDocumentJob::class, 2);
    }

    public function test_uploading_records_an_upload_history_entry(): void
    {
        Storage::fake('local');
        Queue::fake();

        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->post('/api/admin/documents', [
                'files' => [UploadedFile::fake()->create('notes.pdf', 8, 'application/pdf')],
            ])
            ->assertCreated();

        $document = Document::query()->firstOrFail();

        $this->assertSame(1, DocumentEvent::where('document_id', $document->id)->count());
        $this->assertSame(DocumentEventType::Uploaded, $document->events()->first()->type);
    }

    public function test_an_upload_needs_at_least_one_pdf(): void
    {
        Storage::fake('local');
        Queue::fake();

        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->post('/api/admin/documents', ['files' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('files');

        $this->assertSame(0, Document::count());
    }

    public function test_only_pdfs_are_accepted(): void
    {
        Storage::fake('local');
        Queue::fake();

        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->post('/api/admin/documents', [
                'files' => [UploadedFile::fake()->create('notes.txt', 8, 'text/plain')],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('files.0');

        $this->assertSame(0, Document::count());
    }

    /*
    |--------------------------------------------------------------------------
    | Rename and delete
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_rename_a_document(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create(['title' => 'Untitled', 'original_name' => 'scan-001.pdf']);

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson("/api/admin/documents/{$document->id}", ['title' => 'Algebra Reviewer'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Algebra Reviewer');

        $document->refresh();

        $this->assertSame('Algebra Reviewer', $document->title);
        // Provenance is not rewritten by a rename.
        $this->assertSame('scan-001.pdf', $document->original_name);

        $this->assertSame(1, DocumentEvent::where('document_id', $document->id)->where('type', DocumentEventType::Renamed)->count());
    }

    public function test_renaming_to_the_same_title_adds_no_history_entry(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create(['title' => 'Same Title']);

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson("/api/admin/documents/{$document->id}", ['title' => 'Same Title'])
            ->assertOk();

        $this->assertSame(0, DocumentEvent::where('document_id', $document->id)->where('type', DocumentEventType::Renamed)->count());
    }

    public function test_a_rename_needs_a_title(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson("/api/admin/documents/{$document->id}", ['title' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
    }

    public function test_deleting_a_document_removes_the_row_and_the_file(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $document = Document::factory()->ready()->create();
        Storage::disk('local')->put($document->path, 'pdf-bytes');
        DocumentPage::factory()->for($document)->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->deleteJson("/api/admin/documents/{$document->id}")
            ->assertNoContent();

        $this->assertSame(0, Document::count());
        // Pages and history cascade with the row.
        $this->assertSame(0, DocumentPage::where('document_id', $document->id)->count());
        Storage::disk('local')->assertMissing($document->path);
    }

    /*
    |--------------------------------------------------------------------------
    | Pages, history and file delivery
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_read_the_extracted_pages(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->ready()->create();

        DocumentPage::factory()->for($document)->create(['page_number' => 2, 'text' => 'Second page.']);
        DocumentPage::factory()->for($document)->create(['page_number' => 1, 'text' => 'First page.']);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson("/api/admin/documents/{$document->id}/pages")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            // Ordered by page_number, not insertion order.
            ->assertJsonPath('data.0.page_number', 1)
            ->assertJsonPath('data.0.text', 'First page.');
    }

    public function test_an_admin_can_read_the_document_history_newest_first(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create();

        $document->recordEvent(DocumentEventType::Uploaded, 'Uploaded as scan.pdf.', $admin->id);
        $document->recordEvent(DocumentEventType::Processing);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson("/api/admin/documents/{$document->id}/history")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            // Newest first.
            ->assertJsonPath('data.0.type', 'processing')
            ->assertJsonPath('data.0.label', 'Extraction started')
            ->assertJsonPath('data.1.type', 'uploaded')
            ->assertJsonPath('data.1.user.id', $admin->id);
    }

    public function test_an_admin_can_preview_and_download_the_stored_file(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $document = Document::factory()->ready()->create(['original_name' => 'let-reviewer.pdf']);
        Storage::disk('local')->put($document->path, 'pdf-bytes');

        $preview = $this->fromSpa()->actingAs($admin)->get("/api/admin/documents/{$document->id}/preview");
        $preview->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('inline', (string) $preview->headers->get('content-disposition'));
        $this->assertSame('pdf-bytes', $preview->streamedContent());

        $download = $this->fromSpa()->actingAs($admin)->get("/api/admin/documents/{$document->id}/download");
        $download->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('content-disposition'));
    }

    public function test_a_document_without_stored_bytes_answers_not_found(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        // A seeded provenance-only row: a path on the model, no file on disk.
        $document = Document::factory()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson("/api/admin/documents/{$document->id}/download")
            ->assertNotFound();
    }

    /*
    |--------------------------------------------------------------------------
    | The extraction pipeline
    |--------------------------------------------------------------------------
    */

    public function test_extraction_stores_pages_and_marks_the_document_ready(): void
    {
        Storage::fake('local');
        // Extraction now queues an embed job on success; that is not what this
        // test is about, so the queue is faked to keep the run narrow.
        Queue::fake();
        Http::fake([
            '*/extract' => Http::response([
                'page_count' => 2,
                'pages' => [
                    ['page_number' => 1, 'text' => 'First page text.', 'used_ocr' => false],
                    ['page_number' => 2, 'text' => 'A scanned page.', 'used_ocr' => true],
                ],
            ]),
        ]);

        $document = Document::factory()->uploaded()->create();
        Storage::disk('local')->put($document->path, 'pdf-bytes');

        (new ExtractDocumentJob($document))->handle(app(DocumentService::class));

        $document->refresh();

        $this->assertSame(DocumentStatus::Ready, $document->status);
        $this->assertSame(2, $document->page_count);
        $this->assertSame(2, $document->pages()->count());
        $this->assertTrue((bool) $document->pages()->where('page_number', 2)->first()->used_ocr);
    }

    public function test_a_failed_extraction_is_recorded_with_its_reason(): void
    {
        Storage::fake('local');
        Http::fake(['*/extract' => Http::response('nope', 500)]);

        $document = Document::factory()->uploaded()->create();
        Storage::disk('local')->put($document->path, 'pdf-bytes');

        (new ExtractDocumentJob($document))->handle(app(DocumentService::class));

        $document->refresh();

        $this->assertSame(DocumentStatus::Failed, $document->status);
        $this->assertNotNull($document->failure_reason);
        $this->assertSame(1, DocumentEvent::where('document_id', $document->id)->where('type', DocumentEventType::Failed)->count());
    }

    public function test_re_extraction_replaces_pages_rather_than_duplicating_them(): void
    {
        Storage::fake('local');
        // Extraction now queues an embed job on success; that is not what this
        // test is about, so the queue is faked to keep the run narrow.
        Queue::fake();
        Http::fake([
            '*/extract' => Http::response([
                'page_count' => 1,
                'pages' => [['page_number' => 1, 'text' => 'Only page.', 'used_ocr' => false]],
            ]),
        ]);

        $document = Document::factory()->uploaded()->create();
        Storage::disk('local')->put($document->path, 'pdf-bytes');

        $service = app(DocumentService::class);
        $service->extract($document);
        $service->extract($document->fresh());

        $this->assertSame(1, DocumentPage::where('document_id', $document->id)->count());
    }

    public function test_extraction_suggests_a_subject_without_overwriting_the_real_one(): void
    {
        Storage::fake('local');
        // Extraction now queues an embed job on success; that is not what this
        // test is about, so the queue is faked to keep the run narrow.
        Queue::fake();
        Http::fake([
            '*/extract' => Http::response([
                'page_count' => 1,
                'pages' => [['page_number' => 1, 'text' => 'General Education and grammar practice.', 'used_ocr' => false]],
            ]),
        ]);

        $subject = Subject::factory()->create(['name' => 'General Education']);
        $topic = Topic::factory()->for($subject)->create(['name' => 'Grammar']);

        // Filed under no subject, so the guess has room to be shown.
        $document = Document::factory()->uploaded()->create(['subject_id' => null]);
        Storage::disk('local')->put($document->path, 'pdf-bytes');

        (new ExtractDocumentJob($document))->handle(app(DocumentService::class));

        $document->refresh();

        $this->assertSame($subject->id, $document->suggested_subject_id);
        $this->assertSame($topic->id, $document->suggested_topic_id);
        // The suggestion never becomes the decision.
        $this->assertNull($document->subject_id);
    }

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    */

    public function test_a_student_cannot_reach_the_document_library(): void
    {
        Storage::fake('local');

        $student = User::factory()->create();
        $document = Document::factory()->create();

        $this->fromSpa()->actingAs($student)->getJson('/api/admin/documents')->assertForbidden();
        $this->fromSpa()->actingAs($student)->getJson("/api/admin/documents/{$document->id}")->assertForbidden();
        $this->fromSpa()->actingAs($student)->getJson("/api/admin/documents/{$document->id}/pages")->assertForbidden();
        $this->fromSpa()->actingAs($student)->getJson("/api/admin/documents/{$document->id}/history")->assertForbidden();
        $this->fromSpa()->actingAs($student)->getJson("/api/admin/documents/{$document->id}/preview")->assertForbidden();
        $this->fromSpa()->actingAs($student)->patchJson("/api/admin/documents/{$document->id}", ['title' => 'Nope'])->assertForbidden();
        $this->fromSpa()->actingAs($student)->deleteJson("/api/admin/documents/{$document->id}")->assertForbidden();
        $this->fromSpa()->actingAs($student)->post('/api/admin/documents', [
            'files' => [UploadedFile::fake()->create('notes.pdf', 8, 'application/pdf')],
        ])->assertForbidden();

        $this->assertSame(1, Document::count());
    }

    public function test_a_guest_cannot_reach_the_document_library(): void
    {
        $document = Document::factory()->create();

        $this->fromSpa()->getJson('/api/admin/documents')->assertUnauthorized();
        $this->fromSpa()->getJson("/api/admin/documents/{$document->id}")->assertUnauthorized();
        $this->fromSpa()->getJson("/api/admin/documents/{$document->id}/preview")->assertUnauthorized();
    }
}
