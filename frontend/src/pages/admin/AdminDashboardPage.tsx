import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  Check,
  ClipboardList,
  FileText,
  Hourglass,
  Inbox,
  ShieldCheck,
  Users as UsersIcon,
  X,
} from "lucide-react";
import { AiReviewControl } from "@/components/admin/ai-review";
import { DocumentStatusBadge, DifficultyBadge, StatusBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import { Skeleton } from "@/components/ui/skeleton";
import { StatCard } from "@/components/ui/stat-card";
import { toast } from "@/components/ui/toast";
import { ApiError, apiFetch, jsonRequest } from "@/lib/api";
import type { AdminDocument } from "@/lib/documents";
import { formatMoment } from "@/lib/exams";
import { STATUSES } from "@/lib/questions";
import type { AdminQuestion } from "@/lib/questions";

/** Laravel's paginated resource collection. */
type Paginated<T> = {
  data: T[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
};

/** As much of a user row as the dashboard counts. */
type AdminUser = {
  id: number;
  name: string;
  email: string;
  role: string;
  created_at: string;
};

/**
 * The dashboard is one logical load built from the endpoints that already
 * exist — there is no aggregate "stats" route. Each status count is a filtered
 * page read and its `meta.total` is the count, so the arithmetic stays on the
 * server's query rather than being recomputed in the browser.
 */
async function fetchOverview() {
  const [
    draft,
    pending,
    verified,
    rejected,
    archived,
    documents,
    queued,
    processing,
    users,
  ] = await Promise.all([
    apiFetch<Paginated<AdminQuestion>>("/admin/questions?status=draft"),
    apiFetch<Paginated<AdminQuestion>>("/admin/questions?status=pending"),
    apiFetch<Paginated<AdminQuestion>>("/admin/questions?status=verified"),
    apiFetch<Paginated<AdminQuestion>>("/admin/questions?status=rejected"),
    apiFetch<Paginated<AdminQuestion>>("/admin/questions?status=archived"),
    apiFetch<Paginated<AdminDocument>>("/admin/documents"),
    apiFetch<Paginated<AdminDocument>>("/admin/documents?status=uploaded"),
    apiFetch<Paginated<AdminDocument>>("/admin/documents?status=processing"),
    apiFetch<Paginated<AdminUser>>("/admin/users"),
  ]);

  return { draft, pending, verified, rejected, archived, documents, queued, processing, users };
}

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You do not have permission to view this dashboard.";
    if (error.status === 429) return "Too many requests. Please wait a moment and try again.";
    return error.message;
  }
  return "Something went wrong. Please try again.";
}

/**
 * The admin landing screen: how healthy the bank is, what is waiting for a
 * verdict, and what the pipeline is doing. The verification queue is live — a
 * reviewer can clear it from here without a trip to the full question list.
 */
