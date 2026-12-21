import { useMemo } from "react";
import { useNavigate } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { BarChart3, ClipboardCheck, Gauge, ListChecks, PlayCircle, Target } from "lucide-react";
import { BarChart } from "@/components/ui/bar-chart";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import { ProgressBar } from "@/components/ui/progress";
import { Skeleton } from "@/components/ui/skeleton";
import { StatCard } from "@/components/ui/stat-card";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { apiFetch } from "@/lib/api";
import {
  MASTERY_STATUS_BADGE,
  MASTERY_STATUS_LABEL,
  MASTERY_STATUS_TONE,
  masteryStatus,
} from "@/lib/dashboard";
import type { Dashboard, SubjectMastery } from "@/lib/dashboard";
import { AREA_LABEL } from "@/lib/exams";

/** The page's whole shape while the payload is in flight, so nothing jumps. */
function ProgressSkeleton() {
  return (
    <div className="space-y-6">
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {Array.from({ length: 4 }, (_, index) => (
          <Skeleton key={index} className="h-24 w-full rounded-xl" />
        ))}
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <Skeleton className="h-80 w-full rounded-xl" />
        <Skeleton className="h-80 w-full rounded-xl" />
      </div>
      <Skeleton className="h-64 w-full rounded-xl" />
    </div>
  );
}

/** One row of the subject breakdown: the subject, its volume and its accuracy. */
function SubjectRow({ subject }: { subject: SubjectMastery }) {
  return (
    <TableRow>
      <TableCell className="min-w-40">
        <span className="block font-medium">{subject.subject}</span>
        <span className="block text-xs text-muted-foreground">{AREA_LABEL[subject.area]}</span>
      </TableCell>
      <TableCell className="text-right tabular-nums">{subject.answered}</TableCell>
      <TableCell className="text-right tabular-nums">{subject.correct}</TableCell>
      <TableCell className="min-w-40">
        <ProgressBar value={subject.mastery} tone={MASTERY_STATUS_TONE[subject.status]} showValue />
      </TableCell>
      <TableCell className="text-right">
        <Badge variant={MASTERY_STATUS_BADGE[subject.status]}>
          {MASTERY_STATUS_LABEL[subject.status]}
        </Badge>
      </TableCell>
    </TableRow>
  );
}

/**
 * The candidate's accuracy report.
 *
 * Like the dashboard, this reads the single `GET /dashboard` payload — the DSS
 * is the only place the measurements are computed, so this page re-renders the
 * same numbers at a deeper level of detail (every subject, not just the best and
 * worst) rather than recomputing them and risking a disagreement.
 */
