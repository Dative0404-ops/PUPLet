<?php

namespace App\Services;

use App\Enums\Difficulty;
use App\Enums\ExamMode;
use App\Enums\QuestionOrigin;
use App\Enums\QuestionStatus;
use App\Enums\Role;
use App\Models\AiUsageLog;
use App\Models\Document;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The reporting figures behind the admin Reports screen and its exports.
 *
 * Read-only: nothing here writes. The screen renders `summary()`, the three CSV
 * routes stream `examRecords()`, `performance()` and `questionBank()`, and the
 * print route renders them into a single self-contained HTML page the admin
 * saves as PDF from the browser. Keeping the figures in one class means the
 * on-screen tables and the exported files are the same numbers by construction.
 */
class ReportService
{
    /**
     * The landing page's headline figures.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $totalAttempts = ExamAttempt::query()->count();
        $submitted = ExamAttempt::query()->whereNotNull('submitted_at')->count();
        $passed = ExamAttempt::query()->where('passed', true)->count();

        return [
            'generated_at' => now()->toIso8601String(),
            'users' => [
                'total' => User::query()->count(),
                'admins' => User::query()->where('role', Role::Admin->value)->count(),
                'suspended' => User::query()->whereNotNull('suspended_at')->count(),
            ],
            'questions' => [
                'total' => Question::query()->count(),
                'verified' => Question::query()->where('status', QuestionStatus::Verified->value)->count(),
                'pending' => Question::query()->where('status', QuestionStatus::Pending->value)->count(),
            ],
            'documents' => Document::query()->count(),
            'attempts' => [
                'total' => $totalAttempts,
                'submitted' => $submitted,
                'passed' => $passed,
                'average_percentage' => round((float) ExamAttempt::query()->avg('percentage'), 2),
                'pass_rate' => $submitted > 0 ? round($passed / $submitted * 100, 1) : 0.0,
            ],
            'reports' => [
                'open' => QuestionReport::query()->open()->count(),
                'total' => QuestionReport::query()->count(),
            ],
            'ai' => [
                'cost_month_to_date_usd' => round((float) AiUsageLog::query()
                    ->where('created_at', '>=', now()->startOfMonth())
                    ->sum('cost_usd'), 4),
                'cost_total_usd' => round((float) AiUsageLog::query()->sum('cost_usd'), 4),
            ],
        ];
    }

    /**
     * Every sitting, one row per attempt — the exam-records export.
     *
     * Returned as a query rather than a collection so the controller can stream
     * it a chunk at a time; a large bank of attempts must not have to be held in
     * memory to produce a CSV.
     *
     * @return Builder<ExamAttempt>
     */
    public function examRecords(): Builder
    {
        return ExamAttempt::query()
            ->with(['exam:id,title,mode', 'user:id,name,email'])
            ->orderBy('id');
    }

    /**
     * One row per exam: how many sat it, the average score and the pass rate.
     *
     * Only finished sittings count — an in-progress attempt has no score yet and
     * would drag the averages down for no reason.
     *
     * @return list<array{exam_id: int, exam: string, mode: string, attempts: int, average_percentage: float, passed: int, pass_rate: float}>
     */
    public function performance(): array
    {
        return DB::table('exam_attempts')
            ->join('exams', 'exams.id', '=', 'exam_attempts.exam_id')
            ->whereNotNull('exam_attempts.submitted_at')
            ->groupBy('exams.id', 'exams.title', 'exams.mode')
            ->orderBy('exams.title')
            ->selectRaw(
                'exams.id as exam_id, exams.title as exam, exams.mode as mode, '
                .'count(*) as attempts, avg(exam_attempts.percentage) as average_percentage, '
                .'sum(case when exam_attempts.passed then 1 else 0 end) as passed',
            )
            ->get()
            ->map(static function (object $row): array {
                $attempts = (int) $row->attempts;
                $passed = (int) $row->passed;

                return [
                    'exam_id' => (int) $row->exam_id,
                    'exam' => (string) $row->exam,
                    'mode' => ExamMode::from((string) $row->mode)->label(),
                    'attempts' => $attempts,
                    'average_percentage' => round((float) $row->average_percentage, 2),
                    'passed' => $passed,
                    'pass_rate' => $attempts > 0 ? round($passed / $attempts * 100, 1) : 0.0,
                ];
            })
            ->all();
    }

    /**
     * The question bank's shape: how it splits by status, difficulty, origin and
     * subject.
     *
     * Each axis is a list in the enum's own order, so the screen and the CSV
     * present difficulty (easy, medium, hard) and status in a stable sequence
     * rather than whatever order the database happens to return.
     *
     * @return array{total: int, by_status: list<array<string, mixed>>, by_difficulty: list<array<string, mixed>>, by_origin: list<array<string, mixed>>, by_subject: list<array<string, mixed>>}
     */
    public function questionBank(): array
    {
        return [
            'total' => Question::query()->count(),
            'by_status' => $this->labelled($this->countBy('status'), QuestionStatus::class),
            'by_difficulty' => $this->labelled($this->countBy('difficulty'), Difficulty::class),
            'by_origin' => $this->labelled($this->countBy('origin'), QuestionOrigin::class),
            'by_subject' => DB::table('questions')
                ->join('subjects', 'subjects.id', '=', 'questions.subject_id')
                ->groupBy('subjects.id', 'subjects.name')
                ->orderByDesc('total')
                ->selectRaw('subjects.name as label, count(*) as total')
                ->get()
                ->map(static fn (object $row): array => [
                    'key' => (string) $row->label,
                    'label' => (string) $row->label,
                    'total' => (int) $row->total,
                ])
                ->all(),
        ];
    }

