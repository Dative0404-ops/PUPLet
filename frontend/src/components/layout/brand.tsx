import { Link } from "react-router-dom"
import { GraduationCap } from "lucide-react"
import { cn } from "cn"

type BrandProps = {
  to?: string
  /** Icon-only. Used when the admin sidebar is collapsed. */
  compact?: boolean
  className?: string
}

function Brand({ to = "/", compact = false, className }: BrandProps) {
  return (
    <Link
      to={to}
      aria-label="PUP LET Reviewer — home"
      className={cn(
        "flex items-center gap-2.5 rounded-lg outline-none focus-visible:ring-3 focus-visible:ring-ring/50",
        className,
      )}
    >
      <span
        aria-hidden="true"
        className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground"
      >
        <GraduationCap className="size-4.5" />
      </span>
      {!compact && (
        <span className="hidden min-w-0 flex-col leading-tight sm:flex">
          <span className="font-heading text-sm font-semibold">PUP LET Reviewer</span>
          <span className="text-[0.6875rem] text-muted-foreground">Review platform</span>
        </span>
      )}
    </Link>
  )
}

export { Brand }
