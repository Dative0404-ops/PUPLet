import { useEffect, useState } from "react"
import { Outlet } from "react-router-dom"
import { Activity, BarChart3, ClipboardList, FileText, LayoutDashboard, Layers, Menu, PanelLeft, Settings, Sparkles, Users } from "lucide-react"
import { cn } from "cn"
import { Brand } from "@/components/layout/brand"
import { ThemeToggle } from "@/components/layout/theme-toggle"
import { UserMenu } from "@/components/layout/user-menu"
import { Button } from "@/components/ui/button"
import { Sidebar } from "@/components/ui/sidebar"
import { Topbar } from "@/components/ui/topbar"
import type { SidebarItem } from "@/components/ui/sidebar"

const ADMIN_NAV: SidebarItem[] = [
  { label: "Dashboard", to: "/admin", icon: <LayoutDashboard />, end: true },
  { label: "Questions", to: "/admin/questions", icon: <ClipboardList /> },
  { label: "Documents", to: "/admin/documents", icon: <FileText /> },
  { label: "Generate", to: "/admin/generate", icon: <Sparkles /> },
  { label: "Subjects", to: "/admin/subjects", icon: <Layers /> },
  { label: "Users", to: "/admin/users", icon: <Users /> },
  { label: "Reports", to: "/admin/reports", icon: <BarChart3 /> },
  { label: "AI monitor", to: "/admin/ai-monitor", icon: <Activity /> },
  { label: "Settings", to: "/admin/settings", icon: <Settings /> },
]

/**
 * One sidebar, two presentations: static and collapsible from `lg` up, and a
 * slide-over drawer below it with a scrim that closes on Escape.
 */
function AdminLayout() {
  const [collapsed, setCollapsed] = useState(false)
  const [drawerOpen, setDrawerOpen] = useState(false)

  useEffect(() => {
    if (!drawerOpen) return
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") setDrawerOpen(false)
    }
    window.addEventListener("keydown", onKeyDown)
    return () => window.removeEventListener("keydown", onKeyDown)
  }, [drawerOpen])

  return (
    <div className="flex min-h-dvh bg-background">
      <aside
        className={cn(
          "sticky top-0 hidden h-dvh shrink-0 border-r border-border transition-[width] duration-200 lg:block",
          collapsed ? "w-(--sidebar-width-collapsed)" : "w-(--sidebar-width)",
        )}
      >
        <Sidebar
          items={ADMIN_NAV}
          collapsed={collapsed}
          header={<Brand compact={collapsed} />}
          footer={<UserMenu compact={collapsed} />}
        />
      </aside>

      {drawerOpen && (
        <div className="fixed inset-0 z-(--z-fixed) lg:hidden">
          <button
            type="button"
            aria-label="Close navigation"
            onClick={() => setDrawerOpen(false)}
            className="absolute inset-0 bg-overlay"
          />
          <aside className="absolute inset-y-0 left-0 w-(--sidebar-width) border-r border-border bg-surface shadow-xl">
            <Sidebar
              items={ADMIN_NAV}
              header={<Brand />}
              footer={<UserMenu />}
              onNavigate={() => setDrawerOpen(false)}
            />
          </aside>
        </div>
      )}

      <div className="flex min-w-0 flex-1 flex-col">
        <Topbar>
          <Button
            variant="ghost"
            size="icon"
            className="lg:hidden"
            aria-label="Open navigation"
            aria-expanded={drawerOpen}
            onClick={() => setDrawerOpen(true)}
          >
            <Menu aria-hidden="true" className="size-4" />
          </Button>
          <Button
            variant="ghost"
            size="icon"
            className="hidden lg:inline-flex"
            aria-label={collapsed ? "Expand sidebar" : "Collapse sidebar"}
            aria-pressed={collapsed}
            onClick={() => setCollapsed((current) => !current)}
          >
            <PanelLeft aria-hidden="true" className="size-4" />
          </Button>

          <div className="ml-auto flex items-center gap-1">
            <ThemeToggle />
            <span className="lg:hidden">
              <UserMenu />
            </span>
          </div>
        </Topbar>

        <main className="mx-auto w-full max-w-(--content-max-width) flex-1 px-4 py-6">
          <Outlet />
        </main>
      </div>
    </div>
  )
}

export { AdminLayout }
