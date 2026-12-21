import * as React from "react"
import { cn } from "cn"

/**
 * The sticky bar that sits above a layout's content column. Heights come from
 * `--topbar-height`, so the bottom-nav / sidebar offsets stay in one place.
 */
function Topbar({ className, children, ...props }: React.ComponentProps<"header">) {
  return (
    <header
      data-slot="topbar"
      className={cn(
        "sticky top-0 z-(--z-sticky) flex h-(--topbar-height) w-full shrink-0 items-center gap-2 border-b border-border bg-surface px-4",
        className,
      )}
      {...props}
    >
      {children}
    </header>
  )
}

export { Topbar }
