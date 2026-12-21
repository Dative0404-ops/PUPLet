<?php

namespace Database\Seeders;

use App\Enums\QuestionReportStatus;
use App\Enums\ReportReason;
use App\Models\Question;
use App\Models\QuestionReport;
use Illuminate\Database\Seeder;

/**
 * A few demo reports so the moderation queue is not empty on a fresh install.
 *
 * Deliberately uneven: one question is flagged twice so its open-report count
 * reaches the default escalation threshold, and one report is already resolved —
 * which is what makes the queue, its counts and its escalation badge readable
 * without anyone having to submit a report first.
 *
 * Guarded as a whole: reports are a log, so re-seeding must not stack a second
 * copy on top of the first.
 */
class QuestionReportSeeder extends Seeder
{
    public function run(): void
    {
        if (QuestionReport::query()->exists()) {
            return;
        }

        $questions = Question::query()->orderBy('id')->limit(3)->pluck('id');

        if ($questions->count() < 3) {
            return;
        }

        [$first, $second, $third] = [$questions[0], $questions[1], $questions[2]];

        QuestionReport::create([
            'question_id' => $first,
            'reason' => ReportReason::IncorrectAnswer,
            'detail' => 'The key says B but the source text on page 12 supports C.',
        ]);

        QuestionReport::create([
            'question_id' => $first,
            'reason' => ReportReason::Ambiguous,
            'detail' => 'Two of the options read as correct without more context.',
        ]);

        $settled = QuestionReport::create([
            'question_id' => $second,
            'reason' => ReportReason::Typo,
            'detail' => 'A stray space before the question mark.',
        ]);

        $settled->setStatus(
            QuestionReportStatus::Resolved,
            null,
            'Corrected in the bank.',
        );

        QuestionReport::create([
            'question_id' => $third,
            'reason' => ReportReason::OffSyllabus,
            'detail' => 'This topic is outside the LET coverage for the major.',
        ]);
    }
}
