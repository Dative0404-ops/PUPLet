/**
 * The admin reports wire shape, mirroring the Laravel service.
 *
 * `summary()` drives the landing screen; the three exports and the print view
 * are built from the same figures server-side, so the numbers on screen and in
 * the files never disagree. Keep this file in step with
 * `App\Services\ReportService::summary()` and `ReportController`.
 */

/** The landing page's headline figures, from `ReportService::summary()`. */
export type ReportSummary = {
  generated_at: string;
  users: { total: number; admins: number; suspended: number };
  questions: { total: number; verified: number; pending: number };
  documents: number;
  attempts: {
    total: number;
    submitted: number;
    passed: number;
    average_percentage: number;
    pass_rate: number;
  };
  reports: { open: number; total: number };
  ai: { cost_month_to_date_usd: number; cost_total_usd: number };
};

export type ReportSummaryPayload = { data: ReportSummary };

/**
 * One downloadable export.
 *
 * `path` is relative to the API base — a plain link, not a `fetch`, so the
 * browser streams the file and honours the server's `Content-Disposition`
 * filename. The session cookie rides along on the same-site navigation.
 */
export type ReportExport = {
  key: string;
  label: string;
  description: string;
  path: string;
  /** What the file is called if the browser ignores the server's filename. */
  filename: string;
};

export const REPORT_EXPORTS: readonly ReportExport[] = [
  {
    key: "exam-records",
    label: "Exam records",
    description: "Every sitting, one row per attempt — candidate, score and pass/fail.",
    path: "/admin/reports/exam-records.csv",
    filename: "exam-records.csv",
  },
  {
    key: "performance",
    label: "Performance",
    description: "One row per exam: how many sat it, the average score and the pass rate.",
    path: "/admin/reports/performance.csv",
    filename: "performance.csv",
  },
  {
    key: "question-bank",
    label: "Question bank",
    description: "The bank's shape — totals by status, difficulty, origin and subject.",
    path: "/admin/reports/question-bank.csv",
    filename: "question-bank.csv",
  },
];

/** The print-optimised HTML the admin saves as PDF from the browser dialog. */
export const REPORT_PRINT_PATH = "/admin/reports/print";
