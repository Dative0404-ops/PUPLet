<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamAttempt;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Performance and provenance reporting.
 *
 * `index` answers the Reports screen with the headline figures; the three
 * `.csv` routes stream the underlying rows as a download; `print` returns one
 * self-contained HTML page the admin saves as PDF from the browser's print
 * dialog. All five read the same `ReportService`, so the screen and the exports
 * cannot disagree. Access is gated by the admin-only `view-admin-reports` gate.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports)
    {
    }

    public function index(): JsonResponse
    {
        $this->authorizeReport();

        return response()->json(['data' => $this->reports->summary()]);
    }

    /**
     * A self-contained HTML report, ready to save as PDF.
     *
     * Server-rendered on purpose: the project returns JSON everywhere else, so
     * this single export is the one exception, and it keeps the PDF path free of
     * any extra dependency — the admin prints the page the browser already has.
     */
    public function print(): Response
    {
        $this->authorizeReport();

        return response($this->reports->printHtml())
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /** Every sitting, one row per attempt. */
    public function examRecords(): StreamedResponse
    {
        $this->authorizeReport();

        return $this->csv(
            'exam-records-'.now()->toDateString().'.csv',
            ['Attempt ID', 'Candidate', 'Email', 'Exam', 'Mode', 'Status', 'Total', 'Answered', 'Correct', 'Percentage', 'Passed', 'Submitted'],
            $this->reports->examRecords()->lazy(),
            static fn (ExamAttempt $attempt): array => [
                $attempt->id,
                $attempt->user?->name ?? 'Deleted account',
                $attempt->user?->email ?? '',
                $attempt->exam?->title ?? 'Deleted exam',
                $attempt->exam?->mode?->label() ?? '',
                $attempt->status->label(),
                $attempt->total_questions,
                $attempt->answered_count,
                $attempt->correct_count,
                $attempt->percentage === null ? '' : number_format($attempt->percentage, 2),
                match ($attempt->passed) {
                    true => 'Yes',
                    false => 'No',
                    default => '',
                },
                $attempt->submitted_at?->toIso8601String() ?? '',
            ],
        );
    }

    /** One row per exam: sittings, average score and pass rate. */
    public function performance(): StreamedResponse
    {
        $this->authorizeReport();

        return $this->csv(
            'performance-'.now()->toDateString().'.csv',
            ['Exam', 'Mode', 'Sittings', 'Average %', 'Passed', 'Pass rate %'],
            $this->reports->performance(),
            static fn (array $row): array => [
                $row['exam'],
                $row['mode'],
                $row['attempts'],
                number_format($row['average_percentage'], 2),
                $row['passed'],
                number_format($row['pass_rate'], 1),
            ],
        );
    }

    /** The question bank's shape, one row per axis value. */
    public function questionBank(): StreamedResponse
    {
        $this->authorizeReport();

        $bank = $this->reports->questionBank();

        $rows = array_merge(
            array_map(static fn (array $row): array => ['Status', $row['label'], $row['total']], $bank['by_status']),
            array_map(static fn (array $row): array => ['Difficulty', $row['label'], $row['total']], $bank['by_difficulty']),
            array_map(static fn (array $row): array => ['Origin', $row['label'], $row['total']], $bank['by_origin']),
            array_map(static fn (array $row): array => ['Subject', $row['label'], $row['total']], $bank['by_subject']),
        );

        return $this->csv(
            'question-bank-'.now()->toDateString().'.csv',
            ['Axis', 'Value', 'Questions'],
            $rows,
            static fn (array $row): array => $row,
        );
    }

    /**
     * Stream a set of rows to the browser as a CSV download.
     *
     * Rows are iterated lazily, so an export of every sitting never has to be
     * held in memory at once. Empty `escape` keeps the writer literal — the
     * project has no reason to reinterpret backslashes inside a cell.
     *
     * @param  list<string>  $headers
     * @param  iterable<mixed>  $rows
     * @param  callable(mixed): array<int, int|string>  $map
     */
    private function csv(string $filename, array $headers, iterable $rows, callable $map): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows, $map): void {
            $handle = fopen('php://output', 'wb');

            fputcsv($handle, $headers, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($handle, $map($row), ',', '"', '');
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function authorizeReport(): void
    {
        $this->authorize('view-admin-reports');
    }
}
