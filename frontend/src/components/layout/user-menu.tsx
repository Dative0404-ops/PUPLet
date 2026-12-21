import { useState } from "react"
import { Link, useNavigate } from "react-router-dom"
import { LogOut } from "lucide-react"
import { useAuth } from "@/auth/auth-context"
import type { Role } from "@/auth/auth-context"
import { Button } from "@/components/ui/button"

/** Each role's own account screen — the sidebar only carries one of them. */
const PROFILE_PATH: Record<Role, string> = {
  student: "/student/profile",
  admin: "/admin/profile",
}

function initials(name: string): string {
  return name
    .replace(/^Prof\.\s*/i, "")
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0] ?? "")
    .join("")
    .toUpperCase()
}

/**
 * Identity plus sign-out. Deliberately not a dropdown: it would need a popover
 * primitive that the design system does not ship yet, and two visible controls
 * are strictly more accessible.
 */
function UserMenu({ compact = false }: { compact?: boolean }) {
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const [signingOut, setSigningOut] = useState(false)

  if (!user) return null

  const handleSignOut = async () => {
    setSigningOut(true)
    try {
      // `logout()` clears the local session even if the request fails, so the
      // redirect is safe either way.
      await logout()
    } finally {
      navigate("/login", { replace: true })
    }
  }

  const avatar = (
    <span
      aria-hidden="true"
      className="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary-soft-foreground"
    >
      {initials(user.name)}
    </span>
  )

  const signOutButton = (size: "icon-sm" | "icon") => (
    <Button
      variant="ghost"
      size={size}
      onClick={() => void handleSignOut()}
      disabled={signingOut}
      aria-label="Sign out"
      title="Sign out"
    >
      <LogOut aria-hidden="true" className="size-4" />
    </Button>
  )

  if (compact) {
    return (
      <div className="flex flex-col items-center gap-1">
        <Link
          to={PROFILE_PATH[user.role]}
          aria-label="Your profile"
          className="rounded-full outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
        >
          {avatar}
        </Link>
        {signOutButton("icon-sm")}
      </div>
    )
  }

  return (
    <div className="flex items-center gap-1.5">
      <Link
        to={PROFILE_PATH[user.role]}
        className="flex items-center gap-2 rounded-lg px-1 outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
        title={`${user.name} — ${user.role}`}
      >
        {avatar}
        <span className="hidden min-w-0 leading-tight sm:flex sm:flex-col">
          <span className="truncate text-xs font-medium">{user.name}</span>
          <span className="truncate text-[0.6875rem] text-muted-foreground capitalize">
            {user.role}
          </span>
        </span>
      </Link>
      {signOutButton("icon")}
    </div>
  )
}

export { UserMenu }
