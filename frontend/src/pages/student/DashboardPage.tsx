import { useMemo, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { zodResolver } from "@hookform/resolvers/zod";
import { useForm } from "react-hook-form";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  ArrowDownRight,
  CheckCircle2,
  ClipboardCheck,
  Gauge,
  ListChecks,
  PlayCircle,
  Sparkles,
  TrendingUp,
} from "lucide-react";
import { cn } from "cn";
import { z } from "zod";
import { useAuth } from "@/auth/auth-context";
import { BarChart } from "@/components/ui/bar-chart";
import { Badge, DifficultyBadge, ExamModeBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { FormAlert, FormField } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import { ProgressBar } from "@/components/ui/progress";
import { Skeleton } from "@/components/ui/skeleton";
import { StatCard } from "@/components/ui/stat-card";
import { toast } from "@/components/ui/toast";
import { apiFetch, jsonRequest } from "@/lib/api";
import { applyApiErrors } from "@/lib/api-errors";
import {
  MASTERY_STATUS_BADGE,
  MASTERY_STATUS_LABEL,
  MASTERY_STATUS_TONE,
  READINESS_BAND_BADGE,
  READINESS_BAND_HINT,
  READINESS_BAND_LABEL,
  READINESS_BAND_TONE,
  masteryStatus,
} from "@/lib/dashboard";
import type { Dashboard, PriorityTopic, RecommendedExam, StudyGoal, StudyGoalPayload } from "@/lib/dashboard";
import { AREA_LABEL, formatDuration, formatMoment } from "@/lib/exams";
import type { Exam, ExamAttempt, PracticePayload } from "@/lib/exams";

/**
 * Client-side mirror of `UpdateStudyGoalRequest`: every field optional, each
 * inside the range the API accepts. Values are strings because that is what the
 * number inputs hand back; the numbers are assembled at submit time.
 */
const goalSchema = z.object({
  weekly_exams: z
    .string()
    .refine((value) => /^\d+$/.test(value) && Number(value) >= 1 && Number(value) <= 30, {
      message: "Enter between 1 and 30.",
    }),
  weekly_minutes: z
    .string()
    .refine((value) => /^\d+$/.test(value) && Number(value) >= 15 && Number(value) <= 2400, {
      message: "Enter between 15 and 2400.",
    }),
  target_readiness: z
    .string()
    .refine((value) => /^\d+$/.test(value) && Number(value) >= 1 && Number(value) <= 100, {
      message: "Enter between 1 and 100.",
    }),
});

type GoalValues = z.infer<typeof goalSchema>;

const GOAL_FIELDS: readonly (keyof GoalValues & string)[] = [
  "weekly_exams",
  "weekly_minutes",
  "target_readiness",
];

/** The same defaults `StudyGoal::DEFAULTS` holds, used until the payload lands. */
const GOAL_DEFAULTS: GoalValues = {
  weekly_exams: "3",
  weekly_minutes: "180",
  target_readiness: "75",
};

/** One topic on the "Study next" list: its rank, how it is known, and what to drill. */
function StudyNextItem({ topic }: { topic: PriorityTopic }) {
  return (
    <li className="flex items-start gap-3 rounded-lg border border-border p-3">
      <span
        aria-hidden="true"
        className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary-soft-foreground tabular-nums"
      >
        {topic.priority}
      </span>

      <div className="min-w-0 flex-1 space-y-2">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <p className="min-w-0 font-medium">{topic.topic}</p>
          <span className="flex items-center gap-2">
            <Badge variant={MASTERY_STATUS_BADGE[topic.status]}>
              {MASTERY_STATUS_LABEL[topic.status]}
            </Badge>
            <DifficultyBadge difficulty={topic.recommended_difficulty} />
          </span>
        </div>

        <p className="text-xs text-muted-foreground">
          {topic.subject} · {AREA_LABEL[topic.area]} · {topic.answered} answered
        </p>

        <ProgressBar value={topic.mastery} tone={MASTERY_STATUS_TONE[topic.status]} showValue />
      </div>
    </li>
  );
}

/** This week's number against its target, with the fill turning green when met. */
function GoalMeter({
  label,
  value,
  target,
  unit,
}: {
  label: string;
  value: number;
  target: number;
  unit?: string;
}) {
  const met = target > 0 && value >= target;

  return (
    <div className="space-y-2">
      <p className="text-sm font-medium">{label}</p>
      <ProgressBar value={value} max={target} tone={met ? "success" : "brand"} />
      <p className="text-xs text-muted-foreground tabular-nums">
        {Math.round(value)}
        {unit ?? ""} of {Math.round(target)}
        {unit ?? ""}
        {met ? " · on track" : ""}
      </p>
    </div>
  );
}

/** The page's whole shape while the payload is in flight, so nothing jumps. */
function DashboardSkeleton() {
  return (
    <div className="space-y-6">
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {Array.from({ length: 5 }, (_, index) => (
          <Skeleton key={index} className="h-24 w-full rounded-xl" />
        ))}
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <Skeleton className="h-80 w-full rounded-xl" />
        <Skeleton className="h-80 w-full rounded-xl" />
      </div>
    </div>
  );
}

/**
 * The candidate's review overview.
 *
 * Everything on the page comes from one `GET /dashboard` payload — the DSS has
 * already done the arithmetic, so the two charts, the readiness card and the
 * study list are all renderings of the same measurement rather than four
 * independent calculations that could disagree.
 */
function DashboardPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const { isVerified } = useAuth();
  const [goalBanner, setGoalBanner] = useState<string | null>(null);

  const dashboardQuery = useQuery({
    queryKey: ["dashboard"],
    queryFn: () => apiFetch<{ data: Dashboard }>("/dashboard"),
  });

  const dashboard = dashboardQuery.data?.data;
  const goal = dashboard?.goal;

  /* The form re-syncs whenever the saved targets change, which is what makes a
     refetch after saving land back in the inputs. Keyed on the numbers, not the
     payload object, so an unrelated refetch does not clobber what is typed. */
  const goalValues = useMemo<GoalValues>(
    () => ({
      weekly_exams: String(goal?.weekly_exams ?? Number(GOAL_DEFAULTS.weekly_exams)),
      weekly_minutes: String(goal?.weekly_minutes ?? Number(GOAL_DEFAULTS.weekly_minutes)),
      target_readiness: String(goal?.target_readiness ?? Number(GOAL_DEFAULTS.target_readiness)),
    }),
    [goal?.weekly_exams, goal?.weekly_minutes, goal?.target_readiness],
  );

  const form = useForm<GoalValues>({
    resolver: zodResolver(goalSchema),
    defaultValues: goalValues,
    values: goalValues,
  });

  const saveGoal = useMutation({
    mutationFn: (payload: StudyGoalPayload) =>
      jsonRequest<{ data: StudyGoal }>("/study-goal", "PUT", payload),
    onSuccess: () => {
      setGoalBanner(null);
      toast.success("Study goal saved.");
      void queryClient.invalidateQueries({ queryKey: ["dashboard"] });
    },
    onError: (error) => setGoalBanner(applyApiErrors(error, form.setError, GOAL_FIELDS)),
  });

  const onSubmitGoal = form.handleSubmit((values) => {
    saveGoal.mutate({
      weekly_exams: Number(values.weekly_exams),
      weekly_minutes: Number(values.weekly_minutes),
      target_readiness: Number(values.target_readiness),
    });
  });

  /* The recommendation carries everything a drill needs — scope, difficulty and
     length — so it can be started here without a trip to the setup screen. */
  const startDrill = useMutation({
    mutationFn: async (plan: RecommendedExam) => {
      const payload: PracticePayload = {
        title: plan.title,
        timed: plan.timed,
        duration_minutes: plan.timed ? plan.duration_minutes : null,
        area: plan.area,
        subject_id: plan.subject_id,
        topic_id: plan.topic_id,
        difficulty: plan.difficulty,
        question_count: plan.question_count,
      };

      const exam = await jsonRequest<{ data: Exam }>("/exams", "POST", payload);
      const attempt = await jsonRequest<{ data: ExamAttempt }>(
        `/exams/${exam.data.id}/attempts`,
        "POST",
      );

      return attempt.data;
    },
    onSuccess: (attempt) => navigate(`/student/attempts/${attempt.id}`),
    onError: (error) =>
      toast.error(error instanceof Error ? error.message : "Could not start the drill."),
  });

  return (
    <div className="space-y-6">
      <PageHeader
        title="Dashboard"
        description="Your review at a glance — what you have done, and what to do next."
        breadcrumbs={[{ label: "Dashboard" }]}
        actions={
          <>
            <Button onClick={() => navigate("/student/exams")}>
              <PlayCircle aria-hidden="true" />
              Take an exam
            </Button>
            <Button variant="outline" onClick={() => navigate("/student/history")}>
              History
            </Button>
          </>
        }
      />

      {dashboardQuery.isError && (
        <FormAlert>Could not load your dashboard. Please try again.</FormAlert>
      )}

      {dashboardQuery.isPending || !dashboard ? (
        <DashboardSkeleton />
      ) : (
        <>
          {/* --- Headline numbers ------------------------------------------- */}
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <StatCard
              label="Questions answered"
              value={dashboard.summary.total_answered}
              icon={<ListChecks />}
            />
            <StatCard
              label="Average score"
              value={`${Math.round(dashboard.summary.average_score)}%`}
              icon={<Gauge />}
              hint={`Across ${dashboard.summary.completed_exams} completed ${
                dashboard.summary.completed_exams === 1 ? "sitting" : "sittings"
              }`}
            />
            <StatCard
              label="Completed exams"
              value={dashboard.summary.completed_exams}
              icon={<ClipboardCheck />}
            />
            <StatCard
              label="Strongest subject"
              value={
                dashboard.strongest_subject === null
                  ? "—"
                  : `${Math.round(dashboard.strongest_subject.mastery)}%`
              }
              icon={<TrendingUp />}
              hint={
                dashboard.strongest_subject === null
                  ? "Sit a drill to find one"
                  : `${dashboard.strongest_subject.subject} · ${AREA_LABEL[dashboard.strongest_subject.area]}`
              }
            />
            <StatCard
              label="Weakest subject"
              value={
                dashboard.weakest_subject === null
                  ? "—"
                  : `${Math.round(dashboard.weakest_subject.mastery)}%`
              }
              icon={<ArrowDownRight />}
              hint={
                dashboard.weakest_subject === null
                  ? "Sit a drill to find one"
                  : `${dashboard.weakest_subject.subject} · ${AREA_LABEL[dashboard.weakest_subject.area]}`
              }
            />
          </div>

          {/* --- Readiness and what to study -------------------------------- */}
          <div className="grid gap-4 lg:grid-cols-2">
            <Card>
              <CardHeader>
                <CardTitle>Exam readiness</CardTitle>
                <CardDescription>
                  Weighted across General Education, Professional Education and your Major area.
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="flex items-end justify-between gap-4">
                  <span className="font-heading text-4xl leading-none font-semibold tabular-nums">
                    {Math.round(dashboard.readiness.score)}%
                  </span>
                  <Badge variant={READINESS_BAND_BADGE[dashboard.readiness.band]}>
                    {READINESS_BAND_LABEL[dashboard.readiness.band]}
                  </Badge>
                </div>

                <ProgressBar
                  value={dashboard.readiness.score}
                  tone={READINESS_BAND_TONE[dashboard.readiness.band]}
                />

                <p className="text-sm text-muted-foreground">
                  {READINESS_BAND_HINT[dashboard.readiness.band]}
                </p>

                {dashboard.readiness.breakdown.length === 0 ? (
                  <p className="text-sm text-muted-foreground">
                    Sit a practice drill to unlock your readiness score.
                  </p>
                ) : (
                  <ul className="space-y-3 border-t border-border pt-4">
                    {dashboard.readiness.breakdown.map((area) => (
                      <li key={area.area} className="space-y-1.5">
                        <div className="flex items-baseline justify-between gap-2 text-sm">
                          <span className="font-medium">{area.label}</span>
                          <span className="text-xs text-muted-foreground tabular-nums">
                            {Math.round(area.accuracy)}% · {Math.round(area.weight * 100)}% of the
                            LET
                          </span>
                        </div>
                        <ProgressBar
                          value={area.accuracy}
                          tone={MASTERY_STATUS_TONE[masteryStatus(area.accuracy)]}
                        />
                      </li>
                    ))}
                  </ul>
                )}
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle>Study next</CardTitle>
                <CardDescription>
                  Your weakest topics, in the order worth attacking them.
                </CardDescription>
              </CardHeader>
              <CardContent>
                {dashboard.study_next.length === 0 ? (
                  <div className="space-y-3">
                    <p className="text-sm text-muted-foreground">
                      No weak spots measured yet — sit a practice drill and the ranking will build
                      itself.
                    </p>
                    <Button
                      variant="outline"
                      size="sm"
                      onClick={() => navigate("/student/practice")}
                    >
                      <PlayCircle aria-hidden="true" />
                      Build a practice drill
                    </Button>
                  </div>
                ) : (
                  <ol className="space-y-3">
                    {dashboard.study_next.map((topic) => (
                      <StudyNextItem key={topic.topic_id} topic={topic} />
                    ))}
                  </ol>
                )}
              </CardContent>
            </Card>
          </div>

          {/* --- Charts ----------------------------------------------------- */}
          <div className="grid gap-4 lg:grid-cols-2">
            <Card>
              <CardHeader>
                <CardTitle>Mastery by subject</CardTitle>
                <CardDescription>Average accuracy across every finished sitting.</CardDescription>
              </CardHeader>
              <CardContent>
                <BarChart
                  labels={dashboard.subject_chart.labels}
                  values={dashboard.subject_chart.values}
                  label="Bar chart of average mastery percentage by subject"
                  emptyLabel="No subject data yet."
                />
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle>Mastery by topic</CardTitle>
                <CardDescription>Your six most-practised topics.</CardDescription>
              </CardHeader>
              <CardContent>
                <BarChart
                  labels={dashboard.topic_chart.labels}
                  values={dashboard.topic_chart.values}
                  label="Bar chart of average mastery percentage by topic"
                  emptyLabel="No topic data yet."
                />
              </CardContent>
            </Card>
          </div>

          {/* --- The suggested sitting and the week to run it in ------------- */}
          <Card>
            <CardHeader>
              <CardTitle>Recommended next</CardTitle>
              <CardDescription>What to sit next, and the week to run it in.</CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">
              <div className="flex flex-col gap-3 rounded-lg border border-border bg-surface-muted p-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0 space-y-2">
                  <p className="flex items-center gap-2 font-medium">
                    <Sparkles aria-hidden="true" className="size-4 text-primary-text" />
                    {dashboard.study_plan.recommended_exam.title}
                  </p>
                  <div className="flex flex-wrap items-center gap-2">
                    <DifficultyBadge
                      difficulty={dashboard.study_plan.recommended_exam.difficulty}
                    />
                    <Badge variant="outline">
                      {dashboard.study_plan.recommended_exam.question_count} questions
                    </Badge>
                    <Badge variant="outline">
                      {dashboard.study_plan.recommended_exam.timed
                        ? `Timed · ${formatDuration(
                            dashboard.study_plan.recommended_exam.duration_minutes * 60,
                          )}`
                        : "Untimed"}
                    </Badge>
                    {dashboard.study_plan.recommended_exam.area && (
                      <Badge variant="outline">
                        {AREA_LABEL[dashboard.study_plan.recommended_exam.area]}
                      </Badge>
                    )}
                  </div>
                </div>

                {isVerified ? (
                  <Button
                    className="shrink-0"
                    disabled={startDrill.isPending}
                    onClick={() => startDrill.mutate(dashboard.study_plan.recommended_exam)}
                  >
                    <PlayCircle aria-hidden="true" />
                    {startDrill.isPending ? "Starting…" : "Start drill"}
                  </Button>
                ) : (
                  <Button
                    className="shrink-0"
                    variant="outline"
                    onClick={() => navigate("/student/profile")}
                  >
                    Verify your email to start
                  </Button>
                )}
              </div>

              {dashboard.study_plan.schedule.length > 0 && (
                <div className="space-y-2">
                  <p className="text-sm font-medium">Suggested week</p>
                  <ul className="space-y-2">
                    {dashboard.study_plan.schedule.map((session) => (
                      <li
                        key={session.day}
                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border px-3 py-2"
                      >
                        <span className="flex min-w-0 items-center gap-3">
                          <span
                            aria-hidden="true"
                            className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary-soft-foreground tabular-nums"
                          >
                            {session.day}
                          </span>
                          <span className="min-w-0">
                            <span className="block truncate text-sm font-medium">
                              {session.focus}
                            </span>
                            <span className="block text-xs text-muted-foreground">
                              {session.label}, {session.date}
                              {session.subject ? ` · ${session.subject}` : ""}
                            </span>
                          </span>
                        </span>

                        <span className="flex shrink-0 items-center gap-2">
                          <Badge variant="outline">{session.minutes} min</Badge>
                          <DifficultyBadge difficulty={session.difficulty} />
                        </span>
                      </li>
                    ))}
                  </ul>
                </div>
              )}
            </CardContent>
          </Card>

          {/* --- History ----------------------------------------------------- */}
          <div className="grid gap-4 lg:grid-cols-2">
            <Card>
              <CardHeader>
                <CardTitle>Recent results</CardTitle>
                <CardDescription>Your last five finished sittings.</CardDescription>
              </CardHeader>
              <CardContent>
                {dashboard.recent_results.length === 0 ? (
                  <p className="text-sm text-muted-foreground">No finished sittings yet.</p>
                ) : (
                  <ul className="divide-y divide-border">
                    {dashboard.recent_results.map((result) => (
                      <li
                        key={result.id}
                        className="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                      >
                        <div className="min-w-0 space-y-1">
                          <Link
                            to={`/student/attempts/${result.id}/results`}
                            className="block truncate text-sm font-medium text-primary-text underline-offset-4 hover:underline"
                          >
                            {result.exam_title ?? "Untitled exam"}
                          </Link>
                          <span className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                            {result.mode && <ExamModeBadge mode={result.mode} />}
                            {formatMoment(result.submitted_at)}
                          </span>
                        </div>

                        <span className="flex shrink-0 items-center gap-2">
                          {result.percentage !== null && (
                            <span className="text-sm tabular-nums">
                              {Math.round(result.percentage)}%
                            </span>
                          )}
                          {result.passed !== null && (
                            <Badge variant={result.passed ? "success" : "danger"}>
                              {result.passed ? "Passed" : "Failed"}
                            </Badge>
                          )}
                        </span>
                      </li>
                    ))}
                  </ul>
                )}
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle>Activity</CardTitle>
                <CardDescription>Everything you have started or finished recently.</CardDescription>
              </CardHeader>
              <CardContent>
                {dashboard.activity.length === 0 ? (
                  <p className="text-sm text-muted-foreground">Nothing here yet.</p>
                ) : (
                  <ol className="space-y-3">
                    {dashboard.activity.map((entry) => (
                      <li key={entry.attempt_id} className="flex items-start gap-3">
                        <span
                          aria-hidden="true"
                          className={cn(
                            "mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full [&_svg]:size-3.5",
                            entry.type === "completed"
                              ? "bg-success text-success-foreground"
                              : "bg-info text-info-foreground",
                          )}
                        >
                          {entry.type === "completed" ? <CheckCircle2 /> : <PlayCircle />}
                        </span>

                        <div className="min-w-0 flex-1">
                          <p className="truncate text-sm font-medium">
                            {entry.exam_title ?? "Untitled exam"}
                          </p>
                          <p className="text-xs text-muted-foreground tabular-nums">
                            {entry.type === "completed" ? "Completed" : "Started"} ·{" "}
                            {formatMoment(entry.at)}
                            {entry.type === "completed" && entry.percentage !== null
                              ? ` · ${Math.round(entry.percentage)}%`
                              : ""}
                          </p>
                        </div>

                        {entry.type === "started" && (
                          <Button
                            variant="outline"
                            size="xs"
                            onClick={() => navigate(`/student/attempts/${entry.attempt_id}`)}
                          >
                            Resume
                          </Button>
                        )}
                      </li>
                    ))}
                  </ol>
                )}
              </CardContent>
            </Card>
          </div>

          {/* --- The weekly target ------------------------------------------- */}
          <Card>
            <CardHeader>
              <CardTitle>Study goal</CardTitle>
              <CardDescription>
                Set the weekly targets the dashboard measures you against.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">
              <div className="grid gap-4 sm:grid-cols-3">
                <GoalMeter
                  label="Exams this week"
                  value={dashboard.goal.progress.weekly_exams}
                  target={dashboard.goal.weekly_exams}
                />
                <GoalMeter
                  label="Minutes this week"
                  value={dashboard.goal.progress.weekly_minutes}
                  target={dashboard.goal.weekly_minutes}
                />
                <GoalMeter
                  label="Readiness"
                  value={dashboard.goal.progress.readiness}
                  target={dashboard.goal.target_readiness}
                  unit="%"
                />
              </div>

              <form
                className="grid gap-4 border-t border-border pt-5 sm:grid-cols-3"
                onSubmit={onSubmitGoal}
              >
                {goalBanner && <FormAlert className="sm:col-span-3">{goalBanner}</FormAlert>}

                <FormField
                  id="weekly_exams"
                  label="Exams per week"
                  type="number"
                  min={1}
                  max={30}
                  inputMode="numeric"
                  error={form.formState.errors.weekly_exams?.message}
                  {...form.register("weekly_exams")}
                />
                <FormField
                  id="weekly_minutes"
                  label="Minutes per week"
                  type="number"
                  min={15}
                  max={2400}
                  inputMode="numeric"
                  error={form.formState.errors.weekly_minutes?.message}
                  {...form.register("weekly_minutes")}
                />
                <FormField
                  id="target_readiness"
                  label="Target readiness (%)"
                  type="number"
                  min={1}
                  max={100}
                  inputMode="numeric"
                  error={form.formState.errors.target_readiness?.message}
                  {...form.register("target_readiness")}
                />

                <div className="sm:col-span-3">
                  <Button type="submit" disabled={saveGoal.isPending}>
                    {saveGoal.isPending ? "Saving…" : "Save goal"}
                  </Button>
                </div>
              </form>
            </CardContent>
          </Card>
        </>
      )}
    </div>
  );
}

export default DashboardPage;
