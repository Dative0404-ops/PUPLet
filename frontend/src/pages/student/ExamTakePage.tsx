import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Bookmark, ChevronLeft, ChevronRight, Clock, Send } from "lucide-react";
import { cn } from "cn";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { FormAlert } from "@/components/ui/form";
import { Modal } from "@/components/ui/modal";
import { PageHeader } from "@/components/ui/page-header";
import { ProgressBar } from "@/components/ui/progress";
import { Skeleton } from "@/components/ui/skeleton";
import { toast } from "@/components/ui/toast";
import { apiFetch, jsonRequest } from "@/lib/api";
import type { AnswerInput, AttemptQuestion, AttemptResult, ExamAttempt } from "@/lib/exams";

/** A countdown always reads as a clock, even past the hour. */
function clock(seconds: number): string {
  const total = Math.max(0, Math.floor(seconds));
  const hours = Math.floor(total / 3600);
  const minutes = Math.floor((total % 3600) / 60);
  const secs = total % 60;
  const pad = (value: number) => String(value).padStart(2, "0");

  return hours > 0 ? `${hours}:${pad(minutes)}:${pad(secs)}` : `${minutes}:${pad(secs)}`;
}

/** What the candidate has decided about one item, held locally until autosaved. */
type AnswerState = Record<number, { selected_index: number | null; flagged_for_review: boolean }>;

const LETTERS = ["A", "B", "C", "D"];

/** How long a change sits still before it is written back. */
const AUTOSAVE_DELAY = 800;

/**
 * The exam-taking screen.
 *
 * The clock is the server's: the countdown starts from `remaining_seconds` and
 * is corrected against `server_time`, and when it reaches zero the client
 * submits — but the server is the authority, so a late answer is scored as
 * finished rather than accepted (see `ExamAttemptService::freshIfExpired`).
 *
 * Choices and flags are held locally and autosaved on a debounce; the same rows
 * ride along with the final submit, so nothing typed in the last second is lost.
 */
