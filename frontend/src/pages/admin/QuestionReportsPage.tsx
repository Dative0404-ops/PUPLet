import { useState } from "react";
import type { ReactNode } from "react";
import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, Flag, ListFilter, X } from "lucide-react";
import { Badge, QuestionReportStatusBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { Modal } from "@/components/ui/modal";
import { PageHeader } from "@/components/ui/page-header";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { toast } from "@/components/ui/toast";
import { ApiError, apiFetch, jsonRequest } from "@/lib/api";
import { formatMoment } from "@/lib/exams";
import {
  EMPTY_REPORT_FILTERS,
  REPORT_REASON_LABEL,
  REPORT_REASONS,
  REPORT_STATUSES,
  REPORT_STATUS_LABEL,
} from "@/lib/question-reports";
import type {
  QuestionReport,
  QuestionReportFilters,
  QuestionReportPage,
} from "@/lib/question-reports";

type Option = { value: string; label: string };

/** The two ways a report is settled, and how each one travels. */
type TriageAction = "resolve" | "dismiss";

const ANY = "all";

const TRIAGE: Record<TriageAction, { message: string; verb: string; blurb: string }> = {
  resolve: {
    message: "Report resolved.",
    verb: "Resolve",
    blurb: "Mark the report as actioned. The question itself is not changed here.",
  },
  dismiss: {
    message: "Report dismissed.",
    verb: "Dismiss",
    blurb: "Mark the report as not actionable. The question itself is not changed here.",
  },
};

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You do not have permission to moderate reports.";
    if (error.status === 429) return "Too many requests. Please wait a moment and try again.";
    return error.message;
  }
  return "Something went wrong. Please try again.";
}

/** The validated query string, matching `ListQuestionReportsRequest`. */
function listQuery(filters: QuestionReportFilters, page: number): string {
  const params = new URLSearchParams();

  if (filters.status !== null) params.set("status", filters.status);
  if (filters.reason !== null) params.set("reason", filters.reason);
  if (filters.escalated) params.set("escalated", "1");
  params.set("page", String(page));

  return `?${params.toString()}`;
}

/** A caption above a control, so the toolbar reads as a form rather than a row of pills. */
function FilterField({ label, children }: { label: string; children: ReactNode }) {
  return (
    <label className="flex flex-col gap-1">
      <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
        {label}
      </span>
      {children}
    </label>
  );
}

