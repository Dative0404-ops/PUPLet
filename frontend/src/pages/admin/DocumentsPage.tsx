import { useEffect, useRef, useState } from "react";
import type { ReactNode } from "react";
import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  CloudUpload,
  Download,
  Eye,
  FileText,
  History,
  ListFilter,
  Loader2,
  Pencil,
  Search,
  Sparkles,
  Trash2,
  X,
} from "lucide-react";
import { cn } from "cn";
import { DocumentStatusBadge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { Input } from "@/components/ui/input";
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
import { API_URL, ApiError, apiFetch, formRequest } from "@/lib/api";
import {
  DOCUMENT_STATUSES,
  DOCUMENT_STATUS_LABEL,
  EMPTY_DOCUMENT_FILTERS,
  MAX_UPLOAD_FILES,
  PDF_ACCEPT,
  isInFlight,
} from "@/lib/documents";
import type { AdminDocument, DocumentFilters, DocumentStatus } from "@/lib/documents";
import { formatMoment } from "@/lib/exams";
import type { SubjectWithTopics } from "@/lib/questions";
import {
  DocumentDeleteModal,
  DocumentHistoryModal,
  DocumentRenameModal,
} from "@/pages/admin/DocumentDialogs";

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

/** The sentinel a filter carries while it is doing nothing. */
const ANY = "all";

/**
 * How often the list re-asks while the pipeline is working.
 *
 * Polling is a function of the rows on screen, not a timer: the query keeps
 * this interval only while something is `uploaded`/`processing` and drops to
 * zero once everything has settled, so an idle library makes no requests at all.
 */
const POLL_MS = 3000;

function errorMessage(error: unknown, field?: string): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You do not have permission to manage the document library.";
    if (error.status === 429) return "Too many requests. Please wait a moment and try again.";
    if (field !== undefined) {
      return error.fieldError(field) ?? error.fieldError(`${field}.0`) ?? error.message;
    }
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

/** The validated query string, matching `ListDocumentsRequest`. */
function listQuery(filters: DocumentFilters, search: string, page: number): string {
  const params = new URLSearchParams();

  if (filters.subject !== null) params.set("subject", String(filters.subject));
  if (filters.status !== null) params.set("status", filters.status);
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

function isPdf(file: File): boolean {
  return file.type === "application/pdf" || file.name.toLowerCase().endsWith(".pdf");
}

/**
 * The dropzone and its staged queue.
 *
 * Files are staged rather than posted the moment they land, so a reviewer can
 * drop a stack, pick the subject once, and send the whole batch as one request —
 * which is the shape `StoreDocumentRequest` accepts (`files` is an array). The
 * client rejects non-PDFs and caps the batch at `MAX_UPLOAD_FILES`, matching the
 * server's own rules so the common mistake is caught before it is a round trip.
 */
function UploadPanel({
  subjects,
  onDone,
}: {
  subjects: SubjectWithTopics[];
  onDone: (message: string) => void;
}) {
  const [files, setFiles] = useState<File[]>([]);
  const [subject, setSubject] = useState<string>(ANY);
  const [dragging, setDragging] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);

  const addFiles = (incoming: File[]) => {
    const pdfs = incoming.filter(isPdf);
    const merged: File[] = [...files];

    for (const file of pdfs) {
      if (merged.length >= MAX_UPLOAD_FILES) break;
      if (merged.some((existing) => existing.name === file.name && existing.size === file.size)) {
        continue;
      }
      merged.push(file);
    }

    const notes: string[] = [];
    const skipped = incoming.length - pdfs.length;

    if (skipped > 0) notes.push(`${skipped} file${skipped === 1 ? "" : "s"} skipped — PDFs only.`);
    if (files.length + pdfs.length > MAX_UPLOAD_FILES) {
      notes.push(`Only the first ${MAX_UPLOAD_FILES} files can go in one upload.`);
    }

    setFiles(merged);
    setError(notes.length > 0 ? notes.join(" ") : null);
  };

  const upload = useMutation({
    mutationFn: () => {
      const form = new FormData();
      files.forEach((file) => form.append("files[]", file));
      if (subject !== ANY) form.append("subject_id", subject);

      return formRequest<{ data: AdminDocument[] }>("/admin/documents", form);
    },
    onSuccess: (payload) => {
      const count = payload.data.length;
      setFiles([]);
      setError(null);
      onDone(`${count} ${count === 1 ? "document" : "documents"} queued for extraction.`);
    },
    onError: (cause) => setError(errorMessage(cause, "files")),
  });

  return (
    <div className="space-y-3 rounded-xl border border-border bg-surface p-3">
      <label
        htmlFor="document-upload"
        onDragOver={(event) => {
          event.preventDefault();
          setDragging(true);
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={(event) => {
          event.preventDefault();
          setDragging(false);
          addFiles(Array.from(event.dataTransfer.files));
        }}
        className={cn(
          "flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border border-dashed px-6 py-8 text-center transition-colors",
          dragging
            ? "border-primary bg-primary-soft"
            : "border-border-strong bg-surface-muted hover:bg-muted",
        )}
      >
        <CloudUpload aria-hidden="true" className="size-6 text-muted-foreground" />
        <span className="text-sm font-medium">Drop PDFs here, or click to browse</span>
        <span className="text-xs text-muted-foreground">
          PDF only · up to {MAX_UPLOAD_FILES} files per upload
        </span>
        <input
          id="document-upload"
          ref={inputRef}
          type="file"
          accept={PDF_ACCEPT}
          multiple
          className="sr-only"
          onChange={(event) => {
            if (event.target.files) addFiles(Array.from(event.target.files));
            // Reset so re-picking the same file fires `change` again.
            event.target.value = "";
          }}
        />
      </label>

      {error && <FormAlert>{error}</FormAlert>}

      {files.length > 0 && (
        <>
          <ul className="space-y-1.5">
            {files.map((file) => (
              <li
                key={`${file.name}-${file.size}`}
                className="flex items-center gap-2 rounded-lg border border-border bg-surface-muted px-2.5 py-1.5"
              >
                <FileText aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
                <span className="min-w-0 flex-1 truncate text-sm">{file.name}</span>
                <span className="shrink-0 text-xs text-subtle-foreground">
                  {(file.size / 1_048_576).toFixed(1)} MB
                </span>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon-xs"
                  aria-label={`Remove ${file.name}`}
                  onClick={() => setFiles((current) => current.filter((item) => item !== file))}
                >
                  <X aria-hidden="true" />
                </Button>
              </li>
            ))}
          </ul>

          <div className="flex flex-wrap items-end gap-3">
            <FilterSelect
              label="File under subject"
              value={subject}
              options={[
                { value: ANY, label: "Leave unfiled" },
                ...subjects.map((item) => ({ value: String(item.id), label: item.name })),
              ]}
              onChange={setSubject}
              className="w-[15rem]"
            />

            <Button
              type="button"
              disabled={upload.isPending}
              onClick={() => {
                setError(null);
                upload.mutate();
              }}
            >
              {upload.isPending ? (
                <>
                  <Loader2 aria-hidden="true" className="animate-spin" />
                  Uploading…
                </>
              ) : (
                <>
                  <CloudUpload aria-hidden="true" />
                  Upload {files.length} file{files.length === 1 ? "" : "s"}
                </>
              )}
            </Button>

            <Button
              type="button"
              variant="ghost"
              disabled={upload.isPending}
              onClick={() => {
                setFiles([]);
                setError(null);
              }}
            >
              Clear
            </Button>
          </div>
        </>
      )}
    </div>
  );
}

/**
 * The document library.
 *
 * Uploads are stored privately, so the row's Preview and Download are ordinary
 * links straight at the API — both stream through `DocumentController` behind
 * the policy, and a top-level navigation carries the session cookie the same way
 * a fetch does. The list polls only while the extraction pipeline is working.
 */
function DocumentsPage() {
  const queryClient = useQueryClient();
  const [filters, setFilters] = useState<DocumentFilters>(EMPTY_DOCUMENT_FILTERS);
  const [page, setPage] = useState(1);
  const [renaming, setRenaming] = useState<AdminDocument | null>(null);
  const [deleting, setDeleting] = useState<AdminDocument | null>(null);
  const [historyOf, setHistoryOf] = useState<AdminDocument | null>(null);

  const search = useDebounced(filters.search, 300);

  /* The upload panel and the subject filter share one lookup. */
  const subjectsQuery = useQuery({
    queryKey: ["admin", "subjects"],
    queryFn: () => apiFetch<{ data: SubjectWithTopics[] }>("/admin/subjects"),
    staleTime: 5 * 60_000,
  });

  const subjects = subjectsQuery.data?.data ?? [];
  const query = listQuery(filters, search, page);

  const documentsQuery = useQuery({
    queryKey: ["admin", "documents", query],
    queryFn: () => apiFetch<Paginated<AdminDocument>>(`/admin/documents${query}`),
    placeholderData: keepPreviousData,
    refetchInterval: (result) => {
      const rows = result.state.data?.data ?? [];
      return rows.some((row) => isInFlight(row.status)) ? POLL_MS : false;
    },
  });

  /** Any filter change invalidates the page the reviewer was on. */
  const filter = (changes: Partial<DocumentFilters>) => {
    setFilters((current) => ({ ...current, ...changes }));
    setPage(1);
  };

  const settle = (message: string) => {
    void queryClient.invalidateQueries({ queryKey: ["admin", "documents"] });
    toast.success(message);
  };

  const documents = documentsQuery.data?.data ?? [];
  const meta = documentsQuery.data?.meta;
  const polling = documents.some((row) => isInFlight(row.status));

  const filtered =
    filters.subject !== null || filters.status !== null || filters.search.trim() !== "";

  return (
    <div className="space-y-6">
      <PageHeader
        title="Documents"
        description="Upload PDFs, watch the extraction pipeline, and preview or download the stored file."
        breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Documents" }]}
      />

      <UploadPanel subjects={subjects} onDone={settle} />

      <div className="flex flex-wrap items-end gap-3 rounded-xl border border-border bg-surface p-3">
        <FilterSelect
          label="Subject"
          value={filters.subject === null ? ANY : String(filters.subject)}
          options={[
            { value: ANY, label: "All subjects" },
            ...subjects.map((item) => ({ value: String(item.id), label: item.name })),
          ]}
          onChange={(next) => filter({ subject: next === ANY ? null : Number(next) })}
          className="w-[15rem]"
        />

        <FilterSelect
          label="Status"
          value={filters.status ?? ANY}
          options={[
            { value: ANY, label: "Any status" },
            ...DOCUMENT_STATUSES.map((status) => ({
              value: status,
              label: DOCUMENT_STATUS_LABEL[status],
            })),
          ]}
          onChange={(next) =>
            filter({ status: next === ANY ? null : (next as DocumentStatus) })
          }
          className="w-[11rem]"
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
                placeholder="Title or file name"
                className="pl-8"
              />
            </span>
          </FilterField>
        </div>

        {polling && (
          <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
            <Loader2 aria-hidden="true" className="size-3.5 animate-spin" />
            Extracting…
          </p>
        )}

        {filtered && (
          <Button variant="ghost" onClick={() => filter(EMPTY_DOCUMENT_FILTERS)}>
            Reset
          </Button>
        )}
      </div>

      {documentsQuery.isError && <FormAlert>{errorMessage(documentsQuery.error)}</FormAlert>}

      <div className="overflow-hidden rounded-xl border border-border bg-surface">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Document</TableHead>
              <TableHead>Status</TableHead>
              <TableHead>Pages</TableHead>
              <TableHead>Uploaded</TableHead>
              <TableHead className="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {documentsQuery.isPending &&
              Array.from({ length: 4 }, (_, index) => (
                <TableRow key={index}>
                  <TableCell colSpan={5}>
                    <Skeleton className="h-5 w-full" />
                  </TableCell>
                </TableRow>
              ))}

            {documents.map((row) => (
              <TableRow key={row.id}>
                <TableCell className="max-w-md">
                  <span className="flex flex-col gap-0.5">
                    <span className="font-medium">{row.title}</span>
                    <span className="text-xs text-muted-foreground">
                      {row.subject?.name ?? "Unfiled"}
                      {row.original_name ? ` · ${row.original_name}` : ""}
                    </span>
                    {row.subject_id === null && row.suggested_subject && (
                      <span className="flex items-center gap-1 text-xs text-accent-text">
                        <Sparkles aria-hidden="true" className="size-3" />
                        Suggested: {row.suggested_subject.name}
                        {row.suggested_topic ? ` · ${row.suggested_topic.name}` : ""}
                      </span>
                    )}
                  </span>
                </TableCell>

                <TableCell>
                  <span className="flex flex-col items-start gap-1">
                    <DocumentStatusBadge status={row.status} />
                    {row.status === "failed" && row.failure_reason && (
                      <span className="line-clamp-2 text-xs text-muted-foreground">
                        {row.failure_reason}
                      </span>
                    )}
                  </span>
                </TableCell>

                <TableCell>
                  <span className="text-sm tabular-nums">{row.page_count ?? "—"}</span>
                </TableCell>

                <TableCell>
                  <span className="flex flex-col gap-0.5 text-xs text-muted-foreground">
                    <span>{row.uploader?.name ?? "—"}</span>
                    <span>{formatMoment(row.created_at)}</span>
                  </span>
                </TableCell>

                <TableCell>
                  <span className="flex flex-wrap justify-end gap-1.5">
                    {row.original_name !== null && (
                      <>
                        <a
                          href={`${API_URL}/admin/documents/${row.id}/preview`}
                          target="_blank"
                          rel="noreferrer"
                          aria-label={`Preview document ${row.id}`}
                          className={cn(buttonVariants({ variant: "ghost", size: "xs" }))}
                        >
                          <Eye aria-hidden="true" />
                          Preview
                        </a>

                        <a
                          href={`${API_URL}/admin/documents/${row.id}/download`}
                          aria-label={`Download document ${row.id}`}
                          className={cn(buttonVariants({ variant: "ghost", size: "xs" }))}
                        >
                          <Download aria-hidden="true" />
                          Download
                        </a>
                      </>
                    )}

                    <Button
                      variant="ghost"
                      size="xs"
                      aria-label={`History for document ${row.id}`}
                      onClick={() => setHistoryOf(row)}
                    >
                      <History aria-hidden="true" />
                      History
                    </Button>

                    <Button
                      variant="ghost"
                      size="xs"
                      aria-label={`Rename document ${row.id}`}
                      onClick={() => setRenaming(row)}
                    >
                      <Pencil aria-hidden="true" />
                      Rename
                    </Button>

                    <Button
                      variant="destructive"
                      size="xs"
                      aria-label={`Delete document ${row.id}`}
                      onClick={() => setDeleting(row)}
                    >
                      <Trash2 aria-hidden="true" />
                      Delete
                    </Button>
                  </span>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>

        {!documentsQuery.isPending && documents.length === 0 && (
          <div className="p-4">
            <EmptyState
              icon={filtered ? <ListFilter /> : <FileText />}
              title={filtered ? "No documents match these filters" : "No documents yet"}
              description={
                filtered
                  ? "Widen the filters, or clear them to see the whole library."
                  : "Drop a PDF above to start the extraction pipeline."
              }
            />
          </div>
        )}
      </div>

      {meta && meta.last_page > 1 && (
        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
          <p>
            Page {meta.current_page} of {meta.last_page} · {meta.total} documents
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

      <DocumentRenameModal
        document={renaming}
        open={renaming !== null}
        onOpenChange={(open) => {
          if (!open) setRenaming(null);
        }}
        onDone={settle}
      />

      <DocumentDeleteModal
        document={deleting}
        open={deleting !== null}
        onOpenChange={(open) => {
          if (!open) setDeleting(null);
        }}
        onDone={settle}
      />

      <DocumentHistoryModal
        document={historyOf}
        open={historyOf !== null}
        onOpenChange={(open) => {
          if (!open) setHistoryOf(null);
        }}
      />
    </div>
  );
}

export default DocumentsPage;
