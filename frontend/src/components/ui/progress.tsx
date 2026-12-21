import * as React from "react"
import { cn } from "cn"

type Tone = "brand" | "accent" | "success" | "warning" | "danger" | "info"

const TONE_FILL: Record<Tone, string> = {
  brand: "bg-primary",
  accent: "bg-brand-accent",
  success: "bg-success-solid",
  warning: "bg-warning-solid",
  danger: "bg-danger-solid",
  info: "bg-info-solid",
}

const TONE_TEXT: Record<Tone, string> = {
  brand: "text-primary-text",
  accent: "text-accent-text",
  success: "text-success-solid",
  warning: "text-warning-solid",
  danger: "text-danger-solid",
  info: "text-info-solid",
}

type ProgressBarProps = Omit<React.ComponentProps<"div">, "children"> & {
  /** 0–100. Values outside the range are clamped. */
  value: number
  max?: number
  tone?: Tone
  label?: string
  showValue?: boolean
}

function ProgressBar({
  value,
  max = 100,
  tone = "brand",
  label,
  showValue = false,
  className,
  ...props
}: ProgressBarProps) {
  const percent = Math.min(100, Math.max(0, (value / max) * 100))

  return (
    <div data-slot="progress" className={cn("flex w-full flex-col gap-1.5", className)} {...props}>
      {(label || showValue) && (
        <div className="flex items-baseline justify-between gap-2 text-sm">
          {label && <span className="font-medium">{label}</span>}
          {showValue && (
            <span className={cn("tabular-nums", TONE_TEXT[tone])}>{Math.round(percent)}%</span>
          )}
        </div>
      )}
      <div
        role="progressbar"
        aria-label={label}
        aria-valuenow={Math.round(percent)}
        aria-valuemin={0}
        aria-valuemax={100}
        className="h-2 w-full overflow-hidden rounded-full bg-surface-muted"
      >
        <div
          className={cn("h-full rounded-full transition-[width]", TONE_FILL[tone])}
          style={{ width: `${percent}%` }}
        />
      </div>
    </div>
  )
}

export { ProgressBar }
