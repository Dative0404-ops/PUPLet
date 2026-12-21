import type { ReactNode } from "react";
import { Link } from "react-router-dom";
import { GraduationCap } from "lucide-react";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

type AuthLayoutProps = {
  title: string;
  description?: ReactNode;
  /** Rendered under the card — the "already have an account?" line. */
  footer?: ReactNode;
  children: ReactNode;
};

/**
 * Every account screen is the same centred card, so the chrome lives here
 * instead of being restated on all six of them.
 */
function AuthLayout({ title, description, footer, children }: AuthLayoutProps) {
  return (
    <main className="flex min-h-dvh flex-col items-center justify-center gap-6 bg-background px-4 py-10">
      <Link
        to="/"
        className="flex items-center gap-2 rounded-lg outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
      >
        <span
          aria-hidden="true"
          className="flex size-9 items-center justify-center rounded-xl bg-primary text-primary-foreground"
        >
          <GraduationCap className="size-5" />
        </span>
        <span className="font-heading text-base font-semibold">PUP LET Reviewer</span>
      </Link>

      <Card className="w-full max-w-md">
        <CardHeader>
          <CardTitle className="text-lg">{title}</CardTitle>
          {description && <CardDescription>{description}</CardDescription>}
        </CardHeader>
        <CardContent className="space-y-4">{children}</CardContent>
      </Card>

      {footer && <div className="text-center text-sm text-muted-foreground">{footer}</div>}
    </main>
  );
}

export { AuthLayout };