function ProgressPage() {
  const navigate = useNavigate();

  const dashboardQuery = useQuery({
    queryKey: ["dashboard"],
    queryFn: () => apiFetch<{ data: Dashboard }>("/dashboard"),
  });

  const dashboard = dashboardQuery.data?.data;

  /* Weakest first: the table's job is to show where the marks are being lost,
     not simply to list subjects in the order the API happened to return them. */
  const subjects = useMemo<SubjectMastery[]>(
    () => [...(dashboard?.subject_mastery ?? [])].sort((a, b) => a.mastery - b.mastery),
    [dashboard?.subject_mastery],
  );

  const hasEvidence = subjects.length > 0 || (dashboard?.summary.total_answered ?? 0) > 0;

  return (
    <div className="space-y-6">
      <PageHeader
        title="Progress"
        description="Accuracy by subject and topic, measured across your finished sittings."
        breadcrumbs={[{ label: "Dashboard", to: "/student" }, { label: "Progress" }]}
        actions={
          <Button onClick={() => navigate("/student/practice")}>
            <PlayCircle aria-hidden="true" />
            Build a drill
          </Button>
        }
      />

      {dashboardQuery.isError && (
        <FormAlert>Could not load your progress. Please try again.</FormAlert>
      )}

      {dashboardQuery.isPending || !dashboard ? (
        <ProgressSkeleton />
      ) : !hasEvidence ? (
        <EmptyState
          icon={<BarChart3 />}
          title="No progress measured yet"
          description="Sit a practice drill and this page will break your accuracy down by subject and topic."
          action={
            <Button onClick={() => navigate("/student/practice")}>
              <PlayCircle aria-hidden="true" />
              Build a practice drill
            </Button>
          }
        />
      ) : (
        <>
          {/* --- Headline numbers ------------------------------------------- */}
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
              label="Questions answered"
              value={dashboard.summary.total_answered}
              icon={<ListChecks />}
            />
            <StatCard
              label="Average score"
              value={`${Math.round(dashboard.summary.average_score)}%`}
              icon={<Gauge />}
            />
            <StatCard
              label="Completed exams"
              value={dashboard.summary.completed_exams}
              icon={<ClipboardCheck />}
            />
            <StatCard
              label="Exam readiness"
              value={`${Math.round(dashboard.readiness.score)}%`}
              icon={<Target />}
              hint="Weighted across all three LET areas"
            />
          </div>

          {/* --- Where the LET marks come from ------------------------------ */}
          {dashboard.readiness.breakdown.length > 0 && (
            <Card>
              <CardHeader>
                <CardTitle>Accuracy by LET area</CardTitle>
                <CardDescription>
                  How each area is contributing to your blended readiness score.
                </CardDescription>
              </CardHeader>
              <CardContent>
                <ul className="space-y-4">
                  {dashboard.readiness.breakdown.map((area) => (
                    <li key={area.area} className="space-y-1.5">
                      <div className="flex items-baseline justify-between gap-2 text-sm">
                        <span className="font-medium">{area.label}</span>
                        <span className="text-xs text-muted-foreground tabular-nums">
                          {Math.round(area.accuracy)}% · {Math.round(area.weight * 100)}% of the LET
                        </span>
                      </div>
                      <ProgressBar
                        value={area.accuracy}
                        tone={MASTERY_STATUS_TONE[masteryStatus(area.accuracy)]}
                      />
                    </li>
                  ))}
                </ul>
              </CardContent>
            </Card>
          )}

          {/* --- The two charts --------------------------------------------- */}
          <div className="grid gap-4 lg:grid-cols-2">
            <Card>
              <CardHeader>
                <CardTitle>Accuracy by subject</CardTitle>
                <CardDescription>Average accuracy across every finished sitting.</CardDescription>
              </CardHeader>
              <CardContent>
                <BarChart
                  labels={dashboard.subject_chart.labels}
                  values={dashboard.subject_chart.values}
                  valueLabel="accuracy"
                  label="Bar chart of average accuracy percentage by subject"
                  emptyLabel="No subject data yet."
                />
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle>Accuracy by topic</CardTitle>
                <CardDescription>Your six most-practised topics.</CardDescription>
              </CardHeader>
              <CardContent>
                <BarChart
                  labels={dashboard.topic_chart.labels}
                  values={dashboard.topic_chart.values}
                  valueLabel="accuracy"
                  label="Bar chart of average accuracy percentage by topic"
                  emptyLabel="No topic data yet."
                />
              </CardContent>
            </Card>
          </div>

          {/* --- The full subject breakdown --------------------------------- */}
          <Card>
            <CardHeader>
              <CardTitle>Subject breakdown</CardTitle>
              <CardDescription>
                Every subject you have been measured on, weakest first.
              </CardDescription>
            </CardHeader>
            <CardContent>
              {subjects.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                  No subject-level data yet — sit a drill to build this table.
                </p>
              ) : (
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Subject</TableHead>
                      <TableHead className="text-right">Answered</TableHead>
                      <TableHead className="text-right">Correct</TableHead>
                      <TableHead>Accuracy</TableHead>
                      <TableHead className="text-right">Band</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {subjects.map((subject) => (
                      <SubjectRow key={subject.subject_id} subject={subject} />
                    ))}
                  </TableBody>
                </Table>
              )}
            </CardContent>
          </Card>
        </>
      )}
    </div>
  );
}

export default ProgressPage;
