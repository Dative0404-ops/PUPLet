import { useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import { zodResolver } from "@hookform/resolvers/zod";
import { useForm } from "react-hook-form";
import { AuthLayout } from "@/auth/auth-layout";
import { resetPasswordSchema } from "@/auth/schemas";
import type { ResetPasswordValues } from "@/auth/schemas";
import { Button } from "@/components/ui/button";
import { FormAlert, FormField } from "@/components/ui/form";
import { LinkButton } from "@/components/ui/link-button";
import { toast } from "@/components/ui/toast";
import { ApiError, jsonRequest } from "@/lib/api";
import { applyApiErrors } from "@/lib/api-errors";

/**
 * The landing page for the emailed reset link.
 *
 * `token` and `email` arrive in the query string, minted by
 * `App\Notifications\ResetPasswordNotification`. The token is submitted back
 * unchanged — it is the only proof the request came from the mailbox.
 */
function ResetPasswordPage() {
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();
  const [banner, setBanner] = useState<string | null>(null);

  const token = searchParams.get("token") ?? "";
  const email = searchParams.get("email") ?? "";
  const linkComplete = token !== "" && email !== "";

  const form = useForm<ResetPasswordValues>({
    resolver: zodResolver(resetPasswordSchema),
    defaultValues: { token, email, password: "", password_confirmation: "" },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    setBanner(null);

    try {
      await jsonRequest<{ status: string }>("/auth/reset-password", "POST", values);
      toast.success("Password updated. Sign in with your new password.");
      navigate("/login", { replace: true });
    } catch (error) {
      setBanner(
        error instanceof ApiError && error.status === 429
          ? "Too many requests. Please wait a moment before trying again."
          : applyApiErrors(error, form.setError, ["email", "password", "password_confirmation"]),
      );
    }
  });

  if (!linkComplete) {
    return (
      <AuthLayout
        title="This reset link is incomplete"
        description="It is missing the token or the email address it was issued for."
      >
        <p className="text-sm text-muted-foreground">
          This usually happens when the link was copied only in part. Requesting a new one takes a
          moment.
        </p>

        <LinkButton to="/forgot-password" className="w-full">
          Request a new link
        </LinkButton>
      </AuthLayout>
    );
  }

  const { errors, isSubmitting } = form.formState;

  return (
    <AuthLayout
      title="Choose a new password"
      description={`Setting the password for ${email}.`}
      footer={
        <Link
          to="/login"
          className="rounded-sm font-medium text-primary-text underline-offset-4 hover:underline"
        >
          Back to sign in
        </Link>
      }
    >
      <form onSubmit={onSubmit} noValidate className="space-y-4">
        {banner && <FormAlert>{banner}</FormAlert>}

        {/* Carried through unchanged; edited only if the link was wrong. */}
        <input type="hidden" {...form.register("token")} />

        <FormField
          id="email"
          label="Email"
          type="email"
          autoComplete="email"
          error={errors.email?.message}
          {...form.register("email")}
        />

        <FormField
          id="password"
          label="New password"
          type="password"
          autoComplete="new-password"
          hint="At least 8 characters."
          error={errors.password?.message}
          {...form.register("password")}
        />

        <FormField
          id="password_confirmation"
          label="Confirm new password"
          type="password"
          autoComplete="new-password"
          error={errors.password_confirmation?.message}
          {...form.register("password_confirmation")}
        />

        <Button type="submit" className="w-full" disabled={isSubmitting}>
          {isSubmitting ? "Saving…" : "Set new password"}
        </Button>
      </form>
    </AuthLayout>
  );
}

export default ResetPasswordPage;
