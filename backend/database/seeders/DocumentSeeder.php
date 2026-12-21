<?php

namespace Database\Seeders;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The starter source library.
 *
 * Each seeded document is a real PDF-shaped entry — filed against a subject,
 * carrying the file name and disk path an upload would have produced, and
 * switched to `ready` so the question bank's provenance trail
 * (`source_document_id` + `source_page`) points at something that looks
 * extracted. The bytes themselves are not shipped; `path` is where an upload
 * would have put them.
 *
 * Idempotent: matched on `title`, and `status` is only rewritten when it
 * differs, so re-seeding does not append a second history entry.
 */
class DocumentSeeder extends Seeder
{
    public function run(): void
    {
        $uploaderId = User::where('email', 'admin@pup.edu.ph')->value('id');
        $subjectIds = Subject::pluck('id', 'code');

        foreach ($this->documents() as $title => $attributes) {
            $document = Document::updateOrCreate(
                ['title' => $title],
                [
                    'subject_id' => $subjectIds[$attributes['subject']] ?? null,
                    'original_name' => $attributes['original_name'],
                    'path' => $attributes['path'],
                    'description' => $attributes['description'],
                    'page_count' => $attributes['page_count'],
                    'uploaded_by' => $uploaderId,
                ],
            );

            // `status` is not mass assignable, so it is applied through the
            // model's own transition method — the same route the pipeline takes.
            if ($document->status !== DocumentStatus::Ready) {
                $document->setStatus(DocumentStatus::Ready);
            }
        }
    }

    /**
     * @return array<string, array{
     *     subject: string,
     *     original_name: string,
     *     path: string,
     *     description: string,
     *     page_count: int,
     * }>
     */
    private function documents(): array
    {
        return [
            'LET Reviewer 2024 — General Education' => [
                'subject' => 'GENED-ENG',
                'original_name' => 'let-reviewer-2024-general-education.pdf',
                'path' => 'documents/let-reviewer-2024-general-education.pdf',
                'description' => 'Compiled review notes for the General Education component.',
                'page_count' => 184,
            ],
            'LET Reviewer 2024 — Professional Education' => [
                'subject' => 'PROFED-CAD',
                'original_name' => 'let-reviewer-2024-professional-education.pdf',
                'path' => 'documents/let-reviewer-2024-professional-education.pdf',
                'description' => 'Compiled review notes for the Professional Education component.',
                'page_count' => 212,
            ],
            'LET Reviewer 2024 — Majors' => [
                'subject' => 'MAJOR-ENG',
                'original_name' => 'let-reviewer-2024-majors.pdf',
                'path' => 'documents/let-reviewer-2024-majors.pdf',
                'description' => 'Subject-specialization notes for the Major component.',
                'page_count' => 268,
            ],
        ];
    }
}
