/**
 * The examination system's wire shape, mirroring the Laravel resources.
 *
 * The vocabularies live here rather than in the components that render them:
 * `ExamMode`, `AttemptStatus` and the three LET areas are the API's, and the
 * payloads, the filters, the badges and the review all have to agree on them.
 * Keep this file in step with `App\Http\Resources\ExamResource`,
 * `ExamAttemptResource`, `AttemptResultResource` and `AttemptSummaryResource`.
 */
import type { Difficulty, SubjectWithTopics } from "@/lib/questions";

export type { Difficulty };

/** What a sitting of an exam is for. */
export type ExamMode = "practice" | "mock_board";

/**
 * Which part of the LET a blueprint targets. The other dimensions the brief
 * calls "modes" — timed/untimed, topic-, difficulty- and subject-scoped — are
 * configuration columns, not separate modes.
 */
export type ExamArea = "gen_ed" | "prof_ed" | "major";

/** The lifecycle of an attempt. Only `in_progress` can still be answered. */
export type AttemptStatus = "in_progress" | "submitted" | "expired";

/** A nested subject, when an exam eager-loads it. */
export type ExamSubject = {
  id: number;
  code: string;
  name: string;
  category: string;
};

export type ExamTopic = {
  id: number;
  subject_id: number;
  name: string;
};

/** An exam blueprint, as the catalogue and results render it. */
export type Exam = {
  id: number;
  title: string;
  description: string | null;
  mode: ExamMode;
  timed: boolean;
  duration_minutes: number | null;
  area: ExamArea | null;
  subject_id: number | null;
  topic_id: number | null;
  difficulty: Difficulty | null;
  question_count: number;
  passing_percentage: number;
  is_published: boolean;
  subject?: ExamSubject;
  topic?: ExamTopic;
  created_at: string;
};

/** One item during a sitting — body and choices in display order, no answers. */
export type AttemptQuestion = {
  answer_id: number;
  question_id: number;
  position: number;
  body: string;
  options: string[];
  selected_index: number | null;
  flagged_for_review: boolean;
};

/** A sitting as the exam-taking screen consumes it. */
export type ExamAttempt = {
  id: number;
  exam_id: number;
  status: AttemptStatus;
  started_at: string | null;
  expires_at: string | null;
  submitted_at: string | null;
  /** Seconds left on the server's clock; null when untimed or finished. */
  remaining_seconds: number | null;
  /** The server's own time, so the client can correct for skew. */
  server_time: string;
  total_questions: number;
  answered_count: number;
  exam?: Exam;
  questions?: AttemptQuestion[];
};

/** One item in the post-exam review, where the answer is revealed. */
export type AttemptReviewItem = {
  question_id: number;
  position: number;
  body: string;
  options: string[];
  selected_index: number | null;
  correct_index: number | null;
  is_correct: boolean;
  flagged_for_review: boolean;
  explanation: string | null;
  difficulty: Difficulty;
};

/** The scored outcome of a finished sitting. */
export type AttemptResult = {
  id: number;
  exam_id: number;
  status: AttemptStatus;
  status_label: string;
  started_at: string | null;
  expires_at: string | null;
  submitted_at: string | null;
  time_taken_seconds: number | null;
  total_questions: number;
  answered_count: number;
  correct_count: number;
  percentage: number;
  passed: boolean;
  passing_percentage?: number;
  exam?: Exam;
  review?: AttemptReviewItem[];
};

/** One row in the attempt history. */
export type AttemptSummary = {
  id: number;
  exam_id: number;
  exam_title?: string;
  mode?: ExamMode;
  status: AttemptStatus;
  status_label: string;
  total_questions: number;
  answered_count: number;
  correct_count: number;
  percentage: number | null;
  passed: boolean | null;
  started_at: string | null;
  submitted_at: string | null;
};

/** The vocabularies and taxonomy the setup screen renders. */
export type ExamSetup = {
  categories: { value: ExamArea; label: string }[];
  difficulties: { value: Difficulty; label: string }[];
  subjects: SubjectWithTopics[];
};

/** The write payload for authoring a private practice blueprint. */
export type PracticePayload = {
  title: string;
  description?: string | null;
  timed: boolean;
  duration_minutes?: number | null;
  area?: ExamArea | null;
  subject_id?: number | null;
  topic_id?: number | null;
  difficulty?: Difficulty | null;
  question_count: number;
  passing_percentage?: number;
};

/** One autosave row: which item, and what changed about it. */
export type AnswerInput = {
  question_id: number;
  selected_index?: number | null;
  flagged_for_review?: boolean;
};

export const EXAM_MODES: readonly ExamMode[] = ["practice", "mock_board"];
export const AREAS: readonly ExamArea[] = ["gen_ed", "prof_ed", "major"];

export const EXAM_MODE_LABEL: Record<ExamMode, string> = {
  practice: "Practice",
  mock_board: "Mock Board Exam",
};

export const ATTEMPT_STATUS_LABEL: Record<AttemptStatus, string> = {
  in_progress: "In progress",
  submitted: "Submitted",
  expired: "Timed out",
};

export const AREA_LABEL: Record<ExamArea, string> = {
  gen_ed: "General Education",
  prof_ed: "Professional Education",
  major: "Major Area",
};

/** `m:ss` under an hour, `h:mm` above it. Null (untimed) reads as a dash. */
export function formatDuration(seconds: number | null): string {
  if (seconds === null) return "—";

  const total = Math.max(0, Math.floor(seconds));
  const minutes = Math.floor(total / 60);

  if (minutes >= 60) {
    return `${Math.floor(minutes / 60)}h ${minutes % 60}m`;
  }

  return `${minutes}:${String(total % 60).padStart(2, "0")}`;
}

/** A short local timestamp for history rows and result headers. */
export function formatMoment(value: string | null): string {
  if (value === null) return "—";

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return "—";

  return date.toLocaleString(undefined, {
    dateStyle: "medium",
    timeStyle: "short",
  });
}
