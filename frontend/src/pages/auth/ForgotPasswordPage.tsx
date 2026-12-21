import { useState } from "react";
import { Link } from "react-router-dom";
import { zodResolver } from "@hookform/resolvers/zod";
import { useForm } from "react-hook-form";
import { MailCheck } from "lucide-react";
import { AuthLayout } from "@/auth/auth-layout";
import { forgotPasswordSchema } from "@/auth/schemas";
import type { ForgotPasswordValues } from "@/auth/schemas";
import { Button } from "@/components/ui/button";
import { FormAlert, FormField } from "@/components/ui/form";
import { LinkButton } from "@/components/ui/link-button";
import { ApiError, jsonRequest } from "@/lib/api";
import { applyApiErrors } from "@/lib/api-errors";

/**
 * Requests a reset link.
 *
 * The mail is deliberately not modelled in the UI: the endpoint answers 200 for
 * any address it accepts, so the confirmation screen must not promise that an
 * account exists either.
 */
function ForgotPasswordPage() {
  const [banner, setBanner] = useState<string | null>(null);
  const [sent, setSent] = useState(false);

  const form = useForm<ForgotPasswordValues>({
    resolver: zodResolver(forgotPasswordSchema),
    defaultValues: { email: "" },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    setBanner(null);

    try {
      await jsonRequest<{ status: string }>("/auth/forgot-password", "POST", values);
      setSent(true);
    } catch (error) {
      // The broker reports an unknown address as a 422 on `email`; the rate
      // limiter reports a 429, which has no field to land on.
      setBanner(
        error instanceof ApiError && error.status === 429
          ? "Too many requests. Please wait a moment before trying again."
          : applyApiErrors(error, form.setError, ["email"]),
      );
    }
  });

  if (sent) {
    return (
      <AuthLayout
        title="Check your inbox"
        description="If that address belongs to an account, a reset link is on its way."
      >
        <div className="flex items-start gap-3 rounded-lg border border-info-border bg-info px-3 py-2.5 text-xs text-info-foreground">
          <MailCheck aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
          <p>
            The link expires in 60 minutes and can only be used once. Check your spam folder if it
            has not arrived within a few minutes.
          </p>
        </div>

        <LinkButton to="/login" className="w-full">
          Back to sign in
        </LinkButton>
      </AuthLayout>
    );
  }

  return (
    <AuthLayout
      title="Forgot your password?"
      description="Enter your email address and we will send you a link to choose a new one."
      footer={
        <>
          Remembered it?{" "}
          <Link
            to="/login"
            className="rounded-sm font-medium text-primary-text underline-offset-4 hover:underline"
          >
            Back to sign in
          </Link>
        </>
      }
    >
      <form onSubmit={onSubmit} noValidate className="space-y-4">
        {banner && <FormAlert>{banner}</FormAlert>}

        <FormField
          id="email"
          label="Email"
          type="email"
          autoComplete="email"
          error={form.formState.errors.email?.message}
          {...form.register("email")}
        />

        <Button type="submit" className="w-full" disabled={form.formState.isSubmitting}>
          {form.formState.isSubmitting ? "Sending…" : "Email me a reset link"}
        </Button>
      </form>
    </AuthLayout>
  );
}

export default ForgotPasswordPage;
