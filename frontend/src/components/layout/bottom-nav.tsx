import { NavLink } from "react-router-dom"
import { cn } from "cn"
import type { SidebarItem } from "@/components/ui/sidebar"

/**
 * Mobile-only tab bar. Padding-bottom respects the iOS home indicator via
 * `env(safe-area-inset-bottom)`, and the labels stay visible because a tab bar
 * without labels is a guessing game.
 */
function BottomNav({ items, className }: { items: SidebarItem[]; className?: string }) {
  return (
    <nav
      data-slot="bottom-nav"
      aria-label="Main navigation"
      style={{ paddingBottom: "env(safe-area-inset-bottom)" }}
      className={cn(
        "fixed inset-x-0 bottom-0 z-(--z-fixed) border-t border-border bg-surface",
        className,
      )}
    >
      <ul className="flex h-(--bottom-nav-height) items-stretch">
        {items.map((item) => (
          <li key={item.to} className="flex-1">
            <NavLink
              to={item.to}
              end={item.end}
              className={({ isActive }) =>
                cn(
                  "flex h-full flex-col items-center justify-center gap-1 text-[0.6875rem] font-medium transition-colors outline-none focus-visible:ring-3 focus-visible:ring-inset focus-visible:ring-ring/50",
                  isActive
                    ? "text-primary-soft-foreground"
                    : "text-muted-foreground hover:text-foreground",
                )
              }
            >
              <span aria-hidden="true" className="[&_svg]:size-5">
                {item.icon}
              </span>
              <span className="truncate px-1">{item.label}</span>
            </NavLink>
          </li>
        ))}
      </ul>
    </nav>
  )
}

export { BottomNav }
