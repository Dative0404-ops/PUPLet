import type { ReactNode } from "react"
import { NavLink } from "react-router-dom"
import { cn } from "cn"

export type SidebarItem = {
  label: string
  to: string
  icon?: ReactNode
  /** Match only this exact path (needed for index routes). */
  end?: boolean
}

type SidebarProps = {
  items: SidebarItem[]
  collapsed?: boolean
  header?: ReactNode
  footer?: ReactNode
  /** Called after a link is followed — lets the mobile drawer close itself. */
  onNavigate?: () => void
  className?: string
}

/**
 * Presentational only — the layout owns the width, the scrolling and the
 * mobile drawer. `collapsed` hides labels but keeps the accessible name on the
 * link, so screen readers still announce each destination.
 */
function Sidebar({
  items,
  collapsed = false,
  header,
  footer,
  onNavigate,
  className,
}: SidebarProps) {
  return (
    <div data-slot="sidebar" className={cn("flex h-full flex-col bg-surface", className)}>
      {header && (
        <div
          className={cn(
            "flex h-(--topbar-height) shrink-0 items-center border-b border-border",
            collapsed ? "justify-center px-2" : "px-4",
          )}
        >
          {header}
        </div>
      )}

      <nav aria-label="Main navigation" className="flex-1 overflow-y-auto p-2">
        <ul className="flex flex-col gap-0.5">
          {items.map((item) => (
            <li key={item.to}>
              <NavLink
                to={item.to}
                end={item.end}
                onClick={onNavigate}
                className={({ isActive }) =>
                  cn(
                    "flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm font-medium transition-colors outline-none focus-visible:ring-3 focus-visible:ring-ring/50",
                    collapsed && "justify-center px-0",
                    isActive
                      ? "bg-primary-soft text-primary-soft-foreground"
                      : "text-muted-foreground hover:bg-surface-muted hover:text-foreground",
                  )
                }
              >
                {item.icon && (
                  <span className="shrink-0 [&_svg]:size-4" aria-hidden="true">
                    {item.icon}
                  </span>
                )}
                {collapsed ? <span className="sr-only">{item.label}</span> : <span className="truncate">{item.label}</span>}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>

      {footer && (
        <div className={cn("shrink-0 border-t border-border p-2", collapsed && "px-1.5")}>
          {footer}
        </div>
      )}
    </div>
  )
}

export { Sidebar }
