/**
 * Full-page hold while the session bootstraps.
 *
 * Both route guards render this before deciding, so a signed-in visitor reloading
 * a protected page never gets bounced to `/login` for a frame.
 */
function AuthLoadingScreen() {
  return (
    <main className="flex min-h-dvh items-center justify-center bg-background">
      <p role="status" className="flex items-center gap-2 text-sm text-muted-foreground">
        <span
          aria-hidden="true"
          className="size-4 animate-spin rounded-full border-2 border-border-strong border-t-primary"
        />
        Loading your session…
      </p>
    </main>
  );
}

export { AuthLoadingScreen };
