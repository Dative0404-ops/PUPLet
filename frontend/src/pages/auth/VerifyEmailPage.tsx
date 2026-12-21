import { useEffect, useMemo, useRef, useState } from "react";
import { useLocation, useNavigate, useSearchParams } from "react-router-dom";
import { BadgeCheck } from "lucide-react";
import { AuthLayout } from "@/auth/auth-layout";
import { AuthLoadingScreen } from "@/auth/auth-loading";
import { ROLE_HOME, useAuth } from "@/auth/auth-context";
import { Button } from "@/components/ui/button";
import { FormAlert } from "@/components/ui/form";
import { LinkButton } from "@/components/ui/link-button";
import { toast } from "@/components/ui/toast";
import { ApiError, apiFetch, jsonRequest } from "@/lib/api";

/**
 * Where the emailed verification link lands.
 *
 * The signature Laravel validates was computed over the *API* URL, so
 * `App\Notifications\VerifyEmailNotification` carries `id`, `hash`, `expires` and
 * `signature` across into this page's query string and the page replays them at
 * the API. The address is only marked verified if that call succeeds — the page
 * never decides that on its own.
 *
 * It sits outside `GuestRoute` on purpose: a signed-in but unverified user is
 * exactly who this screen is for, and `GuestRoute` would bounce them straight
 * back here.
 */
function VerifyEmailPage() {
  const { user, role, isVerified, isLoading, refresh } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [searchParams] = useSearchParams();
  const [banner, setBanner] = useState<string | null>(null);
  const [confirming, setConfirming] = useState(false);
  const [resending, setResending] = useState(false);
  const attempted = useRef(false);

  /** The API call the link describes, or null when no link was opened. */
  const link = useMemo(() => {
    const id = searchParams.get("id");
    const hash = searchParams.get("hash");
    const expires = searchParams.get("expires");
    const signature = searchParams.get("signature");

    if (!id || !hash || !expires || !signature) return null;

    return `/auth/email/verify/${id}/${hash}?${new URLSearchParams({ expires, signature })}`;
  }, [searchParams]);

  useEffect(() => {
    // `attempted` survives StrictMode's double-invoked effect in development,
    // which would otherwise spend the link twice.
    if (link === null || isLoading || user === null || isVerified || attempted.current) return;

    attempted.current = true;
    setConfirming(true);

    void (async () => {
      try {
        await apiFetch<{ status: string }>(link);
        await refresh();
        toast.success("Email verified.");

        if (role) navigate(ROLE_HOME[role], { replace: true });
      } catch (error) {
        setBanner(
          error instanceof ApiError && error.status === 401
            ? "Sign in with this account, then open the link again to finish verifying."
            : error instanceof ApiError && error.status === 403
              ? "This account is suspended, so it cannot be verified. Please contact an administrator."
              : "This link could not be used. It may have expired — request a new one below.",
        );
      } finally {
        setConfirming(false);
      }
    })();
  }, [link, isLoading, user, isVerified, refresh, role, navigate]);

  const resend = async () => {
    setResending(true);
    setBanner(null);

    try {
      await jsonRequest<void>("/auth/email/verification-notification", "POST");
      toast.success("A fresh verification link is on its way.");
    } catch (error) {
      setBanner(
        error instanceof ApiError && error.status === 429
          ? "Too many requests. Please wait a minute before asking for another link."
          : "We could not send the link. Please try again.",
      );
    } finally {
      setResending(false);
    }
  };

  if (isLoading || confirming) return <AuthLoadingScreen />;

  // Signed out: the link was opened on another device, or the session was
  // cleared. Sending them through sign-in with `from` set means they come back
  // here with the link intact.
  if (user === null) {
    return (
      <AuthLayout
        title="Confirm your email address"
        description="Sign in as the account this link was sent to, and the confirmation will finish on its own."
      >
        <LinkButton
          to="/login"
          state={{ from: `${location.pathname}${location.search}` }}
          className="w-full"
        >
          Sign in
        </LinkButton>
      </AuthLayout>
    );
  }

  if (isVerified) {
    return (
      <AuthLayout title="Your email is confirmed" description={user.email}>
        <div className="flex items-start gap-3 rounded-lg border border-success-border bg-success px-3 py-2.5 text-xs text-success-foreground">
          <BadgeCheck aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
          <p>Nothing left to do — practice and mock exams are unlocked for this account.</p>
        </div>

        {role && (
          <LinkButton to={ROLE_HOME[role]} className="w-full">
            Continue
          </LinkButton>
        )}
      </AuthLayout>
    );
  }

  return (
    <AuthLayout
      title="Check your inbox"
      description={`We sent a verification link to ${user.email}.`}
    >
      {banner && <FormAlert>{banner}</FormAlert>}

      <p className="text-sm text-muted-foreground">
        Opening that link is what unlocks practice and mock exams. Everything else stays available
        in the meantime.
      </p>

      <Button className="w-full" onClick={() => void resend()} disabled={resending}>
        {resending ? "Sending…" : "Resend the link"}
      </Button>

      <LinkButton to={role ? ROLE_HOME[role] : "/"} variant="outline" className="w-full">
        Back to the app
      </LinkButton>
    </AuthLayout>
  );
}

export default VerifyEmailPage;
