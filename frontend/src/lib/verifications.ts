/**
 * The AI verification wire shape, mirroring the Laravel resource.
 *
 * The status vocabulary lives here rather than in the badge that renders it:
 * it is the API's, and the trigger, the poll and the pills all have to agree on
 * the same four states. Keep this file in step with
 * `App\Http\Resources\QuestionVerificationResource` and
 * `App\Enums\QuestionVerificationStatus`.
 */
import type { AdminQuestion } from "@/lib/questions";

/** Where an AI review of a question is in the pipeline. */
export type QuestionVerificationStatus = "queued" | "processing" | "completed" | "failed";

/** A page the verdict rests on, with the text it rests on. */
export type CitedPage = {
  page_number: number;
  excerpt: string;
};

/** A question already in the bank that reads like the one under review. */
export type DuplicateMatch = {
  question_id: number;
  /** Cosine similarity, 0–1. Higher reads as the closer match. */
  similarity: number;
  body: string;
};

/**
 * One AI verdict on a question, mirroring `QuestionVerificationResource`.
 *
 * The findings, the score folded from them and the evidence behind them are all
 * top level, so a verdict renders without a second lookup. The three
 * source-dependent checks are nullable: an item with no page behind it cannot be
 * judged for them, and `null` means "not assessed" rather than "passed".
 */
export type QuestionVerification = {
  id: number;
  question_id: number;
  status: QuestionVerificationStatus;
  provider: string | null;
  model: string | null;
  answer_correct: boolean | null;
  explanation_accurate: boolean | null;
  relevant_to_source: boolean | null;
  ambiguous: boolean | null;
  unsupported_info: boolean | null;
  /** The zero-based choice the model would key instead, when it disagrees. */
  recommended_index: number | null;
  quality_score: number | null;
  confidence: number | null;
  cited_pages: CitedPage[];
  duplicates: DuplicateMatch[];
  issues: string[];
  /** Whether a source page was available when the item was reviewed. */
  source_available: boolean;
  failure_reason: string | null;
  requested_by: number | null;
  /** Present only when the response eager-loads the reviewed question. */
  question?: AdminQuestion;
  created_at: string;
  updated_at: string;
};

export const QUESTION_VERIFICATION_STATUSES: readonly QuestionVerificationStatus[] = [
  "queued",
  "processing",
  "completed",
  "failed",
];

export const QUESTION_VERIFICATION_STATUS_LABEL: Record<QuestionVerificationStatus, string> = {
  queued: "Queued",
  processing: "Reviewing",
  completed: "Reviewed",
  failed: "Review failed",
};

/** A one-line explanation of each state, for a badge's `title`. */
export const QUESTION_VERIFICATION_STATUS_DESCRIPTION: Record<QuestionVerificationStatus, string> = {
  queued: "Waiting to be picked up by the review queue.",
  processing: "The AI service is checking the item against its source.",
  completed: "The AI verdict is in — a reviewer still decides.",
  failed: "The AI review did not finish — see the reason.",
};

/**
 * Whether the review pipeline is still working on a verdict.
 *
 * The queue polls while a verdict is in one of these states and stops once it
 * has settled, so a finished review makes no further requests.
 */
export function isVerificationInFlight(status: QuestionVerificationStatus): boolean {
  return status === "queued" || status === "processing";
}
