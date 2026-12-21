/**
 * The editable platform settings' wire shape, mirroring the Laravel service.
 *
 * The registry lives in the API (see `App\Services\SettingService`): every key,
 * its type, its default and the copy describing it arrive together, so this
 * screen renders whatever the server exposes rather than owning a list of its
 * own. `group` decides which card a setting lands in; `type` decides the
 * control and the cast. Keep this file in step with `SettingService::all()`.
 */

/** The value types the registry declares, and the control each one gets. */
export type SettingType = "bool" | "int" | "float" | "string";

/**
 * One setting, with its current value beside the metadata that describes it.
 *
 * `value` is already cast to the declared type, so a `bool` arrives as a
 * boolean and an `int` as a number; the form sends them back in the same shape.
 */
export type Setting = {
  key: string;
  label: string;
  description: string;
  /** The card this setting is rendered under — "Access", "Exams", "AI", … */
  group: string;
  type: SettingType;
  value: boolean | number | string;
  default: boolean | number | string;
};

/** The write payload: a flat map of dotted setting keys to their new values. */
export type SettingValues = Record<string, boolean | number | string>;

/** The server's collection envelope for `GET /admin/settings`. */
export type SettingsPayload = { data: Setting[] };

/**
 * Group one payload's settings by their `group`, preserving registry order.
 *
 * The order the API returns is meaningful — it is the order the settings are
 * declared in — so a plain `Map` keeps it rather than sorting the cards
 * alphabetically.
 */
export function groupSettings(settings: Setting[]): Map<string, Setting[]> {
  const groups = new Map<string, Setting[]>();

  for (const setting of settings) {
    const bucket = groups.get(setting.group);
    if (bucket) bucket.push(setting);
    else groups.set(setting.group, [setting]);
  }

  return groups;
}
