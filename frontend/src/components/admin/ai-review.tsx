import { useEffect, useRef, useState } from "react";
import { useMutation, useQuery } from "@tanstack/react-query";
import { Sparkles } from "lucide-react";
import { cn } from "cn";
import { Badge, QuestionVerificationStatusBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { toast } from "@/components/ui/toast";
import { ApiError, apiFetch, jsonRequest } from "@/lib/api";
import type { AdminQuestion } from "@/lib/questions";
import {
  QUESTION_VERIFICATION_STATUS_DESCRIPTION,
  isVerificationInFlight,
} from "@/lib/verifications";
import type { QuestionVerification } from "@/lib/verifications";

/**
 * How often the panel re-asks while a review is running. Polling is a function
 * of the verdict's own state, not a timer: it keeps this interval only while
 * the review is `queued`/`processing` and stops once it has settled.
 */
const POLL_MS = 3000;

/** A quality score reads at a glance: green when clean, red when unusable. */
function scoreVariant(score: number): "success" | "warning" | "danger" {
  if (score >= 85) return "success";
  if (score >= 60) return "warning";
  return "danger";
}

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You do not have permission to review questions.";
    if (error.status === 429) return "Too many requests. Please wait a moment and try again.";
    return error.message;
  }
  return "Something went wrong. Please try again.";
}

/**
 * The AI verdict at a glance: how the review ended, its score, and what it
 * flagged. Renders nothing before a question has ever been reviewed.
 *
 * The whole panel is advisory — the `title` carries the loose ends (the issues
 * and the near-duplicates) so a reviewer can read the reasoning without the
 * queue growing, but the decision stays with the Approve/Reject beside it.
 */
export function AiVerdict({
  verification,
  className,
}: {
  verification: QuestionVerification | null;
  className?: string;
}) {
  if (!verification) return null;

  const { status, quality_score, issues, duplicates, failure_reason } = verification;
  const flagged = issues.length + (duplicates.length > 0 ? 1 : 0);

  const detail =
    status === "failed"
      ? failure_reason ?? QUESTION_VERIFICATION_STATUS_DESCRIPTION.failed
      : [
          ...issues,
          ...duplicates.map(
            (match) =>
              `Duplicate (${Math.round(match.similarity * 100)}%): ${match.body}`,
          ),
        ].join("\n");

  return (
    <span className={cn("inline-flex flex-wrap items-center gap-1.5", className)}>
      <QuestionVerificationStatusBadge status={status} />

      {status === "completed" && quality_score !== null && (
        <Badge variant={scoreVariant(quality_score)} title="AI quality score, 0–100">
          Quality {quality_score}
        </Badge>
      )}

      {status === "completed" && flagged > 0 && (
        <Badge variant="warning" title={detail || undefined}>
          {flagged} {flagged === 1 ? "flag" : "flags"}
        </Badge>
      )}
    </span>
  );
}

/**
 * The AI review trigger, with the verdict it produces shown beside it.
 *
 * Clicking runs `POST /admin/questions/{id}/verifications`, which answers 202
 * with the review row; from there the panel polls `GET /admin/verifications/{id}`
 * until the verdict settles and refreshes the page that hosts it. The trigger
 * is additive: it never moves a question into the examinable pool, so the manual
 * Approve/Reject buttons stay the only way an item is signed off.
 *
 * `question.verification` seeds the panel from whatever the list already
 * eager-loaded, so a verdict survives navigation back to the queue.
 */
export function AiReviewControl({
  question,
  onSettled,
  size = "xs",
  className,
}: {
  question: AdminQuestion;
  /** Called once a verdict this panel triggered lands, to refresh the host page. */
  onSettled?: () => void;
  size?: "xs" | "sm";
  className?: string;
}) {
  const [verificationId, setVerificationId] = useState<number | null>(null);
  const [created, setCreated] = useState<QuestionVerification | null>(null);
  /** The id whose settle we have already announced, so the toast fires once. */
  const settled = useRef<number | null>(null);

  const start = useMutation({
    mutationFn: () =>
      jsonRequest<{ data: QuestionVerification }>(
        `/admin/questions/${question.id}/verifications`,
        "POST",
      ),
    onSuccess: (payload) => {
      setCreated(payload.data);
      setVerificationId(payload.data.id);
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  const poll = useQuery({
    queryKey: ["admin", "verifications", verificationId],
    queryFn: () => apiFetch<{ data: QuestionVerification }>(`/admin/verifications/${verificationId}`),
    enabled: verificationId !== null,
    refetchInterval: (result) => {
      const status = result.state.data?.data.status;
      return status && isVerificationInFlight(status) ? POLL_MS : false;
    },
  });

  // The verdict we triggered wins over the one the list shipped: a poll result
  // first, then the row the POST returned, then whatever the list carried.
  const verification = poll.data?.data ?? created ?? question.verification ?? null;

  const running =
    start.isPending ||
    (verificationId !== null &&
      verification?.id === verificationId &&
      isVerificationInFlight(verification.status));

  useEffect(() => {
    if (
      verificationId === null ||
      verification?.id !== verificationId ||
      isVerificationInFlight(verification.status) ||
      settled.current === verification.id
    ) {
      return;
    }

    settled.current = verification.id;

    if (verification.status === "completed") {
      toast.success("AI review complete.");
    } else {
      toast.error("AI review failed — see the verdict.");
    }

    onSettled?.();
  }, [verificationId, verification, onSettled]);

  return (
    <span className={cn("inline-flex flex-wrap items-center gap-1.5", className)}>
      <AiVerdict verification={verification} />

      <Button
        variant="outline"
        size={size}
        disabled={running}
        aria-label={`Run AI review on question ${question.id}`}
        onClick={() => start.mutate()}
      >
        <Sparkles aria-hidden="true" />
        {running ? "Reviewing…" : "AI review"}
      </Button>
    </span>
  );
}
