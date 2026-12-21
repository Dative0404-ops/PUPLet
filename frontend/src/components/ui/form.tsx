import * as React from "react"
import { AlertCircle } from "lucide-react"
import { cn } from "cn"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"

type FormFieldProps = Omit<React.ComponentProps<"input">, "id"> & {
  id: string
  label: string
  /** The server's message for this field, once a submit has failed. */
  error?: string
  /** Shown under the input while there is no error. */
  hint?: string
}

/**
 * Label + input + message, wired together with `aria-describedby` and
 * `aria-invalid` so a screen reader announces the failure with the field rather
 * than leaving it as decoration. `Input` styles itself from `aria-invalid`, so
 * the red boundary is a consequence of the attribute, not a second class.
 *
 * `ref` rides along in `props`: react-hook-form's `register()` needs it, and
 * React 19 passes it to function components like any other prop.
 */
function FormField({ id, label, error, hint, className, ...props }: FormFieldProps) {
  const messageId = `${id}-${error ? "error" : "hint"}`

  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>

      <Input
        id={id}
        aria-invalid={error ? true : undefined}
        aria-describedby={error || hint ? messageId : undefined}
        className={cn(className)}
        {...props}
      />

      {error ? (
        <p id={messageId} className="flex items-start gap-1.5 text-xs text-destructive">
          <AlertCircle aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
          <span>{error}</span>
        </p>
      ) : hint ? (
        <p id={messageId} className="text-xs text-muted-foreground">
          {hint}
        </p>
      ) : null}
    </div>
  )
}

/**
 * Form-level failure: the 429, the 419, the "credentials do not match" that
 * Laravel attaches to no field in particular. `role="alert"` so it is announced
 * the moment it appears.
 */
function FormAlert({ children, className }: { children: React.ReactNode; className?: string }) {
  return (
    <p
      role="alert"
      className={cn(
        "flex items-start gap-2 rounded-lg border border-danger-border bg-danger px-3 py-2 text-xs text-danger-foreground",
        className,
      )}
    >
      <AlertCircle aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
      <span>{children}</span>
    </p>
  )
}

export { FormField, FormAlert }