function FilterSelect({
  label,
  value,
  options,
  onChange,
  className,
}: {
  label: string;
  value: string;
  options: Option[];
  onChange: (value: string) => void;
  className?: string;
}) {
  return (
    <FilterField label={label}>
      <Select
        value={value}
        onValueChange={(next) => {
          if (next !== null) onChange(next);
        }}
      >
        <SelectTrigger className={className}>
          <SelectValue>
            {(selected: string) => options.find((option) => option.value === selected)?.label ?? ""}
          </SelectValue>
        </SelectTrigger>
        <SelectContent>
          {options.map((option) => (
            <SelectItem key={option.value} value={option.value}>
              {option.label}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    </FilterField>
  );
}

/**
 * The moderation queue.
 *
 * A report is evidence, never a verdict: triaging one here records a moderator's
 * decision — who looked, and their optional note — but never moves the question
 * itself. Taking an item out of the examinable pool stays the job of the
 * question bank's own verify/reject/archive actions. The `escalated` filter and
 * badge are driven by the threshold the API sends in the page meta, so a
 * question that has collected enough open reports is called out without the
 * screen owning that number.
 */
function QuestionReportsPage() {
  const queryClient = useQueryClient();
  const [filters, setFilters] = useState<QuestionReportFilters>(EMPTY_REPORT_FILTERS);
  const [page, setPage] = useState(1);
  const [banner, setBanner] = useState<string | null>(null);
  const [target, setTarget] = useState<{ report: QuestionReport; action: TriageAction } | null>(null);
  const [note, setNote] = useState("");
  const [modalError, setModalError] = useState<string | null>(null);

  const query = listQuery(filters, page);

  const reportsQuery = useQuery({
    queryKey: ["admin", "question-reports", query],
    queryFn: () => apiFetch<QuestionReportPage>(`/admin/question-reports${query}`),
    placeholderData: keepPreviousData,
  });

  /** Any filter change invalidates the page the moderator was on. */
  const filter = (changes: Partial<QuestionReportFilters>) => {
    setFilters((current) => ({ ...current, ...changes }));
    setPage(1);
  };

  const triage = useMutation({
    mutationFn: (variables: { id: number; action: TriageAction; note: string }) =>
      jsonRequest<{ data: QuestionReport }>(
        `/admin/question-reports/${variables.id}/${variables.action}`,
        "POST",
        variables.note.trim() === "" ? {} : { resolution_note: variables.note.trim() },
      ),
    onSuccess: (_report, variables) => {
      setBanner(null);
      setModalError(null);
      setTarget(null);
      setNote("");
      void queryClient.invalidateQueries({ queryKey: ["admin", "question-reports"] });
      toast.success(TRIAGE[variables.action].message);
    },
    onError: (error) => setModalError(errorMessage(error)),
  });

  const reports = reportsQuery.data?.data ?? [];
  const meta = reportsQuery.data?.meta;
  const threshold = meta?.escalation_threshold ?? 0;
  const busy = triage.isPending;

  const filtered =
    filters.status !== null || filters.reason !== null || filters.escalated;

  const openModal = (report: QuestionReport, action: TriageAction) => {
    setTarget({ report, action });
    setNote("");
    setModalError(null);
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Reported questions"
        description="Questions flagged by candidates. Resolve or dismiss each report; the question itself is changed from the question bank."
        breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Questions" }, { label: "Reports" }]}
        actions={
          <Button variant="outline" onClick={() => setFilters(EMPTY_REPORT_FILTERS)} disabled={!filtered}>
            <ListFilter aria-hidden="true" />
            Reset filters
          </Button>
        }
      />

      {banner && <FormAlert>{banner}</FormAlert>}

      {reportsQuery.isError && <FormAlert>{errorMessage(reportsQuery.error)}</FormAlert>}

      <div className="flex flex-wrap items-end gap-3 rounded-xl border border-border bg-surface p-3">
        <FilterSelect
          label="Status"
          value={filters.status ?? ANY}
          options={[
            { value: ANY, label: "Any status" },
            ...REPORT_STATUSES.map((status) => ({
              value: status,
              label: REPORT_STATUS_LABEL[status],
            })),
          ]}
          onChange={(next) =>
            filter({ status: next === ANY ? null : (next as QuestionReportFilters["status"]) })
          }
          className="w-[11rem]"
        />

        <FilterSelect
          label="Reason"
          value={filters.reason ?? ANY}
          options={[
            { value: ANY, label: "Any reason" },
            ...REPORT_REASONS.map((reason) => ({
              value: reason,
              label: REPORT_REASON_LABEL[reason],
            })),
          ]}
          onChange={(next) =>
            filter({ reason: next === ANY ? null : (next as QuestionReportFilters["reason"]) })
          }
          className="w-[13rem]"
        />

        <label className="flex h-8 items-center gap-2 text-sm select-none">
          <input
            type="checkbox"
            className="size-4 shrink-0 rounded border-border-strong accent-primary"
            checked={filters.escalated}
            onChange={(event) => filter({ escalated: event.target.checked })}
          />
          Escalated only
        </label>
      </div>

      <div className="overflow-hidden rounded-xl border border-border bg-surface">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Question</TableHead>
              <TableHead>Reason</TableHead>
              <TableHead>Reported</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {reportsQuery.isPending &&
              Array.from({ length: 5 }, (_, index) => (
                <TableRow key={index}>
                  <TableCell colSpan={5}>
                    <Skeleton className="h-5 w-full" />
                  </TableCell>
                </TableRow>
              ))}

            {reports.map((report) => {
              const openCount = report.question?.open_reports_count ?? 0;
              const escalated = threshold > 0 && openCount >= threshold;

              return (
                <TableRow key={report.id}>
                  <TableCell className="max-w-md">
                    <span className="flex flex-col gap-1">
                      <span className="flex items-center gap-2">
                        <span className="line-clamp-2">{report.question?.body ?? "—"}</span>
                        {escalated && (
                          <Badge variant="danger" title={`${openCount} open reports on this question`}>
                            <Flag aria-hidden="true" />
                            Escalated
                          </Badge>
                        )}
                      </span>
                      <span className="text-xs text-muted-foreground">
                        {report.question?.subject?.name ?? "—"}
                        {report.question?.topic ? ` · ${report.question.topic.name}` : ""}
                        {openCount > 0 ? ` · ${openCount} open report${openCount === 1 ? "" : "s"}` : ""}
                      </span>
                    </span>
                  </TableCell>

                  <TableCell className="max-w-xs">
                    <span className="flex flex-col gap-0.5">
                      <span className="font-medium">
                        {REPORT_REASON_LABEL[report.reason] ?? report.reason}
                      </span>
                      {report.detail && (
                        <span className="line-clamp-2 text-xs text-muted-foreground">
                          {report.detail}
                        </span>
                      )}
                    </span>
                  </TableCell>

                  <TableCell>
                    <span className="flex flex-col gap-0.5 text-xs">
                      <span className="font-medium text-foreground">
                        {report.reporter?.name ?? "—"}
                      </span>
                      <span className="text-muted-foreground">{formatMoment(report.created_at)}</span>
                    </span>
                  </TableCell>

                  <TableCell>
                    <span className="flex flex-col items-start gap-1">
                      <QuestionReportStatusBadge status={report.status} />
                      {report.resolver && (
                        <span className="text-xs text-muted-foreground">
                          {report.resolution_note ??
                            `${report.status === "resolved" ? "Resolved" : "Dismissed"} by ${report.resolver.name}`}
                        </span>
                      )}
                    </span>
                  </TableCell>

                  <TableCell>
                    {report.status === "open" ? (
                      <span className="flex flex-wrap justify-end gap-1.5">
                        <Button
                          variant="outline"
                          size="xs"
                          disabled={busy}
                          aria-label={`Resolve report ${report.id}`}
                          onClick={() => openModal(report, "resolve")}
                        >
                          <Check aria-hidden="true" />
                          Resolve
                        </Button>
                        <Button
                          variant="ghost"
                          size="xs"
                          disabled={busy}
                          aria-label={`Dismiss report ${report.id}`}
                          onClick={() => openModal(report, "dismiss")}
                        >
                          <X aria-hidden="true" />
                          Dismiss
                        </Button>
                      </span>
                    ) : (
                      <span className="block text-right text-xs text-muted-foreground">Settled</span>
                    )}
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>

        {!reportsQuery.isPending && reports.length === 0 && (
          <div className="p-4">
            <EmptyState
              icon={<Flag />}
              title={filtered ? "No reports match these filters" : "The queue is empty"}
              description={
                filtered
                  ? "Widen the filters to see more of the moderation queue."
                  : "Flagged questions will appear here for a moderator to triage."
              }
            />
          </div>
        )}
      </div>

      {meta && meta.last_page > 1 && (
        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
          <p>
            Page {meta.current_page} of {meta.last_page} · {meta.total} reports
          </p>
          <div className="flex items-center gap-2">
            <Button
              variant="outline"
              size="xs"
              disabled={meta.current_page <= 1}
              onClick={() => setPage((current) => current - 1)}
            >
              Previous
            </Button>
            <Button
              variant="outline"
              size="xs"
              disabled={meta.current_page >= meta.last_page}
              onClick={() => setPage((current) => current + 1)}
            >
              Next
            </Button>
          </div>
        </div>
      )}

      <Modal
        open={target !== null}
        onOpenChange={(open) => {
          if (!open && !busy) {
            setTarget(null);
            setNote("");
            setModalError(null);
          }
        }}
        title={target ? `${TRIAGE[target.action].verb} report` : ""}
        description={target ? TRIAGE[target.action].blurb : undefined}
        size="md"
        footer={
          <>
            <Button variant="ghost" disabled={busy} onClick={() => setTarget(null)}>
              Cancel
            </Button>
            <Button
              variant={target?.action === "dismiss" ? "ghost" : "default"}
              disabled={busy}
              onClick={() => {
                if (!target) return;
                triage.mutate({ id: target.report.id, action: target.action, note });
              }}
            >
              {busy ? "Saving…" : target ? TRIAGE[target.action].verb : ""}
            </Button>
          </>
        }
      >
        {target && (
          <div className="space-y-3">
            {modalError && <FormAlert>{modalError}</FormAlert>}

            <p className="rounded-lg border border-border bg-surface-muted px-3 py-2 text-xs text-muted-foreground">
              {target.report.question?.body ?? "This question"}
            </p>

            <div className="space-y-1.5">
              <label htmlFor="resolution-note" className="text-sm font-medium">
                Note <span className="font-normal text-muted-foreground">(optional)</span>
              </label>
              <textarea
                id="resolution-note"
                rows={3}
                maxLength={500}
                value={note}
                disabled={busy}
                onChange={(event) => setNote(event.target.value)}
                placeholder="What was done, or why it was dismissed."
                className="w-full min-w-0 rounded-lg border border-input bg-transparent px-2.5 py-1.5 text-sm transition-colors outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30"
              />
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}

export default QuestionReportsPage;
