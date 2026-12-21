/**
 * The moderation queue's wire shape, mirroring the Laravel resources.
 *
 * The reason and status vocabularies live here rather than in the badge that
 * renders them: they are the API's, and the payload, the filters and the pills
 * all have to agree on the same six reasons and three states. Keep this file in
 * step with `App\Http\Resources\QuestionReportResource`,
 * `App\Enums\ReportReason` and `App\Enums\QuestionReportStatus`.
 */
import type { AdminQuestion } from "@/lib/questions";

/** Why a question was flagged. A closed vocabulary, stored as a stable string. */
export type ReportReason =
  | "incorrect_answer"
  | "ambiguous"
  | "typo"
  | "duplicate"
  | "off_syllabus"
  | "other";

/** Where a report sits in the queue. */
export type QuestionReportStatus = "open" | "resolved" | "dismissed";

/** A reporter or resolver, as `UserResource` reports them. */
export type ReportUser = {
  id: number;
  name: string;
  email: string;
  role: string;
  email_verified_at: string | null;
};

/**
 * One report, mirroring `QuestionReportResource`.
 *
 * The question, reporter and resolver are present only when the response
 * eager-loads them — the queue does, so a row renders without a second lookup.
 * A report is evidence, never a verdict: triaging it records a decision and
 * never moves the question itself.
 */
export type QuestionReport = {
  id: number;
  question_id: number;
  reason: ReportReason;
  detail: string | null;
  status: QuestionReportStatus;
  reported_by: number | null;
  resolved_by: number | null;
  resolved_at: string | null;
  resolution_note: string | null;
  /** The flagged question, subtopic and open-report count included. */
  question?: AdminQuestion;
  reporter?: ReportUser;
  resolver?: ReportUser;
  created_at: string;
  updated_at: string;
};

/**
 * The queue's page shape.
 *
 * `escalation_threshold` rides in the pagination meta, so the queue can badge a
 * question that has collected enough open reports without shipping the whole
 * settings registry to a screen that does not edit it.
 */
export type QuestionReportPage = {
  data: QuestionReport[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    escalation_threshold: number;
  };
};

export type QuestionReportFilters = {
  status: QuestionReportStatus | null;
  reason: ReportReason | null;
  escalated: boolean;
};

export const EMPTY_REPORT_FILTERS: QuestionReportFilters = {
  status: null,
  reason: null,
  escalated: false,
};

export const REPORT_REASONS: readonly ReportReason[] = [
  "incorrect_answer",
  "ambiguous",
  "typo",
  "duplicate",
  "off_syllabus",
  "other",
];

export const REPORT_STATUSES: readonly QuestionReportStatus[] = [
  "open",
  "resolved",
  "dismissed",
];

export const REPORT_REASON_LABEL: Record<ReportReason, string> = {
  incorrect_answer: "Incorrect answer key",
  ambiguous: "Ambiguous or unclear",
  typo: "Typo or formatting",
  duplicate: "Duplicate question",
  off_syllabus: "Off the LET syllabus",
  other: "Other",
};

export const REPORT_STATUS_LABEL: Record<QuestionReportStatus, string> = {
  open: "Open",
  resolved: "Resolved",
  dismissed: "Dismissed",
};

/** A one-line explanation of each state, for a badge's `title`. */
export const REPORT_STATUS_DESCRIPTION: Record<QuestionReportStatus, string> = {
  open: "Awaiting a moderator's decision.",
  resolved: "Actioned — the question is being put right.",
  dismissed: "Reviewed and judged not actionable.",
};

/** Whether a report is still awaiting a moderator. */
export function isReportOpen(status: QuestionReportStatus): boolean {
  return status === "open";
}
