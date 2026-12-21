import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { RotateCcw, Save } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { FormAlert } from "@/components/ui/form";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { PageHeader } from "@/components/ui/page-header";
import { Skeleton } from "@/components/ui/skeleton";
import { toast } from "@/components/ui/toast";
import { ApiError, apiFetch, jsonRequest } from "@/lib/api";
import { groupSettings } from "@/lib/admin-settings";
import type { Setting, SettingsPayload, SettingValues } from "@/lib/admin-settings";

/** An edit in progress. Numbers and strings stay text until the save casts them. */
type DraftValue = string | boolean;

/** A short blurb for each card, keyed by the group the registry declares. */
const GROUP_DESCRIPTION: Record<string, string> = {
  Access: "Who is allowed to create an account.",
  Exams: "Defaults applied when a candidate starts a sitting.",
  AI: "Spend limits on the AI generation, verification and chat features.",
  Moderation: "How the moderation queue flags repeatedly reported questions.",
};

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You do not have permission to change these settings.";
    if (error.status === 429) return "Too many requests. Please wait a moment and try again.";
    // A 422 attaches one message per setting key; show the first rather than the
    // generic "The data was invalid."
    const first = Object.values(error.errors)[0]?.[0];
    return first ?? error.message;
  }
  return "Something went wrong. Please try again.";
}

/** The default, rendered the way the control presents it. */
function defaultLabel(setting: Setting): string {
  if (setting.type === "bool") return setting.default ? "on" : "off";
  return String(setting.default);
}

/** The value a control should show: the pending edit, or the stored one. */
function controlValue(draft: Record<string, DraftValue>, setting: Setting): DraftValue {
  const edited = draft[setting.key];
  if (edited !== undefined) return edited;
  return setting.type === "bool" ? setting.value === true : String(setting.value);
}

/** Whether a control's value differs from what the server holds. */
function isDirty(setting: Setting, value: DraftValue): boolean {
  if (setting.type === "bool") return Boolean(value) !== Boolean(setting.value);
  return String(value) !== String(setting.value);
}

/** Cast a control's value to the type the setting declares, for the payload. */
function cast(setting: Setting, value: DraftValue): boolean | number | string {
  switch (setting.type) {
    case "bool":
      return Boolean(value);
    case "int":
      return Number.parseInt(String(value), 10);
    case "float":
      return Number.parseFloat(String(value));
    default:
      return String(value);
  }
}

/** One editable setting: a labelled control plus the copy that explains it. */
function SettingField({
  setting,
  value,
  disabled,
  onChange,
}: {
  setting: Setting;
  value: DraftValue;
  disabled: boolean;
  onChange: (value: DraftValue) => void;
}) {
  const id = `setting-${setting.key}`;

  if (setting.type === "bool") {
    return (
      <div className="flex items-start gap-3 rounded-lg border border-border p-3">
        <input
          id={id}
          type="checkbox"
          className="mt-0.5 size-4 shrink-0 rounded border-border-strong accent-primary"
          checked={value === true}
          disabled={disabled}
          onChange={(event) => onChange(event.target.checked)}
        />
        <label htmlFor={id} className="min-w-0 space-y-1 select-none">
          <span className="block text-sm font-medium">{setting.label}</span>
          <span className="block text-xs text-muted-foreground text-pretty">
            {setting.description}
          </span>
          <span className="block text-xs text-muted-foreground">
            Default: {defaultLabel(setting)}
          </span>
        </label>
      </div>
    );
  }

  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{setting.label}</Label>
      <Input
        id={id}
        type={setting.type === "string" ? "text" : "number"}
        inputMode={setting.type === "string" ? undefined : "decimal"}
        step={setting.type === "float" ? "0.01" : undefined}
        value={String(value)}
        disabled={disabled}
        onChange={(event) => onChange(event.target.value)}
      />
      <p className="text-xs text-muted-foreground text-pretty">{setting.description}</p>
      <p className="text-xs text-muted-foreground">Default: {defaultLabel(setting)}</p>
    </div>
  );
}

