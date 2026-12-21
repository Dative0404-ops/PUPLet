import { NavLink, Outlet } from "react-router-dom"
import { ChartLine, ClipboardList, FileText, LayoutDashboard, MessagesSquare, User } from "lucide-react"
import { cn } from "cn"
import { BottomNav } from "@/components/layout/bottom-nav"
import { Brand } from "@/components/layout/brand"
import { ThemeToggle } from "@/components/layout/theme-toggle"
import { UserMenu } from "@/components/layout/user-menu"
import { Topbar } from "@/components/ui/topbar"
import type { SidebarItem } from "@/components/ui/sidebar"

const STUDENT_NAV: SidebarItem[] = [
  { label: "Dashboard", to: "/student", icon: <LayoutDashboard />, end: true },
  { label: "Assistant", to: "/student/assistant", icon: <MessagesSquare /> },
  { label: "Practice", to: "/student/practice", icon: <ClipboardList /> },
  { label: "Exams", to: "/student/exams", icon: <FileText /> },
  { label: "Progress", to: "/student/progress", icon: <ChartLine /> },
  { label: "Profile", to: "/student/profile", icon: <User /> },
]

/**
 * Mobile-first: the same destinations are a bottom tab bar below `md` and an
 * inline top-nav from `md` up, so nothing is ever hidden behind a hamburger.
 */
function StudentLayout() {
  return (
    <div className="flex min-h-dvh flex-col bg-background">
      <Topbar>
        <Brand className="shrink-0" />

        <nav aria-label="Main navigation" className="ml-6 hidden md:block">
          <ul className="flex items-center gap-0.5">
            {STUDENT_NAV.map((item) => (
              <li key={item.to}>
                <NavLink
                  to={item.to}
                  end={item.end}
                  className={({ isActive }) =>
                    cn(
                      "inline-flex h-8 items-center gap-2 rounded-lg px-2.5 text-sm font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-3 focus-visible:ring-ring/50",
                      isActive
                        ? "bg-primary-soft text-primary-soft-foreground"
                        : "text-muted-foreground hover:bg-surface-muted hover:text-foreground",
                    )
                  }
                >
                  <span aria-hidden="true" className="[&_svg]:size-4">
                    {item.icon}
                  </span>
                  {item.label}
                </NavLink>
              </li>
            ))}
          </ul>
        </nav>

        <div className="ml-auto flex items-center gap-1">
          <ThemeToggle />
          <UserMenu />
        </div>
      </Topbar>

      {/* pb-24 clears the fixed tab bar on mobile; md+ has no tab bar. */}
      <main className="mx-auto w-full max-w-(--content-max-width) flex-1 px-4 py-6 pb-24 md:pb-8">
        <Outlet />
      </main>

      <BottomNav items={STUDENT_NAV} className="md:hidden" />
    </div>
  )
}

export { StudentLayout }
