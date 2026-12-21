/**
 * The document library's wire shape, mirroring the Laravel resources.
 *
 * The status vocabulary lives here rather than in the badge that renders it:
 * it is the API's, and the payload, the filters, the badges and the polling
 * decision all have to agree on the same four states. Keep this file in step
 * with `App\Http\Resources\DocumentResource` and `App\Enums\DocumentStatus`.
 */

/** Where a document is in the extraction pipeline. */
export type DocumentStatus = "uploaded" | "processing" | "ready" | "failed";

/** The kinds of entry a document's history can contain. */
export type DocumentEventType = "uploaded" | "processing" | "extracted" | "failed" | "renamed";

/** The nested subject a document carries when a response eager-loads it. */
export type DocumentSubject = {
  id: number;
  code: string;
  name: string;
  category: string;
};

/** The nested topic a suggestion can point at. */
export type DocumentTopic = {
  id: number;
  subject_id: number;
  name: string;
};

/** The admin who uploaded the file, as `UserResource` reports them. */
export type DocumentUploader = {
  id: number;
  name: string;
  email: string;
  role: string;
  email_verified_at: string | null;
};

export type AdminDocument = {
  id: number;
  title: string;
  subject_id: number | null;
  original_name: string | null;
  description: string | null;
  status: DocumentStatus;
  page_count: number | null;
  failure_reason: string | null;
  suggested_subject_id: number | null;
  suggested_topic_id: number | null;
  uploaded_by: number | null;
  subject?: DocumentSubject;
  /** Present on the list and the single-document read only. */
  uploader?: DocumentUploader;
  suggested_subject?: DocumentSubject;
  suggested_topic?: DocumentTopic;
  pages_count?: number;
  created_at: string;
  updated_at: string;
};

/** One page of extracted text. `text` is null for a page nothing could read. */
export type DocumentPage = {
  id: number;
  page_number: number;
  text: string | null;
  used_ocr: boolean;
};

/** One line of a document's history, newest first. */
export type DocumentEvent = {
  id: number;
  type: DocumentEventType;
  /** The server's rendering of `type`, so the SPA need not own the vocabulary. */
  label: string;
  message: string | null;
  user?: DocumentUploader;
  created_at: string;
};

export type DocumentFilters = {
  subject: number | null;
  status: DocumentStatus | null;
  search: string;
};

export const EMPTY_DOCUMENT_FILTERS: DocumentFilters = {
  subject: null,
  status: null,
  search: "",
};

export const DOCUMENT_STATUSES: readonly DocumentStatus[] = [
  "uploaded",
  "processing",
  "ready",
  "failed",
];

export const DOCUMENT_STATUS_LABEL: Record<DocumentStatus, string> = {
  uploaded: "Uploaded",
  processing: "Processing",
  ready: "Ready",
  failed: "Failed",
};

/** A one-line explanation of each state, for a badge's `title`. */
export const DOCUMENT_STATUS_DESCRIPTION: Record<DocumentStatus, string> = {
  uploaded: "Waiting to be picked up by the extraction queue.",
  processing: "The AI service is reading the pages.",
  ready: "Text extracted; the per-page content is available.",
  failed: "Extraction did not finish — see the reason.",
};

/** The largest batch the API accepts in one upload request. */
export const MAX_UPLOAD_FILES = 20;

/** PDFs only, matching `StoreDocumentRequest`'s `mimes:pdf` rule. */
export const PDF_ACCEPT = "application/pdf,.pdf";

/**
 * Whether the pipeline is still working on a document.
 *
 * The list polls while any row is in one of these states and stops once every
 * row has settled, so an idle library makes no requests at all.
 */
export function isInFlight(status: DocumentStatus): boolean {
  return status === "uploaded" || status === "processing";
}
