/**
 * The AI question-drafting wire shape, mirroring the Laravel resources.
 *
 * The status and type vocabularies live here rather than in the badge that
 * renders them: they are the API's, and the payload, the poll and the pills all
 * have to agree on the same four states. Keep this file in step with
 * `App\Http\Resources\QuestionGenerationResource` and
 * `App\Enums\QuestionGenerationStatus`.
 */
import type { AdminQuestion, BloomLevel, Difficulty } from "@/lib/questions";

/** Where a drafting batch is in the pipeline. */
export type QuestionGenerationStatus = "queued" | "processing" | "completed" | "failed";

/** How the drafted items are phrased. A directive to the generator, not a stored field. */
export type QuestionType = "standard" | "scenario_based";

/** The nested document a batch carries when the response eager-loads it. */
export type GenerationDocument = {
  id: number;
  title: string;
  page_count: number | null;
  original_name: string | null;
};

/** The nested subject a batch carries. */
export type GenerationSubject = {
  id: number;
  code: string;
  name: string;
  category: string;
};

/** The nested topic a batch carries, when one was chosen. */
export type GenerationTopic = {
  id: number;
  subject_id: number;
  name: string;
};

/** One line of the usage ledger. A batch has at most one per provider call. */
export type AiUsageLog = {
  id: number;
  question_generation_id: number | null;
  provider: string;
  model: string;
  prompt_tokens: number;
  completion_tokens: number;
  total_tokens: number;
  /** `decimal:6` on the server, so it arrives as a string. */
  cost_usd: string;
  created_at: string;
};

/**
 * One drafting batch.
 *
 * `questions` and `usage_logs` are only present on the polled detail — the batch
 * the queue endpoint hands back carries neither — so both are optional here.
 */
export type QuestionGeneration = {
  id: number;
  document_id: number;
  subject_id: number;
  topic_id: number | null;
  page_from: number;
  page_to: number;
  count: number;
  difficulty: Difficulty | null;
  question_type: QuestionType;
  bloom_level: BloomLevel | null;
  status: QuestionGenerationStatus;
  generated_count: number;
  failure_reason: string | null;
  requested_by: number | null;
  document?: GenerationDocument;
  subject?: GenerationSubject;
  topic?: GenerationTopic;
  questions?: AdminQuestion[];
  usage_logs?: AiUsageLog[];
  created_at: string;
  updated_at: string;
};

/**
 * The write payload, matching `GenerateQuestionsRequest`.
 *
 * `difficulty` and `bloom_level` are omitted rather than sent as null when the
 * admin left them "any": the request accepts a missing key, and a `null` there
 * would be a second way to say the same thing.
 */
export type GenerateQuestionsPayload = {
  document_id: number;
  page_from: number;
  page_to: number;
  subject_id: number;
  topic_id: number | null;
  count: number;
  difficulty: Difficulty | null;
  question_type: QuestionType;
  bloom_level: BloomLevel | null;
};

export const QUESTION_GENERATION_STATUSES: readonly QuestionGenerationStatus[] = [
  "queued",
  "processing",
  "completed",
  "failed",
];

export const QUESTION_TYPES: readonly QuestionType[] = ["standard", "scenario_based"];

export const QUESTION_GENERATION_STATUS_LABEL: Record<QuestionGenerationStatus, string> = {
  queued: "Queued",
  processing: "Drafting",
  completed: "Completed",
  failed: "Failed",
};

/** A one-line explanation of each state, for a badge's `title`. */
export const QUESTION_GENERATION_STATUS_DESCRIPTION: Record<QuestionGenerationStatus, string> = {
  queued: "Waiting to be picked up by the drafting queue.",
  processing: "The AI service is writing the questions.",
  completed: "Drafting finished — the items are ready to review.",
  failed: "Drafting did not finish — see the reason.",
};

export const QUESTION_TYPE_LABEL: Record<QuestionType, string> = {
  standard: "Standard",
  scenario_based: "Scenario-based",
};

/** The largest batch the API accepts in one request, matching `GenerateQuestionsRequest`. */
export const MAX_GENERATE_COUNT = 20;

/**
 * Whether the drafting pipeline is still working on a batch.
 *
 * The preview polls while the batch is in one of these states and stops once it
 * has settled, so a finished batch makes no further requests.
 */
export function isGenerationInFlight(status: QuestionGenerationStatus): boolean {
  return status === "queued" || status === "processing";
}
