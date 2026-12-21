/**
 * The study assistant's wire shape, and the streaming client that reads it.
 *
 * Two vocabularies meet here. The first is the assistant's own: the three
 * behaviours it offers mirror `App\Enums\ChatMode`, and a citation mirrors the
 * AI service's `SourceCitation`. The second is the `text/event-stream` contract
 * Laravel proxies verbatim — `ChatService` reads the AI service's frames and
 * re-emits them unchanged, so keep this file in step with
 * `App\Services\ChatService` and `ai-service/app/rag.py::stream_chat`.
 */
import { API_URL, APP_URL, ApiError, primeCsrfCookie } from "@/lib/api";

/** What the student is asking the assistant to do. Mirrors `ChatMode`. */
export type ChatMode = "answer" | "explain" | "summarize";

/** The order the modes are offered in, and the whole of the vocabulary. */
export const CHAT_MODES: readonly ChatMode[] = ["answer", "explain", "summarize"];

export const CHAT_MODE_LABEL: Record<ChatMode, string> = {
  answer: "Answer",
  explain: "Explain",
  summarize: "Summarize",
};

/** A one-line reminder of what each behaviour does, shown under the picker. */
export const CHAT_MODE_HINT: Record<ChatMode, string> = {
  answer: "Ask a question and get an answer grounded in your sources.",
  explain: "Name a concept and have it unpacked from your sources.",
  summarize: "Summarize one document so you can decide what to read.",
};

/** The message a summary is asked with when the student sends nothing their own. */
export const SUMMARIZE_PROMPT = "Give me a summary of this document so I know what to read.";

/** A passage an answer rested on: the citation chip, and the page it opens. */
export type Citation = {
  chunk_id: number;
  document_id: number;
  document_title: string | null;
  page_number: number;
  excerpt: string;
  similarity: number | null;
};

/** Who wrote a turn. The student's own turns carry no citations and no mode. */
export type ChatRole = "user" | "assistant";

/** One turn of a chat, as `ConversationMessageResource` reports it. */
export type ChatMessage = {
  id: number;
  role: ChatRole;
  mode: ChatMode | null;
  content: string;
  sources: Citation[];
  created_at: string;
};

/** A subject in the scope picker. */
export type StudySubject = {
  id: number;
  code: string;
  name: string;
  category: string;
};

/** A ready document the assistant can be pointed at. */
export type StudyDocument = {
  id: number;
  title: string;
  subject_id: number | null;
  page_count: number | null;
  subject?: StudySubject;
};

/** What `GET /study/sources` fills the pickers with. */
export type StudySources = {
  subjects: StudySubject[];
  documents: StudyDocument[];
};

/** One resumable chat. `messages` is present only on the single-chat read. */
export type Conversation = {
  id: number;
  title: string | null;
  subject_id: number | null;
  document_id: number | null;
  subject?: StudySubject | null;
  document?: StudyDocument | null;
  messages?: ChatMessage[];
  created_at: string;
  updated_at: string;
};

/** The body of `POST /study/chat`. */
export type ChatSendPayload = {
  mode: ChatMode;
  message: string;
  /** Null for every mode but `summarize`, which is about one document. */
  document_id: number | null;
  /** The retrieval scope: a subject, or null for "all subjects". */
  subject_id?: number | null;
  /** The chat to continue; null opens a new one. */
  conversation_id?: number | null;
};

/**
 * One frame off the assistant's stream.
 *
 * `conversation` is Laravel's own lead-in — it names the chat and the turn the
 * message landed in, so a first message can be attached to a chat the client
 * did not know. The rest are the AI service's, passed through untouched.
 */
export type ChatFrame =
  | { type: "conversation"; conversation_id: number; message_id: number; title: string | null }
  | { type: "sources"; sources: Citation[] }
  | { type: "delta"; text: string }
  | { type: "no_answer"; message: string }
  | { type: "done"; provider: string; model: string; usage: Record<string, number> }
  | { type: "error"; message: string };

/**
 * Where a citation chip sends the browser.
 *
 * The preview route hands the PDF over inline under the student's own session,
 * and the `#page=` fragment is what the browser's PDF viewer uses to open at
 * the cited page rather than at page one.
 */
export function previewUrl(documentId: number, pageNumber: number): string {
  return `${APP_URL}/api/study/documents/${documentId}/preview#page=${pageNumber}`;
}

/** The XSRF-TOKEN Laravel marks readable by JS, so the POST can echo it back. */
function xsrfToken(): string | null {
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
  return match ? decodeURIComponent(match[1]) : null;
}

/** Decode one `data:` event block, or null when it carries no payload. */
function decodeFrame(block: string): ChatFrame | null {
  let data = "";

  for (const line of block.split(/\r?\n/)) {
    if (line.startsWith("data:")) data += line.slice(5).trimStart();
  }

  if (data === "") return null;

  try {
    return JSON.parse(data) as ChatFrame;
  } catch {
    return null;
  }
}

/** Turn a failed stream request into the same error shape a JSON call throws. */
async function readStreamError(response: Response): Promise<ApiError> {
  const fallback = `The assistant could not answer (${response.status}).`;

  try {
    const body: unknown = await response.json();

    if (
      typeof body === "object" &&
      body !== null &&
      "message" in body &&
      typeof (body as { message: unknown }).message === "string"
    ) {
      return new ApiError(response.status, (body as { message: string }).message);
    }
  } catch {
    // An HTML or empty body — the status is all there is to report.
  }

  return new ApiError(response.status, fallback);
}

/**
 * Send one turn and hand each frame to `onFrame` as it arrives.
 *
 * A POST rather than the browser's own `EventSource`, because the question
 * travels in the body, and CSRF is bootstrapped exactly the way `apiFetch` does
 * it. The response is read incrementally and split on the blank line that ends
 * an event, so a `delta` reaches the transcript the moment it is written rather
 * than when the answer finishes. Pass a `signal` to stop a turn the student
 * walks away from.
 */
export async function streamChat(
  payload: ChatSendPayload,
  onFrame: (frame: ChatFrame) => void,
  signal?: AbortSignal,
): Promise<void> {
  if (xsrfToken() === null) await primeCsrfCookie();
  const token = xsrfToken();

  const response = await fetch(`${API_URL}/study/chat`, {
    method: "POST",
    credentials: "include",
    signal,
    headers: {
      Accept: "text/event-stream",
      "Content-Type": "application/json",
      ...(token ? { "X-XSRF-TOKEN": token } : {}),
    },
    body: JSON.stringify(payload),
  });

  if (!response.ok || response.body === null) {
    throw await readStreamError(response);
  }

  const reader = response.body.getReader();
  const decoder = new TextDecoder();
  let buffer = "";

  for (;;) {
    const { value, done } = await reader.read();

    if (done) break;

    buffer += decoder.decode(value, { stream: true });

    let boundary = buffer.indexOf("\n\n");

    while (boundary !== -1) {
      const frame = decodeFrame(buffer.slice(0, boundary));
      buffer = buffer.slice(boundary + 2);

      if (frame !== null) onFrame(frame);

      boundary = buffer.indexOf("\n\n");
    }
  }
}
