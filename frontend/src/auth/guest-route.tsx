import { Navigate, Outlet, useLocation } from "react-router-dom";
import { AuthLoadingScreen } from "@/auth/auth-loading";
import { ROLE_HOME, useAuth } from "@/auth/auth-context";

/**
 * The mirror of `ProtectedRoute`: an account screen is for signed-out visitors,
 * so an authenticated one is sent on — to the verification screen if that is
 * still what is blocking them, otherwise to where they were originally headed.
 */
export function GuestRoute() {
  const { isAuthenticated, role, isVerified, isLoading } = useAuth();
  const location = useLocation();

  if (isLoading) return <AuthLoadingScreen />;

  if (isAuthenticated && role) {
    if (!isVerified) return <Navigate to="/verify-email" replace />;

    const state = location.state as { from?: string } | null;
    return <Navigate to={state?.from ?? ROLE_HOME[role]} replace />;
  }

  return <Outlet />;
}
