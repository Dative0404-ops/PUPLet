import {
  ClipboardList,
  Download,
  FileSpreadsheet,
  Flag,
  Percent,
  Printer,
  TrendingUp,
  Users as UsersIcon,
} from "lucide-react";
import { cn } from "cn";
import { useQuery } from "@tanstack/react-query";
import { Button, buttonVariants } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { FormAlert } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import { Skeleton } from "@/components/ui/skeleton";
import { StatCard } from "@/components/ui/stat-card";
import { API_URL, ApiError, apiFetch } from "@/lib/api";
import { formatMoment } from "@/lib/exams";
import { REPORT_EXPORTS, REPORT_PRINT_PATH } from "@/lib/reports";
import type { ReportSummaryPayload } from "@/lib/reports";

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You do not have permission to view the reports.";
    if (error.status === 429) return "Too many requests. Please wait a moment and try again.";
    return error.message;
  }
  return "Something went wrong. Please try again.";
}

function money(value: number): string {
  return `$${value.toFixed(4)}`;
}

/**
 * Performance and provenance reporting.
 *
 * The screen renders `summary()`, and the three exports and the print view are
 * built server-side from the same figures, so what is on screen and what lands
 * in the file can never disagree. The exports are plain links rather than
 * fetches: the browser streams the file and honours the server's
 * `Content-Disposition`, and the print route opens in its own tab where the
 * page's own `window.print()` raises the dialog to save as PDF.
 */
function ReportsPage() {
  const summaryQuery = useQuery({
    queryKey: ["admin", "reports", "summary"],
    queryFn: () => apiFetch<ReportSummaryPayload>("/admin/reports"),
  });

  const summary = summaryQuery.data?.data;

  const openPrint = () => {
    window.open(`${API_URL}${REPORT_PRINT_PATH}`, "_blank", "noopener,noreferrer");
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Reports"
        description="Platform performance and provenance, with CSV exports and a printable summary."
        breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Reports" }]}
        actions={
          <Button onClick={openPrint}>
            <Printer aria-hidden="true" />
            Print / Save as PDF
          </Button>
        }
      />

      {summaryQuery.isError && <FormAlert>{errorMessage(summaryQuery.error)}</FormAlert>}

      {summaryQuery.isPending || !summary ? (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {Array.from({ length: 6 }, (_, index) => (
            <Skeleton key={index} className="h-24 w-full rounded-xl" />
          ))}
        </div>
      ) : (
        <>
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <StatCard
              label="Candidates"
              value={summary.users.total}
              icon={<UsersIcon />}
              hint={`${summary.users.admins} admin${summary.users.admins === 1 ? "" : "s"} · ${summary.users.suspended} suspended`}
            />
            <StatCard
              label="Questions"
              value={summary.questions.total}
              icon={<ClipboardList />}
              hint={`${summary.questions.verified} verified · ${summary.questions.pending} pending`}
            />
            <StatCard
              label="Sittings"
              value={summary.attempts.total}
              icon={<TrendingUp />}
              hint={`${summary.attempts.submitted} submitted`}
            />
            <StatCard
              label="Pass rate"
              value={`${summary.attempts.pass_rate}%`}
              icon={<Percent />}
              hint={`${summary.attempts.passed} passed of ${summary.attempts.submitted} submitted`}
            />
            <StatCard
              label="Average score"
              value={`${summary.attempts.average_percentage}%`}
              icon={<TrendingUp />}
              hint="Across every sitting"
            />
            <StatCard
              label="Open reports"
              value={summary.reports.open}
              icon={<Flag />}
              hint={`${summary.reports.total} report${summary.reports.total === 1 ? "" : "s"} in total`}
            />
          </div>

          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2">
                <FileSpreadsheet aria-hidden="true" className="size-4 text-primary-text" />
                Exports
              </CardTitle>
              <CardDescription>
                Download the underlying figures as CSV. Each file is generated from the same data
                shown above.
              </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-3 sm:grid-cols-3">
              {REPORT_EXPORTS.map((exported) => (
                <div
                  key={exported.key}
                  className="flex flex-col gap-3 rounded-lg border border-border p-3"
                >
                  <div className="space-y-1">
                    <p className="text-sm font-medium">{exported.label}</p>
                    <p className="text-xs text-muted-foreground text-pretty">
                      {exported.description}
                    </p>
                  </div>
                  <a
                    href={`${API_URL}${exported.path}`}
                    download={exported.filename}
                    className={cn(buttonVariants({ variant: "outline", size: "sm" }), "mt-auto w-fit")}
                  >
                    <Download aria-hidden="true" />
                    Download CSV
                  </a>
                </div>
              ))}
            </CardContent>
          </Card>

          <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-surface px-4 py-3 text-xs text-muted-foreground">
            <span>Generated {formatMoment(summary.generated_at)}</span>
            <span>
              AI spend — this month {money(summary.ai.cost_month_to_date_usd)} · all time{" "}
              {money(summary.ai.cost_total_usd)}
            </span>
          </div>
        </>
      )}
    </div>
  );
}

export default ReportsPage;
