import * as React from "react"
import { Dialog as DialogPrimitive } from "@base-ui/react/dialog"
import { X } from "lucide-react"
import { cn } from "cn"

const SIZE = {
  sm: "max-w-sm",
  md: "max-w-lg",
  lg: "max-w-2xl",
  xl: "max-w-4xl",
} as const

export type ModalSize = keyof typeof SIZE

type ModalProps = {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: React.ReactNode
  description?: React.ReactNode
  /** Sticky action row, rendered on the popup edge. */
  footer?: React.ReactNode
  size?: ModalSize
  className?: string
  children?: React.ReactNode
}

/**
 * Centring that survives tall content: the viewport is a fixed, scrollable
 * flex box and the popup uses `m-auto`, so auto margins centre it while there
 * is room and collapse to 0 (making the top reachable) when it overflows.
 */
function Modal({
  open,
  onOpenChange,
  title,
  description,
  footer,
  size = "md",
  className,
  children,
}: ModalProps) {
  return (
    <DialogPrimitive.Root open={open} onOpenChange={(next) => onOpenChange(next)}>
      <DialogPrimitive.Portal>
        <DialogPrimitive.Backdrop className="fixed inset-0 z-(--z-modal-backdrop) bg-overlay animate-in fade-in-0 duration-150" />
        <DialogPrimitive.Viewport className="fixed inset-0 z-(--z-modal) flex overflow-y-auto overscroll-contain p-4">
          <DialogPrimitive.Popup
            data-slot="modal"
            className={cn(
              "relative m-auto flex w-full flex-col gap-4 rounded-xl border border-border bg-popover p-5 text-popover-foreground shadow-xl outline-none",
              "animate-in fade-in-0 zoom-in-95 duration-150",
              SIZE[size],
              className,
            )}
          >
            <div className="flex items-start justify-between gap-4">
              <div className="min-w-0 space-y-1">
                <DialogPrimitive.Title className="font-heading text-lg leading-snug font-semibold">
                  {title}
                </DialogPrimitive.Title>
                {description && (
                  <DialogPrimitive.Description className="text-sm text-muted-foreground text-pretty">
                    {description}
                  </DialogPrimitive.Description>
                )}
              </div>
              <DialogPrimitive.Close
                aria-label="Close dialog"
                className="-mt-1 -mr-1 inline-flex size-8 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors outline-none hover:bg-surface-muted hover:text-foreground focus-visible:ring-3 focus-visible:ring-ring/50"
              >
                <X aria-hidden="true" className="size-4" />
              </DialogPrimitive.Close>
            </div>

            {children && <div className="text-sm">{children}</div>}

            {footer && (
              <div className="-mx-5 -mb-5 flex flex-col-reverse gap-2 rounded-b-xl border-t border-border bg-surface-muted px-5 py-3 sm:flex-row sm:justify-end">
                {footer}
              </div>
            )}
          </DialogPrimitive.Popup>
        </DialogPrimitive.Viewport>
      </DialogPrimitive.Portal>
    </DialogPrimitive.Root>
  )
}

export { Modal }
