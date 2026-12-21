import { useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { zodResolver } from "@hookform/resolvers/zod";
import { useForm } from "react-hook-form";
import { useMutation, useQuery } from "@tanstack/react-query";
import { ClipboardList, History, Play } from "lucide-react";
import { z } from "zod";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert, FormField } from "@/components/ui/form";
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
import { apiFetch, jsonRequest } from "@/lib/api";
import { applyApiErrors } from "@/lib/api-errors";
import type { Exam, ExamAttempt, ExamSetup, PracticePayload } from "@/lib/exams";

/** The sentinel an optional filter carries while it is doing nothing. */
const ANY = "any";

type Option = { value: string; label: string };

/**
 * Client-side mirror of `StoreExamRequest`.
 *
 * Every value is a string because that is what the DOM controls hand back; the
 * numbers the API wants are assembled in `toPayload()` at submit time. The
 * conditional on `duration_minutes` mirrors the request's `requiredIf(timed)`:
 * an untimed drill may leave it blank, a timed one may not.
 */
const setupSchema = z
  .object({
    title: z
      .string()
      .trim()
      .min(1, "Name your drill.")
      .max(150, "Keep the title under 150 characters."),
    area: z.string(),
    subject_id: z.string(),
    topic_id: z.string(),
    difficulty: z.string(),
    question_count: z
      .string()
      .refine(
        (value) => /^\d+$/.test(value) && Number(value) >= 1 && Number(value) <= 200,
        "Enter between 1 and 200.",
      ),
    passing_percentage: z
      .string()
      .refine(
        (value) => /^\d+$/.test(value) && Number(value) >= 1 && Number(value) <= 100,
        "Enter between 1 and 100.",
      ),
    pacing: z.enum(["untimed", "timed"]),
    duration_minutes: z.string(),
  })
  .refine(
    (values) =>
      values.pacing === "untimed" ||
      (/^\d+$/.test(values.duration_minutes) &&
        Number(values.duration_minutes) >= 1 &&
        Number(values.duration_minutes) <= 600),
    { path: ["duration_minutes"], message: "Enter between 1 and 600 minutes." },
  );

type FormValues = z.infer<typeof setupSchema>;

/** Every field the form owns, so a 422 can be attached to the one that caused it. */
const FORM_FIELDS: readonly (keyof FormValues & string)[] = [
  "title",
  "question_count",
  "passing_percentage",
  "duration_minutes",
];

const DEFAULT_VALUES: FormValues = {
  title: "",
  area: ANY,
  subject_id: ANY,
  topic_id: ANY,
  difficulty: ANY,
  question_count: "20",
  passing_percentage: "75",
  pacing: "untimed",
  duration_minutes: "30",
};

/** A labelled Select, matching the `FormField` shape for the rest of the form. */
function SelectField({
  id,
  label,
  value,
  options,
  onChange,
  disabled,
  hint,
}: {
  id: string;
  label: string;
  value: string;
  options: Option[];
  onChange: (value: string) => void;
  disabled?: boolean;
  hint?: string;
}) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>
      <Select
        value={value}
        disabled={disabled}
        onValueChange={(next) => {
          if (next !== null) onChange(next);
        }}
      >
        <SelectTrigger id={id} className="w-full">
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
      {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
    </div>
  );
}

/**
 * Build a practice drill.
 *
 * The candidate configures the scope — area, subject, topic, difficulty — and
 * the pacing, and the API authors a private blueprint from it and starts a
 * sitting. The questions are drawn and shuffled server-side when the attempt
 * starts, so nothing about the sitting is decided here.
 */
