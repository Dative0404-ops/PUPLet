import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import {
  BookOpen,
  Bot,
  FileText,
  Loader2,
  MessagesSquare,
  Plus,
  Quote,
  SearchX,
  SendHorizontal,
} from "lucide-react";
import { cn } from "cn";
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { PageHeader } from "@/components/ui/page-header";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { ApiError, apiFetch } from "@/lib/api";
import {
  CHAT_MODES,
  CHAT_MODE_HINT,
  CHAT_MODE_LABEL,
  SUMMARIZE_PROMPT,
  previewUrl,
  streamChat,
} from "@/lib/assistant";
import type {
  ChatFrame,
  ChatMode,
  ChatRole,
  Citation,
  Conversation,
  StudySources,
} from "@/lib/assistant";
import { formatMoment } from "@/lib/exams";

/**
 * One turn as the transcript renders it.
 *
 * The persisted turns and the one being written share this shape so the list is
 * a single map: `pending` marks the reply still arriving, and `noAnswer` marks
 * the retrieval-found-nothing reply so it can wear its own state rather than
 * reading like an ordinary answer.
 */
type Turn = {
  key: string;
  role: ChatRole;
  content: string;
  sources: Citation[];
  noAnswer: boolean;
  pending: boolean;
};

/** The key the in-flight assistant reply is written under, between sends. */
const LIVE_ASSISTANT = "live-assistant";

