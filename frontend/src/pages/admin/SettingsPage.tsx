import type { ReactNode } from "react";
import { useQuery } from "@tanstack/react-query";
import { FileText, ListChecks, ShieldCheck } from "lucide-react";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { LinkButton } from "@/components/ui/link-button";
import { PageHeader } from "@/components/ui/page-header";
import { Skeleton } from "@/components/ui/skeleton";
import { apiFetch } from "@/lib/api";
import type { AdminDocument } from "@/lib/documents";

/** Laravel's paginated resource collection — only `meta.total` is read here. */
type Paginated<T> = {
  data: T[];
  meta: { total: number };
};

/** One enforced rule: a label and the value the API applies for it. */
function SettingRow({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="grid gap-1 border-b border-border py-3 first:pt-0 last:border-0 last:pb-0 sm:grid-cols-[10rem_1fr] sm:gap-4">
      <dt className="text-sm font-medium">{label}</dt>
      <dd className="text-sm text-muted-foreground text-pretty">{children}</dd>
    </div>
  );
}

/**
 * A read-only reference for the platform's fixed behaviour.
 *
 * There is no settings API in this build — the exam and account rules below are
 * enforced in the backend (see the exam service, the policies and the auth
 * middleware), so this screen documents what the API does rather than pretending
 * to be a control panel. The one live figure is the document count, which is
 * read from the real library endpoint.
 */
function SettingsPage() {
  const documentsQuery = useQuery({
    queryKey: ["admin", "documents", "count"],
    queryFn: () => apiFetch<Paginated<AdminDocument>>("/admin/documents"),
  });

  return (
    <div className="space-y-6">
      <PageHeader
        title="Settings"
        description="Exam defaults, verification rules and the source document library."
        breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Settings" }]}
      />

      <p className="rounded-lg border border-border bg-surface-muted px-3 py-2 text-xs text-muted-foreground">
        Read-only. These values are fixed in the API for this build.
      </p>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <ListChecks aria-hidden="true" className="size-4 text-primary-text" />
              Exam delivery
            </CardTitle>
            <CardDescription>How every sitting is assembled and marked.</CardDescription>
          </CardHeader>
          <CardContent>
            <dl>
              <SettingRow label="Pass mark">75% by default, configurable per blueprint.</SettingRow>
              <SettingRow label="Randomisation">
                Question order and answer choices are shuffled for every sitting.
              </SettingRow>
              <SettingRow label="Timer">
                Timed sittings carry a server-side deadline; a sitting past it is auto-submitted.
              </SettingRow>
              <SettingRow label="Areas">
                General Education, Professional Education and the Major area — the three parts of the
                LET.
              </SettingRow>
            </dl>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <ShieldCheck aria-hidden="true" className="size-4 text-primary-text" />
              Accounts &amp; verification
            </CardTitle>
            <CardDescription>The rules guarding access to the review features.</CardDescription>
          </CardHeader>
          <CardContent>
            <dl>
              <SettingRow label="Email check">
                A confirmed address is required before starting a practice drill or a mock board
                exam.
              </SettingRow>
              <SettingRow label="Rate limits">
                Every authentication route, password reset included, is throttled.
              </SettingRow>
              <SettingRow label="Roles">
                Student and admin. Privilege fields are never mass assignable.
              </SettingRow>
              <SettingRow label="Suspension">
                A suspended account keeps its data but is refused every guarded route.
              </SettingRow>
            </dl>
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <FileText aria-hidden="true" className="size-4 text-primary-text" />
            Source documents
          </CardTitle>
          <CardDescription>
            The PDFs the question bank is built from. Uploads are stored privately and queued for
            text extraction.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-wrap items-center justify-between gap-3">
          {documentsQuery.isPending ? (
            <Skeleton className="h-9 w-48" />
          ) : documentsQuery.isError ? (
            <span className="text-sm text-muted-foreground">Could not read the library.</span>
          ) : (
            <span className="font-heading text-2xl font-semibold tabular-nums">
              {documentsQuery.data?.meta.total ?? 0}
              <span className="ml-2 font-sans text-sm font-normal text-muted-foreground">
                documents in the library
              </span>
            </span>
          )}

          <LinkButton variant="outline" to="/admin/documents">
            <FileText aria-hidden="true" />
            Open the document library
          </LinkButton>
        </CardContent>
      </Card>
    </div>
  );
}

export default SettingsPage;
