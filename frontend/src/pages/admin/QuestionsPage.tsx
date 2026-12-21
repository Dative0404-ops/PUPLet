import { useEffect, useState } from "react";
import type { ReactNode } from "react";
import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Archive, Check, Flag, ListFilter, Pencil, Plus, RotateCcw, Search, X } from "lucide-react";
import { AiReviewControl } from "@/components/admin/ai-review";
import { DifficultyBadge, StatusBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { Input } from "@/components/ui/input";
import { LinkButton } from "@/components/ui/link-button";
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
import {
  DIFFICULTIES,
  DIFFICULTY_LABEL,
  EMPTY_FILTERS,
  ORIGINS,
  ORIGIN_LABEL,
  STATUSES,
  STATUS_LABEL,
} from "@/lib/questions";
import type { AdminQuestion, QuestionFilters, SubjectWithTopics } from "@/lib/questions";
import QuestionFormModal from "@/pages/admin/QuestionForm";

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

type Option = { value: string; label: string };

type RowAction = "verify" | "reject" | "archive" | "restore";

/**
 * The four review verbs, and how each one travels.
 *
 * `restore` is the archive endpoint read backwards — `DELETE .../archive` —
 * rather than a verb of its own, so the pair stays one resource.
 */
const ROW_ACTION: Record<RowAction, { method: "POST" | "DELETE"; message: string }> = {
  verify: { method: "POST", message: "Question verified." },
  reject: { method: "POST", message: "Question rejected." },
  archive: { method: "POST", message: "Question archived." },
  restore: { method: "DELETE", message: "Question restored to draft." },
};

/** The sentinel a filter carries while it is doing nothing. */
const ANY = "all";

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You do not have permission to manage the question bank.";
    if (error.status === 429) return "Too many requests. Please wait a moment and try again.";
    return error.message;
  }
  return "Something went wrong. Please try again.";
}

/** Hold a fast-changing value still, so the search box sends one request, not nine. */
function useDebounced<T>(value: T, delay: number): T {
  const [settled, setSettled] = useState(value);

  useEffect(() => {
    const timer = window.setTimeout(() => setSettled(value), delay);
    return () => window.clearTimeout(timer);
  }, [value, delay]);

  return settled;
}

