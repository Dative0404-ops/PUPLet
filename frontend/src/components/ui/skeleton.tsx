import * as React from "react"
import { cn } from "cn"

/**
 * `animate-pulse` is neutralised by the `prefers-reduced-motion` rule in
 * index.css, so this degrades to a static block instead of a strobing one.
 */
function Skeleton({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="skeleton"
      aria-hidden="true"
      className={cn("animate-pulse rounded-md bg-surface-muted", className)}
      {...props}
    />
  )
}

export { Skeleton }
