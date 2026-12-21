import type { ReactNode } from "react";
import { useQuery } from "@tanstack/react-query";
import { Activity, AlertTriangle, Coins, Cpu, Sparkles, Terminal } from "lucide-react";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import { ProgressBar } from "@/components/ui/progress";
import { Skeleton } from "@/components/ui/skeleton";
import { StatCard } from "@/components/ui/stat-card";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { ApiError, apiFetch } from "@/lib/api";
import { formatMoment } from "@/lib/exams";
import { capUsagePercent, isOverBudget } from "@/lib/ai-monitor";
import type { AiMonitorOverview, AiMonitorPayload, OriginSplit } from "@/lib/ai-monitor";

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You do not have permission to view AI monitoring.";
    if (error.status === 429) return "Too many requests. Please wait a moment and try again.";
    return error.message;
  }
  return "Something went wrong. Please try again.";
}

function money(value: number): string {
  return `$${value.toFixed(4)}`;
}

function tokens(value: number): string {
  return value.toLocaleString();
}

/** A labelled row inside a card, so the cards read consistently. */
function Row({ label, children }: { label: ReactNode; children: ReactNode }) {
  return (
    <div className="flex items-center justify-between gap-3 border-b border-border py-2 text-sm last:border-0 last:pb-0 first:pt-0">
      <span className="text-muted-foreground">{label}</span>
      <span className="font-medium tabular-nums">{children}</span>
    </div>
  );
}

/** The editorial states the generated-versus-manual comparison breaks down by. */
const SPLIT_ROWS = [
  { key: "verified", label: "Verified" },
  { key: "pending", label: "Pending" },
  { key: "draft", label: "Draft" },
  { key: "archived", label: "Archived" },
] as const satisfies readonly { key: keyof OriginSplit; label: string }[];

/**
 * What the AI has cost, and what the queue is failing on.
 *
 * Read-only and built from two sources that already exist: the spend ledger and
 * the queue's own `failed_jobs`. The month-to-date spend is shown beside the
 * configured cap — the same figure `ensure.ai-budget` gates on — so the screen
 * and the gate can never disagree about how close the platform is to its limit.
 */
function AiMonitorPage() {
  const monitorQuery = useQuery({
    queryKey: ["admin", "ai-monitor"],
    queryFn: () => apiFetch<AiMonitorPayload>("/admin/ai-monitor"),
  });

  const data = monitorQuery.data?.data;

  return (
    <div className="space-y-6">
      <PageHeader
        title="AI monitor"
        description="Usage and spend across the AI features, the bank's generated-versus-manual split, and the queue's failed jobs."
        breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "AI monitor" }]}
      />

      {monitorQuery.isError && <FormAlert>{errorMessage(monitorQuery.error)}</FormAlert>}

      {monitorQuery.isPending || !data ? (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {Array.from({ length: 6 }, (_, index) => (
            <Skeleton key={index} className="h-24 w-full rounded-xl" />
          ))}
        </div>
      ) : (
        <MonitorOverview data={data} />
      )}
    </div>
  );
}

