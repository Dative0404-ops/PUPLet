import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { History, Play } from "lucide-react";
import { AttemptStatusBadge, ExamModeBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { apiFetch } from "@/lib/api";
import { formatMoment } from "@/lib/exams";
import type { AttemptSummary } from "@/lib/exams";

/** Laravel's paginated resource collection. */
type Paginated<T> = {
  data: T[];
  meta: {
    current_page: number;
    last_page: number;
    total: number;
  };
};

/**
 * Every sitting the candidate has taken, newest first.
 *
 * A row still in progress offers "Resume" (back to the questions); a finished
 * one offers "Review" (the scored result). The list is the server's, paged at
 * twenty — the same shape the questions table uses.
 */
function ExamHistoryPage() {
  const navigate = useNavigate();
  const [page, setPage] = useState(1);

  const historyQuery = useQuery({
    queryKey: ["attempts", "history", page],
    queryFn: () => apiFetch<Paginated<AttemptSummary>>(`/attempts?page=${page}`),
    placeholderData: (previous) => previous,
  });

  const attempts = historyQuery.data?.data ?? [];
  const meta = historyQuery.data?.meta;

  return (
    <div className="space-y-6">
      <PageHeader
        title="Attempt history"
        description="Every practice drill and mock board exam you have sat."
        breadcrumbs={[{ label: "Dashboard", to: "/student" }, { label: "History" }]}
        actions={
          <Button variant="outline" onClick={() => navigate("/student/exams")}>
            <Play aria-hidden="true" />
            Take an exam
          </Button>
        }
      />

      {historyQuery.isError && (
        <FormAlert>Could not load your attempt history. Please try again.</FormAlert>
      )}

      <div className="overflow-hidden rounded-xl border border-border bg-surface">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Exam</TableHead>
              <TableHead>Status</TableHead>
              <TableHead>Score</TableHead>
              <TableHead>Started</TableHead>
              <TableHead className="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>

          <TableBody>
            {historyQuery.isPending &&
              Array.from({ length: 5 }, (_, index) => (
                <TableRow key={index}>
                  <TableCell colSpan={5}>
                    <Skeleton className="h-5 w-full" />
                  </TableCell>
                </TableRow>
              ))}

            {attempts.map((attempt) => (
              <TableRow key={attempt.id}>
                <TableCell>
                  <span className="flex flex-col gap-1">
                    <span className="font-medium">{attempt.exam_title ?? "—"}</span>
                    {attempt.mode && <ExamModeBadge mode={attempt.mode} className="w-fit" />}
                  </span>
                </TableCell>

                <TableCell>
                  <AttemptStatusBadge status={attempt.status} />
                </TableCell>

                <TableCell>
                  {attempt.percentage === null ? (
                    <span className="text-muted-foreground">—</span>
                  ) : (
                    <span className="flex items-center gap-2">
                      <span className="tabular-nums">{Math.round(attempt.percentage)}%</span>
                      <span className="text-xs text-muted-foreground">
                        {attempt.correct_count}/{attempt.total_questions}
                      </span>
                    </span>
                  )}
                </TableCell>

                <TableCell>
                  <span className="text-xs text-muted-foreground">
                    {formatMoment(attempt.started_at)}
                  </span>
                </TableCell>

                <TableCell className="text-right">
                  {attempt.status === "in_progress" ? (
                    <Button
                      variant="outline"
                      size="xs"
                      onClick={() => navigate(`/student/attempts/${attempt.id}`)}
                    >
                      <Play aria-hidden="true" />
                      Resume
                    </Button>
                  ) : (
                    <Button
                      variant="outline"
                      size="xs"
                      onClick={() => navigate(`/student/attempts/${attempt.id}/results`)}
                    >
                      Review
                    </Button>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>

        {!historyQuery.isPending && attempts.length === 0 && (
          <div className="p-4">
            <EmptyState
              icon={<History />}
              title="No attempts yet"
              description="Build a practice drill or sit a mock board exam, and it will show up here."
              action={
                <Button variant="outline" onClick={() => navigate("/student/practice")}>
                  Build a practice drill
                </Button>
              }
            />
          </div>
        )}
      </div>

      {meta && meta.last_page > 1 && (
        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
          <p>
            Page {meta.current_page} of {meta.last_page} · {meta.total} attempts
          </p>
          <div className="flex items-center gap-2">
            <Button
              variant="outline"
              size="xs"
              disabled={meta.current_page <= 1}
              onClick={() => setPage((current) => current - 1)}
            >
              Previous
            </Button>
            <Button
              variant="outline"
              size="xs"
              disabled={meta.current_page >= meta.last_page}
              onClick={() => setPage((current) => current + 1)}
            >
              Next
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}

export default ExamHistoryPage;
