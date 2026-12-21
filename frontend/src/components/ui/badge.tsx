import * as React from "react"
import { cva, type VariantProps } from "class-variance-authority"
import { cn } from "cn"
import { DOCUMENT_STATUS_DESCRIPTION, DOCUMENT_STATUS_LABEL } from "@/lib/documents"
import type { DocumentStatus } from "@/lib/documents"
import { ATTEMPT_STATUS_LABEL, EXAM_MODE_LABEL } from "@/lib/exams"
import type { AttemptStatus, ExamMode } from "@/lib/exams"
import { DIFFICULTY_LABEL, STATUS_LABEL } from "@/lib/questions"
import type { Difficulty, QuestionStatus } from "@/lib/questions"

/**
 * Every variant is a soft fill + a matching strong text colour, both taken from
 * `tokens.css`. Each pair is asserted by `npm run check:contrast`.
 */
const badgeVariants = cva(
  "inline-flex w-fit shrink-0 items-center justify-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium whitespace-nowrap [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-3",
  {
    variants: {
      variant: {
        neutral: "border-neutral-border bg-neutral text-neutral-foreground",
        brand: "border-primary-soft-border bg-primary-soft text-primary-soft-foreground",
        accent: "border-accent-soft-border bg-accent-soft text-accent-text",
        success: "border-success-border bg-success text-success-foreground",
        warning: "border-warning-border bg-warning text-warning-foreground",
        danger: "border-danger-border bg-danger text-danger-foreground",
        info: "border-info-border bg-info text-info-foreground",
        archived:
          "border-status-archived-border bg-status-archived text-status-archived-foreground",
        outline: "border-border-strong bg-transparent text-muted-foreground",
      },
    },
    defaultVariants: { variant: "neutral" },
  },
)

function Badge({
  className,
  variant = "neutral",
  ...props
}: React.ComponentProps<"span"> & VariantProps<typeof badgeVariants>) {
  return (
    <span data-slot="badge" className={cn(badgeVariants({ variant }), className)} {...props} />
  )
}

/* ------------------------------------------------------------------ domain */

/**
 * The difficulty and status vocabularies belong to the API, so they live in
 * `@/lib/questions` and are re-exported here: the badge is what most callers
 * reach for when they need the type.
 */
export type { Difficulty, QuestionStatus }

const DIFFICULTY_VARIANT: Record<Difficulty, VariantProps<typeof badgeVariants>["variant"]> = {
  easy: "success",
  medium: "warning",
  hard: "danger",
}

const STATUS_VARIANT: Record<QuestionStatus, VariantProps<typeof badgeVariants>["variant"]> = {
  draft: "neutral",
  pending: "warning",
  verified: "success",
  rejected: "danger",
  archived: "archived",
}

export function DifficultyBadge({
  difficulty,
  className,
}: {
  difficulty: Difficulty
  className?: string
}) {
  return (
    <Badge variant={DIFFICULTY_VARIANT[difficulty]} className={className}>
      {DIFFICULTY_LABEL[difficulty]}
    </Badge>
  )
}

export function StatusBadge({
  status,
  className,
}: {
  status: QuestionStatus
  className?: string
}) {
  return (
    <Badge variant={STATUS_VARIANT[status]} className={className}>
      {STATUS_LABEL[status]}
    </Badge>
  )
}

const ATTEMPT_STATUS_VARIANT: Record<
  AttemptStatus,
  VariantProps<typeof badgeVariants>["variant"]
> = {
  in_progress: "info",
  submitted: "success",
  expired: "warning",
}

const EXAM_MODE_VARIANT: Record<ExamMode, VariantProps<typeof badgeVariants>["variant"]> = {
  practice: "accent",
  mock_board: "brand",
}

export function AttemptStatusBadge({
  status,
  className,
}: {
  status: AttemptStatus
  className?: string
}) {
  return (
    <Badge variant={ATTEMPT_STATUS_VARIANT[status]} className={className}>
      {ATTEMPT_STATUS_LABEL[status]}
    </Badge>
  )
}

export function ExamModeBadge({
  mode,
  className,
}: {
  mode: ExamMode
  className?: string
}) {
  return (
    <Badge variant={EXAM_MODE_VARIANT[mode]} className={className}>
      {EXAM_MODE_LABEL[mode]}
    </Badge>
  )
}

/** The status vocabulary belongs to the API, so it lives in `@/lib/documents`. */
export type { DocumentStatus }

const DOCUMENT_STATUS_VARIANT: Record<
  DocumentStatus,
  VariantProps<typeof badgeVariants>["variant"]
> = {
  uploaded: "neutral",
  processing: "info",
  ready: "success",
  failed: "danger",
}

/**
 * Where a document is in the extraction pipeline.
 *
 * The state is also carried in the `title`, so a reviewer hovering a badge reads
 * what it means rather than having to learn the vocabulary.
 */
export function DocumentStatusBadge({
  status,
  className,
}: {
  status: DocumentStatus
  className?: string
}) {
  return (
    <Badge
      variant={DOCUMENT_STATUS_VARIANT[status]}
      className={className}
      title={DOCUMENT_STATUS_DESCRIPTION[status]}
    >
      {DOCUMENT_STATUS_LABEL[status]}
    </Badge>
  )
}

export { Badge, badgeVariants }
