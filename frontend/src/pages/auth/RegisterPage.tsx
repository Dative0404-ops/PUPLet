import { useState } from "react";
import { Link } from "react-router-dom";
import { zodResolver } from "@hookform/resolvers/zod";
import { useForm } from "react-hook-form";
import { AuthLayout } from "@/auth/auth-layout";
import { useAuth } from "@/auth/auth-context";
import { registerSchema } from "@/auth/schemas";
import type { RegisterValues } from "@/auth/schemas";
import { Button } from "@/components/ui/button";
import { FormAlert, FormField } from "@/components/ui/form";
import { applyApiErrors } from "@/lib/api-errors";

/**
 * Registration signs the new account in straight away, so `GuestRoute` sends
 * them on to `/verify-email` rather than back to the sign-in form.
 */
function RegisterPage() {
  const { register: createAccount } = useAuth();
  const [banner, setBanner] = useState<string | null>(null);

  const form = useForm<RegisterValues>({
    resolver: zodResolver(registerSchema),
    defaultValues: { name: "", email: "", password: "", password_confirmation: "" },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    setBanner(null);

    try {
      await createAccount(values);
    } catch (error) {
      setBanner(
        applyApiErrors(error, form.setError, [
          "name",
          "email",
          "password",
          "password_confirmation",
        ]),
      );
    }
  });

  const { errors, isSubmitting } = form.formState;

  return (
    <AuthLayout
      title="Create your account"
      description="Free to start. You will confirm your email address next."
      footer={
        <>
          Already have an account?{" "}
          <Link
            to="/login"
            className="rounded-sm font-medium text-primary-text underline-offset-4 hover:underline"
          >
            Sign in
          </Link>
        </>
      }
    >
      <form onSubmit={onSubmit} noValidate className="space-y-4">
        {banner && <FormAlert>{banner}</FormAlert>}

        <FormField
          id="name"
          label="Full name"
          autoComplete="name"
          error={errors.name?.message}
          {...form.register("name")}
        />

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
          autoComplete="new-password"
          hint="At least 8 characters."
          error={errors.password?.message}
          {...form.register("password")}
        />

        <FormField
          id="password_confirmation"
          label="Confirm password"
          type="password"
          autoComplete="new-password"
          error={errors.password_confirmation?.message}
          {...form.register("password_confirmation")}
        />

        <Button type="submit" className="w-full" disabled={isSubmitting}>
          {isSubmitting ? "Creating your account…" : "Create account"}
        </Button>
      </form>
    </AuthLayout>
  );
}

export default RegisterPage;
