import type { FieldValues, Path, UseFormSetError } from "react-hook-form";
import { ApiError } from "@/lib/api";

/**
 * Push a Laravel 422 payload onto the fields it names, and return a message for
 * the failure it could not attach anywhere.
 *
 * Anything that is not field validation — an expired session (419), a rate
 * limit (429), a 500, a dropped connection — has no field to blame, so the
 * returned string is what the caller renders as a banner above the form.
 */
export function applyApiErrors<TFieldValues extends FieldValues>(
  error: unknown,
  setError: UseFormSetError<TFieldValues>,
  fields: readonly (keyof TFieldValues & string)[],
): string | null {
  if (!(error instanceof ApiError)) {
    return "Something went wrong. Please check your connection and try again.";
  }

  let attached = false;

  for (const field of fields) {
    const message = error.fieldError(field);
    if (message === undefined) continue;

    setError(field as Path<TFieldValues>, { type: "server", message });
    attached = true;
  }

  return attached ? null : error.message;
}
