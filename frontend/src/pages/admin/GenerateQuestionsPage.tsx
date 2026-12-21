import { useState } from "react";
import { zodResolver } from "@hookform/resolvers/zod";
import { useForm } from "react-hook-form";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  Check,
  ChevronRight,
  Loader2,
  Pencil,
  RotateCcw,
  Sparkles,
  X,
} from "lucide-react";
import { z } from "zod";
import { cn } from "cn";
import {
  Badge,
  DifficultyBadge,
  QuestionGenerationStatusBadge,
  StatusBadge,
} from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardAction,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert, FormField } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import { Skeleton } from "@/components/ui/skeleton";
import { toast } from "@/components/ui/toast";
import { ApiError, apiFetch, jsonRequest } from "@/lib/api";
import { applyApiErrors } from "@/lib/api-errors";
import type { AdminDocument } from "@/lib/documents";
import { MAX_GENERATE_COUNT, isGenerationInFlight } from "@/lib/generations";
import type {
  GenerateQuestionsPayload,
  QuestionGeneration,
  QuestionType,
} from "@/lib/generations";
import {
  BLOOM_LABEL,
  BLOOM_LEVELS,
  DIFFICULTIES,
  DIFFICULTY_LABEL,
} from "@/lib/questions";
import type { AdminQuestion, BloomLevel, Difficulty, SubjectWithTopics } from "@/lib/questions";
import { SelectField, TextAreaField } from "@/pages/admin/QuestionForm";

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

/** The sentinel a nullable field carries while it is doing nothing. */
const ANY = "any";
const NO_TOPIC = "none";
const NO_BLOOM = "none";

/** The letters a reviewer reads, matching the A–D slots the API stores. */
const LETTERS = ["A", "B", "C", "D"] as const;

/**
 * How often the preview re-asks while the batch is drafting.
 *
 * Polling is a function of the batch's own state, not a timer: the query keeps
 * this interval only while the batch is `queued`/`processing` and drops to zero
 * once it has settled, so a finished batch makes no further requests.
 */
const POLL_MS = 3000;

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You do not have permission to draft questions.";
    if (error.status === 429) return "Too many requests. Please wait a moment and try again.";
    return error.message;
  }
  return "Something went wrong. Please try again.";
}

/**
 * Client-side mirror of `GenerateQuestionsRequest`.
 *
 * Every value is a string because that is what the DOM controls hand back; the
 * numbers the API wants are assembled in `toPayload()` at submit time. The
 * `page_to >= page_from` rule the server enforces is restated here, on the end
 * of the range, so the mistake lands under the field that caused it.
 */
const generateSchema = z
  .object({
    document_id: z.string().min(1, "Choose a document."),
    page_from: z
      .string()
      .refine((value) => /^\d+$/.test(value) && Number(value) >= 1, "Enter a page number."),
    page_to: z
      .string()
      .refine((value) => /^\d+$/.test(value) && Number(value) >= 1, "Enter a page number."),
    subject_id: z.string().min(1, "Choose a subject."),
    topic_id: z.string(),
    count: z
      .string()
      .refine(
        (value) =>
          /^\d+$/.test(value) && Number(value) >= 1 && Number(value) <= MAX_GENERATE_COUNT,
        `Enter between 1 and ${MAX_GENERATE_COUNT}.`,
      ),
    difficulty: z.string(),
    question_type: z.enum(["standard", "scenario_based"]),
    bloom_level: z.string(),
  })
  .refine((values) => Number(values.page_to) >= Number(values.page_from), {
    path: ["page_to"],
    message: "The end page must not be before the start page.",
  });

type FormValues = z.infer<typeof generateSchema>;

/** Every field the form owns, so a 422 can be attached to the one that caused it. */
const FORM_FIELDS: readonly (keyof FormValues & string)[] = [
  "document_id",
  "page_from",
  "page_to",
  "subject_id",
  "topic_id",
  "count",
  "difficulty",
  "question_type",
  "bloom_level",
];

const DEFAULT_VALUES: FormValues = {
  document_id: "",
  page_from: "1",
  page_to: "1",
  subject_id: "",
  topic_id: NO_TOPIC,
  count: "5",
  difficulty: ANY,
  question_type: "standard",
  bloom_level: NO_BLOOM,
};

const FORM_ID = "generate-form";

