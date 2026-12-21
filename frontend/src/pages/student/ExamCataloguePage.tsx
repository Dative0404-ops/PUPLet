import { useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { useMutation, useQuery } from "@tanstack/react-query";
import { FileText, History, Play } from "lucide-react";
import { ExamModeBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import { Skeleton } from "@/components/ui/skeleton";
import { apiFetch, jsonRequest } from "@/lib/api";
import { AREA_LABEL, EXAM_MODE_LABEL, formatDuration } from "@/lib/exams";
import type { Exam, ExamAttempt } from "@/lib/exams";

/** One line of facts about a blueprint, the ones a candidate chooses by. */
function ExamFacts({ exam }: { exam: Exam }) {
  const facts = [
    exam.area ? AREA_LABEL[exam.area] : null,
    exam.subject?.name ?? null,
    exam.topic?.name ?? null,
    `${exam.question_count} questions`,
    exam.timed ? formatDuration((exam.duration_minutes ?? 0) * 60) : "Untimed",
    `Pass at ${exam.passing_percentage}%`,
  ].filter((fact): fact is string => fact !== null);

  return (
    <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
      {facts.map((fact, index) => (
        <span key={fact} className="flex items-center gap-2">
          {index > 0 && <span aria-hidden="true">·</span>}
          {fact}
        </span>
      ))}
    </p>
  );
}

/**
 * The published mock board exams.
 *
 * Starting one begins a sitting server-side: the questions are drawn and the
 * choices shuffled then, so the same exam reads differently on every retake.
 */
function ExamCataloguePage() {
  const navigate = useNavigate();
  const [banner, setBanner] = useState<string | null>(null);

  const examsQuery = useQuery({
    queryKey: ["exams", "catalogue"],
    queryFn: () => apiFetch<{ data: Exam[] }>("/exams?mode=mock_board"),
  });

  const start = useMutation({
    mutationFn: (exam: Exam) =>
      jsonRequest<{ data: ExamAttempt }>(`/exams/${exam.id}/attempts`, "POST"),
    onSuccess: (response) => navigate(`/student/attempts/${response.data.id}`),
    onError: (error) =>
      setBanner(
        error instanceof Error ? error.message : "Could not start this exam. Please try again.",
      ),
  });

  const exams = examsQuery.data?.data ?? [];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Mock board exams"
        description="Timed, full-length sittings with randomized questions and shuffled choices."
        breadcrumbs={[{ label: "Dashboard", to: "/student" }, { label: "Exams" }]}
        actions={
          <Button variant="outline" onClick={() => navigate("/student/history")}>
            <History aria-hidden="true" />
            History
          </Button>
        }
      />

      {banner && <FormAlert>{banner}</FormAlert>}

      {examsQuery.isError && (
        <FormAlert>Could not load the exam catalogue. Please try again.</FormAlert>
      )}

      {examsQuery.isPending ? (
        <div className="grid gap-4 md:grid-cols-2">
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className="h-40 w-full" />
          ))}
        </div>
      ) : exams.length === 0 ? (
        <EmptyState
          icon={<FileText />}
          title="No mock board exams published yet"
          description="A reviewer has not published one for this area. In the meantime you can build your own drill."
          action={
            <Button variant="outline" onClick={() => navigate("/student/practice")}>
              Build a practice drill
            </Button>
          }
        />
      ) : (
        <div className="grid gap-4 md:grid-cols-2">
          {exams.map((exam) => (
            <Card key={exam.id}>
              <CardHeader>
                <div className="flex items-center gap-2">
                  <ExamModeBadge mode={exam.mode} />
                  <span className="text-xs text-muted-foreground">
                    {EXAM_MODE_LABEL[exam.mode]}
                  </span>
                </div>
                <CardTitle>{exam.title}</CardTitle>
                {exam.description && <CardDescription>{exam.description}</CardDescription>}
              </CardHeader>

              <CardContent className="flex flex-col gap-3">
                <ExamFacts exam={exam} />
                <div>
                  <Button disabled={start.isPending} onClick={() => start.mutate(exam)}>
                    <Play aria-hidden="true" />
                    {start.isPending ? "Starting…" : "Start exam"}
                  </Button>
                </div>
              </CardContent>
            </Card>
          ))}
        </div>
      )}

      <p className="text-xs text-muted-foreground">
        Prefer to choose your own scope?{" "}
        <Link to="/student/practice" className="text-primary-text underline-offset-4 hover:underline">
          Build a practice drill
        </Link>
        .
      </p>
    </div>
  );
}

export default ExamCataloguePage;
