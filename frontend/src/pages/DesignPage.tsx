import { useState } from "react"
import type { ReactNode } from "react"
import { Link } from "react-router-dom"
import {
  BookOpen,
  CircleCheck,
  CircleX,
  ClipboardList,
  Inbox,
  Info,
  LayoutDashboard,
  Moon,
  Palette,
  PanelLeft,
  Pencil,
  Plus,
  Search,
  Sun,
  Users,
} from "lucide-react"
import { cn } from "cn"
import { Brand } from "@/components/layout/brand"
import { ThemeToggle } from "@/components/layout/theme-toggle"
import { Badge, DifficultyBadge, StatusBadge } from "@/components/ui/badge"
import type { QuestionStatus } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
  Card,
  CardAction,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import { EmptyState } from "@/components/ui/empty-state"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Modal } from "@/components/ui/modal"
import type { ModalSize } from "@/components/ui/modal"
import { PageHeader } from "@/components/ui/page-header"
import { ProgressBar } from "@/components/ui/progress"
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectSeparator,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { Sidebar } from "@/components/ui/sidebar"
import type { SidebarItem } from "@/components/ui/sidebar"
import { Skeleton } from "@/components/ui/skeleton"
import { StatCard } from "@/components/ui/stat-card"
import {
  Table,
  TableBody,
  TableCaption,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { Tabs, TabsIndicator, TabsList, TabsPanel, TabsTrigger } from "@/components/ui/tabs"
import { toast } from "@/components/ui/toast"
import { Topbar } from "@/components/ui/topbar"
import type { Theme } from "@/lib/theme"
import { useTheme } from "@/lib/theme"

/* ------------------------------------------------------------------ layout */

function Section({
  id,
  title,
  description,
  children,
}: {
  id: string
  title: string
  description?: string
  children: ReactNode
}) {
  return (
    <section
      aria-labelledby={id}
      className="space-y-5 border-t border-border pt-8 first:border-t-0 first:pt-0"
    >
      <div className="space-y-1">
        <h2 id={id} className="font-heading text-lg font-semibold tracking-tight">
          {title}
        </h2>
        {description && (
          <p className="max-w-3xl text-sm text-muted-foreground text-pretty">{description}</p>
        )}
      </div>
      {children}
    </section>
  )
}

function Demo({
  label,
  children,
  className,
}: {
  label: string
  children: ReactNode
  className?: string
}) {
  return (
    <div className="space-y-2">
      <p className="font-mono text-[0.6875rem] tracking-wide text-subtle-foreground uppercase">
        {label}
      </p>
      <div className={cn("flex flex-wrap items-center gap-3", className)}>{children}</div>
    </div>
  )
}

function Swatch({ name, className }: { name: string; className: string }) {
  return (
    <div className="space-y-1.5">
      <div className={cn("h-12 rounded-lg border border-border", className)} />
      <p className="font-mono text-[0.6875rem] text-muted-foreground">{name}</p>
    </div>
  )
}

/* -------------------------------------------------------------- foundations */

/**
 * Ramp utilities are written out in full on purpose: Tailwind scans source text,
 * so a template-literal class like `bg-maroon-${step}` would never be generated.
 */
const RAMPS: { name: string; classes: string[] }[] = [
  {
    name: "Maroon — primary",
    classes: [
      "bg-maroon-50",
      "bg-maroon-100",
      "bg-maroon-200",
      "bg-maroon-300",
      "bg-maroon-400",
      "bg-maroon-500",
      "bg-maroon-600",
      "bg-maroon-700",
      "bg-maroon-800",
      "bg-maroon-900",
    ],
  },
  {
    name: "Gold — accent",
    classes: [
      "bg-gold-50",
      "bg-gold-100",
      "bg-gold-200",
      "bg-gold-300",
      "bg-gold-400",
      "bg-gold-500",
      "bg-gold-600",
      "bg-gold-700",
      "bg-gold-800",
      "bg-gold-900",
    ],
  },
  {
    name: "Slate — neutrals",
    classes: [
      "bg-slate-50",
      "bg-slate-100",
      "bg-slate-200",
      "bg-slate-300",
      "bg-slate-400",
      "bg-slate-500",
      "bg-slate-600",
      "bg-slate-700",
      "bg-slate-800",
      "bg-slate-900",
    ],
  },
]

function ColorRamp({ name, classes }: { name: string; classes: string[] }) {
  return (
    <div className="space-y-2">
      <p className="text-sm font-medium">{name}</p>
      <div className="grid grid-cols-5 gap-2 sm:grid-cols-10">
        {classes.map((className) => (
          <Swatch
            key={className}
            name={className.replace(/^bg-[a-z]+-/, "")}
            className={className}
          />
        ))}
      </div>
    </div>
  )
}

const SEMANTIC_FILLS = [
  "bg-primary",
  "bg-brand-accent",
  "bg-success",
  "bg-warning",
  "bg-danger",
  "bg-info",
  "bg-neutral",
  "bg-primary-soft",
  "bg-accent-soft",
]

const SEMANTIC_SOLIDS = [
  "bg-success-solid",
  "bg-warning-solid",
  "bg-danger-solid",
  "bg-info-solid",
  "bg-destructive",
]

const TEXT_LADDER = [
  "text-foreground",
  "text-muted-foreground",
  "text-subtle-foreground",
  "text-primary-text",
  "text-accent-text",
  "text-destructive",
]

/* -------------------------------------------------------------------- pages */

/**
 * The style guide. Reachable at `/design` in every environment (the user asked
 * for that) and deliberately not behind a role guard, so it can be handed to a
 * reviewer or a new teammate without a seeded account.
 */
function DesignPage() {
  const { theme, setTheme, resolvedTheme } = useTheme()
  const [modalOpen, setModalOpen] = useState(false)
  const [modalSize, setModalSize] = useState<ModalSize>("md")
  const [difficulty, setDifficulty] = useState<string | null>("medium")
  const [subject, setSubject] = useState<string | null>(null)

  const openModal = (size: ModalSize) => {
    setModalSize(size)
    setModalOpen(true)
  }

  const themeOptions: { value: Theme; label: string; icon: ReactNode }[] = [
    { value: "light", label: "Light", icon: <Sun aria-hidden="true" /> },
    { value: "dark", label: "Dark", icon: <Moon aria-hidden="true" /> },
    { value: "system", label: "System", icon: <Palette aria-hidden="true" /> },
  ]

  const shellItems: SidebarItem[] = [
    { label: "Dashboard", to: "/admin", icon: <LayoutDashboard />, end: true },
    { label: "Questions", to: "/admin/questions", icon: <ClipboardList /> },
    { label: "Users", to: "/admin/users", icon: <Users /> },
  ]

  return (
    <div className="min-h-dvh bg-background">
      <Topbar>
        <Brand />
        <nav aria-label="Breadcrumb" className="ml-4 hidden text-xs text-muted-foreground sm:block">
          <Link to="/" className="underline-offset-4 hover:text-foreground hover:underline">
            Home
          </Link>
          <span aria-hidden="true"> / </span>
          <span aria-current="page">Design system</span>
        </nav>
        <div className="ml-auto flex items-center gap-1">
          <span className="mr-1 hidden text-xs text-muted-foreground sm:inline">
            Showing <span className="font-medium text-foreground">{resolvedTheme}</span>
          </span>
          <ThemeToggle />
        </div>
      </Topbar>

      <main className="mx-auto w-full max-w-(--content-max-width) space-y-10 px-4 py-8">
        <PageHeader
          title="Design system"
          description="Every component and every state, rendered from the tokens in src/styles/tokens.css. Contrast is asserted mechanically by `npm run check:contrast` — 51 pairs × 2 modes at WCAG AA."
          breadcrumbs={[{ label: "Home", to: "/" }, { label: "Design system" }]}
          actions={
            <div className="flex items-center gap-1 rounded-lg bg-surface-muted p-1">
              {themeOptions.map((option) => (
                <Button
                  key={option.value}
                  variant={theme === option.value ? "default" : "ghost"}
                  size="sm"
                  aria-pressed={theme === option.value}
                  onClick={() => setTheme(option.value)}
                >
                  <span aria-hidden="true">{option.icon}</span>
                  {option.label}
                </Button>
              ))}
            </div>
          }
        />

        {/* ------------------------------------------------------------ color */}
        <Section
          id="foundations-colour"
          title="Colour"
          description="Brand ramps plus the semantic layer. Nothing outside tokens.css holds a literal colour, so both modes re-theme from one file."
        >
          {RAMPS.map((ramp) => (
            <ColorRamp key={ramp.name} name={ramp.name} classes={ramp.classes} />
          ))}

          <Demo label="Semantic fills (background roles)">
            {SEMANTIC_FILLS.map((className) => (
              <Swatch key={className} name={className.replace("bg-", "")} className={className} />
            ))}
          </Demo>

          <Demo label="Solid fills (strong state, paired with -solid-foreground)">
            {SEMANTIC_SOLIDS.map((className) => (
              <Swatch key={className} name={className.replace("bg-", "")} className={className} />
            ))}
          </Demo>

          <Demo label="Text ladder (safe as type on the page)" className="flex-col items-start gap-1">
            {TEXT_LADDER.map((className) => (
              <p key={className} className={cn("text-sm", className)}>
                <span className="font-mono text-xs text-subtle-foreground">{className}</span> — The
                quick brown fox jumps over the lazy dog.
              </p>
            ))}
          </Demo>
        </Section>

        {/* --------------------------------------------------------- typography */}
        <Section
          id="foundations-type"
          title="Typography"
          description="Inter for UI text, Poppins for headings. Headings are set to `text-wrap: balance` in index.css, body copy to `text-pretty` per component."
        >
          <div className="space-y-3">
            <h1 className="text-3xl leading-tight font-semibold">Heading 1 — Poppins</h1>
            <h2 className="text-2xl leading-tight font-semibold">Heading 2 — Poppins</h2>
            <h3 className="text-xl leading-snug font-medium">Heading 3 — Poppins</h3>
            <p className="max-w-2xl text-base">
              Body — Inter. Which of the following is the most appropriate instructional strategy
              for a class of mixed-ability learners?
            </p>
            <p className="text-sm text-muted-foreground">
              Small / muted — used for descriptions, hints and table captions.
            </p>
            <p className="font-mono text-xs text-subtle-foreground">
              font-mono — 0.6875rem, for token names and identifiers.
            </p>
          </div>
        </Section>

        {/* ----------------------------------------------------------- buttons */}
        <Section
          id="button"
          title="Button"
          description="Seven variants × eight sizes. Hover and active go through the dedicated -hover / -active tokens, never an opacity mix, so every label contrast is asserted."
        >
          <Demo label="Variants">
            <Button>Default</Button>
            <Button variant="secondary">Secondary</Button>
            <Button variant="outline">Outline</Button>
            <Button variant="ghost">Ghost</Button>
            <Button variant="destructive">Destructive</Button>
            <Button variant="link">Link</Button>
          </Demo>

          <Demo label="Sizes">
            <Button size="xs">Extra small</Button>
            <Button size="sm">Small</Button>
            <Button size="default">Default</Button>
            <Button size="lg">Large</Button>
          </Demo>

          <Demo label="With icon / icon-only">
            <Button>
              <Plus aria-hidden="true" />
              New question
            </Button>
            <Button variant="outline">
              <Pencil aria-hidden="true" />
              Edit
            </Button>
            <Button variant="ghost" size="icon" aria-label="Search">
              <Search aria-hidden="true" />
            </Button>
            <Button variant="outline" size="icon-sm" aria-label="Panel">
              <PanelLeft aria-hidden="true" />
            </Button>
          </Demo>

          <Demo label="States">
            <Button disabled>Disabled</Button>
            <Button variant="outline" disabled>
              Disabled outline
            </Button>
            <Button aria-invalid="true">Invalid</Button>
            <Button
              render={<Link to="/admin/questions" />}
              nativeButton={false}
              variant="secondary"
            >
              Renders as a link
            </Button>
          </Demo>
        </Section>

        {/* -------------------------------------------------------- form fields */}
        <Section
          id="form"
          title="Input, Select, Label"
          description="Boundaries use --input, which holds a 3:1 ratio against the surface (WCAG 1.4.11). Invalid state is driven by aria-invalid, not a class you can forget."
        >
          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <div className="space-y-1.5">
              <Label htmlFor="design-email">Email</Label>
              <Input id="design-email" type="email" placeholder="juan.delacruz@pup.edu.ph" />
              <p className="text-xs text-muted-foreground">We only use this for sign-in.</p>
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="design-search">Search</Label>
              <Input id="design-search" placeholder="Search questions…" />
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="design-invalid">Invalid</Label>
              <Input id="design-invalid" aria-invalid="true" defaultValue="not-an-email" />
              <p className="text-xs text-destructive">Enter a valid email address.</p>
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="design-disabled">Disabled</Label>
              <Input id="design-disabled" disabled defaultValue="Locked field" />
            </div>

            <div className="space-y-1.5">
              <Label id="design-difficulty-label">Difficulty</Label>
              <Select value={difficulty} onValueChange={(next) => setDifficulty(next)}>
                <SelectTrigger aria-labelledby="design-difficulty-label">
                  <SelectValue>
                    {(value: string | null) =>
                      value ? `${value[0].toUpperCase()}${value.slice(1)}` : "Any difficulty"
                    }
                  </SelectValue>
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectLabel>Difficulty</SelectLabel>
                    <SelectItem value="easy">Easy</SelectItem>
                    <SelectItem value="medium">Medium</SelectItem>
                    <SelectItem value="hard">Hard</SelectItem>
                  </SelectGroup>
                  <SelectSeparator />
                  <SelectItem value="archived">Archived only</SelectItem>
                </SelectContent>
              </Select>
            </div>

            <div className="space-y-1.5">
              <Label id="design-subject-label">Subject (grouped + disabled item)</Label>
              <Select value={subject} onValueChange={(next) => setSubject(next)}>
                <SelectTrigger aria-labelledby="design-subject-label">
                  <SelectValue>
                    {(value: string | null) => value ?? "All subjects"}
                  </SelectValue>
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectLabel>General Education</SelectLabel>
                    <SelectItem value="English">English</SelectItem>
                    <SelectItem value="Mathematics">Mathematics</SelectItem>
                    <SelectItem value="Science">Science</SelectItem>
                  </SelectGroup>
                  <SelectSeparator />
                  <SelectGroup>
                    <SelectLabel>Professional Education</SelectLabel>
                    <SelectItem value="Foundations">Foundations of Education</SelectItem>
                    <SelectItem value="Assessment" disabled>
                      Assessment (no questions yet)
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </div>
          </div>
        </Section>

        {/* ---------------------------------------------------------- badges */}
        <Section
          id="badge"
          title="Badge"
          description="Soft fill + strong text, both straight from tokens. Difficulty and status map onto the same variants, so a question can never be styled with an unasserted pair."
        >
          <Demo label="Variants">
            <Badge>Neutral</Badge>
            <Badge variant="brand">Brand</Badge>
            <Badge variant="accent">Accent</Badge>
            <Badge variant="success">Success</Badge>
            <Badge variant="warning">Warning</Badge>
            <Badge variant="danger">Danger</Badge>
            <Badge variant="info">Info</Badge>
            <Badge variant="archived">Archived</Badge>
            <Badge variant="outline">Outline</Badge>
          </Demo>

          <Demo label="Difficulty">
            <DifficultyBadge difficulty="easy" />
            <DifficultyBadge difficulty="medium" />
            <DifficultyBadge difficulty="hard" />
          </Demo>

          <Demo label="Status">
            {(["draft", "pending", "verified", "rejected", "archived"] as QuestionStatus[]).map(
              (status) => (
                <StatusBadge key={status} status={status} />
              ),
            )}
          </Demo>

          <Demo label="With icon">
            <Badge variant="success">
              <CircleCheck aria-hidden="true" />
              Verified
            </Badge>
            <Badge variant="danger">
              <CircleX aria-hidden="true" />
              Rejected
            </Badge>
            <Badge variant="info">
              <Info aria-hidden="true" />
              AI generated
            </Badge>
          </Demo>
        </Section>

        {/* ------------------------------------------------------------ card */}
        <Section
          id="card"
          title="Card"
          description="Card, CardHeader, CardTitle, CardDescription, CardAction, CardContent, CardFooter. Spacing comes from --card-spacing so size='sm' tightens the whole card at once."
        >
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Card>
              <CardHeader>
                <CardTitle>Full card</CardTitle>
                <CardDescription>Header, content and footer.</CardDescription>
                <CardAction>
                  <Badge variant="brand">New</Badge>
                </CardAction>
              </CardHeader>
              <CardContent>
                <p className="text-sm text-muted-foreground">
                  A question bank entry with its source document and verification trail.
                </p>
              </CardContent>
              <CardFooter className="justify-end gap-2">
                <Button variant="ghost" size="sm">
                  Cancel
                </Button>
                <Button size="sm">Save</Button>
              </CardFooter>
            </Card>

            <Card size="sm">
              <CardHeader>
                <CardTitle>Compact card</CardTitle>
                <CardDescription>size=&quot;sm&quot;.</CardDescription>
              </CardHeader>
              <CardContent>
                <p className="text-sm text-muted-foreground">Tighter padding, same structure.</p>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle>Header only</CardTitle>
              </CardHeader>
              <CardContent className="space-y-3">
                <Skeleton className="h-4 w-3/4" />
                <Skeleton className="h-4 w-1/2" />
                <Skeleton className="h-4 w-5/6" />
              </CardContent>
            </Card>
          </div>
        </Section>

        {/* ----------------------------------------------------------- modal */}
        <Section
          id="modal"
          title="Modal"
          description="Sizes sm / md / lg / xl. Tall content stays reachable because the viewport scrolls and the popup is centred with auto margins."
        >
          <Demo label="Open a dialog">
            <Button onClick={() => openModal("sm")}>Small</Button>
            <Button onClick={() => openModal("md")}>Medium</Button>
            <Button onClick={() => openModal("lg")}>Large</Button>
            <Button variant="outline" onClick={() => openModal("xl")}>
              Extra large
            </Button>
          </Demo>

          <Modal
            open={modalOpen}
            onOpenChange={setModalOpen}
            size={modalSize}
            title="Archive this question?"
            description="Archived questions stay in the bank and keep their exam history, but are excluded from new exams."
            footer={
              <>
                <Button variant="outline" onClick={() => setModalOpen(false)}>
                  Cancel
                </Button>
                <Button
                  variant="destructive"
                  onClick={() => {
                    setModalOpen(false)
                    toast.success("Question archived")
                  }}
                >
                  Archive
                </Button>
              </>
            }
          >
            <p className="text-sm text-muted-foreground">
              You can restore it at any time from the archived filter on the questions list.
            </p>
          </Modal>
        </Section>

        {/* ----------------------------------------------------------- table */}
        <Section
          id="table"
          title="Table"
          description="Horizontal overflow lives on a wrapper, so a wide table never makes the page scroll sideways on a phone."
        >
          <Card className="pb-0">
            <Table>
              <TableCaption>
                Rows are focusable examples — hover and selected states are both token-driven.
              </TableCaption>
              <TableHeader>
                <TableRow>
                  <TableHead className="w-14">#</TableHead>
                  <TableHead>Question</TableHead>
                  <TableHead>Difficulty</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead className="text-right">Actions</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow>
                  <TableCell className="text-muted-foreground">1042</TableCell>
                  <TableCell className="font-medium">
                    Which law governs the practice of teaching in the Philippines?
                  </TableCell>
                  <TableCell>
                    <DifficultyBadge difficulty="easy" />
                  </TableCell>
                  <TableCell>
                    <StatusBadge status="verified" />
                  </TableCell>
                  <TableCell className="text-right">
                    <Button variant="ghost" size="icon-sm" aria-label="Edit question 1042">
                      <Pencil aria-hidden="true" />
                    </Button>
                  </TableCell>
                </TableRow>
                <TableRow data-selected="true">
                  <TableCell className="text-muted-foreground">1043</TableCell>
                  <TableCell className="font-medium">
                    A test that measures what it claims to measure is said to be…
                  </TableCell>
                  <TableCell>
                    <DifficultyBadge difficulty="medium" />
                  </TableCell>
                  <TableCell>
                    <StatusBadge status="pending" />
                  </TableCell>
                  <TableCell className="text-right">
                    <Button variant="ghost" size="icon-sm" aria-label="Edit question 1043">
                      <Pencil aria-hidden="true" />
                    </Button>
                  </TableCell>
                </TableRow>
                <TableRow>
                  <TableCell className="text-muted-foreground">1044</TableCell>
                  <TableCell className="font-medium">
                    Compute the mean of the given frequency distribution.
                  </TableCell>
                  <TableCell>
                    <DifficultyBadge difficulty="hard" />
                  </TableCell>
                  <TableCell>
                    <StatusBadge status="rejected" />
                  </TableCell>
                  <TableCell className="text-right">
                    <Button variant="ghost" size="icon-sm" aria-label="Edit question 1044">
                      <Pencil aria-hidden="true" />
                    </Button>
                  </TableCell>
                </TableRow>
                <TableRow>
                  <TableCell className="text-muted-foreground">1045</TableCell>
                  <TableCell className="font-medium">
                    Identify the figure of speech used in the excerpt.
                  </TableCell>
                  <TableCell>
                    <DifficultyBadge difficulty="medium" />
                  </TableCell>
                  <TableCell>
                    <StatusBadge status="draft" />
                  </TableCell>
                  <TableCell className="text-right">
                    <Button variant="ghost" size="icon-sm" aria-label="Edit question 1045">
                      <Pencil aria-hidden="true" />
                    </Button>
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </Card>
        </Section>

        {/* ------------------------------------------------------------ tabs */}
        <Section
          id="tabs"
          title="Tabs"
          description="The pill is positioned purely from the --active-tab-* measurements the primitive publishes, so it slides with no measuring code of our own."
        >
          <Tabs defaultValue="overview">
            <TabsList>
              <TabsIndicator />
              <TabsTrigger value="overview">Overview</TabsTrigger>
              <TabsTrigger value="bank">Question bank</TabsTrigger>
              <TabsTrigger value="sources">Sources</TabsTrigger>
              <TabsTrigger value="disabled" disabled>
                Disabled
              </TabsTrigger>
            </TabsList>
            <TabsPanel value="overview">
              <p className="max-w-2xl text-sm text-muted-foreground">
                Filter the bank by subject, topic, difficulty, status, origin or a free-text search
                over the question body.
              </p>
            </TabsPanel>
            <TabsPanel value="bank">
              <p className="max-w-2xl text-sm text-muted-foreground">
                1,284 questions across GenEd, ProfEd and Major areas. 312 awaiting verification.
              </p>
            </TabsPanel>
            <TabsPanel value="sources">
              <p className="max-w-2xl text-sm text-muted-foreground">
                Every question carries a source document and page so a reviewer can check it.
              </p>
            </TabsPanel>
          </Tabs>
        </Section>

        {/* ----------------------------------------------------------- toast */}
        <Section
          id="toast"
          title="Toast"
          description="Sonner, re-themed through its own CSS variables pointed at the semantic tokens — so the whole stack flips with the theme instead of restating colours."
        >
          <Demo label="Trigger a toast">
            <Button variant="outline" onClick={() => toast("Saved to draft")}>
              Default
            </Button>
            <Button
              variant="outline"
              onClick={() => toast.success("Question verified", { description: "Question 1042 is now live." })}
            >
              Success
            </Button>
            <Button
              variant="outline"
              onClick={() =>
                toast.warning("3 questions have no source page", {
                  description: "They cannot be verified until a source is set.",
                })
              }
            >
              Warning
            </Button>
            <Button
              variant="outline"
              onClick={() =>
                toast.error("Could not save", { description: "The subject is required." })
              }
            >
              Error
            </Button>
            <Button variant="outline" onClick={() => toast.info("AI import finished", { description: "42 of 48 questions passed validation." })}>
              Info
            </Button>
          </Demo>
        </Section>

        {/* -------------------------------------------------------- skeleton */}
        <Section
          id="skeleton"
          title="Skeleton"
          description="aria-hidden and neutralised under prefers-reduced-motion, so it degrades to a static block instead of a strobe."
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <Card>
              <CardContent className="space-y-3">
                <Skeleton className="h-4 w-2/5" />
                <Skeleton className="h-8 w-24" />
                <Skeleton className="h-3 w-3/5" />
              </CardContent>
            </Card>
            <Card>
              <CardContent className="space-y-4">
                {[0, 1, 2].map((row) => (
                  <div key={row} className="flex items-center gap-3">
                    <Skeleton className="size-9 rounded-lg" />
                    <div className="flex-1 space-y-2">
                      <Skeleton className="h-3.5 w-4/5" />
                      <Skeleton className="h-3 w-2/5" />
                    </div>
                  </div>
                ))}
              </CardContent>
            </Card>
          </div>
        </Section>

        {/* ----------------------------------------------------- empty state */}
        <Section
          id="empty-state"
          title="Empty state"
          description="The one place a dashed border is allowed. Always ships an icon, a title and a next step."
        >
          <div className="grid gap-4 lg:grid-cols-2">
            <EmptyState
              icon={<Inbox />}
              title="No questions match your filters"
              description="Try clearing the difficulty filter, or search the full text of the question body."
              action={
                <Button variant="outline" size="sm">
                  Clear filters
                </Button>
              }
            />
            <EmptyState
              icon={<BookOpen />}
              title="No practice sets yet"
              description="Practice sets appear once you pick a subject to focus on."
            />
          </div>
        </Section>

        {/* --------------------------------------------------------- progress */}
        <Section
          id="progress"
          title="Progress bar"
          description="Six tones, an optional label and a percentage readout. The bar exposes aria-valuenow / aria-valuemin / aria-valuemax."
        >
          <div className="grid max-w-3xl gap-4">
            <ProgressBar value={72} label="Overall readiness" showValue tone="brand" />
            <ProgressBar value={58} label="General Education" showValue tone="accent" />
            <ProgressBar value={91} label="Professional Education" showValue tone="success" />
            <ProgressBar value={46} label="Major: Mathematics" showValue tone="warning" />
            <ProgressBar value={22} label="Major: Science" showValue tone="danger" />
            <ProgressBar value={30} label="Questions answered today" showValue tone="info" />
            <ProgressBar value={100} label="Fully verified" showValue tone="success" />
          </div>
        </Section>

        {/* -------------------------------------------------------- stat card */}
        <Section
          id="stat-card"
          title="Stat card"
          description="Label, value, optional icon and a trend hint. The trend glyph is decorative; the change is also stated in text."
        >
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard label="Questions" value="1,284" icon={<ClipboardList />} hint="+48 this week" trend="up" />
            <StatCard label="Awaiting review" value="312" icon={<Inbox />} hint="18 more than yesterday" trend="up" />
            <StatCard label="Avg. accuracy" value="76%" icon={<CircleCheck />} hint="2 points below target" trend="down" />
            <StatCard label="Active reviewers" value="57" icon={<Users />} hint="No change this week" trend="flat" />
          </div>
        </Section>

        {/* ------------------------------------------------------------ shell */}
        <Section
          id="shell"
          title="Sidebar, Topbar and PageHeader"
          description="The pieces the two layouts are assembled from. Sidebar is presentational — the layout owns the width, the scrolling and the mobile drawer."
        >
          <div className="overflow-hidden rounded-xl border border-border">
            <Topbar className="static">
              <Brand />
              <div className="ml-auto flex items-center gap-1">
                <ThemeToggle />
              </div>
            </Topbar>
            <div className="flex h-72 bg-background">
              <div className="hidden w-(--sidebar-width) shrink-0 border-r border-border sm:block">
                <Sidebar
                  items={shellItems}
                  header={<span className="text-sm font-medium">Expanded</span>}
                />
              </div>
              <div className="hidden w-(--sidebar-width-collapsed) shrink-0 border-r border-border sm:block">
                <Sidebar
                  items={shellItems}
                  collapsed
                  header={<span className="sr-only">Collapsed sidebar</span>}
                  footer={<span className="sr-only">Collapsed footer</span>}
                />
              </div>
              <div className="min-w-0 flex-1 space-y-6 p-4">
                <PageHeader
                  title="Questions"
                  description="Filter, author, verify, reject and archive questions."
                  breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Questions" }]}
                  actions={
                    <>
                      <Button variant="outline" size="sm">
                        Export
                      </Button>
                      <Button size="sm">
                        <Plus aria-hidden="true" />
                        New
                      </Button>
                    </>
                  }
                />
                <p className="text-sm text-muted-foreground">
                  PageHeader collapses to a stacked layout below `sm`, then puts the actions on the
                  same line from `sm` up.
                </p>
              </div>
            </div>
          </div>
        </Section>

        <Section
          id="notes"
          title="Accessibility notes"
          description="What the components promise, so a reviewer knows what to check."
        >
          <ul className="max-w-3xl list-disc space-y-2 pl-5 text-sm text-muted-foreground">
            <li>Focus rings use --ring and are visible on every interactive element.</li>
            <li>
              Keyboard: Escape closes the modal and the mobile drawer; the Select popup, Tabs and
              Table follow their primitives&apos; native keyboard behaviour.
            </li>
            <li>
              Contrast is enforced mechanically rather than by eye — `npm run check:contrast` fails
              the build if any asserted pair drops below AA.
            </li>
            <li>
              Icons that carry meaning are paired with text; decorative icons are aria-hidden. The
              collapsed sidebar keeps each destination as a real accessible name via sr-only text.
            </li>
            <li>Motion is reduced under prefers-reduced-motion.</li>
          </ul>
        </Section>
      </main>
    </div>
  )
}

export default DesignPage
