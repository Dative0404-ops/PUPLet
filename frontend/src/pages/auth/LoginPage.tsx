import { useState } from "react";
import { Link } from "react-router-dom";
import { zodResolver } from "@hookform/resolvers/zod";
import { useForm } from "react-hook-form";
import { AuthLayout } from "@/auth/auth-layout";
import { useAuth } from "@/auth/auth-context";
import { loginSchema } from "@/auth/schemas";
import type { LoginValues } from "@/auth/schemas";
import { Button } from "@/components/ui/button";
import { FormAlert, FormField } from "@/components/ui/form";
import { applyApiErrors } from "@/lib/api-errors";

/**
 * The redirect after a successful sign-in belongs to `GuestRoute`, which watches
 * the session; this page only has to report a failure. That keeps one place in
 * charge of "where does this user belong", and it is the same place that handles
 * a reload on a protected route.
 */
function LoginPage() {
  const { login } = useAuth();
  const [banner, setBanner] = useState<string | null>(null);

  const form = useForm<LoginValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: "", password: "", remember: false },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    setBanner(null);

    try {
      await login(values);
    } catch (error) {
      // Wrong password and a suspended account both come back as a 422 on
      // `email`, so the message lands on the field it belongs to.
      setBanner(applyApiErrors(error, form.setError, ["email", "password"]));
    }
  });

  const { errors, isSubmitting } = form.formState;

  return (
    <AuthLayout
      title="Sign in"
      description="Use the email address and password on your reviewer account."
      footer={
        <>
          New here?{" "}
          <Link
            to="/register"
            className="rounded-sm font-medium text-primary-text underline-offset-4 hover:underline"
          >
            Create an account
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
          error={errors.email?.message}
          {...form.register("email")}
        />

        <FormField
          id="password"
          label="Password"
          type="password"
          autoComplete="current-password"
          error={errors.password?.message}
          {...form.register("password")}
        />

        <div className="flex flex-wrap items-center justify-between gap-2">
          <label className="flex items-center gap-2 text-sm select-none">
            <input
              type="checkbox"
              className="size-4 shrink-0 rounded border-border-strong accent-primary"
              {...form.register("remember")}
            />
            Remember me
          </label>

          <Link
            to="/forgot-password"
            className="rounded-sm text-sm text-primary-text underline-offset-4 hover:underline"
          >
            Forgot password?
          </Link>
        </div>

        <Button type="submit" className="w-full" disabled={isSubmitting}>
          {isSubmitting ? "Signing in…" : "Sign in"}
        </Button>
      </form>
    </AuthLayout>
  );
}

export default LoginPage;