/** Two steps, shown as a hint of where the reviewer is rather than a control. */
function StepIndicator({ current }: { current: 1 | 2 }) {
  const steps = [
    { number: 1, label: "Configure" },
    { number: 2, label: "Review" },
  ] as const;

  return (
    <ol className="flex flex-wrap items-center gap-2 text-xs">
      {steps.map((step, index) => (
        <li key={step.number} className="flex items-center gap-2">
          {index > 0 && <ChevronRight aria-hidden="true" className="size-3 text-muted-foreground" />}
          <span
            className={cn(
              "flex items-center gap-1.5 rounded-full border px-2.5 py-1 font-medium",
              step.number === current
                ? "border-primary-soft-border bg-primary-soft text-primary-soft-foreground"
                : "border-border bg-surface text-muted-foreground",
            )}
          >
            <span className="tabular-nums">{step.number}</span>
            {step.label}
          </span>
        </li>
      ))}
    </ol>
  );
}

/** The editable fields of one drafted item, as strings the controls can hold. */
type DraftValues = {
  body: string;
  choices: string[];
  correct_index: string;
  explanation: string;
  difficulty: Difficulty;
  bloom_level: string;
  source_page: string;
};

function toDraft(question: AdminQuestion): DraftValues {
  return {
    body: question.body,
    choices: LETTERS.map((_, index) => question.options[index] ?? ""),
    correct_index: String(question.correct_index),
    explanation: question.explanation ?? "",
    difficulty: question.difficulty,
    bloom_level: question.bloom_level ?? NO_BLOOM,
    source_page: question.source_page === null ? "" : String(question.source_page),
  };
}

/**
 * The patch for `UpdateQuestionRequest`.
 *
 * `status` is deliberately absent: editing a drafted item fixes its wording, it
 * does not move it between authoring states. Save and Discard do that, through
 * their own endpoints.
 */
function toPatch(draft: DraftValues) {
  const explanation = draft.explanation.trim();

  return {
    body: draft.body,
    options: draft.choices,
    correct_index: Number(draft.correct_index),
    explanation: explanation === "" ? null : explanation,
    difficulty: draft.difficulty,
    bloom_level: draft.bloom_level === NO_BLOOM ? null : (draft.bloom_level as BloomLevel),
    source_page: draft.source_page === "" ? null : Number(draft.source_page),
  };
}

/**
 * One drafted item, in the preview.
 *
 * It arrives in the bank already — `pending`, `origin=ai` — so the two verdicts
 * are the ordinary review verbs: Save to bank verifies it into the examinable
 * pool, Discard rejects it out of the way. Edit exists because a model's wording
 * is a first draft; a fix is a PATCH that leaves the item's review state alone.
 */