    /**
     * The whole report as one self-contained HTML page, for the admin to save as
     * PDF from the browser's print dialog.
     *
     * Deliberately not a Blade view: the project returns JSON from Laravel and
     * renders in the SPA, so the only server-rendered document is this single
     * export, built from the same `summary()`, `performance()` and
     * `questionBank()` the CSV routes use.
     */
    public function printHtml(): string
    {
        $summary = $this->summary();
        $performance = $this->performance();
        $bank = $this->questionBank();

        $title = 'LETReview Performance Report';
        $generated = e($summary['generated_at']);

        $headline = $this->printCards([
            'Candidates' => $summary['users']['total'],
            'Questions' => $summary['questions']['total'],
            'Sittings' => $summary['attempts']['total'],
            'Pass rate' => $summary['attempts']['pass_rate'].'%',
            'Average score' => $summary['attempts']['average_percentage'].'%',
            'Open reports' => $summary['reports']['open'],
        ]);

        $performanceRows = $this->printRows(
            ['Exam', 'Mode', 'Sittings', 'Average', 'Passed', 'Pass rate'],
            array_map(static fn (array $row): array => [
                $row['exam'],
                $row['mode'],
                (string) $row['attempts'],
                $row['average_percentage'].'%',
                (string) $row['passed'],
                $row['pass_rate'].'%',
            ], $performance),
        );

        $bankRows = $this->printRows(
            ['Axis', 'Value', 'Questions'],
            array_merge(
                array_map(static fn (array $row): array => ['Status', $row['label'], (string) $row['total']], $bank['by_status']),
                array_map(static fn (array $row): array => ['Difficulty', $row['label'], (string) $row['total']], $bank['by_difficulty']),
                array_map(static fn (array $row): array => ['Origin', $row['label'], (string) $row['total']], $bank['by_origin']),
                array_map(static fn (array $row): array => ['Subject', $row['label'], (string) $row['total']], $bank['by_subject']),
            ),
        );

        return <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{$title}</title>
        <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; margin: 2rem; color: #111827; }
        h1 { font-size: 1.4rem; margin: 0 0 .25rem; }
        h2 { font-size: 1rem; margin: 2rem 0 .5rem; border-bottom: 1px solid #e5e7eb; padding-bottom: .25rem; }
        p.generated { color: #6b7280; font-size: .8rem; margin: 0 0 1rem; }
        .cards { display: flex; flex-wrap: wrap; gap: .75rem; }
        .card { border: 1px solid #e5e7eb; border-radius: .5rem; padding: .6rem .9rem; min-width: 8rem; }
        .card .value { font-size: 1.25rem; font-weight: 600; }
        .card .label { font-size: .75rem; color: #6b7280; text-transform: uppercase; letter-spacing: .03em; }
        table { border-collapse: collapse; width: 100%; font-size: .85rem; }
        th, td { border: 1px solid #e5e7eb; padding: .35rem .5rem; text-align: left; }
        th { background: #f9fafb; }
        td.num, th.num { text-align: right; }
        @media print { body { margin: .5rem; } h2 { break-after: avoid; } }
        </style>
        </head>
        <body>
        <h1>{$title}</h1>
        <p class="generated">Generated {$generated}</p>
        <section><h2>Overview</h2><div class="cards">{$headline}</div></section>
        <section><h2>Exam performance</h2>{$performanceRows}</section>
        <section><h2>Question bank</h2>{$bankRows}</section>
        <script>window.addEventListener('load', function () { window.print(); });</script>
        </body>
        </html>
        HTML;
    }

    /**
     * A count of questions grouped by one column, as `value => total`.
     *
     * @return array<string, int>
     */
    private function countBy(string $column): array
    {
        return Question::query()
            ->selectRaw("{$column} as bucket, count(*) as total")
            ->groupBy($column)
            ->pluck('total', 'bucket')
            ->map(static fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * Turn a `value => total` map into a labelled list in the enum's own order.
     *
     * @param  array<string, int>  $counts
     * @param  class-string  $enum
     * @return list<array{key: string, label: string, total: int}>
     */
    private function labelled(array $counts, string $enum): array
    {
        return array_map(
            static fn ($case): array => [
                'key' => $case->value,
                'label' => $case->label(),
                'total' => $counts[$case->value] ?? 0,
            ],
            $enum::cases(),
        );
    }

    /**
     * @param  array<string, int|string>  $cards
     */
    private function printCards(array $cards): string
    {
        $html = '';

        foreach ($cards as $label => $value) {
            $html .= '<div class="card"><div class="value">'.e((string) $value)
                .'</div><div class="label">'.e((string) $label).'</div></div>';
        }

        return $html;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    private function printRows(array $headers, array $rows): string
    {
        $head = '';
        foreach ($headers as $index => $header) {
            $class = $index > 1 ? ' class="num"' : '';
            $head .= "<th{$class}>".e($header).'</th>';
        }

        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($row as $index => $cell) {
                $class = $index > 1 ? ' class="num"' : '';
                $body .= "<td{$class}>".e((string) $cell).'</td>';
            }
            $body .= '</tr>';
        }

        if ($body === '') {
            $colspan = count($headers);
            $body = "<tr><td colspan=\"{$colspan}\">No data yet.</td></tr>";
        }

        return "<table><thead><tr>{$head}</tr></thead><tbody>{$body}</tbody></table>";
    }
}
