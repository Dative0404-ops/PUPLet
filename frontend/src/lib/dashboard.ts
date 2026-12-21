/**
 * The dashboard and decision-support wire shape, mirroring
 * `App\Services\DssService::dashboard()` and `App\Http\Resources\StudyGoalResource`.
 *
 * The vocabulary here is the API's, not the page's: the mastery bands, the
 * readiness bands and the recommended difficulty are produced by the DSS and
 * only rendered here, so the payload and every card that reads it have to agree
 * on the same words.
 */
import type { AttemptStatus, AttemptSummary, ExamArea } from "@/lib/exams";
import type { Difficulty } from "@/lib/questions";

/**
 * How much a topic or subject is known. `unknown` means there is no evidence
 * yet — deliberately distinct from `weak`, which is a measured shortfall.
 */
export type MasteryStatus = "unknown" | "weak" | "developing" | "strong";

/** The verdict the readiness score falls into. */
export type ReadinessBand = "ready" | "approaching" | "not_ready";

/** Mastery for a single topic, measured over the candidate's own answers. */
export type TopicMastery = {
  topic_id: number;
  topic: string;
  subject_id: number;
  subject: string;
  area: ExamArea;
  answered: number;
  correct: number;
  mastery: number;
  status: MasteryStatus;
};

/** Mastery for a whole subject. */
export type SubjectMastery = {
  subject_id: number;
  subject: string;
  area: ExamArea;
  answered: number;
  correct: number;
  mastery: number;
  status: MasteryStatus;
};

/** A topic on the study list: its mastery, plus where it ranks and how to drill it. */
export type PriorityTopic = TopicMastery & {
  priority: number;
  recommended_difficulty: Difficulty;
};

/** One area's contribution to the blended readiness score. */
export type ReadinessBreakdown = {
  area: ExamArea;
  label: string;
  accuracy: number;
  weight: number;
};

/** The single 0–100 readiness figure, its band and the per-area working. */
export type Readiness = {
  score: number;
  band: ReadinessBand;
  breakdown: ReadinessBreakdown[];
};

/** The blueprint the DSS suggests sitting next. */
export type RecommendedExam = {
  title: string;
  area: ExamArea | null;
  subject_id: number | null;
  topic_id: number | null;
  difficulty: Difficulty;
  question_count: number;
  timed: boolean;
  duration_minutes: number;
};

/** One day of the suggested study week. */
export type StudyScheduleEntry = {
  day: number;
  date: string;
  label: string;
  focus: string;
  topic_id: number | null;
  subject: string | null;
  minutes: number;
  difficulty: Difficulty;
};

/** The recommended sitting, the topics behind it and the week to run it in. */
export type StudyPlan = {
  recommended_exam: RecommendedExam;
  focus_topics: PriorityTopic[];
  schedule: StudyScheduleEntry[];
};

/** One entry in the recent-activity feed: a started or a completed sitting. */
export type ActivityEntry = {
  type: "completed" | "started";
  attempt_id: number;
  exam_title: string | null;
  status: AttemptStatus;
  percentage: number | null;
  passed: boolean | null;
  at: string | null;
};

/** This week's numbers, measured against the targets. */
export type StudyGoalProgress = {
  weekly_exams: number;
  weekly_minutes: number;
  readiness: number;
};

/** The candidate's weekly targets plus their progress against them. */
export type StudyGoalSummary = {
  weekly_exams: number;
  weekly_minutes: number;
  target_readiness: number;
  progress: StudyGoalProgress;
};

export type DashboardSummary = {
  total_answered: number;
  average_score: number;
  completed_exams: number;
};

/** Labels and values for a bar chart. */
export type DashboardChart = {
  labels: string[];
  values: number[];
};

/** Everything the dashboard renders, in one payload. */
export type Dashboard = {
  summary: DashboardSummary;
  readiness: Readiness;
  strongest_subject: SubjectMastery | null;
  weakest_subject: SubjectMastery | null;
  study_next: PriorityTopic[];
  study_plan: StudyPlan;
  subject_mastery: SubjectMastery[];
  subject_chart: DashboardChart;
  topic_chart: DashboardChart;
  recent_results: AttemptSummary[];
  activity: ActivityEntry[];
  goal: StudyGoalSummary;
};

/** The singleton study goal from `GET /study-goal`. `id` is null until saved. */
export type StudyGoal = {
  id: number | null;
  weekly_exams: number;
  weekly_minutes: number;
  target_readiness: number;
};

/** The write payload for `PUT /study-goal`. Every field is optional. */
export type StudyGoalPayload = {
  weekly_exams?: number;
  weekly_minutes?: number;
  target_readiness?: number;
};

/** The bands the DSS classifies on — mirrored, never re-decided here. */
export const WEAK_BELOW = 60;
export const STRONG_AT = 80;

/** A band a measured percentage can actually fall into — never `unknown`. */
export type MasteryBand = Exclude<MasteryStatus, "unknown">;

/** Classify a raw mastery percentage into the band the API would give it. */
export function masteryStatus(value: number): MasteryBand {
  if (value < WEAK_BELOW) return "weak";
  if (value >= STRONG_AT) return "strong";
  return "developing";
}

export const MASTERY_STATUS_LABEL: Record<MasteryStatus, string> = {
  unknown: "No data",
  weak: "Weak",
  developing: "Developing",
  strong: "Strong",
};

export const READINESS_BAND_LABEL: Record<ReadinessBand, string> = {
  ready: "Ready",
  approaching: "Approaching",
  not_ready: "Not ready",
};

/** The one-line explanation the readiness card shows under the band. */
export const READINESS_BAND_HINT: Record<ReadinessBand, string> = {
  ready: "At or above the 75% pass mark — keep it sharp.",
  approaching: "Within reach of the pass mark; close the weakest areas.",
  not_ready: "Below the pass mark; work through the study plan.",
};

/** The badge variant each mastery band wears, matching the semantic tokens. */
export const MASTERY_STATUS_BADGE: Record<MasteryStatus, "success" | "warning" | "danger" | "neutral"> =
  {
    strong: "success",
    developing: "warning",
    weak: "danger",
    unknown: "neutral",
  };

/** The progress-bar tone each mastery band wears. */
export const MASTERY_STATUS_TONE: Record<MasteryStatus, "success" | "warning" | "danger" | "brand"> = {
  strong: "success",
  developing: "warning",
  weak: "danger",
  unknown: "brand",
};

/** The badge variant the readiness band wears. */
export const READINESS_BAND_BADGE: Record<ReadinessBand, "success" | "warning" | "danger"> = {
  ready: "success",
  approaching: "warning",
  not_ready: "danger",
};

/** The progress-bar tone the readiness band wears. */
export const READINESS_BAND_TONE: Record<ReadinessBand, "success" | "warning" | "danger"> = {
  ready: "success",
  approaching: "warning",
  not_ready: "danger",
};
