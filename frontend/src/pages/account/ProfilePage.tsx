import { useState } from "react";
import { zodResolver } from "@hookform/resolvers/zod";
import { useForm } from "react-hook-form";
import { MailWarning } from "lucide-react";
import { Link } from "react-router-dom";
import { useAuth } from "@/auth/auth-context";
import type { AuthUser } from "@/auth/auth-context";
import { changePasswordSchema, profileSchema } from "@/auth/schemas";
import type { ChangePasswordValues, ProfileValues } from "@/auth/schemas";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { FormAlert, FormField } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import type { Crumb } from "@/components/ui/page-header";
import { toast } from "@/components/ui/toast";
import { ApiError, jsonRequest } from "@/lib/api";
import { applyApiErrors } from "@/lib/api-errors";

type ProfilePageProps = {
  breadcrumbs: Crumb[];
};

/**
 * The account screen, shared by both roles: the student layout links to it from
 * its nav, the admin layout from the avatar in `UserMenu`.
 *
 * Changing the address clears `email_verified_at` server-side and mails a new
 * link, so the page says so rather than leaving the user to discover it when
 * practice suddenly asks them to verify again.
 */
function ProfilePage({ breadcrumbs }: ProfilePageProps) {
  const { user, setUser, isVerified } = useAuth();
  const [profileBanner, setProfileBanner] = useState<string | null>(null);
  const [passwordBanner, setPasswordBanner] = useState<string | null>(null);

  const profileForm = useForm<ProfileValues>({
    resolver: zodResolver(profileSchema),
    defaultValues: { name: user?.name ?? "", email: user?.email ?? "" },
  });

  const passwordForm = useForm<ChangePasswordValues>({
    resolver: zodResolver(changePasswordSchema),
    defaultValues: { current_password: "", password: "", password_confirmation: "" },
  });

  if (!user) return null;

  const saveProfile = profileForm.handleSubmit(async (values) => {
    setProfileBanner(null);

    try {
      const { data } = await jsonRequest<{ data: AuthUser }>("/profile", "PATCH", values);
      setUser(data);
      profileForm.reset(values);

      if (data.email_verified_at === null) {
        toast.warning("Address updated — check your inbox to confirm the new one.");
      } else {
        toast.success("Profile updated.");
      }
    } catch (error) {
      setProfileBanner(applyApiErrors(error, profileForm.setError, ["name", "email"]));
    }
  });

  const savePassword = passwordForm.handleSubmit(async (values) => {
    setPasswordBanner(null);

    try {
      await jsonRequest<{ status: string }>("/profile/password", "PUT", values);
      passwordForm.reset();
      toast.success("Password changed.");
    } catch (error) {
      setPasswordBanner(
        error instanceof ApiError && error.status === 429
          ? "Too many requests. Please wait a moment before trying again."
          : applyApiErrors(error, passwordForm.setError, [
              "current_password",
              "password",
              "password_confirmation",
            ]),
      );
    }
  });

  return (
    <div className="space-y-6">
      <PageHeader
        title="Profile"
        description="Your account details and password."
        breadcrumbs={breadcrumbs}
      />

      {!isVerified && (
        <div className="flex items-start gap-3 rounded-lg border border-warning-border bg-warning px-3 py-2.5 text-xs text-warning-foreground">
          <MailWarning aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
          <p>
            Your email address is not confirmed yet, so practice and mock exams stay locked.{" "}
            <Link
              to="/verify-email"
              className="rounded-sm font-medium underline underline-offset-2"
            >
              Verify it now
            </Link>
            .
          </p>
        </div>
      )}

      <Card className="max-w-2xl">
        <CardHeader>
          <CardTitle>Your details</CardTitle>
          <CardDescription>
            Changing your email address means confirming the new one before the study features
            reopen.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={saveProfile} noValidate className="space-y-4">
            {profileBanner && <FormAlert>{profileBanner}</FormAlert>}

            <FormField
              id="name"
              label="Full name"
              autoComplete="name"
              error={profileForm.formState.errors.name?.message}
              {...profileForm.register("name")}
            />

            <FormField
              id="email"
              label="Email"
              type="email"
              autoComplete="email"
              error={profileForm.formState.errors.email?.message}
              {...profileForm.register("email")}
            />

            <Button type="submit" disabled={profileForm.formState.isSubmitting}>
              {profileForm.formState.isSubmitting ? "Saving…" : "Save changes"}
            </Button>
          </form>
        </CardContent>
      </Card>

      <Card className="max-w-2xl">
        <CardHeader>
          <CardTitle>Password</CardTitle>
          <CardDescription>
            Confirming your current password keeps a borrowed session from locking you out.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={savePassword} noValidate className="space-y-4">
            {passwordBanner && <FormAlert>{passwordBanner}</FormAlert>}

            <FormField
              id="current_password"
              label="Current password"
              type="password"
              autoComplete="current-password"
              error={passwordForm.formState.errors.current_password?.message}
              {...passwordForm.register("current_password")}
            />

            <FormField
              id="new_password"
              label="New password"
              type="password"
              autoComplete="new-password"
              hint="At least 8 characters."
              error={passwordForm.formState.errors.password?.message}
              {...passwordForm.register("password")}
            />

            <FormField
              id="new_password_confirmation"
              label="Confirm new password"
              type="password"
              autoComplete="new-password"
              error={passwordForm.formState.errors.password_confirmation?.message}
              {...passwordForm.register("password_confirmation")}
            />

            <Button type="submit" disabled={passwordForm.formState.isSubmitting}>
              {passwordForm.formState.isSubmitting ? "Updating…" : "Update password"}
            </Button>
          </form>
        </CardContent>
      </Card>
    </div>
  );
}

export default ProfilePage;
