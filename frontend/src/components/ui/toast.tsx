import * as React from "react"
import { Toaster as SonnerToaster, toast } from "sonner"

/**
 * Sonner is themed entirely through the `--*-bg` / `--*-border` / `--*-text`
 * variables it reads for each toast type, so we point those at our semantic
 * tokens rather than restating any colour. Because the variables resolve to
 * `var(--success)` etc. at paint time, the whole toast stack re-themes with the
 * light/dark toggle for free.
 */
const TOAST_VARS = {
  "--normal-bg": "var(--popover)",
  "--normal-border": "var(--border)",
  "--normal-text": "var(--popover-foreground)",
  "--success-bg": "var(--success)",
  "--success-border": "var(--success-border)",
  "--success-text": "var(--success-foreground)",
  "--error-bg": "var(--danger)",
  "--error-border": "var(--danger-border)",
  "--error-text": "var(--danger-foreground)",
  "--warning-bg": "var(--warning)",
  "--warning-border": "var(--warning-border)",
  "--warning-text": "var(--warning-foreground)",
  "--info-bg": "var(--info)",
  "--info-border": "var(--info-border)",
  "--info-text": "var(--info-foreground)",
} as React.CSSProperties

function Toaster(props: React.ComponentProps<typeof SonnerToaster>) {
  return (
    <SonnerToaster
      position="top-right"
      closeButton
      gap={10}
      style={TOAST_VARS}
      toastOptions={{
        classNames: {
          toast: "rounded-lg text-sm shadow-md",
          title: "font-medium",
          description: "text-current/80",
          closeButton: "border-border bg-surface text-foreground",
        },
      }}
      {...props}
    />
  )
}

export { Toaster, toast }
