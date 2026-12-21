import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import type { ReactNode } from "react";
import { ApiError, apiFetch, jsonRequest } from "@/lib/api";

export type Role = "student" | "admin";

export type AuthUser = {
  id: number;
  name: string;
  email: string;
  role: Role;
  /** Null until the address is confirmed — the gate on the study features. */
  email_verified_at: string | null;
};

/** Where each role lands after signing in. */
export const ROLE_HOME: Record<Role, string> = {
  student: "/student",
  admin: "/admin",
};

export type LoginPayload = {
  email: string;
  password: string;
  remember: boolean;
};

export type RegisterPayload = {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
};

type AuthContextValue = {
  user: AuthUser | null;
  role: Role | null;
  isAuthenticated: boolean;
  isVerified: boolean;
  /** True until the first `GET /api/user` settles. */
  isLoading: boolean;
  login: (payload: LoginPayload) => Promise<AuthUser>;
  register: (payload: RegisterPayload) => Promise<AuthUser>;
  logout: () => Promise<void>;
  /** Re-read the session user; resolves to null when there is no usable one. */
  refresh: () => Promise<AuthUser | null>;
  /** Fold a profile or admin mutation back into the session user. */
  setUser: (user: AuthUser | null) => void;
};

const AuthContext = createContext<AuthContextValue | null>(null);

type UserPayload = { data: AuthUser };

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null);
  const [isLoading, setIsLoading] = useState(true);

  /**
   * The session lives in an HttpOnly cookie, so the only way to learn who we are
   * on a fresh page load is to ask the API. A 401 (no session) and a 403
   * (suspended — see `EnsureUserIsNotSuspended`) both mean "no usable session",
   * so both land on the sign-in screen; a suspended account is then told why
   * when it tries to sign in.
   */
  useEffect(() => {
    let active = true;

    void (async () => {
      try {
        const { data } = await apiFetch<UserPayload>("/user");
        if (active) setUser(data);
      } catch {
        if (active) setUser(null);
      } finally {
        if (active) setIsLoading(false);
      }
    })();

    return () => {
      active = false;
    };
  }, []);

  const refresh = useCallback(async () => {
    try {
      const { data } = await apiFetch<UserPayload>("/user");
      setUser(data);
      return data;
    } catch (error) {
      if (error instanceof ApiError && (error.status === 401 || error.status === 403)) {
        setUser(null);
        return null;
      }
      throw error;
    }
  }, []);

  const login = useCallback(async (payload: LoginPayload) => {
    const { data } = await jsonRequest<UserPayload>("/auth/login", "POST", payload);
    setUser(data);
    return data;
  }, []);

  const register = useCallback(async (payload: RegisterPayload) => {
    const { data } = await jsonRequest<UserPayload>("/auth/register", "POST", payload);
    setUser(data);
    return data;
  }, []);

  const logout = useCallback(async () => {
    try {
      await jsonRequest<void>("/auth/logout", "POST");
    } finally {
      // The local session ends either way: if the call failed the cookie is
      // already gone or invalid, and holding on to the user would only show a
      // signed-in shell that every request rejects.
      setUser(null);
    }
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({
      user,
      role: user?.role ?? null,
      isAuthenticated: user !== null,
      isVerified: user !== null && user.email_verified_at !== null,
      isLoading,
      login,
      register,
      logout,
      refresh,
      setUser,
    }),
    [user, isLoading, login, register, logout, refresh],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error("useAuth must be used inside <AuthProvider>.");
  return context;
}