/** The validated query string, matching `ListQuestionsRequest`. */
function listQuery(filters: QuestionFilters, search: string, page: number): string {
  const params = new URLSearchParams();

  if (filters.subject !== null) params.set("subject", String(filters.subject));
  if (filters.topic !== null) params.set("topic", String(filters.topic));
  if (filters.difficulty !== null) params.set("difficulty", filters.difficulty);
  if (filters.status !== null) params.set("status", filters.status);
  if (filters.origin !== null) params.set("origin", filters.origin);
  if (search.trim() !== "") params.set("search", search.trim());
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
  disabled,
  className,
}: {
  label: string;
  value: string;
  options: Option[];
  onChange: (value: string) => void;
  disabled?: boolean;
  className?: string;
}) {
  return (
    <FilterField label={label}>
      <Select
        value={value}
        disabled={disabled}
        onValueChange={(next) => {
          if (next !== null) onChange(next);
        }}
      >
        <SelectTrigger className={className}>
          <SelectValue>
            {(selected: string) =>
              options.find((option) => option.value === selected)?.label ?? ""
            }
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
 * The question bank.
 *
 * Every filter is sent to the API rather than applied in the browser — the bank
 * is paged at twenty, so filtering locally would only ever search the page in
 * front of the reviewer. The difficulty filter is the one the brief calls out,
 * and it travels the same way as the rest: `?difficulty=…` into
 * `ListQuestionsRequest`, through `QuestionService::paginate()`, into the
 * `where` clause.
 */
function QuestionsPage() {
  const queryClient = useQueryClient();
  const [filters, setFilters] = useState<QuestionFilters>(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const [banner, setBanner] = useState<string | null>(null);
  const [editorOpen, setEditorOpen] = useState(false);
  const [editing, setEditing] = useState<AdminQuestion | null>(null);

  const search = useDebounced(filters.search, 300);

  /* One call feeds both dropdowns: subjects with their topics nested. */
  const subjectsQuery = useQuery({
    queryKey: ["admin", "subjects"],
    queryFn: () => apiFetch<{ data: SubjectWithTopics[] }>("/admin/subjects"),
    staleTime: 5 * 60_000,
  });

  const subjects = subjectsQuery.data?.data ?? [];
  const topics = subjects.find((subject) => subject.id === filters.subject)?.topics ?? [];

  const query = listQuery(filters, search, page);

  const questionsQuery = useQuery({
    queryKey: ["admin", "questions", query],
    queryFn: () => apiFetch<Paginated<AdminQuestion>>(`/admin/questions${query}`),
    placeholderData: keepPreviousData,
  });

  /** Any filter change invalidates the page the reviewer was on. */
  const filter = (changes: Partial<QuestionFilters>) => {
    setFilters((current) => ({ ...current, ...changes }));
    setPage(1);
  };

  const settle = (message: string) => {
    setBanner(null);
    void queryClient.invalidateQueries({ queryKey: ["admin", "questions"] });
    toast.success(message);
  };

  const review = useMutation({
    mutationFn: ({ id, action }: { id: number; action: RowAction }) => {
      const { method } = ROW_ACTION[action];
      const path = action === "restore" ? `/admin/questions/${id}/archive` : `/admin/questions/${id}/${action}`;

      return jsonRequest<{ data: AdminQuestion }>(path, method);
    },
    onSuccess: (_question, variables) => settle(ROW_ACTION[variables.action].message),
    onError: (error) => setBanner(errorMessage(error)),
  });

  const questions = questionsQuery.data?.data ?? [];
  const meta = questionsQuery.data?.meta;
  const busy = review.isPending;

  const filtered =
    filters.subject !== null ||
    filters.topic !== null ||
    filters.difficulty !== null ||
    filters.status !== null ||
    filters.origin !== null ||
    filters.search.trim() !== "";

  const openCreate = () => {
    setEditing(null);
    setEditorOpen(true);
  };

  const openEdit = (question: AdminQuestion) => {
    setEditing(question);
    setEditorOpen(true);
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Questions"
        description="Filter, author, verify, reject and archive questions."
        breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Questions" }]}
        actions={
          <>
            <LinkButton variant="outline" to="/admin/question-reports">
              <Flag aria-hidden="true" />
              Reported
            </LinkButton>
            <Button onClick={openCreate}>
              <Plus aria-hidden="true" />
              New question
            </Button>
          </>
        }
      />

      {banner && <FormAlert>{banner}</FormAlert>}

      {questionsQuery.isError && <FormAlert>{errorMessage(questionsQuery.error)}</FormAlert>}

      <div className="flex flex-wrap items-end gap-3 rounded-xl border border-border bg-surface p-3">
        <FilterSelect
          label="Subject"
          value={filters.subject === null ? ANY : String(filters.subject)}
          options={[
            { value: ANY, label: "All subjects" },
            ...subjects.map((subject) => ({ value: String(subject.id), label: subject.name })),
          ]}
          onChange={(next) =>
            filter({ subject: next === ANY ? null : Number(next), topic: null })
          }
          className="w-[13rem]"
        />

        <FilterSelect
          label="Topic"
          value={filters.topic === null ? ANY : String(filters.topic)}
          options={[
            { value: ANY, label: "All topics" },
            ...topics.map((topic) => ({ value: String(topic.id), label: topic.name })),
          ]}
          onChange={(next) => filter({ topic: next === ANY ? null : Number(next) })}
          disabled={topics.length === 0}
          className="w-[13rem]"
        />

        <FilterSelect
          label="Difficulty"
          value={filters.difficulty ?? ANY}
          options={[
            { value: ANY, label: "Any difficulty" },
            ...DIFFICULTIES.map((difficulty) => ({
              value: difficulty,
              label: DIFFICULTY_LABEL[difficulty],
            })),
          ]}
          onChange={(next) =>
            filter({ difficulty: next === ANY ? null : (next as AdminQuestion["difficulty"]) })
          }
          className="w-[10.5rem]"
        />

        <FilterSelect
          label="Status"
          value={filters.status ?? ANY}
          options={[
            { value: ANY, label: "Any status" },
            ...STATUSES.map((status) => ({ value: status, label: STATUS_LABEL[status] })),
          ]}
          onChange={(next) =>
            filter({ status: next === ANY ? null : (next as AdminQuestion["status"]) })
          }
          className="w-[10.5rem]"
        />

        <FilterSelect
          label="Origin"
          value={filters.origin ?? ANY}
          options={[
            { value: ANY, label: "Any origin" },
            ...ORIGINS.map((origin) => ({ value: origin, label: ORIGIN_LABEL[origin] })),
          ]}
          onChange={(next) =>
            filter({ origin: next === ANY ? null : (next as AdminQuestion["origin"]) })
          }
          className="w-[10.5rem]"
        />

        <div className="min-w-56 grow">
          <FilterField label="Search">
            <span className="relative block">
              <Search
                aria-hidden="true"
                className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
              />
              <Input
                value={filters.search}
                onChange={(event) => filter({ search: event.target.value })}
                placeholder="Question text"
                className="pl-8"
              />
            </span>
          </FilterField>
        </div>

        {filtered && (
          <Button variant="ghost" onClick={() => filter(EMPTY_FILTERS)}>
            Reset
          </Button>
        )}
      </div>

      <div className="overflow-hidden rounded-xl border border-border bg-surface">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Question</TableHead>
              <TableHead>Difficulty</TableHead>
              <TableHead>Status</TableHead>
              <TableHead>Origin</TableHead>
              <TableHead>AI review</TableHead>
              <TableHead className="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {questionsQuery.isPending &&
              Array.from({ length: 5 }, (_, index) => (
                <TableRow key={index}>
                  <TableCell colSpan={6}>
                    <Skeleton className="h-5 w-full" />
                  </TableCell>
                </TableRow>
              ))}

            {questions.map((row) => (
              <TableRow key={row.id}>
                <TableCell className="max-w-md">
                  <span className="flex flex-col gap-0.5">
                    <span className="line-clamp-2">{row.body}</span>
                    <span className="text-xs text-muted-foreground">
                      {row.subject?.name ?? "—"}
                      {row.topic ? ` · ${row.topic.name}` : ""}
                    </span>
                  </span>
                </TableCell>

                <TableCell>
                  <DifficultyBadge difficulty={row.difficulty} />
                </TableCell>

                <TableCell>
                  <StatusBadge status={row.status} />
                </TableCell>

                <TableCell>
                  <span className="text-xs text-muted-foreground">
                    {ORIGIN_LABEL[row.origin] ?? row.origin}
                  </span>
                </TableCell>

                <TableCell>
                  <AiReviewControl
                    question={row}
                    onSettled={() => {
                      void queryClient.invalidateQueries({ queryKey: ["admin", "questions"] });
                    }}
                  />
                </TableCell>

                <TableCell>
                  <span className="flex flex-wrap justify-end gap-1.5">
                    <Button
                      variant="ghost"
                      size="xs"
                      disabled={busy}
                      aria-label={`Edit question ${row.id}`}
                      onClick={() => openEdit(row)}
                    >
                      <Pencil aria-hidden="true" />
                      Edit
                    </Button>

                    {row.status === "archived" ? (
                      <Button
                        variant="outline"
                        size="xs"
                        disabled={busy}
                        aria-label={`Restore question ${row.id}`}
                        onClick={() => review.mutate({ id: row.id, action: "restore" })}
                      >
                        <RotateCcw aria-hidden="true" />
                        Restore
                      </Button>
                    ) : (
                      <>
                        {row.status !== "verified" && (
                          <Button
                            variant="outline"
                            size="xs"
                            disabled={busy}
                            aria-label={`Verify question ${row.id}`}
                            onClick={() => review.mutate({ id: row.id, action: "verify" })}
                          >
                            <Check aria-hidden="true" />
                            Verify
                          </Button>
                        )}
                        {row.status !== "rejected" && (
                          <Button
                            variant="outline"
                            size="xs"
                            disabled={busy}
                            aria-label={`Reject question ${row.id}`}
                            onClick={() => review.mutate({ id: row.id, action: "reject" })}
                          >
                            <X aria-hidden="true" />
                            Reject
                          </Button>
                        )}
                        <Button
                          variant="destructive"
                          size="xs"
                          disabled={busy}
                          aria-label={`Archive question ${row.id}`}
                          onClick={() => review.mutate({ id: row.id, action: "archive" })}
                        >
                          <Archive aria-hidden="true" />
                          Archive
                        </Button>
                      </>
                    )}
                  </span>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>

        {!questionsQuery.isPending && questions.length === 0 && (
          <div className="p-4">
            <EmptyState
              icon={<ListFilter />}
              title="No questions match these filters"
              description="Widen the filters, or author the first item for this subject."
            />
          </div>
        )}
      </div>

      {meta && meta.last_page > 1 && (
        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
          <p>
            Page {meta.current_page} of {meta.last_page} · {meta.total} questions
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

      <QuestionFormModal
        open={editorOpen}
        onOpenChange={setEditorOpen}
        question={editing}
        subjects={subjects}
        onSaved={settle}
      />
    </div>
  );
}

export default QuestionsPage;
