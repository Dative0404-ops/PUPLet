/**
 * Minimal typed fetch client for the PUP LET Reviewer API, wired for Sanctum's
 * SPA cookie authentication.
 *
 * URLs come from `.env` (see `.env.example`):
 *   VITE_API_URL  base for `/api` routes       (http://localhost:8000/api)
 *   VITE_APP_URL  backend origin, for `/sanctum/csrf-cookie`
 */
const API_URL: string =
  import.meta.env.VITE_API_URL ?? "http://localhost:8000/api";

// Falls back to VITE_API_URL minus its `/api` suffix.
const APP_URL: string =
  import.meta.env.VITE_APP_URL ?? API_URL.replace(/\/api\/?$/, "");

/** Laravel's 422 payload shape: `{ message, errors: { field: [message, ...] } }`. */
export type ValidationErrors = Record<string, string[]>;

export class ApiError extends Error {
  readonly status: number;
  /** Per-field messages from a 422. Empty for every other kind of failure. */
  readonly errors: ValidationErrors;

  constructor(status: number, message: string, errors: ValidationErrors = {}) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.errors = errors;
  }

  /** The first message Laravel attached to `field`, if it named that field. */
  fieldError(field: string): string | undefined {
    return this.errors[field]?.[0];
  }
}

/** Methods that cannot change server state, so they need no CSRF token. */
const SAFE_METHODS = new Set(["GET", "HEAD", "OPTIONS"]);

/** Laravel marks XSRF-TOKEN readable by JS on purpose, so we can echo it back. */
function readCookie(name: string): string | null {
  const match = document.cookie.match(
    new RegExp(`(?:^|;\\s*)${name}=([^;]*)`),
  );
  return match ? decodeURIComponent(match[1]) : null;
}

/**
 * Ask Laravel for the XSRF-TOKEN cookie. `apiFetch` calls this on its own the
 * first time a state-changing request goes out without one, and it is safe to
 * call again at any point.
 */
export async function primeCsrfCookie(): Promise<void> {
  await fetch(`${APP_URL}/sanctum/csrf-cookie`, { credentials: "include" });
}

function normalizeErrors(value: unknown): ValidationErrors {
  if (typeof value !== "object" || value === null) return {};

  const errors: ValidationErrors = {};

  for (const [field, messages] of Object.entries(value)) {
    if (Array.isArray(messages)) {
      errors[field] = messages.map((message) => String(message));
    }
  }

  return errors;
}

/**
 * Turn whatever the server sent into something a form can render. This API
 * always answers with JSON, but a proxy, a gateway timeout, or an offline
 * browser can still hand back HTML or an empty body — never assume one.
 */
async function readError(response: Response): Promise<ApiError> {
  const fallback = `Request failed (${response.status} ${response.statusText})`;

  try {
    const body: unknown = await response.json();

    if (typeof body !== "object" || body === null) {
      return new ApiError(response.status, fallback);
    }

    const { message, errors } = body as { message?: unknown; errors?: unknown };

    return new ApiError(
      response.status,
      typeof message === "string" && message !== "" ? message : fallback,
      normalizeErrors(errors),
    );
  } catch {
    return new ApiError(response.status, fallback);
  }
}

export async function apiFetch<T>(
  path: string,
  options: RequestInit = {},
): Promise<T> {
  const method = (options.method ?? "GET").toUpperCase();

  // A cold start — the visitor submitted the sign-in form before the session
  // bootstrap finished — has no token yet, and Laravel would answer with a 419
  // instead of anything useful. Same guard covers a token that expired with the
  // session while the tab stayed open.
  if (!SAFE_METHODS.has(method) && readCookie("XSRF-TOKEN") === null) {
    await primeCsrfCookie();
  }

  const csrfToken = readCookie("XSRF-TOKEN");

  const response = await fetch(`${API_URL}${path}`, {
    ...options,
    // Without this the browser never stores or sends the session cookie.
    credentials: "include",
    headers: {
      Accept: "application/json",
      ...(csrfToken ? { "X-XSRF-TOKEN": csrfToken } : {}),
      ...options.headers,
    },
  });

  if (!response.ok) {
    throw await readError(response);
  }

  // 204 No Content (logout, deletes) has no body to parse.
  return (response.status === 204 ? undefined : await response.json()) as T;
}

/** POST/PATCH/PUT with a JSON body — the shape every mutating endpoint wants. */
export function jsonRequest<T>(
  path: string,
  method: "POST" | "PATCH" | "PUT" | "DELETE",
  body?: unknown,
): Promise<T> {
  return apiFetch<T>(path, {
    method,
    ...(body === undefined
      ? {}
      : {
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(body),
        }),
  });
}

/**
 * Send a `FormData` body — the shape a file upload needs.
 *
 * `Content-Type` is deliberately left unset: the browser has to choose it so the
 * multipart boundary it generates matches the body it sends. Setting it by hand
 * is the classic way to hand Laravel a boundary it cannot parse. `apiFetch`
 * still adds the CSRF token and credentials, so a multipart POST is authorised
 * exactly like a JSON one.
 */
export function formRequest<T>(
  path: string,
  form: FormData,
  method: "POST" | "PATCH" = "POST",
): Promise<T> {
  return apiFetch<T>(path, { method, body: form });
}

export { API_URL, APP_URL };
