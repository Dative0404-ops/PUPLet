import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Layers, Search } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { Input } from "@/components/ui/input";
import { PageHeader } from "@/components/ui/page-header";
import { Skeleton } from "@/components/ui/skeleton";
import { apiFetch } from "@/lib/api";
import {
  SUBJECT_CATEGORIES,
  SUBJECT_CATEGORY_LABEL,
} from "@/lib/questions";
import type { SubjectCategory, SubjectWithTopics } from "@/lib/questions";

/** The label for a category, falling back to the raw value for an unknown one. */
function categoryLabel(value: string): string {
  return SUBJECT_CATEGORY_LABEL[value as SubjectCategory] ?? value;
}

/**
 * Keep the subjects whose name or code matches the term, or that own a topic
 * that does — and in that case show only the matching topics, so a search for
 * "algebra" lands on the subject with just the algebra topics visible.
 */
function filterSubjects(subjects: SubjectWithTopics[], term: string): SubjectWithTopics[] {
  const query = term.trim().toLowerCase();
  if (query === "") return subjects;

  const kept: SubjectWithTopics[] = [];

  for (const subject of subjects) {
    if (
      subject.name.toLowerCase().includes(query) ||
      subject.code.toLowerCase().includes(query)
    ) {
      kept.push(subject);
      continue;
    }

    const topics = subject.topics.filter((topic) => topic.name.toLowerCase().includes(query));
    if (topics.length > 0) kept.push({ ...subject, topics });
  }

  return kept;
}

/** Group a subject list by category, the three known parts first and in order. */
function groupByCategory(subjects: SubjectWithTopics[]): { category: string; subjects: SubjectWithTopics[] }[] {
  const order = [...SUBJECT_CATEGORIES];
  const buckets = new Map<string, SubjectWithTopics[]>();

  for (const subject of subjects) {
    const bucket = buckets.get(subject.category) ?? [];
    bucket.push(subject);
    buckets.set(subject.category, bucket);
  }

  // Known categories in their study order, then anything unexpected on the end.
  const categories = [
    ...order.filter((category) => buckets.has(category)),
    ...[...buckets.keys()].filter((category) => !order.includes(category as SubjectCategory)),
  ];

  return categories.map((category) => ({
    category,
    subjects: buckets.get(category) ?? [],
  }));
}

function SubjectCard({ subject }: { subject: SubjectWithTopics }) {
  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex flex-wrap items-center gap-2">
          <Badge variant="brand">{subject.code}</Badge>
          <span>{subject.name}</span>
        </CardTitle>
        {subject.description && <CardDescription>{subject.description}</CardDescription>}
      </CardHeader>

      <CardContent className="space-y-3">
        <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
          {subject.topics.length} {subject.topics.length === 1 ? "topic" : "topics"}
        </p>

        {subject.topics.length === 0 ? (
          <p className="text-sm text-muted-foreground">No topics filed under this subject yet.</p>
        ) : (
          <ul className="flex flex-wrap gap-1.5">
            {subject.topics.map((topic) => (
              <li key={topic.id}>
                <Badge variant="outline">{topic.name}</Badge>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}

/**
 * The LET taxonomy: the subjects a question can be filed under, and the topics
 * inside each. Read-only — the API serves the taxonomy to feed the question and
 * document filters, and there is no authoring endpoint behind it.
 */
function SubjectsPage() {
  const [search, setSearch] = useState("");

  const subjectsQuery = useQuery({
    queryKey: ["admin", "subjects"],
    queryFn: () => apiFetch<{ data: SubjectWithTopics[] }>("/admin/subjects"),
    staleTime: 5 * 60_000,
  });

  const subjects = subjectsQuery.data?.data ?? [];
  const groups = groupByCategory(filterSubjects(subjects, search));
  const topicCount = subjects.reduce((sum, subject) => sum + subject.topics.length, 0);

  return (
    <div className="space-y-6">
      <PageHeader
        title="Subjects"
        description="General Education, Professional Education and the Major areas, with the topics inside each."
        breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Subjects" }]}
      />

      {subjectsQuery.isError && (
        <FormAlert>Could not load the subject taxonomy. Please try again.</FormAlert>
      )}

      <div className="flex flex-wrap items-end gap-3 rounded-xl border border-border bg-surface p-3">
        <div className="min-w-56 grow">
          <label className="flex flex-col gap-1">
            <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
              Search
            </span>
            <span className="relative block">
              <Search
                aria-hidden="true"
                className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
              />
              <Input
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Subject or topic"
                className="pl-8"
              />
            </span>
          </label>
        </div>

        <p className="text-xs text-muted-foreground">
          {subjects.length} {subjects.length === 1 ? "subject" : "subjects"} · {topicCount} topics
        </p>
      </div>

      {subjectsQuery.isPending ? (
        <div className="grid gap-4 lg:grid-cols-2">
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className="h-40 w-full rounded-xl" />
          ))}
        </div>
      ) : groups.length === 0 ? (
        <EmptyState
          icon={<Layers />}
          title="No subjects match that search"
          description="Try a different subject name, code or topic."
        />
      ) : (
        <div className="space-y-8">
          {groups.map((group) => (
            <section key={group.category} className="space-y-3">
              <div className="flex items-baseline justify-between gap-3">
                <h2 className="font-heading text-lg font-medium">{categoryLabel(group.category)}</h2>
                <span className="text-xs text-muted-foreground">
                  {group.subjects.length}{" "}
                  {group.subjects.length === 1 ? "subject" : "subjects"}
                </span>
              </div>

              <div className="grid gap-4 lg:grid-cols-2">
                {group.subjects.map((subject) => (
                  <SubjectCard key={subject.id} subject={subject} />
                ))}
              </div>
            </section>
          ))}
        </div>
      )}
    </div>
  );
}

export default SubjectsPage;