/** How much of a document title a citation chip shows before it truncates. */
function CitationChips({ sources }: { sources: Citation[] }) {
  if (sources.length === 0) return null;

  return (
    <div className="mt-3 space-y-1.5 border-t border-border pt-2.5">
      <p className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
        <Quote aria-hidden="true" className="size-3" />
        {sources.length === 1 ? "Source" : "Sources"}
      </p>

      <ul className="flex flex-wrap gap-1.5">
        {sources.map((source) => (
          <li key={source.chunk_id}>
            <a
              href={previewUrl(source.document_id, source.page_number)}
              target="_blank"
              rel="noreferrer"
              title={`${source.document_title ?? "Source"} — page ${source.page_number}\n\n${source.excerpt}`}
              className="inline-flex max-w-[16rem] items-center gap-1 rounded-full border border-primary-soft-border bg-primary-soft px-2 py-0.5 text-xs font-medium text-primary-soft-foreground transition-colors hover:bg-primary-soft/70 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
            >
              <FileText aria-hidden="true" className="size-3 shrink-0" />
              <span className="truncate">{source.document_title ?? "Document"}</span>
              <span className="shrink-0 tabular-nums">p. {source.page_number}</span>
            </a>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** One turn of the transcript: the student's question, or the grounded reply. */
function TurnView({ turn }: { turn: Turn }) {
  if (turn.role === "user") {
    return (
      <li className="flex justify-end">
        <div className="max-w-[85%] rounded-2xl rounded-br-sm bg-primary px-3.5 py-2 text-sm whitespace-pre-wrap text-primary-foreground">
          {turn.content}
        </div>
      </li>
    );
  }

  return (
    <li className="flex justify-start">
      <div className="w-full max-w-[95%] rounded-2xl rounded-bl-sm border border-border bg-surface px-3.5 py-2.5 text-sm">
        {turn.noAnswer ? (
          <div className="space-y-1.5">
            <p className="flex items-center gap-1.5 text-xs font-semibold text-warning-foreground">
              <SearchX aria-hidden="true" className="size-3.5 shrink-0" />
              No answer found in your sources
            </p>
            <p className="text-muted-foreground text-pretty whitespace-pre-wrap">{turn.content}</p>
          </div>
        ) : turn.pending && turn.content === "" ? (
          <p className="flex items-center gap-2 text-muted-foreground">
            <Loader2 aria-hidden="true" className="size-3.5 animate-spin" />
            Searching your sources…
          </p>
        ) : (
          <p className="text-pretty whitespace-pre-wrap">{turn.content}</p>
        )}

        <CitationChips sources={turn.sources} />
      </div>
    </li>
  );
}

/** The whole transcript's shape while a stored chat is being fetched. */
function TranscriptSkeleton() {
  return (
    <div className="space-y-3">
      <Skeleton className="ml-auto h-12 w-2/3 rounded-2xl" />
      <Skeleton className="h-24 w-5/6 rounded-2xl" />
    </div>
  );
}

/**
 * The RAG study assistant.
 *
 * A turn is sent as a POST and answered as it is written: `streamChat` reads the
 * SSE frames and this page renders each `delta` into the reply as it arrives, so
 * the answer appears to be typed rather than arriving whole. Grounding is
 * visible in two places — the citation chips under an answer open the cited page
 * of the PDF, and a retrieval that finds nothing is a state of its own rather
 * than an answer of "I don't know".
 *
 * History lives on the server, so a chat opened earlier can be resumed from the
 * sidebar; the scope picker (a subject, all subjects, or one document to
 * summarize) is fixed for the life of a chat because that is what its history
 * was grounded on.
 */
function StudyAssistantPage() {
  const queryClient = useQueryClient();

  const [mode, setMode] = useState<ChatMode>("answer");
  const [subjectId, setSubjectId] = useState<number | null>(null);
  const [documentId, setDocumentId] = useState<number | null>(null);
  const [composer, setComposer] = useState("");
  const [turns, setTurns] = useState<Turn[]>([]);
  const [streaming, setStreaming] = useState(false);
  const [error, setError] = useState<string | null>(null);
  /** The chat being resumed, which is what makes the single-chat read run. */
  const [resumeId, setResumeId] = useState<number | null>(null);

  /** The chat the next turn continues; set on a resume or the lead-in frame. */
  const conversationIdRef = useRef<number | null>(null);
  /** The chat whose stored turns have already been laid into the transcript. */
  const seededIdRef = useRef<number | null>(null);
  /** Read inside callbacks that must not re-subscribe on every stream tick. */
  const streamingRef = useRef(false);
  const abortRef = useRef<AbortController | null>(null);
  const scrollRef = useRef<HTMLDivElement>(null);

  const sourcesQuery = useQuery({
    queryKey: ["study", "sources"],
    queryFn: () => apiFetch<{ data: StudySources }>("/study/sources"),
  });

  const conversationsQuery = useQuery({
    queryKey: ["study", "conversations"],
    queryFn: () => apiFetch<{ data: Conversation[] }>("/study/conversations"),
  });

  const conversationQuery = useQuery({
    queryKey: ["study", "conversation", resumeId],
    queryFn: () => apiFetch<{ data: Conversation }>(`/study/conversations/${resumeId}`),
    enabled: resumeId !== null,
  });

  /* Lay a resumed chat's stored turns into the transcript. Skipped while a reply
     is streaming, because the fetch it races would otherwise wipe the reply
     mid-write; the write that follows leaves the server's copy authoritative, so
     the refetch after a turn lands the same turns back. */
  useEffect(() => {
    const conversation = conversationQuery.data?.data;

    if (resumeId === null || conversation === undefined || conversation.id !== resumeId) return;
    if (streamingRef.current || seededIdRef.current === conversation.id) return;

    seededIdRef.current = conversation.id;
    conversationIdRef.current = conversation.id;

    const messages = conversation.messages ?? [];

    setTurns(
      messages.map((message) => ({
        key: `m-${message.id}`,
        role: message.role,
        content: message.content,
        sources: message.sources ?? [],
        noAnswer: false,
        pending: false,
      })),
    );
    setSubjectId(conversation.subject_id);
    setDocumentId(conversation.document_id);

    const lastMode = [...messages].reverse().find((message) => message.mode !== null)?.mode;
    setMode(lastMode ?? "answer");
  }, [resumeId, conversationQuery.data]);

  /* Keep the newest turn in view as the reply is written. */
  useEffect(() => {
    const node = scrollRef.current;
    if (node) node.scrollTop = node.scrollHeight;
  }, [turns]);

  /* A student who navigates away mid-answer should not leave the request open. */
  useEffect(() => () => abortRef.current?.abort(), []);

  const patchTurn = useCallback((key: string, update: (turn: Turn) => Turn) => {
    setTurns((prev) => prev.map((turn) => (turn.key === key ? update(turn) : turn)));
  }, []);

  async function send(rawText: string) {
    const message = rawText.trim();

    if (message === "" || streamingRef.current) return;

    setError(null);
    setComposer("");

    setTurns((prev) => [
      ...prev,
      { key: `live-user-${Date.now()}`, role: "user", content: message, sources: [], noAnswer: false, pending: false },
      { key: LIVE_ASSISTANT, role: "assistant", content: "", sources: [], noAnswer: false, pending: true },
    ]);

    streamingRef.current = true;
    setStreaming(true);

    const controller = new AbortController();
    abortRef.current = controller;

    let text = "";
    let streamError: string | null = null;

    const onFrame = (frame: ChatFrame) => {
      switch (frame.type) {
        case "conversation":
          conversationIdRef.current = frame.conversation_id;
          setResumeId(frame.conversation_id);
          break;

        case "sources":
          patchTurn(LIVE_ASSISTANT, (turn) => ({ ...turn, sources: frame.sources }));
          break;

        case "delta":
          text += frame.text;
          patchTurn(LIVE_ASSISTANT, (turn) => ({ ...turn, content: text }));
          break;

        case "no_answer":
          text = frame.message;
          patchTurn(LIVE_ASSISTANT, (turn) => ({
            ...turn,
            content: frame.message,
            sources: [],
            noAnswer: true,
            pending: false,
          }));
          break;

        case "done":
          patchTurn(LIVE_ASSISTANT, (turn) => ({ ...turn, pending: false }));
          break;

        case "error":
          streamError = frame.message;
          break;
      }
    };

    try {
      await streamChat(
        {
          mode,
          message,
          document_id: mode === "summarize" ? documentId : null,
          subject_id: subjectId,
          conversation_id: conversationIdRef.current,
        },
        onFrame,
        controller.signal,
      );
    } catch (cause) {
      if (!(cause instanceof DOMException && cause.name === "AbortError")) {
        streamError =
          cause instanceof ApiError
            ? cause.message
            : "The assistant is unavailable right now. Please try again.";
      }
    } finally {
      streamingRef.current = false;
      abortRef.current = null;
      setStreaming(false);
    }

    if (streamError !== null) setError(streamError);

    /* An empty reply has nothing to show, so the placeholder turn goes; one that
       carried text stays and simply stops being pending. */
    setTurns((prev) =>
      prev
        .filter((turn) => !(turn.key === LIVE_ASSISTANT && turn.content === ""))
        .map((turn) => (turn.key === LIVE_ASSISTANT ? { ...turn, pending: false } : turn)),
    );

    void queryClient.invalidateQueries({ queryKey: ["study", "conversations"] });
  }

  function handleSend() {
    const text = composer.trim() !== "" ? composer : mode === "summarize" ? SUMMARIZE_PROMPT : "";

    if (text !== "") void send(text);
  }

  function startNewChat() {
    abortRef.current?.abort();
    conversationIdRef.current = null;
    seededIdRef.current = null;
    setResumeId(null);
    setTurns([]);
    setError(null);
    setComposer("");
    setMode("answer");
    setSubjectId(null);
    setDocumentId(null);
  }

  function resume(id: number) {
    if (streamingRef.current || resumeId === id) return;

    conversationIdRef.current = id;
    seededIdRef.current = null;
    setTurns([]);
    setError(null);
    setResumeId(id);
  }

  const sources = sourcesQuery.data?.data;
  const subjects = sources?.subjects ?? [];
  const documents = sources?.documents ?? [];
  const conversations = conversationsQuery.data?.data ?? [];

  const locked = turns.length > 0;
  const libraryEmpty = sourcesQuery.isSuccess && subjects.length === 0 && documents.length === 0;
  const canSend = !streaming && (mode === "summarize" ? documentId !== null : composer.trim() !== "");

  const placeholder = useMemo(() => {
    if (mode === "summarize") return "Add a focus (optional) — press send to summarize.";
    if (mode === "explain") return "Which concept should I explain?";
    return "Ask a question about your sources…";
  }, [mode]);

  return (
    <div className="space-y-6">
      <PageHeader
        title="Study assistant"
        description="Ask questions and get answers grounded in your source documents, with the page each fact came from."
        breadcrumbs={[{ label: "Dashboard", to: "/student" }, { label: "Study assistant" }]}
        actions={
          <Button variant="outline" onClick={startNewChat} disabled={streaming}>
            <Plus aria-hidden="true" />
            New chat
          </Button>
        }
      />

      {libraryEmpty ? (
        <EmptyState
          icon={<BookOpen />}
          title="No study sources yet"
          description="The assistant can only answer from documents your administrators have prepared. Check back once the library has something ready."
        />
      ) : (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
          {/* --- Scope and the chat itself ---------------------------------- */}
          <div className="space-y-4">
            <Card>
              <CardHeader>
                <CardTitle>What would you like to do?</CardTitle>
                <CardDescription>{CHAT_MODE_HINT[mode]}</CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="flex flex-wrap items-end gap-4">
                  <div className="space-y-1.5">
                    <Label>Mode</Label>
                    <div className="inline-flex items-center gap-1 rounded-lg bg-surface-muted p-1">
                      {CHAT_MODES.map((value) => (
                        <button
                          key={value}
                          type="button"
                          disabled={locked}
                          aria-pressed={mode === value}
                          onClick={() => setMode(value)}
                          className={cn(
                            "inline-flex h-7 items-center rounded-md px-3 text-sm font-medium transition-colors disabled:opacity-50",
                            mode === value
                              ? "bg-surface text-foreground shadow-xs"
                              : "text-muted-foreground hover:text-foreground",
                          )}
                        >
                          {CHAT_MODE_LABEL[value]}
                        </button>
                      ))}
                    </div>
                  </div>

                  {mode === "summarize" ? (
                    <div className="w-full space-y-1.5 sm:w-64">
                      <Label htmlFor="study-document">Document</Label>
                      <Select
                        value={documentId === null ? "none" : String(documentId)}
                        disabled={locked}
                        onValueChange={(next) => {
                          if (next !== null) setDocumentId(next === "none" ? null : Number(next));
                        }}
                      >
                        <SelectTrigger id="study-document">
                          <SelectValue>
                            {(selected: string) =>
                              selected === "none"
                                ? "Choose a document…"
                                : documents.find((document) => String(document.id) === selected)
                                    ?.title ?? ""
                            }
                          </SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value="none" disabled>
                            Choose a document…
                          </SelectItem>
                          {documents.map((document) => (
                            <SelectItem key={document.id} value={String(document.id)}>
                              {document.title}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </div>
                  ) : (
                    <div className="w-full space-y-1.5 sm:w-64">
                      <Label htmlFor="study-subject">Subject</Label>
                      <Select
                        value={subjectId === null ? "all" : String(subjectId)}
                        disabled={locked}
                        onValueChange={(next) => {
                          if (next !== null) setSubjectId(next === "all" ? null : Number(next));
                        }}
                      >
                        <SelectTrigger id="study-subject">
                          <SelectValue>
                            {(selected: string) =>
                              selected === "all"
                                ? "All subjects"
                                : subjects.find((subject) => String(subject.id) === selected)?.name ?? ""
                            }
                          </SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value="all">All subjects</SelectItem>
                          {subjects.map((subject) => (
                            <SelectItem key={subject.id} value={String(subject.id)}>
                              {subject.name}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </div>
                  )}
                </div>

                {locked && (
                  <p className="text-xs text-muted-foreground">
                    The scope is fixed once a chat has started. Choose “New chat” to change it.
                  </p>
                )}
              </CardContent>
            </Card>

            <Card>
              <CardHeader className="border-b">
                <CardTitle>Chat</CardTitle>
              </CardHeader>
              <CardContent className="space-y-4">
                <div
                  ref={scrollRef}
                  className="h-[min(55vh,30rem)] overflow-y-auto overscroll-contain pr-1"
                >
                  {conversationQuery.isPending && resumeId !== null && turns.length === 0 ? (
                    <TranscriptSkeleton />
                  ) : turns.length === 0 ? (
                    <EmptyState
                      icon={<Bot />}
                      title="Ask your first question"
                      description={
                        mode === "summarize"
                          ? "Pick a document above, then press send for a summary of what it covers."
                          : "The assistant answers only from your sources and cites the page each fact came from."
                      }
                    />
                  ) : (
                    <ul className="space-y-3">
                      {turns.map((turn) => (
                        <TurnView key={turn.key} turn={turn} />
                      ))}
                    </ul>
                  )}
                </div>

                {error !== null && <FormAlert>{error}</FormAlert>}

                <div className="space-y-2 border-t border-border pt-4">
                  <Label htmlFor="study-composer" className="sr-only">
                    Your message
                  </Label>
                  <textarea
                    id="study-composer"
                    value={composer}
                    onChange={(event) => setComposer(event.target.value)}
                    onKeyDown={(event) => {
                      if (event.key === "Enter" && !event.shiftKey) {
                        event.preventDefault();
                        handleSend();
                      }
                    }}
                    rows={2}
                    disabled={streaming}
                    placeholder={placeholder}
                    className="w-full resize-none rounded-lg border border-input bg-transparent px-2.5 py-2 text-sm transition-colors outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30"
                  />

                  <div className="flex items-center justify-between gap-3">
                    <p className="text-xs text-muted-foreground">
                      Enter to send · Shift + Enter for a new line
                    </p>
                    <Button onClick={handleSend} disabled={!canSend}>
                      {streaming ? (
                        <Loader2 aria-hidden="true" className="animate-spin" />
                      ) : (
                        <SendHorizontal aria-hidden="true" />
                      )}
                      {streaming ? "Answering…" : mode === "summarize" ? "Summarize" : "Send"}
                    </Button>
                  </div>
                </div>
              </CardContent>
            </Card>
          </div>

          {/* --- Resume an earlier chat ------------------------------------- */}
          <Card className="h-fit">
            <CardHeader>
              <CardTitle>Your chats</CardTitle>
              <CardDescription>Resume where you left off.</CardDescription>
              <CardAction>
                <Button size="xs" variant="outline" onClick={startNewChat} disabled={streaming}>
                  <Plus aria-hidden="true" />
                  New
                </Button>
              </CardAction>
            </CardHeader>
            <CardContent>
              {conversationsQuery.isPending ? (
                <div className="space-y-2">
                  <Skeleton className="h-12 w-full rounded-lg" />
                  <Skeleton className="h-12 w-full rounded-lg" />
                </div>
              ) : conversations.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                  No chats yet — your first question will start one.
                </p>
              ) : (
                <ul className="space-y-1">
                  {conversations.map((conversation) => (
                    <li key={conversation.id}>
                      <button
                        type="button"
                        disabled={streaming}
                        onClick={() => resume(conversation.id)}
                        className={cn(
                          "w-full rounded-lg px-2.5 py-2 text-left text-sm transition-colors disabled:opacity-50",
                          resumeId === conversation.id
                            ? "bg-primary-soft text-primary-soft-foreground"
                            : "hover:bg-surface-muted",
                        )}
                      >
                        <span className="flex items-center gap-1.5">
                          <MessagesSquare aria-hidden="true" className="size-3.5 shrink-0 opacity-70" />
                          <span className="truncate font-medium">
                            {conversation.title ?? "New chat"}
                          </span>
                        </span>
                        <span className="mt-0.5 block truncate text-xs text-muted-foreground">
                          {conversation.subject?.name ?? "All subjects"} ·{" "}
                          {formatMoment(conversation.updated_at)}
                        </span>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </CardContent>
          </Card>
        </div>
      )}
    </div>
  );
}

export default StudyAssistantPage;