function GeneratedQuestionCard({
  index,
  total,
  question,
  onSettled,
}: {
  index: number;
  total: number;
  question: AdminQuestion;
  onSettled: (message: string) => void;
}) {
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState<DraftValues>(() => toDraft(question));
  const [banner, setBanner] = useState<string | null>(null);

  const save = useMutation({
    mutationFn: () => jsonRequest(`/admin/questions/${question.id}`, "PATCH", toPatch(draft)),
    onSuccess: () => {
      setEditing(false);
      setBanner(null);
      onSettled("Draft updated.");
    },
    onError: (error) => setBanner(errorMessage(error)),
  });

  const decide = useMutation({
    mutationFn: (action: "verify" | "reject") =>
      jsonRequest(`/admin/questions/${question.id}/${action}`, "POST"),
    onSuccess: (_result, action) =>
      onSettled(action === "verify" ? "Saved to the bank." : "Draft discarded."),
    onError: (error) => setBanner(errorMessage(error)),
  });

  const busy = save.isPending || decide.isPending;

  const setChoice = (position: number, value: string) =>
    setDraft((current) => ({
      ...current,
      choices: current.choices.map((choice, at) => (at === position ? value : choice)),
    }));

  return (
    <Card size="sm">
      <CardHeader>
        <CardTitle>
          Question {index} of {total}
        </CardTitle>
        <CardAction>
          <StatusBadge status={question.status} />
        </CardAction>
        <CardDescription>
          {question.source_page === null ? "No source page" : `Grounded on page ${question.source_page}`}
        </CardDescription>
      </CardHeader>

      <CardContent className="space-y-3">
        {banner && <FormAlert>{banner}</FormAlert>}

        {editing ? (
          <div className="space-y-3">
            <TextAreaField
              id={`body-${question.id}`}
              label="Question"
              rows={3}
              value={draft.body}
              onChange={(event) => setDraft((current) => ({ ...current, body: event.target.value }))}
            />

            <div className="space-y-2">
              <span className="text-sm font-medium">Choices</span>
              {LETTERS.map((letter, position) => (
                <FormField
                  key={letter}
                  id={`choice-${question.id}-${position}`}
                  label={`Choice ${letter}`}
                  value={draft.choices[position] ?? ""}
                  onChange={(event) => setChoice(position, event.target.value)}
                />
              ))}
            </div>

            <div className="grid gap-3 sm:grid-cols-2">
              <SelectField
                id={`correct-${question.id}`}
                label="Correct answer"
                value={draft.correct_index}
                options={LETTERS.map((letter, position) => ({
                  value: String(position),
                  label: `Choice ${letter}`,
                }))}
                onValueChange={(next) =>
                  setDraft((current) => ({ ...current, correct_index: next }))
                }
              />

              <SelectField
                id={`difficulty-${question.id}`}
                label="Difficulty"
                value={draft.difficulty}
                options={DIFFICULTIES.map((value) => ({
                  value,
                  label: DIFFICULTY_LABEL[value],
                }))}
                onValueChange={(next) =>
                  setDraft((current) => ({ ...current, difficulty: next as Difficulty }))
                }
              />

              <SelectField
                id={`bloom-${question.id}`}
                label="Bloom level"
                value={draft.bloom_level}
                options={[
                  { value: NO_BLOOM, label: "Unclassified" },
                  ...BLOOM_LEVELS.map((value) => ({ value, label: BLOOM_LABEL[value] })),
                ]}
                onValueChange={(next) =>
                  setDraft((current) => ({ ...current, bloom_level: next }))
                }
              />

              <FormField
                id={`source-${question.id}`}
                label="Source page"
                inputMode="numeric"
                value={draft.source_page}
                onChange={(event) =>
                  setDraft((current) => ({ ...current, source_page: event.target.value }))
                }
              />
            </div>

            <TextAreaField
              id={`explanation-${question.id}`}
              label="Explanation"
              rows={2}
              value={draft.explanation}
              onChange={(event) =>
                setDraft((current) => ({ ...current, explanation: event.target.value }))
              }
            />
          </div>
        ) : (
          <>
            <p className="text-sm whitespace-pre-wrap">{question.body}</p>

            <ol className="space-y-1.5">
              {question.options.map((choice, position) => {
                const correct = position === question.correct_index;

                return (
                  <li
                    key={position}
                    className={cn(
                      "flex items-start gap-2 rounded-lg border px-2.5 py-1.5 text-sm",
                      correct
                        ? "border-success-border bg-success text-success-foreground"
                        : "border-border bg-surface-muted",
                    )}
                  >
                    <span className="font-medium">{LETTERS[position]}</span>
                    <span className="min-w-0 flex-1">{choice}</span>
                    {correct && <Check aria-label="Correct answer" className="mt-0.5 size-4 shrink-0" />}
                  </li>
                );
              })}
            </ol>

            {question.explanation && (
              <div className="rounded-lg border border-border bg-surface-muted px-2.5 py-2">
                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                  Explanation
                </p>
                <p className="text-sm whitespace-pre-wrap">{question.explanation}</p>
              </div>
            )}

            <div className="flex flex-wrap items-center gap-2">
              <DifficultyBadge difficulty={question.difficulty} />
              {question.bloom_level && (
                <Badge variant="outline">{BLOOM_LABEL[question.bloom_level]}</Badge>
              )}
            </div>
          </>
        )}
      </CardContent>

      <div className="flex flex-wrap items-center gap-2 border-t px-4 pt-3 pb-0">
        {editing ? (
          <>
            <Button
              type="button"
              variant="ghost"
              size="sm"
              disabled={busy}
              onClick={() => {
                setDraft(toDraft(question));
                setBanner(null);
                setEditing(false);
              }}
            >
              Cancel
            </Button>
            <Button type="button" size="sm" disabled={busy} onClick={() => save.mutate()}>
              {save.isPending ? "Saving…" : "Apply changes"}
            </Button>
          </>
        ) : (
          <>
            <Button
              type="button"
              variant="ghost"
              size="sm"
              disabled={busy}
              onClick={() => setEditing(true)}
            >
              <Pencil aria-hidden="true" />
              Edit
            </Button>

            <div className="ml-auto flex flex-wrap items-center gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={busy || question.status === "rejected"}
                onClick={() => decide.mutate("reject")}
              >
                <X aria-hidden="true" />
                Discard
              </Button>
              <Button
                type="button"
                size="sm"
                disabled={busy || question.status === "verified"}
                onClick={() => decide.mutate("verify")}
              >
                <Check aria-hidden="true" />
                Save to bank
              </Button>
            </div>
          </>
        )}
      </div>
    </Card>
  );
}

