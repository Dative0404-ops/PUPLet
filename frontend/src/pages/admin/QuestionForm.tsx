import { useEffect, useState } from "react";
import type { ComponentProps } from "react";
import { zodResolver } from "@hookform/resolvers/zod";
import { useForm } from "react-hook-form";
import { AlertCircle } from "lucide-react";
import { z } from "zod";
import { cn } from "cn";
import { StatusBadge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { FormAlert, FormField } from "@/components/ui/form";
import { Label } from "@/components/ui/label";
import { Modal } from "@/components/ui/modal";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { jsonRequest } from "@/lib/api";
import { applyApiErrors } from "@/lib/api-errors";
import {
  ASSIGNABLE_STATUSES,
  BLOOM_LABEL,
  BLOOM_LEVELS,
  DIFFICULTIES,
  DIFFICULTY_LABEL,
  ORIGINS,
  ORIGIN_LABEL,
  STATUS_LABEL,
} from "@/lib/questions";
import type {
  AdminQuestion,
  BloomLevel,
  QuestionPayload,
  SubjectWithTopics,
} from "@/lib/questions";

/**
 * Client-side mirror of `StoreQuestionRequest` / `UpdateQuestionRequest`.
 *
 * Every value is a string because that is what the DOM controls hand back; the
 * numbers the API wants are assembled in `toPayload()`, once, at submit time.
 * Selects use sentinels ("none", "all") rather than empty strings so a
 * deliberate "no topic" is distinguishable from "nothing chosen yet".
 */
const choice = z
  .string()
  .trim()
  .min(1, "Fill in every choice.")
  .max(1000, "Keep each choice under 1000 characters.");

const questionSchema = z.object({
  subject_id: z.string().min(1, "Choose a subject."),
  topic_id: z.string(),
  body: z
    .string()
    .trim()
    .min(1, "Enter the question.")
    .max(5000, "Keep the question under 5000 characters."),
  option_a: choice,
  option_b: choice,
  option_c: choice,
  option_d: choice,
  correct_index: z.string().regex(/^[0-3]$/, "Mark which choice is correct."),
  explanation: z.string().trim().max(5000, "Keep the explanation under 5000 characters."),
  difficulty: z.enum(["easy", "medium", "hard"]),
  bloom_level: z.string(),
  source_page: z
    .string()
    .refine((value) => value === "" || /^\d+$/.test(value), "Enter a whole page number."),
  origin: z.enum(["manual", "ai"]),
  status: z.enum(["draft", "pending", "rejected"]),
});

type FormValues = z.infer<typeof questionSchema>;

/** Every field the form owns, so a 422 can be attached to the one that caused it. */
const FORM_FIELDS: readonly (keyof FormValues & string)[] = [
  "subject_id",
  "topic_id",
  "body",
  "option_a",
  "option_b",
  "option_c",
  "option_d",
  "correct_index",
  "explanation",
  "difficulty",
  "bloom_level",
  "source_page",
  "origin",
];

const CHOICES = [
  { name: "option_a", label: "Choice A" },
  { name: "option_b", label: "Choice B" },
  { name: "option_c", label: "Choice C" },
  { name: "option_d", label: "Choice D" },
] as const;

const FORM_ID = "question-form";

const NO_TOPIC = "none";
const NO_BLOOM = "none";

type Option = { value: string; label: string };

function defaultValues(question: AdminQuestion | null): FormValues {
  if (!question) {
    return {
      subject_id: "",
      topic_id: NO_TOPIC,
      body: "",
      option_a: "",
      option_b: "",
      option_c: "",
      option_d: "",
      correct_index: "0",
      explanation: "",
      difficulty: "medium",
      bloom_level: NO_BLOOM,
      source_page: "",
      origin: "manual",
      status: "draft",
    };
  }

  return {
    subject_id: String(question.subject_id),
    topic_id: question.topic_id === null ? NO_TOPIC : String(question.topic_id),
    body: question.body,
    option_a: question.options[0] ?? "",
    option_b: question.options[1] ?? "",
    option_c: question.options[2] ?? "",
    option_d: question.options[3] ?? "",
    correct_index: String(question.correct_index),
    explanation: question.explanation ?? "",
    difficulty: question.difficulty,
    bloom_level: question.bloom_level ?? NO_BLOOM,
    source_page: question.source_page === null ? "" : String(question.source_page),
    origin: question.origin,
    status: "draft",
  };
}

/**
 * The payload, with the string-only form values turned back into the types the
 * API validated. A verified or archived item omits `status` entirely: those two
 * states are endpoint-only, and PATCHing `draft` at them would silently clear
 * the reviewer that earned them.
 */
function toPayload(values: FormValues, statusLocked: boolean): QuestionPayload {
  const explanation = values.explanation.trim();

  return {
    subject_id: Number(values.subject_id),
    topic_id: values.topic_id === NO_TOPIC ? null : Number(values.topic_id),
    body: values.body,
    options: [values.option_a, values.option_b, values.option_c, values.option_d],
    correct_index: Number(values.correct_index),
    explanation: explanation === "" ? null : explanation,
    difficulty: values.difficulty,
    bloom_level: values.bloom_level === NO_BLOOM ? null : (values.bloom_level as BloomLevel),
    source_page: values.source_page === "" ? null : Number(values.source_page),
    origin: values.origin,
    status: statusLocked ? undefined : values.status,
  };
}

type SelectFieldProps = {
  id: string;
  label: string;
  value: string;
  options: Option[];
  onValueChange: (value: string) => void;
  placeholder?: string;
  disabled?: boolean;
  hint?: string;
  error?: string;
};

/** Label + Base UI Select + message, wired the way `FormField` wires an input. */
function SelectField({
  id,
  label,
  value,
  options,
  onValueChange,
  placeholder,
  disabled,
  hint,
  error,
}: SelectFieldProps) {
  const messageId = `${id}-${error ? "error" : "hint"}`;

  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>

      <Select
        value={value}
        disabled={disabled}
        onValueChange={(next) => {
          if (next !== null) onValueChange(next);
        }}
      >
        <SelectTrigger
          id={id}
          aria-invalid={error ? true : undefined}
          aria-describedby={error || hint ? messageId : undefined}
        >
          <SelectValue>
            {(selected: string) =>
              options.find((option) => option.value === selected)?.label ?? placeholder ?? ""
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

      {error ? (
        <p id={messageId} className="flex items-start gap-1.5 text-xs text-destructive">
          <AlertCircle aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
          <span>{error}</span>
        </p>
      ) : hint ? (
        <p id={messageId} className="text-xs text-muted-foreground">
          {hint}
        </p>
      ) : null}
    </div>
  );
}

/** The multiline twin of `FormField`: same ids and aria wiring, a `<textarea>`. */
function TextAreaField({
  id,
  label,
  error,
  hint,
  className,
  rows = 3,
  ...props
}: Omit<ComponentProps<"textarea">, "id"> & {
  id: string;
  label: string;
  error?: string;
  hint?: string;
}) {
  const messageId = `${id}-${error ? "error" : "hint"}`;

  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>

      <textarea
        id={id}
        rows={rows}
        aria-invalid={error ? true : undefined}
        aria-describedby={error || hint ? messageId : undefined}
        className={cn(
          "w-full min-w-0 rounded-lg border border-input bg-transparent px-2.5 py-1.5 text-sm transition-colors outline-none",
          "placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50",
          "disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50",
          "aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20",
          "dark:bg-input/30",
          className,
        )}
        {...props}
      />

      {error ? (
        <p id={messageId} className="flex items-start gap-1.5 text-xs text-destructive">
          <AlertCircle aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
          <span>{error}</span>
        </p>
      ) : hint ? (
        <p id={messageId} className="text-xs text-muted-foreground">
          {hint}
        </p>
      ) : null}
    </div>
  );
}