function ExamTakePage() {
  const { attemptId } = useParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const [answers, setAnswers] = useState<AnswerState>({});
  const [position, setPosition] = useState(0);
  const [deadline, setDeadline] = useState<number | null>(null);
  const [secondsLeft, setSecondsLeft] = useState<number | null>(null);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [banner, setBanner] = useState<string | null>(null);

  const dirtyRef = useRef<Map<number, AnswerInput>>(new Map());
  const saveTimerRef = useRef<number | null>(null);
  const initializedRef = useRef<number | null>(null);
  const autoSubmittedRef = useRef(false);

  const attemptQuery = useQuery({
    queryKey: ["attempt", attemptId],
    queryFn: () => apiFetch<{ data: ExamAttempt }>(`/attempts/${attemptId}`),
    enabled: attemptId !== undefined,
    refetchOnWindowFocus: false,
  });

  const attempt = attemptQuery.data?.data;

  const questions = useMemo<AttemptQuestion[]>(
    () => [...(attempt?.questions ?? [])].sort((a, b) => a.position - b.position),
    [attempt],
  );

  const save = useMutation({
    mutationFn: (rows: AnswerInput[]) =>
      jsonRequest<{ data: ExamAttempt }>(`/attempts/${attemptId}/answers`, "PATCH", {
        answers: rows,
      }),
    onSuccess: (response) => {
      // The server may have run out the clock while the client was talking.
      if (response.data.status !== "in_progress") {
        navigate(`/student/attempts/${attemptId}/results`, { replace: true });
      }
    },
    onError: () => setBanner("Autosave failed. Check your connection — your work is still here."),
  });

  const submit = useMutation({
    mutationFn: (rows: AnswerInput[]) =>
      jsonRequest<{ data: AttemptResult }>(`/attempts/${attemptId}/submit`, "POST", {
        answers: rows,
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["attempts", "history"] });
      navigate(`/student/attempts/${attemptId}/results`, { replace: true });
    },
    onError: () => {
      autoSubmittedRef.current = false;
      setBanner("Could not submit your exam. Please try again.");
    },
  });

  /** Hand the pending rows to the server, once, and forget them. */
  const flush = useCallback(() => {
    if (saveTimerRef.current !== null) {
      window.clearTimeout(saveTimerRef.current);
      saveTimerRef.current = null;
    }

    const rows = Array.from(dirtyRef.current.values());
    dirtyRef.current.clear();

    if (rows.length > 0) save.mutate(rows);
  }, [save]);

  /** Close the sitting with whatever is pending. */
  const finish = useCallback(() => {
    if (saveTimerRef.current !== null) {
      window.clearTimeout(saveTimerRef.current);
      saveTimerRef.current = null;
    }

    const rows = Array.from(dirtyRef.current.values());
    dirtyRef.current.clear();

    submit.mutate(rows);
  }, [submit]);

  /** Remember a change, then write it back once the candidate pauses. */
  const queue = useCallback(
    (row: AnswerInput) => {
      const previous = dirtyRef.current.get(row.question_id);
      dirtyRef.current.set(row.question_id, { ...previous, ...row });

      if (saveTimerRef.current !== null) window.clearTimeout(saveTimerRef.current);
      saveTimerRef.current = window.setTimeout(flush, AUTOSAVE_DELAY);
    },
    [flush],
  );

  /* Seed the local answers, the navigator and the countdown, once, from the sitting. */
  useEffect(() => {
    if (!attempt || attempt.status !== "in_progress" || initializedRef.current === attempt.id) {
      return;
    }

    initializedRef.current = attempt.id;

    const seed: AnswerState = {};
    for (const question of attempt.questions ?? []) {
      seed[question.question_id] = {
        selected_index: question.selected_index,
        flagged_for_review: question.flagged_for_review,
      };
    }

    setAnswers(seed);
    setPosition(0);

    if (attempt.remaining_seconds !== null) {
      setDeadline(Date.now() + attempt.remaining_seconds * 1000);
      setSecondsLeft(attempt.remaining_seconds);
    }
  }, [attempt]);

  /* A finished sitting has nothing left to answer — go straight to the review. */
  useEffect(() => {
    if (attempt && attempt.status !== "in_progress") {
      navigate(`/student/attempts/${attempt.id}/results`, { replace: true });
    }
  }, [attempt, navigate]);

  /* Tick the countdown, and submit once when it runs out. */
  useEffect(() => {
    if (deadline === null) return;

    const tick = () => {
      const left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
      setSecondsLeft(left);

      if (left <= 0 && !autoSubmittedRef.current) {
        autoSubmittedRef.current = true;
        toast.warning("Time is up. Submitting your answers.");
        finish();
      }
    };

    tick();
    const handle = window.setInterval(tick, 1000);

    return () => window.clearInterval(handle);
  }, [deadline, finish]);

  /* A last autosave must not be lost when the tab closes. */
  useEffect(() => {
    const onHide = () => flush();
    window.addEventListener("pagehide", onHide);

    return () => window.removeEventListener("pagehide", onHide);
  }, [flush]);

  const current = questions[position];
  const answeredCount = questions.filter(
    (question) => answers[question.question_id]?.selected_index != null,
  ).length;
  const flagCount = questions.filter(
    (question) => answers[question.question_id]?.flagged_for_review,
  ).length;

  const choose = (question: AttemptQuestion, index: number) => {
    setAnswers((state) => ({
      ...state,
      [question.question_id]: {
        selected_index: index,
        flagged_for_review: state[question.question_id]?.flagged_for_review ?? false,
      },
    }));
    queue({ question_id: question.question_id, selected_index: index });
  };

  const toggleFlag = (question: AttemptQuestion) => {
    const next = !(answers[question.question_id]?.flagged_for_review ?? false);

    setAnswers((state) => ({
      ...state,
      [question.question_id]: {
        selected_index: state[question.question_id]?.selected_index ?? null,
        flagged_for_review: next,
      },
    }));
    queue({ question_id: question.question_id, flagged_for_review: next });
  };

  if (attemptQuery.isPending) {
    return (
      <div className="space-y-4">
        <Skeleton className="h-10 w-64" />
        <Skeleton className="h-72 w-full" />
      </div>
    );
  }

  if (attemptQuery.isError || !attempt) {
    return <FormAlert>Could not load this exam attempt. Please try again.</FormAlert>;
  }

  if (attempt.status !== "in_progress" || questions.length === 0) {
    return (
      <div className="space-y-4">
        <FormAlert>
          This attempt is no longer in progress. Taking you to the results…
        </FormAlert>
      </div>
    );
  }

  const busy = submit.isPending;
  const urgent = secondsLeft !== null && secondsLeft <= 60;

  return (
    <div className="space-y-6">
      <PageHeader
        title={attempt.exam?.title ?? "Exam"}
        description={`Question ${position + 1} of ${questions.length}`}
        breadcrumbs={[
          { label: "Dashboard", to: "/student" },
          { label: "Exams", to: "/student/exams" },
          { label: attempt.exam?.title ?? "Attempt" },
        ]}
        actions={
          <span className="flex items-center gap-3">
            <span
              className={cn(
                "inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-sm font-medium tabular-nums",
                urgent
                  ? "border-danger-border bg-danger text-danger-foreground"
                  : "border-border bg-surface text-foreground",
              )}
              aria-live="off"
            >
              <Clock aria-hidden="true" className="size-4" />
              {secondsLeft === null ? "Untimed" : clock(secondsLeft)}
            </span>
            <Button disabled={busy} onClick={() => setConfirmOpen(true)}>
              <Send aria-hidden="true" />
              Submit
            </Button>
          </span>
        }
      />

      {banner && <FormAlert>{banner}</FormAlert>}

      <div className="grid gap-6 lg:grid-cols-[1fr_18rem]">
        {/* The question itself. */}
        <Card>
          <CardContent className="space-y-4">
            <div className="flex items-start justify-between gap-3">
              <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                Question {position + 1}
              </span>
              <Button
                variant={answers[current.question_id]?.flagged_for_review ? "secondary" : "ghost"}
                size="sm"
                onClick={() => toggleFlag(current)}
                aria-pressed={answers[current.question_id]?.flagged_for_review ?? false}
              >
                <Bookmark
                  aria-hidden="true"
                  className={
                    answers[current.question_id]?.flagged_for_review ? "fill-current" : undefined
                  }
                />
                {answers[current.question_id]?.flagged_for_review
                  ? "Marked for review"
                  : "Mark for review"}
              </Button>
            </div>

            <p className="text-base leading-relaxed">{current.body}</p>

            <ul className="space-y-2">
              {current.options.map((option, index) => {
                const selected = answers[current.question_id]?.selected_index === index;

                return (
                  <li key={index}>
                    <button
                      type="button"
                      onClick={() => choose(current, index)}
                      aria-pressed={selected}
                      className={cn(
                        "flex w-full items-start gap-3 rounded-lg border px-3 py-2.5 text-left text-sm transition-colors outline-none focus-visible:ring-3 focus-visible:ring-ring/50",
                        selected
                          ? "border-primary bg-primary-soft text-primary-soft-foreground"
                          : "border-border bg-surface hover:border-border-strong hover:bg-surface-muted",
                      )}
                    >
                      <span
                        className={cn(
                          "mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full border text-xs font-semibold",
                          selected
                            ? "border-primary bg-primary text-primary-foreground"
                            : "border-border-strong text-muted-foreground",
                        )}
                        aria-hidden="true"
                      >
                        {LETTERS[index]}
                      </span>
                      <span>{option}</span>
                    </button>
                  </li>
                );
              })}
            </ul>

            <div className="flex items-center justify-between gap-3 border-t border-border pt-4">
              <Button
                variant="outline"
                disabled={position === 0}
                onClick={() => setPosition((value) => Math.max(0, value - 1))}
              >
                <ChevronLeft aria-hidden="true" />
                Previous
              </Button>
              <Button
                variant="outline"
                disabled={position >= questions.length - 1}
                onClick={() => setPosition((value) => Math.min(questions.length - 1, value + 1))}
              >
                Next
                <ChevronRight aria-hidden="true" />
              </Button>
            </div>
          </CardContent>
        </Card>

        {/* The navigator: where am I, what is left, what is flagged. */}
        <Card className="lg:sticky lg:top-6 lg:self-start">
          <CardContent className="space-y-4">
            <ProgressBar
              value={answeredCount}
              max={questions.length}
              label="Answered"
              showValue
            />

            <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
              <span>{answeredCount} answered</span>
              <span>{questions.length - answeredCount} left</span>
              {flagCount > 0 && <span>{flagCount} flagged</span>}
            </div>

            <ol className="grid grid-cols-6 gap-1.5">
              {questions.map((question, index) => {
                const state = answers[question.question_id];
                const isAnswered = state?.selected_index != null;
                const isFlagged = state?.flagged_for_review ?? false;
                const isCurrent = index === position;

                return (
                  <li key={question.question_id}>
                    <button
                      type="button"
                      onClick={() => setPosition(index)}
                      aria-label={`Go to question ${index + 1}${
                        isAnswered ? ", answered" : ", unanswered"
                      }${isFlagged ? ", flagged for review" : ""}`}
                      aria-current={isCurrent ? "step" : undefined}
                      className={cn(
                        "relative flex size-8 items-center justify-center rounded-md border text-xs font-medium tabular-nums transition-colors outline-none focus-visible:ring-3 focus-visible:ring-ring/50",
                        isCurrent
                          ? "border-primary ring-2 ring-ring/40"
                          : "border-border",
                        isAnswered
                          ? "bg-primary-soft text-primary-soft-foreground"
                          : "bg-surface text-muted-foreground hover:bg-surface-muted",
                      )}
                    >
                      {index + 1}
                      {isFlagged && (
                        <Bookmark
                          aria-hidden="true"
                          className="absolute -top-1 -right-1 size-3 fill-warning-solid text-warning-solid"
                        />
                      )}
                    </button>
                  </li>
                );
              })}
            </ol>
          </CardContent>
        </Card>
      </div>

      <Modal
        open={confirmOpen}
        onOpenChange={setConfirmOpen}
        title="Submit this exam?"
        description="Your answers are final once submitted. Any unanswered items are marked wrong."
        footer={
          <>
            <Button variant="ghost" onClick={() => setConfirmOpen(false)} disabled={busy}>
              Keep working
            </Button>
            <Button
              disabled={busy}
              onClick={() => {
                setConfirmOpen(false);
                finish();
              }}
            >
              <Send aria-hidden="true" />
              {busy ? "Submitting…" : "Submit exam"}
            </Button>
          </>
        }
      >
        <p className="text-sm text-muted-foreground">
          You answered {answeredCount} of {questions.length} questions
          {flagCount > 0 ? `, with ${flagCount} flagged for review` : ""}.
        </p>
      </Modal>
    </div>
  );
}

export default ExamTakePage;