/**
 * The platform settings editor.
 *
 * The registry is the API's (`SettingService::DEFINITIONS`), so this screen
 * renders whatever it is handed — one card per group, one control per type —
 * rather than owning a list of keys. Only the changed settings are sent, as the
 * flat dotted keys the endpoint expects, and every value here is wired to real
 * behaviour server-side: the registration gate, the default exam pass mark, the
 * AI spend cap and the moderation escalation threshold.
 */
function SettingsPage() {
  const queryClient = useQueryClient();
  const [draft, setDraft] = useState<Record<string, DraftValue>>({});
  const [banner, setBanner] = useState<string | null>(null);

  const settingsQuery = useQuery({
    queryKey: ["admin", "settings"],
    queryFn: () => apiFetch<SettingsPayload>("/admin/settings"),
  });

  const save = useMutation({
    mutationFn: (values: SettingValues) =>
      jsonRequest<SettingsPayload>("/admin/settings", "PATCH", values),
    onSuccess: (payload) => {
      setBanner(null);
      setDraft({});
      // The response is the registry re-read, so seeding it in avoids a refetch.
      queryClient.setQueryData(["admin", "settings"], payload);
      toast.success("Settings saved.");
    },
    onError: (error) => setBanner(errorMessage(error)),
  });

  const settings = settingsQuery.data?.data ?? [];
  const groups = groupSettings(settings);

  /** Record an edit, dropping it again when it matches the stored value. */
  const edit = (setting: Setting, value: DraftValue) => {
    setDraft((current) => {
      const next = { ...current };
      if (isDirty(setting, value)) next[setting.key] = value;
      else delete next[setting.key];
      return next;
    });
  };

  const dirtyCount = Object.keys(draft).length;

  const submit = () => {
    const changes: SettingValues = {};

    for (const setting of settings) {
      if (draft[setting.key] === undefined) continue;
      changes[setting.key] = cast(setting, draft[setting.key]);
    }

    save.mutate(changes);
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Settings"
        description="Platform behaviour that can be changed without a deploy. Every value here takes effect immediately."
        breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Settings" }]}
        actions={
          <>
            <Button
              variant="outline"
              disabled={dirtyCount === 0 || save.isPending}
              onClick={() => setDraft({})}
            >
              <RotateCcw aria-hidden="true" />
              Discard
            </Button>
            <Button disabled={dirtyCount === 0 || save.isPending} onClick={submit}>
              <Save aria-hidden="true" />
              {save.isPending ? "Saving…" : "Save changes"}
            </Button>
          </>
        }
      />

      {banner && <FormAlert>{banner}</FormAlert>}

      {settingsQuery.isError && <FormAlert>{errorMessage(settingsQuery.error)}</FormAlert>}

      {dirtyCount > 0 && !save.isPending && (
        <p className="rounded-lg border border-border bg-surface-muted px-3 py-2 text-xs text-muted-foreground">
          {dirtyCount === 1 ? "1 setting has unsaved changes." : `${dirtyCount} settings have unsaved changes.`}
        </p>
      )}

      {settingsQuery.isPending ? (
        <div className="grid gap-4 lg:grid-cols-2">
          {Array.from({ length: 4 }, (_, index) => (
            <Skeleton key={index} className="h-56 w-full rounded-xl" />
          ))}
        </div>
      ) : (
        <div className="grid gap-4 lg:grid-cols-2">
          {[...groups.entries()].map(([group, items]) => (
            <Card key={group}>
              <CardHeader>
                <CardTitle>{group}</CardTitle>
                {GROUP_DESCRIPTION[group] && (
                  <CardDescription>{GROUP_DESCRIPTION[group]}</CardDescription>
                )}
              </CardHeader>
              <CardContent className="space-y-4">
                {items.map((setting) => (
                  <SettingField
                    key={setting.key}
                    setting={setting}
                    value={controlValue(draft, setting)}
                    disabled={save.isPending}
                    onChange={(value) => edit(setting, value)}
                  />
                ))}
              </CardContent>
            </Card>
          ))}
        </div>
      )}
    </div>
  );
}

export default SettingsPage;
