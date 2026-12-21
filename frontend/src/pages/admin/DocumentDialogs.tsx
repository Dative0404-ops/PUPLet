import { useEffect, useState } from "react";
import { useMutation, useQuery } from "@tanstack/react-query";
import type { LucideIcon } from "lucide-react";
import { CheckCircle2, Clock, History, Loader2, Pencil, TriangleAlert, Upload } from "lucide-react";
import { cn } from "cn";
import { Button } from "@/components/ui/button";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert, FormField } from "@/components/ui/form";
import { Modal } from "@/components/ui/modal";
import { Skeleton } from "@/components/ui/skeleton";
import { ApiError, apiFetch, jsonRequest } from "@/lib/api";
import type { AdminDocument, DocumentEvent, DocumentEventType } from "@/lib/documents";
import { formatMoment } from "@/lib/exams";

/** The message to show for a failure, preferring a per-field one when there is. */
function failureMessage(error: unknown, field: string): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You do not have permission to change the document library.";
    return error.fieldError(field) ?? error.message;
  }

  return "Something went wrong. Please try again.";
}

type DialogProps = {
  /** The row the action targets, or `null` while the dialog is closed. */
  document: AdminDocument | null;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onDone: (message: string) => void;
};

/** Rename one document. Only the title moves — the file name stays as provenance. */
export function DocumentRenameModal({ document, open, onOpenChange, onDone }: DialogProps) {
  const [title, setTitle] = useState("");
  const [error, setError] = useState<string | null>(null);

  // The dialog stays mounted between openings, so the field is re-seeded from
  // whichever row was clicked last.
  useEffect(() => {
    if (open) {
      setTitle(document?.title ?? "");
      setError(null);
    }
  }, [open, document]);

  const rename = useMutation({
    mutationFn: async () => {
      if (document === null) return;

      await jsonRequest<{ data: AdminDocument }>(`/admin/documents/${document.id}`, "PATCH", {
        title: title.trim(),
      });
    },
    onSuccess: () => {
      onDone("Document renamed.");
      onOpenChange(false);
    },
    onError: (cause) => setError(failureMessage(cause, "title")),
  });

  return (
    <Modal
      open={open}
      onOpenChange={onOpenChange}
      title="Rename document"
      description="A clearer title for the library. The uploaded file name is kept as provenance and never changes."
      footer={
        <>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button
            type="submit"
            form="document-rename-form"
            disabled={rename.isPending || title.trim() === ""}
          >
            {rename.isPending ? "Saving…" : "Save title"}
          </Button>
        </>
      }
    >
      <form
        id="document-rename-form"
        noValidate
        className="space-y-4"
        onSubmit={(event) => {
          event.preventDefault();
          setError(null);
          rename.mutate();
        }}
      >
        {error && <FormAlert>{error}</FormAlert>}

        <FormField
          id="document-title"
          label="Title"
          value={title}
          autoFocus
          error={undefined}
          hint={
            document?.original_name ? `Uploaded as ${document.original_name}.` : undefined
          }
          onChange={(event) => setTitle(event.target.value)}
        />
      </form>
    </Modal>
  );
}

/** Confirm a delete, spelling out everything that goes with the row. */
export function DocumentDeleteModal({ document, open, onOpenChange, onDone }: DialogProps) {
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (open) setError(null);
  }, [open]);

  const remove = useMutation({
    mutationFn: async () => {
      if (document === null) return;

      await jsonRequest<void>(`/admin/documents/${document.id}`, "DELETE");
    },
    onSuccess: () => {
      onDone("Document deleted.");
      onOpenChange(false);
    },
    onError: (cause) => setError(failureMessage(cause, "title")),
  });

  return (
    <Modal
      open={open}
      onOpenChange={onOpenChange}
      title="Delete document"
      description="This cannot be undone."
      footer={
        <>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button
            type="button"
            variant="destructive"
            disabled={remove.isPending}
            onClick={() => remove.mutate()}
          >
            {remove.isPending ? "Deleting…" : "Delete document"}
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {error && <FormAlert>{error}</FormAlert>}

        <p className="text-sm text-muted-foreground text-pretty">
          Delete <span className="font-medium text-foreground">{document?.title}</span>? The stored
          file, its extracted pages and its history are removed with it.
        </p>
      </div>
    </Modal>
  );
}

/**
 * The pipeline's own view of a document: one line per status change or rename,
 * newest first. Fetched only while the dialog is open, so a long library does
 * not load every trail up front.
 */
const EVENT_MARK: Record<DocumentEventType, { icon: LucideIcon; tone: string }> = {
  uploaded: { icon: Upload, tone: "bg-primary text-primary-foreground" },
  processing: { icon: Loader2, tone: "bg-info-solid text-info-solid-foreground" },
  extracted: { icon: CheckCircle2, tone: "bg-success-solid text-success-solid-foreground" },
  failed: { icon: TriangleAlert, tone: "bg-danger-solid text-danger-solid-foreground" },
  renamed: { icon: Pencil, tone: "bg-border-strong text-foreground" },
};

export function DocumentHistoryModal({ document, open, onOpenChange }: Omit<DialogProps, "onDone">) {
  const query = useQuery({
    queryKey: ["admin", "documents", document?.id, "history"],
    queryFn: () => apiFetch<{ data: DocumentEvent[] }>(`/admin/documents/${document?.id}/history`),
    enabled: open && document !== null,
  });

  const events = query.data?.data ?? [];

  return (
    <Modal
      open={open}
      onOpenChange={onOpenChange}
      title={document ? `History — ${document.title}` : "History"}
      description="Every status change and rename, newest first."
    >
      {query.isPending && (
        <div className="space-y-4">
          {Array.from({ length: 3 }, (_, index) => (
            <Skeleton key={index} className="h-10 w-full" />
          ))}
        </div>
      )}

      {query.isError && <FormAlert>{failureMessage(query.error, "document")}</FormAlert>}

      {!query.isPending && !query.isError && events.length === 0 && (
        <EmptyState
          icon={<History />}
          title="No history yet"
          description="Status changes appear here as the extraction pipeline runs."
        />
      )}

      {events.length > 0 && (
        <ol className="space-y-4">
          {events.map((event) => {
            const { icon: Icon, tone } = EVENT_MARK[event.type];

            return (
              <li key={event.id} className="flex gap-3">
                <span
                  className={cn(
                    "mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full",
                    tone,
                  )}
                >
                  <Icon aria-hidden="true" className="size-3.5" />
                </span>

                <div className="min-w-0 space-y-0.5">
                  <p className="text-sm font-medium">{event.label}</p>

                  {event.message && (
                    <p className="text-sm text-muted-foreground text-pretty">{event.message}</p>
                  )}

                  <p className="flex items-center gap-1 text-xs text-subtle-foreground">
                    <Clock aria-hidden="true" className="size-3" />
                    {formatMoment(event.created_at)}
                    {event.user ? ` · ${event.user.name}` : ""}
                  </p>
                </div>
              </li>
            );
          })}
        </ol>
      )}
    </Modal>
  );
}