function ExamSetupPage() {
  const navigate = useNavigate();
  const [banner, setBanner] = useState<string | null>(null);

  const form = useForm<FormValues>({
    resolver: zodResolver(setupSchema),
    defaultValues: DEFAULT_VALUES,
  });

  const setupQuery = useQuery({
    queryKey: ["exams", "setup"],
    queryFn: () => apiFetch<{ data: ExamSetup }>("/exams/setup"),
    staleTime: 5 * 60_000,
  });

  const subjects = setupQuery.data?.data.subjects ?? [];
  const categories = setupQuery.data?.data.categories ?? [];
  const difficulties = setupQuery.data?.data.difficulties ?? [];

  const area = form.watch("area");
  const subjectId = form.watch("subject_id");
  const pacing = form.watch("pacing");

  /* The subject list narrows with the area, and the topic list with the subject. */
  const visibleSubjects =
    area === ANY ? subjects : subjects.filter((subject) => subject.category === area);
  const topics = subjects.find((subject) => String(subject.id) === subjectId)?.topics ?? [];

  const start = useMutation({
    mutationFn: async (payload: PracticePayload) => {
      const exam = await jsonRequest<{ data: Exam }>("/exams", "POST", payload);
      const attempt = await jsonRequest<{ data: ExamAttempt }>(
        `/exams/${exam.data.id}/attempts`,
        "POST",
      );

      return attempt.data;
    },
    onSuccess: (attempt) => navigate(`/student/attempts/${attempt.id}`),
    onError: (error) => setBanner(applyApiErrors(error, form.setError, FORM_FIELDS)),
  });

  const onSubmit = form.handleSubmit((values) => {
    setBanner(null);

    start.mutate({
      title: values.title.trim(),
      timed: values.pacing === "timed",
      duration_minutes: values.pacing === "timed" ? Number(values.duration_minutes) : null,
      area: values.area === ANY ? null : (values.area as PracticePayload["area"]),
      subject_id: values.subject_id === ANY ? null : Number(values.subject_id),
      topic_id: values.topic_id === ANY ? null : Number(values.topic_id),
      difficulty:
        values.difficulty === ANY ? null : (values.difficulty as PracticePayload["difficulty"]),
      question_count: Number(values.question_count),
      passing_percentage: Number(values.passing_percentage),
    });
  });

  return (
    <div className="space-y-6">
      <PageHeader
        title="Practice"
        description="Build an untimed or timed drill by area, subject, topic and difficulty."
        breadcrumbs={[{ label: "Dashboard", to: "/student" }, { label: "Practice" }]}
        actions={
          <Button variant="outline" onClick={() => navigate("/student/history")}>
            <History aria-hidden="true" />
            History
          </Button>
        }
      />

      {banner && <FormAlert>{banner}</FormAlert>}

      {setupQuery.isError && (
        <FormAlert>Could not load the exam setup. Please try again.</FormAlert>
      )}

      <Card>
        <CardHeader>
          <CardTitle>Drill settings</CardTitle>
          <CardDescription>
            Only verified questions inside the scope you choose are drawn, in a fresh random order.
          </CardDescription>
        </CardHeader>

        <CardContent>
          {setupQuery.isPending ? (
            <div className="grid gap-4 sm:grid-cols-2">
              {Array.from({ length: 6 }, (_, index) => (
                <Skeleton key={index} className="h-16 w-full" />
              ))}
            </div>
          ) : (
            <form id="exam-setup-form" className="grid gap-4 sm:grid-cols-2" onSubmit={onSubmit}>
              <div className="sm:col-span-2">
                <FormField
                  id="title"
                  label="Title"
                  placeholder="e.g. GenEd – Assessment drill"
                  error={form.formState.errors.title?.message}
                  {...form.register("title")}
                />
              </div>

              <SelectField
                id="area"
                label="Area"
                value={area}
                options={[
                  { value: ANY, label: "Any area" },
                  ...categories.map((category) => ({
                    value: category.value,
                    label: category.label,
                  })),
                ]}
                onChange={(next) => {
                  form.setValue("area", next);
                  // A narrower scope invalidates the ones below it.
                  form.setValue("subject_id", ANY);
                  form.setValue("topic_id", ANY);
                }}
              />

              <SelectField
                id="subject_id"
                label="Subject"
                value={subjectId}
                options={[
                  { value: ANY, label: "Any subject" },
                  ...visibleSubjects.map((subject) => ({
                    value: String(subject.id),
                    label: subject.name,
                  })),
                ]}
                onChange={(next) => {
                  form.setValue("subject_id", next);
                  form.setValue("topic_id", ANY);
                }}
                disabled={visibleSubjects.length === 0}
              />

              <SelectField
                id="topic_id"
                label="Topic"
                value={form.watch("topic_id")}
                options={[
                  { value: ANY, label: "Any topic" },
                  ...topics.map((topic) => ({ value: String(topic.id), label: topic.name })),
                ]}
                onChange={(next) => form.setValue("topic_id", next)}
                disabled={topics.length === 0}
                hint={topics.length === 0 ? "Choose a subject to narrow by topic." : undefined}
              />

              <SelectField
                id="difficulty"
                label="Difficulty"
                value={form.watch("difficulty")}
                options={[
                  { value: ANY, label: "Any difficulty" },
                  ...difficulties.map((difficulty) => ({
                    value: difficulty.value,
                    label: difficulty.label,
                  })),
                ]}
                onChange={(next) => form.setValue("difficulty", next)}
              />

              <FormField
                id="question_count"
                label="Questions"
                type="number"
                min={1}
                max={200}
                inputMode="numeric"
                error={form.formState.errors.question_count?.message}
                {...form.register("question_count")}
              />

              <FormField
                id="passing_percentage"
                label="Passing percentage"
                type="number"
                min={1}
                max={100}
                inputMode="numeric"
                hint="The score needed to pass."
                error={form.formState.errors.passing_percentage?.message}
                {...form.register("passing_percentage")}
              />

              <SelectField
                id="pacing"
                label="Pacing"
                value={pacing}
                options={[
                  { value: "untimed", label: "Untimed" },
                  { value: "timed", label: "Timed" },
                ]}
                onChange={(next) =>
                  form.setValue("pacing", next === "timed" ? "timed" : "untimed")
                }
              />

              <FormField
                id="duration_minutes"
                label="Duration (minutes)"
                type="number"
                min={1}
                max={600}
                inputMode="numeric"
                disabled={pacing === "untimed"}
                hint={pacing === "untimed" ? "Only used when the drill is timed." : undefined}
                error={form.formState.errors.duration_minutes?.message}
                {...form.register("duration_minutes")}
              />

              <div className="flex items-center gap-2 sm:col-span-2">
                <Button type="submit" disabled={start.isPending}>
                  <Play aria-hidden="true" />
                  {start.isPending ? "Starting…" : "Start drill"}
                </Button>
                <Button type="button" variant="ghost" onClick={() => form.reset()}>
                  Reset
                </Button>
              </div>
            </form>
          )}
        </CardContent>
      </Card>

      <EmptyState
        icon={<ClipboardList />}
        title="Want a full-length sitting?"
        description="Mock board exams are curated, timed and published by reviewers."
        action={
          <Button variant="outline" onClick={() => navigate("/student/exams")}>
            Browse mock board exams
          </Button>
        }
      />

      <p className="text-xs text-muted-foreground">
        Looking for something you already sat?{" "}
        <Link to="/student/history" className="text-primary-text underline-offset-4 hover:underline">
          View your attempt history
        </Link>
        .
      </p>
    </div>
  );
}

export default ExamSetupPage;
