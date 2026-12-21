import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Bookmark, Check, History, RotateCcw, X } from "lucide-react";
import { cn } from "cn";
import { AttemptStatusBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import { ProgressBar } from "@/components/ui/progress";
import { Skeleton } from "@/components/ui/skeleton";
import { apiFetch, jsonRequest } from "@/lib/api";
import { formatDuration, formatMoment } from "@/lib/exams";
import type { AttemptResult, AttemptReviewItem, ExamAttempt } from "@/lib/exams";

const LETTERS = ["A", "B", "C", "D"];

/** A single statistic in the score strip. */
function Stat({ label, value }: { label: string; value: string }) {
  return (
    <div className="space-y-0.5">
      <dt className="text-xs tracking-wide text-muted-foreground uppercase">{label}</dt>
      <dd className="font-heading text-lg font-semibold tabular-nums">{value}</dd>
    </div>
  );
}

/** One reviewed question: the choices, what was marked, and why. */
function ReviewCard({ item }: { item: AttemptReviewItem }) {
  const choseNothing = item.selected_index === null;

  return (
    <Card>
      <CardHeader>
        <div className="flex items-start justify-between gap-3">
          <CardTitle className="text-sm">
            Question {item.position + 1}
          </CardTitle>
          <span className="flex items-center gap-2">
            {item.flagged_for_review && (
              <Bookmark aria-hidden="true" className="size-4 fill-warning-solid text-warning-solid" />
            )}
            <span
              className={cn(
                "inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium",
                item.is_correct
                  ? "border-success-border bg-success text-success-foreground"
                  : "border-danger-border bg-danger text-danger-foreground",
              )}
            >
              {item.is_correct ? (
                <Check aria-hidden="true" className="size-3" />
              ) : (
                <X aria-hidden="true" className="size-3" />
              )}
              {item.is_correct ? "Correct" : choseNothing ? "Unanswered" : "Incorrect"}
            </span>
          </span>
        </div>
      </CardHeader>

      <CardContent className="space-y-3">
        <p className="text-sm leading-relaxed">{item.body}</p>

        <ul className="space-y-2">
          {item.options.map((option, index) => {
            const isCorrect = index === item.correct_index;
            const isChosen = index === item.selected_index;

            return (
              <li
                key={index}
                className={cn(
                  "flex items-start gap-3 rounded-lg border px-3 py-2 text-sm",
                  isCorrect
                    ? "border-success-border bg-success"
                    : isChosen
                      ? "border-danger-border bg-danger"
                      : "border-border bg-surface",
                )}
              >
                <span
                  aria-hidden="true"
                  className={cn(
                    "mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full border text-xs font-semibold",
                    isCorrect
                      ? "border-success-border text-success-foreground"
                      : isChosen
                        ? "border-danger-border text-danger-foreground"
                        : "border-border-strong text-muted-foreground",
                  )}
                >
                  {LETTERS[index]}
                </span>
                <span className="flex-1">{option}</span>
                {isCorrect && (
                  <span className="text-xs font-medium text-success-foreground">Correct answer</span>
                )}
                {isChosen && !isCorrect && (
                  <span className="text-xs font-medium text-danger-foreground">Your answer</span>
                )}
              </li>
            );
          })}
        </ul>

        {item.explanation && (
          <div className="rounded-lg border border-border bg-surface-muted px-3 py-2 text-sm">
            <p className="mb-1 text-xs font-medium tracking-wide text-muted-foreground uppercase">
              Explanation
            </p>
            <p className="text-pretty">{item.explanation}</p>
          </div>
        )}
      </CardContent>
    </Card>
  );
}

/**
 * The scored outcome.
 *
 * `review` is where the answers are finally revealed — the sitting payload
 * never carried them — so this is the one screen that can say which choice was
 * correct and why.
 */
function ExamResultPage() {
  const { attemptId } = useParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [banner, setBanner] = useState<string | null>(null);

  const resultQuery = useQuery({
    queryKey: ["attempt", attemptId, "results"],
    queryFn: () => apiFetch<{ data: AttemptResult }>(`/attempts/${attemptId}/results`),
    enabled: attemptId !== undefined,
  });

  const result = resultQuery.data?.data;

  /* An unfinished sitting has no result to show — send the candidate back. */
  useEffect(() => {
    if (result && result.status === "in_progress") {
      navigate(`/student/attempts/${result.id}`, { replace: true });
    }
  }, [result, navigate]);

  const retake = useMutation({
    mutationFn: () =>
      jsonRequest<{ data: ExamAttempt }>(`/attempts/${attemptId}/retake`, "POST"),
    onSuccess: (response) => {
      void queryClient.invalidateQueries({ queryKey: ["attempts", "history"] });
      navigate(`/student/attempts/${response.data.id}`);
    },
    onError: () =>
      setBanner("Could not start a retake. Please try again."),
  });

  if (resultQuery.isPending) {
    return (
      <div className="space-y-4">
        <Skeleton className="h-10 w-64" />
        <Skeleton className="h-40 w-full" />
        <Skeleton className="h-64 w-full" />
      </div>
    );
  }

  if (resultQuery.isError || !result) {
    return <FormAlert>Could not load these results. Please try again.</FormAlert>;
  }

  if (result.status === "in_progress") {
    return <FormAlert>Returning you to the exam…</FormAlert>;
  }

  const review = result.review ?? [];
  const passing = result.passing_percentage ?? result.exam?.passing_percentage ?? 75;

  return (
    <div className="space-y-6">
      <PageHeader
        title={result.exam?.title ?? "Exam results"}
        description={`Submitted ${formatMoment(result.submitted_at)}`}
        breadcrumbs={[
          { label: "Dashboard", to: "/student" },
          { label: "History", to: "/student/history" },
          { label: "Results" },
        ]}
        actions={
          <span className="flex items-center gap-2">
            <Button variant="outline" onClick={() => navigate("/student/history")}>
              <History aria-hidden="true" />
              History
            </Button>
            <Button disabled={retake.isPending} onClick={() => retake.mutate()}>
              <RotateCcw aria-hidden="true" />
              {retake.isPending ? "Starting…" : "Retake"}
            </Button>
          </span>
        }
      />

      {banner && <FormAlert>{banner}</FormAlert>}

      <Card>
        <CardContent className="space-y-5">
          <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
            <div className="space-y-1">
              <p className="text-sm text-muted-foreground">
                {result.passed ? "You passed." : "Not a pass this time."}
              </p>
              <p className="font-heading text-4xl font-semibold tabular-nums">
                {Math.round(result.percentage)}%
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <span
                className={cn(
                  "inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-medium",
                  result.passed
                    ? "border-success-border bg-success text-success-foreground"
                    : "border-danger-border bg-danger text-danger-foreground",
                )}
              >
                {result.passed ? (
                  <Check aria-hidden="true" className="size-4" />
                ) : (
                  <X aria-hidden="true" className="size-4" />
                )}
                {result.passed ? "Passed" : "Failed"}
              </span>
              <AttemptStatusBadge status={result.status} />
            </div>
          </div>

          <ProgressBar
            value={result.percentage}
            tone={result.passed ? "success" : "danger"}
            label={`Passing mark: ${passing}%`}
            showValue
          />

          <dl className="grid grid-cols-2 gap-4 border-t border-border pt-4 sm:grid-cols-4">
            <Stat label="Correct" value={`${result.correct_count}/${result.total_questions}`} />
            <Stat label="Answered" value={`${result.answered_count}/${result.total_questions}`} />
            <Stat label="Time taken" value={formatDuration(result.time_taken_seconds)} />
            <Stat label="Started" value={formatMoment(result.started_at)} />
          </dl>
        </CardContent>
      </Card>

      <div className="space-y-4">
        <h2 className="font-heading text-lg font-semibold">Review</h2>

        {review.length === 0 ? (
          <EmptyState
            title="No questions to review"
            description="This attempt has no recorded items."
          />
        ) : (
          review.map((item) => <ReviewCard key={item.question_id} item={item} />)
        )}
      </div>
    </div>
  );
}

export default ExamResultPage;