type QuestionFormModalProps = {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** The row being edited, or `null` when authoring a new one. */
  question: AdminQuestion | null;
  /** The taxonomy from `GET /api/admin/subjects`, for the subject and topic pickers. */
  subjects: SubjectWithTopics[];
  onSaved: (message: string) => void;
};

/**
 * The create/edit dialog for one question.
 *
 * Choices are four flat fields rather than an array field, because "Choice A"
 * is a fixed slot the API requires to be non-empty — a repeater would let an
 * author delete one and hand Laravel a three-long `options` array.
 */
function QuestionFormModal({
  open,
  onOpenChange,
  question,
  subjects,
  onSaved,
}: QuestionFormModalProps) {
  const [banner, setBanner] = useState<string | null>(null);

  const form = useForm<FormValues>({
    resolver: zodResolver(questionSchema),
    defaultValues: defaultValues(question),
  });

  // The dialog stays mounted between openings, so the form is re-seeded from
  // whichever row was clicked last.
  useEffect(() => {
    if (open) {
      form.reset(defaultValues(question));
      setBanner(null);
    }
  }, [open, question, form]);

  const values = form.watch();
  const errors = form.formState.errors;

  const subject = subjects.find((entry) => entry.id === Number(values.subject_id)) ?? null;
  const topics = subject?.topics ?? [];

  /**
   * The reviewer's verdict is not an authoring field: it is only reachable
   * through Verify/Reject, so it is shown rather than offered.
   */
  const lockedStatus =
    question && (question.status === "verified" || question.status === "archived")
      ? question.status
      : null;

  const setField = (name: keyof FormValues, value: string) => {
    form.setValue(name, value, { shouldValidate: true, shouldDirty: true });
  };

  const submit = form.handleSubmit(async (input) => {
    setBanner(null);

    const payload = toPayload(input, lockedStatus !== null);

    try {
      if (question) {
        await jsonRequest(`/admin/questions/${question.id}`, "PATCH", payload);
      } else {
        await jsonRequest("/admin/questions", "POST", payload);
      }

      onSaved(question ? "Question updated." : "Question created.");
      onOpenChange(false);
    } catch (error) {
      setBanner(applyApiErrors(error, form.setError, FORM_FIELDS));
    }
  });

  return (
    <Modal
      open={open}
      onOpenChange={onOpenChange}
      size="lg"
      title={question ? "Edit question" : "New question"}
      description="Four choices, one correct answer. Everything here is what a reviewer will check."
      footer={
        <>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button type="submit" form={FORM_ID} disabled={form.formState.isSubmitting}>
            {form.formState.isSubmitting ? "Saving…" : question ? "Save changes" : "Create question"}
          </Button>
        </>
      }
    >
      <form id={FORM_ID} onSubmit={submit} noValidate className="space-y-4">
        {banner && <FormAlert>{banner}</FormAlert>}

        <div className="grid gap-4 sm:grid-cols-2">
          <SelectField
            id="subject_id"
            label="Subject"
            value={values.subject_id}
            options={subjects.map((entry) => ({ value: String(entry.id), label: entry.name }))}
            onValueChange={(next) => {
              // The API refuses a topic that does not live under the subject,
              // so moving subjects drops the one that was chosen.
              form.setValue("subject_id", next, { shouldValidate: true, shouldDirty: true });
              form.setValue("topic_id", NO_TOPIC);
            }}
            placeholder="Choose a subject"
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
            onValueChange={(next) => setField("topic_id", next)}
            disabled={topics.length === 0}
            hint={topics.length === 0 ? "This subject has no topics yet." : undefined}
            error={errors.topic_id?.message}
          />

          <SelectField
            id="difficulty"
            label="Difficulty"
            value={values.difficulty}
            options={DIFFICULTIES.map((value) => ({ value, label: DIFFICULTY_LABEL[value] }))}
            onValueChange={(next) => setField("difficulty", next)}
            error={errors.difficulty?.message}
          />

          <SelectField
            id="origin"
            label="Origin"
            value={values.origin}
            options={ORIGINS.map((value) => ({ value, label: ORIGIN_LABEL[value] }))}
            onValueChange={(next) => setField("origin", next)}
            hint="Set to AI for items that came from the generator."
            error={errors.origin?.message}
          />

          <SelectField
            id="bloom_level"
            label="Bloom level"
            value={values.bloom_level}
            options={[
              { value: NO_BLOOM, label: "Unclassified" },
              ...BLOOM_LEVELS.map((value) => ({ value, label: BLOOM_LABEL[value] })),
            ]}
            onValueChange={(next) => setField("bloom_level", next)}
            error={errors.bloom_level?.message}
          />

          {lockedStatus ? (
            <div className="space-y-1.5">
              <Label>Status</Label>
              <div className="flex h-8 items-center gap-2">
                <StatusBadge status={lockedStatus} />
                <span className="text-xs text-muted-foreground">
                  Use Verify or Reject to change it.
                </span>
              </div>
            </div>
          ) : (
            <SelectField
              id="status"
              label="Status"
              value={values.status}
              options={ASSIGNABLE_STATUSES.map((value) => ({
                value,
                label: STATUS_LABEL[value],
              }))}
              onValueChange={(next) => setField("status", next)}
              hint="Verified and archived are set from the list."
              error={errors.status?.message}
            />
          )}

          <FormField
            id="source_page"
            label="Source page"
            inputMode="numeric"
            placeholder="e.g. 42"
            error={errors.source_page?.message}
            {...form.register("source_page")}
          />
        </div>

        <TextAreaField
          id="body"
          label="Question"
          rows={3}
          error={errors.body?.message}
          {...form.register("body")}
        />

        <div className="space-y-3">
          <div>
            <Label htmlFor="option_a">Choices</Label>
            <p className="text-xs text-muted-foreground">
              Every choice is required — an item with three options cannot be scored.
            </p>
          </div>

          {CHOICES.map((item) => (
            <FormField
              key={item.name}
              id={item.name}
              label={item.label}
              error={errors[item.name]?.message}
              {...form.register(item.name)}
            />
          ))}
        </div>

        <SelectField
          id="correct_index"
          label="Correct answer"
          value={values.correct_index}
          options={CHOICES.map((item, ordinal) => ({
            value: String(ordinal),
            label: item.label,
          }))}
          onValueChange={(next) => setField("correct_index", next)}
          error={errors.correct_index?.message}
        />

        <TextAreaField
          id="explanation"
          label="Explanation"
          rows={3}
          hint="Shown with the item in practice mode."
          error={errors.explanation?.message}
          {...form.register("explanation")}
        />
      </form>
    </Modal>
  );
}

export default QuestionFormModal;

/**
 * Exported so the AI generation preview can render the same labelled controls
 * this form uses, rather than growing a second, drifting copy of them.
 */
export { SelectField, TextAreaField };
export type { Option };
