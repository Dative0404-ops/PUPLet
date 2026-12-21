import type { ComponentProps } from "react"
import { Link } from "react-router-dom"
import { cn } from "cn"
import { buttonVariants } from "@/components/ui/button"
import type { VariantProps } from "class-variance-authority"

type LinkButtonProps = ComponentProps<typeof Link> & VariantProps<typeof buttonVariants>

/**
 * A router `<Link>` wearing the Button's styles.
 *
 * A navigation is not an action, so it must stay an anchor: that keeps
 * middle-click, "open in new tab" and the browser's own history working, none of
 * which a `<button onClick={navigate}>` preserves.
 */
function LinkButton({ className, variant, size, ...props }: LinkButtonProps) {
  return <Link className={cn(buttonVariants({ variant, size }), className)} {...props} />
}

export { LinkButton }