/**
 * The Generate wizard.
 *
 * One page, two steps: configure a batch, then review what came back. The queue
 * endpoint answers 202 with a batch handle and the drafting runs on the queue,
 * so the second step polls `GET /admin/generations/{id}` until the batch reaches
 * a terminal state and then renders the items it produced. Everything the model
 * writes lands in the bank as `pending`, so Save and Discard here are the
 * ordinary verify and reject verbs — an AI item never reaches an exam without a
 * reviewer signing it off.
 */
function GenerateQuestionsPage() {
  const queryClient = useQueryClient();
  const [generationId, setGenerationId] = useState<number | null>(null);
  const [banner, setBanner] = useState<string | null>(null);

  const form = useForm<FormValues>({
    resolver: zodResolver(generateSchema),
    defaultValues: DEFAULT_VALUES,
  });

  /* Only a document whose extraction has finished carries the page text the
     generator grounds on, so the picker offers nothing else. */
  const documentsQuery = useQuery({
    queryKey: ["admin", "documents", "ready"],
    queryFn: () => apiFetch<Paginated<AdminDocument>>("/admin/documents?status=ready"),
    staleTime: 60_000,
  });

  const subjectsQuery = useQuery({
    queryKey: ["admin", "subjects"],
    queryFn: () => apiFetch<{ data: SubjectWithTopics[] }>("/admin/subjects"),
    staleTime: 5 * 60_000,
  });

  const documents = documentsQuery.data?.data ?? [];
  const subjects = subjectsQuery.data?.data ?? [];

  const values = form.watch();
  const errors = form.formState.errors;

  const selectedDocument = documents.find((entry) => String(entry.id) === values.document_id) ?? null;
  const subject = subjects.find((entry) => String(entry.id) === values.subject_id) ?? null;
  const topics = subject?.topics ?? [];

  const start = useMutation({
    mutationFn: (payload: GenerateQuestionsPayload) =>
      jsonRequest<{ data: QuestionGeneration }>("/admin/generations", "POST", payload),
    onSuccess: (payload) => {
      setBanner(null);
      setGenerationId(payload.data.id);
    },
    onError: (error) => setBanner(applyApiErrors(error, form.setError, FORM_FIELDS)),
  });

  const generationQuery = useQuery({
    queryKey: ["admin", "generations", generationId],
    queryFn: () => apiFetch<{ data: QuestionGeneration }>(`/admin/generations/${generationId}`),
    enabled: generationId !== null,
    refetchInterval: (result) => {
      const status = result.state.data?.data.status;
      return status && isGenerationInFlight(status) ? POLL_MS : false;
    },
  });

  /** A verdict on one item changes both the batch and the question bank. */
  const settle = (message: string) => {
    void queryClient.invalidateQueries({ queryKey: ["admin", "generations", generationId] });
    void queryClient.invalidateQueries({ queryKey: ["admin", "questions"] });
    toast.success(message);
  };

  const restart = () => {
    setGenerationId(null);
    setBanner(null);
    form.reset();
  };

  const onSubmit = form.handleSubmit((input) => {
    setBanner(null);

    start.mutate({
      document_id: Number(input.document_id),
      page_from: Number(input.page_from),
      page_to: Number(input.page_to),
      subject_id: Number(input.subject_id),
      topic_id: input.topic_id === NO_TOPIC ? null : Number(input.topic_id),
      count: Number(input.count),
      difficulty: input.difficulty === ANY ? null : (input.difficulty as Difficulty),
      question_type: input.question_type as QuestionType,
      bloom_level: input.bloom_level === NO_BLOOM ? null : (input.bloom_level as BloomLevel),
    });
  });

  const batch = generationQuery.data?.data;
  const questions = batch?.questions ?? [];
  const usage = batch?.usage_logs?.[0] ?? null;
  const saved = questions.filter((question) => question.status === "verified").length;
  const discarded = questions.filter((question) => question.status === "rejected").length;

  return (
    <div className="space-y-6">
      <PageHeader
        title="Generate questions"
        description="Draft multiple-choice items from a document's pages, then review each one before it reaches the bank."
        breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Generate" }]}
        actions={
          generationId !== null ? (
            <Button variant="outline" onClick={restart}>
              <RotateCcw aria-hidden="true" />
              New batch
            </Button>
          ) : undefined
        }
      />

      <StepIndicator current={generationId === null ? 1 : 2} />

      {banner && <FormAlert>{banner}</FormAlert>}

      {generationId === null ? (
        <Card>
          <CardHeader>
            <CardTitle>Batch settings</CardTitle>
            <CardDescription>
              The model is grounded only on the pages you name. Everything after the page range is a
              directive about how to write.
            </CardDescription>
          </CardHeader>

          <CardContent>
            {documentsQuery.isPending || subjectsQuery.isPending ? (
              <div className="grid gap-4 sm:grid-cols-2">
                {Array.from({ length: 8 }, (_, index) => (
                  <Skeleton key={index} className="h-16 w-full" />
                ))}
              </div>
            ) : (
              <form id={FORM_ID} className="grid gap-4 sm:grid-cols-2" onSubmit={onSubmit}>
                <div className="sm:col-span-2">
                  <SelectField
                    id="document_id"
                    label="Document"
                    value={values.document_id}
                    options={[
                      { value: "", label: "Choose a ready document" },
                      ...documents.map((entry) => ({
                        value: String(entry.id),
                        label:
                          entry.page_count === null
                            ? entry.title
                            : `${entry.title} · ${entry.page_count} pages`,
                      })),
                    ]}
                    onValueChange={(next) =>
                      form.setValue("document_id", next, {
                        shouldValidate: true,
                        shouldDirty: true,
                      })
                    }
                    disabled={documents.length === 0}
                    hint={
                      documents.length === 0
                        ? "Extraction has to finish before a document can be drafted from."
                        : undefined
                    }
                    error={errors.document_id?.message}
                  />
                </div>

                <FormField
                  id="page_from"
                  label="From page"
                  type="number"
                  min={1}
                  inputMode="numeric"
                  error={errors.page_from?.message}
                  {...form.register("page_from")}
                />

                <FormField
                  id="page_to"
                  label="To page"
                  type="number"
                  min={1}
                  max={selectedDocument?.page_count ?? undefined}
                  inputMode="numeric"
                  hint={
                    selectedDocument?.page_count
                      ? `The document has ${selectedDocument.page_count} pages.`
                      : undefined
                  }
                  error={errors.page_to?.message}
                  {...form.register("page_to")}
                />

                <SelectField
                  id="subject_id"
                  label="Subject"
                  value={values.subject_id}
                  options={[
                    { value: "", label: "Choose a subject" },
                    ...subjects.map((entry) => ({ value: String(entry.id), label: entry.name })),
                  ]}
                  onValueChange={(next) => {
                    // A topic only lives under its own subject, so moving
                    // subjects drops the one that was chosen.
                    form.setValue("subject_id", next, { shouldValidate: true, shouldDirty: true });
                    form.setValue("topic_id", NO_TOPIC);
                  }}
                  error={errors.subject_id?.message}
                />

                <SelectField
                  id="topic_id"
                  label="Topic"
                  value={values.topic_id}
                  options={[
                    { value: NO_TOPIC, label: "No topic" },
                    ...topics.map((topic) => ({ value: String(topic.id), label: topic.name })),
                  ]}
                  onValueChange={(next) =>
                    form.setValue("topic_id", next, { shouldValidate: true, shouldDirty: true })
                  }
                  disabled={topics.length === 0}
                  hint={topics.length === 0 ? "Choose a subject to narrow by topic." : undefined}
                  error={errors.topic_id?.message}
                />

                <FormField
                  id="count"
                  label="How many"
                  type="number"
                  min={1}
                  max={MAX_GENERATE_COUNT}
                  inputMode="numeric"
                  hint={`Up to ${MAX_GENERATE_COUNT} per batch.`}
                  error={errors.count?.message}
                  {...form.register("count")}
                />

                <SelectField
                  id="question_type"
                  label="Type"
                  value={values.question_type}
                  options={[
                    { value: "standard", label: "Standard" },
                    { value: "scenario_based", label: "Scenario-based" },
                  ]}
                  onValueChange={(next) =>
                    form.setValue("question_type", next as QuestionType, { shouldValidate: true })
                  }
                  error={errors.question_type?.message}
                />

                <SelectField
                  id="difficulty"
                  label="Difficulty"
                  value={values.difficulty}
                  options={[
                    { value: ANY, label: "Any difficulty" },
                    ...DIFFICULTIES.map((value) => ({ value, label: DIFFICULTY_LABEL[value] })),
                  ]}
                  onValueChange={(next) =>
                    form.setValue("difficulty", next, { shouldValidate: true, shouldDirty: true })
                  }
                  error={errors.difficulty?.message}
                />

                <SelectField
                  id="bloom_level"
                  label="Bloom level"
                  value={values.bloom_level}
                  options={[
                    { value: NO_BLOOM, label: "Any level" },
                    ...BLOOM_LEVELS.map((value) => ({ value, label: BLOOM_LABEL[value] })),
                  ]}
                  onValueChange={(next) =>
                    form.setValue("bloom_level", next, { shouldValidate: true, shouldDirty: true })
                  }
                  error={errors.bloom_level?.message}
                />

                <div className="flex items-center gap-2 sm:col-span-2">
                  <Button type="submit" disabled={start.isPending || documents.length === 0}>
                    <Sparkles aria-hidden="true" />
                    {start.isPending ? "Queueing…" : "Generate"}
                  </Button>
                  <Button
                    type="button"
                    variant="ghost"
                    disabled={start.isPending}
                    onClick={() => {
                      form.reset();
                      setBanner(null);
                    }}
                  >
                    Reset
                  </Button>
                </div>
              </form>
            )}
          </CardContent>
        </Card>
      ) : (
        <Card>
          <CardHeader>
            <CardTitle>
              {generationQuery.isPending || !batch
                ? "Drafting"
                : batch.document?.title ?? "Batch"}{" "}
              {batch && <QuestionGenerationStatusBadge status={batch.status} />}
            </CardTitle>
            <CardDescription>
              {batch
                ? `Pages ${batch.page_from}–${batch.page_to} · ${batch.subject?.name ?? "—"}${
                    batch.topic ? ` · ${batch.topic.name}` : ""
                  } · ${batch.count} requested`
                : "Waiting for the first status update."}
            </CardDescription>
          </CardHeader>

          <CardContent className="space-y-4">
            {generationQuery.isError && (
              <FormAlert>{errorMessage(generationQuery.error)}</FormAlert>
            )}

            {(generationQuery.isPending || (batch && isGenerationInFlight(batch.status))) && (
              <div className="flex items-center gap-2 text-sm text-muted-foreground">
                <Loader2 aria-hidden="true" className="size-4 animate-spin" />
                The AI service is writing these questions. This page updates on its own.
              </div>
            )}

            {batch?.status === "failed" && (
              <FormAlert>
                Drafting failed: {batch.failure_reason ?? "the AI service did not explain why."}
              </FormAlert>
            )}

            {batch?.status === "completed" && (
              <>
                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                  <span>
                    {questions.length} of {batch.count} drafted
                  </span>
                  <span>{saved} saved</span>
                  <span>{discarded} discarded</span>
                  {usage && (
                    <span>
                      {usage.provider} · {usage.model} ·{" "}
                      {usage.total_tokens.toLocaleString()} tokens · $
                      {Number(usage.cost_usd).toFixed(4)}
                    </span>
                  )}
                </div>

                {questions.length === 0 ? (
                  <EmptyState
                    icon={<Sparkles />}
                    title="No usable questions came back"
                    description="The model returned nothing this batch could use. Try a wider page range or a different type."
                  />
                ) : (
                  <div className="space-y-4">
                    {questions.map((question, index) => (
                      <GeneratedQuestionCard
                        key={question.id}
                        index={index + 1}
                        total={questions.length}
                        question={question}
                        onSettled={settle}
                      />
                    ))}
                  </div>
                )}
              </>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  );
}

export default GenerateQuestionsPage;
