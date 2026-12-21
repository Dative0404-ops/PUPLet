import { Navigate, Outlet, useLocation } from "react-router-dom";
import { AuthLoadingScreen } from "@/auth/auth-loading";
import { ROLE_HOME, useAuth } from "@/auth/auth-context";
import type { Role } from "@/auth/auth-context";

type ProtectedRouteProps = {
  /** Roles allowed through. Omit to allow any authenticated user. */
  allow?: Role[];
  /** Set on the routes that need a confirmed address (practice, exams). */
  requireVerified?: boolean;
};

/**
 * Reads the signed-in user's role and gates the subtree.
 *
 * - Session still booting → a loading screen, so a reload is not mistaken for
 *                           being signed out.
 * - No session            → `/login`, remembering where the user was headed.
 * - Wrong role            → that user's own home, so an admin never lands on a
 *                           student page they cannot use (and vice versa).
 * - Unverified address    → `/verify-email`, which stays reachable while the
 *                           verified-only features do not. Signing in, the
 *                           profile and the dashboard deliberately stay open.
 */
export function ProtectedRoute({ allow, requireVerified = false }: ProtectedRouteProps) {
  const { user, role, isVerified, isLoading } = useAuth();
  const location = useLocation();

  if (isLoading) return <AuthLoadingScreen />;

  if (!user || !role) {
    return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  }

  if (allow && !allow.includes(role)) {
    return <Navigate to={ROLE_HOME[role]} replace />;
  }

  if (requireVerified && !isVerified) {
    return <Navigate to="/verify-email" replace />;
  }

  return <Outlet />;
}