function MonitorOverview({ data }: { data: AiMonitorOverview }) {
  const { usage, cost_per_day, cost_per_model, generated_vs_manual, failed_jobs } = data;

  // Only the days something actually happened are listed; the series is still
  // zero-filled server-side, so the shape is continuous where it matters.
  const activeDays = cost_per_day.filter((day) => day.calls > 0);
  const maxDayCost = activeDays.reduce((max, day) => Math.max(max, day.cost_usd), 0);

  const capped = usage.monthly_cap_usd > 0;
  const percent = capUsagePercent(usage);
  const overBudget = isOverBudget(usage);
  const capTone = overBudget ? "danger" : percent >= 75 ? "warning" : "brand";

  return (
    <>
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <StatCard
          label="AI calls"
          value={usage.calls}
          icon={<Activity />}
          hint={
            usage.last_call_at ? `Last call ${formatMoment(usage.last_call_at)}` : "No calls yet"
          }
        />
        <StatCard
          label="Total tokens"
          value={tokens(usage.total_tokens)}
          icon={<Cpu />}
          hint={`${tokens(usage.prompt_tokens)} prompt · ${tokens(usage.completion_tokens)} completion`}
        />
        <StatCard
          label="Spend this month"
          value={money(usage.cost_month_to_date_usd)}
          icon={<Coins />}
          trend={overBudget ? "down" : undefined}
          hint={capped ? `Cap ${money(usage.monthly_cap_usd)}` : "Uncapped"}
        />
        <StatCard
          label="Spend all time"
          value={money(usage.cost_total_usd)}
          icon={<Coins />}
          hint="Since the ledger began"
        />
        <StatCard
          label="Failed jobs"
          value={failed_jobs.total}
          icon={<Terminal />}
          trend={failed_jobs.total > 0 ? "down" : undefined}
          hint={failed_jobs.total > 0 ? "Work that gave up on the queue" : "Nothing has failed"}
        />
        <StatCard
          label="AI share of bank"
          value={`${generated_vs_manual.ai_share}%`}
          icon={<Sparkles />}
          hint={`${generated_vs_manual.ai.total} of ${generated_vs_manual.total} questions`}
        />
      </div>

      {overBudget && (
        <FormAlert>
          The monthly AI budget is spent. Generation, verification and chat are being refused until
          the month resets or the cap is raised in Settings.
        </FormAlert>
      )}

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Monthly budget</CardTitle>
            <CardDescription>How close this month's spend is to the configured cap.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            {capped ? (
              <ProgressBar
                value={usage.cost_month_to_date_usd}
                max={usage.monthly_cap_usd}
                tone={capTone}
                label={`${money(usage.cost_month_to_date_usd)} of ${money(usage.monthly_cap_usd)}`}
                showValue
              />
            ) : (
              <p className="rounded-lg border border-border bg-surface-muted px-3 py-2 text-xs text-muted-foreground">
                No cap is set — AI work is not refused on spend. Set one under Settings → AI.
              </p>
            )}

            <div className="pt-1">
              <p className="mb-1 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                Calls by source
              </p>
              <Row label="Question generation">{usage.by_source.generation}</Row>
              <Row label="Verification">{usage.by_source.verification}</Row>
              <Row label="Study assistant chat">{usage.by_source.chat}</Row>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Generated vs manual</CardTitle>
            <CardDescription>
              How the bank splits between AI-drafted and hand-authored items, by editorial state.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>State</TableHead>
                  <TableHead className="text-right">AI</TableHead>
                  <TableHead className="text-right">Manual</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {SPLIT_ROWS.map((row) => (
                  <TableRow key={row.key}>
                    <TableCell>{row.label}</TableCell>
                    <TableCell className="text-right tabular-nums">
                      {generated_vs_manual.ai[row.key]}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                      {generated_vs_manual.manual[row.key]}
                    </TableCell>
                  </TableRow>
                ))}
                <TableRow>
                  <TableCell className="font-medium">Total</TableCell>
                  <TableCell className="text-right font-medium tabular-nums">
                    {generated_vs_manual.ai.total}
                  </TableCell>
                  <TableCell className="text-right font-medium tabular-nums">
                    {generated_vs_manual.manual.total}
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader>
          <CardTitle>Spend per day</CardTitle>
          <CardDescription>The last 30 days, showing the days with AI activity.</CardDescription>
        </CardHeader>
        <CardContent>
          {activeDays.length === 0 ? (
            <EmptyState
              icon={<Coins />}
              title="No AI spend in the last 30 days"
              description="Calls to generation, verification and chat will appear here."
              className="py-8"
            />
          ) : (
            <ul className="space-y-2">
              {activeDays.map((day) => (
                <li key={day.date} className="flex items-center gap-3">
                  <span className="w-24 shrink-0 text-xs text-muted-foreground tabular-nums">
                    {day.date}
                  </span>
                  <span className="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-surface-muted">
                    <span
                      className="block h-full rounded-full bg-primary"
                      style={{ width: `${maxDayCost > 0 ? (day.cost_usd / maxDayCost) * 100 : 0}%` }}
                    />
                  </span>
                  <span className="w-24 shrink-0 text-right text-xs tabular-nums">
                    {money(day.cost_usd)}
                  </span>
                  <span className="w-20 shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                    {day.calls} {day.calls === 1 ? "call" : "calls"}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Spend per model</CardTitle>
          <CardDescription>Dearest first, with calls and tokens per provider/model.</CardDescription>
        </CardHeader>
        <CardContent>
          {cost_per_model.length === 0 ? (
            <EmptyState
              icon={<Cpu />}
              title="No model usage recorded"
              description="Once a provider is called, its spend will be broken down here."
              className="py-8"
            />
          ) : (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Provider</TableHead>
                  <TableHead>Model</TableHead>
                  <TableHead className="text-right">Calls</TableHead>
                  <TableHead className="text-right">Tokens</TableHead>
                  <TableHead className="text-right">Cost</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {cost_per_model.map((model) => (
                  <TableRow key={`${model.provider}:${model.model}`}>
                    <TableCell>{model.provider}</TableCell>
                    <TableCell>{model.model}</TableCell>
                    <TableCell className="text-right tabular-nums">{model.calls}</TableCell>
                    <TableCell className="text-right tabular-nums">
                      {tokens(model.total_tokens)}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">{money(model.cost_usd)}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <Terminal aria-hidden="true" className="size-4 text-primary-text" />
            Failed jobs
          </CardTitle>
          <CardDescription>
            Queue work that gave up, newest first. The first line of each exception is shown.
          </CardDescription>
        </CardHeader>
        <CardContent>
          {failed_jobs.recent.length === 0 ? (
            <EmptyState
              icon={<AlertTriangle />}
              title="No failed jobs"
              description="The queue has nothing it has given up on."
              className="py-8"
            />
          ) : (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Queue</TableHead>
                  <TableHead>Failed</TableHead>
                  <TableHead>Exception</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {failed_jobs.recent.map((job) => (
                  <TableRow key={job.uuid}>
                    <TableCell className="whitespace-nowrap">{job.queue}</TableCell>
                    <TableCell className="whitespace-nowrap text-muted-foreground tabular-nums">
                      {formatMoment(job.failed_at)}
                    </TableCell>
                    <TableCell className="max-w-lg">
                      <span className="block truncate font-mono text-xs" title={job.exception}>
                        {job.exception || "—"}
                      </span>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>
    </>
  );
}

export default AiMonitorPage;