function AdminDashboardPage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [banner, setBanner] = useState<string | null>(null);

  const overviewQuery = useQuery({
    queryKey: ["admin", "overview"],
    queryFn: fetchOverview,
  });

  const review = useMutation({
    mutationFn: ({ id, action }: { id: number; action: "verify" | "reject" }) =>
      jsonRequest<{ data: AdminQuestion }>(`/admin/questions/${id}/${action}`, "POST"),
    onSuccess: (_question, variables) => {
      setBanner(null);
      void queryClient.invalidateQueries({ queryKey: ["admin"] });
      toast.success(variables.action === "verify" ? "Question verified." : "Question rejected.");
    },
    onError: (error) => setBanner(errorMessage(error)),
  });

  const data = overviewQuery.data;

  const counts = data && {
    draft: data.draft.meta.total,
    pending: data.pending.meta.total,
    verified: data.verified.meta.total,
    rejected: data.rejected.meta.total,
    archived: data.archived.meta.total,
  };

  const totalQuestions = counts
    ? STATUSES.reduce((sum, status) => sum + counts[status], 0)
    : 0;

  const inPipeline = data ? data.queued.meta.total + data.processing.meta.total : 0;

  const queue = data?.pending.data ?? [];
  const recentUploads = data?.documents.data.slice(0, 6) ?? [];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Dashboard"
        description="Question bank health, the verification queue and contributor activity."
        breadcrumbs={[{ label: "Dashboard" }]}
        actions={
          <>
            <Button onClick={() => navigate("/admin/questions")}>
              <ClipboardList aria-hidden="true" />
              Question bank
            </Button>
            <Button variant="outline" onClick={() => navigate("/admin/documents")}>
              <FileText aria-hidden="true" />
              Documents
            </Button>
          </>
        }
      />

      {banner && <FormAlert>{banner}</FormAlert>}

      {overviewQuery.isError && <FormAlert>{errorMessage(overviewQuery.error)}</FormAlert>}

      {overviewQuery.isPending || !data ? (
        <div className="space-y-6">
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {Array.from({ length: 5 }, (_, index) => (
              <Skeleton key={index} className="h-24 w-full rounded-xl" />
            ))}
          </div>
          <div className="grid gap-4 lg:grid-cols-2">
            <Skeleton className="h-80 w-full rounded-xl" />
            <Skeleton className="h-80 w-full rounded-xl" />
          </div>
        </div>
      ) : (
        <>
          {/* --- Headline numbers ------------------------------------------- */}
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <StatCard
              label="Questions in bank"
              value={totalQuestions}
              icon={<ClipboardList />}
              hint="Every editorial state, archived included"
            />
            <StatCard
              label="Awaiting review"
              value={counts?.pending ?? 0}
              icon={<Inbox />}
              hint="Drafts queued for a verdict"
            />
            <StatCard
              label="Verified"
              value={counts?.verified ?? 0}
              icon={<ShieldCheck />}
              hint="Signed off and exam-ready"
            />
            <StatCard
              label="Documents"
              value={data.documents.meta.total}
              icon={<FileText />}
              hint={`${inPipeline} in the extraction pipeline`}
            />
            <StatCard
              label="Accounts"
              value={data.users.meta.total}
              icon={<UsersIcon />}
              hint="Reviewers and administrators"
            />
          </div>

          {/* --- Queue and health ------------------------------------------- */}
          <div className="grid gap-4 lg:grid-cols-2">
            <Card>
              <CardHeader>
                <CardTitle>Verification queue</CardTitle>
                <CardDescription>
                  Items waiting on a reviewer — verify or reject without leaving the page.
                </CardDescription>
              </CardHeader>
              <CardContent>
                {queue.length === 0 ? (
                  <EmptyState
                    icon={<Inbox />}
                    title="Nothing waiting for review"
                    description="Newly submitted drafts will appear here for a verdict."
                    className="py-8"
                  />
                ) : (
                  <ul className="space-y-3">
                    {queue.map((question) => (
                      <li
                        key={question.id}
                        className="flex flex-col gap-3 rounded-lg border border-border p-3 sm:flex-row sm:items-center sm:justify-between"
                      >
                        <div className="min-w-0 space-y-1">
                          <p className="line-clamp-2 text-sm">{question.body}</p>
                          <p className="text-xs text-muted-foreground">
                            {question.subject?.name ?? "—"}
                            {question.topic ? ` · ${question.topic.name}` : ""}
                          </p>
                        </div>

                        <span className="flex shrink-0 flex-wrap items-center justify-end gap-2">
                          <DifficultyBadge difficulty={question.difficulty} />
                          <AiReviewControl
                            question={question}
                            onSettled={() => {
                              void queryClient.invalidateQueries({ queryKey: ["admin"] });
                            }}
                          />
                          <Button
                            variant="outline"
                            size="xs"
                            disabled={review.isPending}
                            aria-label={`Verify question ${question.id}`}
                            onClick={() => review.mutate({ id: question.id, action: "verify" })}
                          >
                            <Check aria-hidden="true" />
                            Verify
                          </Button>
                          <Button
                            variant="destructive"
                            size="xs"
                            disabled={review.isPending}
                            aria-label={`Reject question ${question.id}`}
                            onClick={() => review.mutate({ id: question.id, action: "reject" })}
                          >
                            <X aria-hidden="true" />
                            Reject
                          </Button>
                        </span>
                      </li>
                    ))}
                  </ul>
                )}
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle>Question bank by status</CardTitle>
                <CardDescription>Where every item in the bank currently sits.</CardDescription>
              </CardHeader>
              <CardContent>
                {totalQuestions === 0 ? (
                  <EmptyState
                    icon={<ClipboardList />}
                    title="The bank is empty"
                    description="Author the first question to start filling it."
                    className="py-8"
                  />
                ) : (
                  <ul className="space-y-3">
                    {STATUSES.map((status) => {
                      const count = counts?.[status] ?? 0;

                      return (
                        <li key={status} className="flex items-center justify-between gap-3">
                          <StatusBadge status={status} />
                          <span className="flex items-baseline gap-2 text-sm tabular-nums">
                            <span className="font-medium">{count}</span>
                            <span className="text-xs text-muted-foreground">
                              {Math.round((count / totalQuestions) * 100)}%
                            </span>
                          </span>
                        </li>
                      );
                    })}
                    <li className="flex items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                      <span className="font-medium text-muted-foreground">Total</span>
                      <span className="font-semibold tabular-nums">{totalQuestions}</span>
                    </li>
                  </ul>
                )}
              </CardContent>
            </Card>
          </div>

          {/* --- Pipeline --------------------------------------------------- */}
          <Card>
            <CardHeader>
              <CardTitle>Recent uploads</CardTitle>
              <CardDescription>
                The newest source documents, and where the extractor has taken them.
              </CardDescription>
            </CardHeader>
            <CardContent>
              {recentUploads.length === 0 ? (
                <EmptyState
                  icon={<Hourglass />}
                  title="No documents yet"
                  description="Upload the source PDFs the question bank is built from."
                  className="py-8"
                />
              ) : (
                <ul className="divide-y divide-border">
                  {recentUploads.map((document) => (
                    <li
                      key={document.id}
                      className="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                    >
                      <div className="min-w-0 space-y-0.5">
                        <p className="truncate text-sm font-medium">{document.title}</p>
                        <p className="truncate text-xs text-muted-foreground">
                          {document.uploader?.name ?? "—"} · {formatMoment(document.created_at)}
                        </p>
                      </div>
                      <DocumentStatusBadge status={document.status} />
                    </li>
                  ))}
                </ul>
              )}
            </CardContent>
          </Card>
        </>
      )}
    </div>
  );
}

export default AdminDashboardPage;
