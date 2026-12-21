import { z } from "zod";

/**
 * Client-side mirrors of the Laravel Form Requests.
 *
 * They exist to give instant feedback, not to be the authority — every rule here
 * is repeated server-side, and the server's 422 is what actually decides. Keep
 * the two in step when either changes.
 */

/** `Password::defaults()` — Laravel's floor is a minimum of eight characters. */
const newPassword = z.string().min(8, "Use at least 8 characters.");

const email = z
  .string()
  .trim()
  .min(1, "Enter your email address.")
  .pipe(z.email("Enter a valid email address."));

const name = z
  .string()
  .trim()
  .min(1, "Enter your full name.")
  .max(255, "That name is too long.");

const passwordConfirmation = z.string();

/** `confirmed` on the server, compared here so the mismatch never leaves the page. */
const passwordsMatch = { path: ["password_confirmation"], message: "The two passwords do not match." };

export const loginSchema = z.object({
  email,
  password: z.string().min(1, "Enter your password."),
  remember: z.boolean(),
});

export const registerSchema = z
  .object({
    name,
    email,
    password: newPassword,
    password_confirmation: passwordConfirmation,
  })
  .refine((values) => values.password === values.password_confirmation, passwordsMatch);

export const forgotPasswordSchema = z.object({ email });

export const resetPasswordSchema = z
  .object({
    token: z.string().min(1, "This reset link is incomplete. Request a new one."),
    email,
    password: newPassword,
    password_confirmation: passwordConfirmation,
  })
  .refine((values) => values.password === values.password_confirmation, passwordsMatch);

export const profileSchema = z.object({ name, email });

export const changePasswordSchema = z
  .object({
    current_password: z.string().min(1, "Enter your current password."),
    password: newPassword,
    password_confirmation: passwordConfirmation,
  })
  .refine((values) => values.password === values.password_confirmation, passwordsMatch)
  .refine((values) => values.password !== values.current_password, {
    path: ["password"],
    message: "Choose a password different from your current one.",
  });

export type LoginValues = z.infer<typeof loginSchema>;
export type RegisterValues = z.infer<typeof registerSchema>;
export type ForgotPasswordValues = z.infer<typeof forgotPasswordSchema>;
export type ResetPasswordValues = z.infer<typeof resetPasswordSchema>;
export type ProfileValues = z.infer<typeof profileSchema>;
export type ChangePasswordValues = z.infer<typeof changePasswordSchema>;
