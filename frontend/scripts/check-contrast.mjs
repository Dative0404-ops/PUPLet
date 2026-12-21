/**
 * WCAG AA contrast gate for the design system.
 *
 * Reads every literal colour out of `src/styles/tokens.css`, resolves the
 * `var()` chains for the light and the dark scope, and asserts the contrast
 * ratio of every text/background (and interactive-boundary) pair the design
 * system actually ships.
 *
 * Run with `npm run check:contrast`. Exits non-zero on any failure, so it can
 * gate a build. Thresholds: 4.5:1 for body text, 3:1 for large text, UI
 * boundaries and focus indicators (WCAG 1.4.3 / 1.4.11).
 */
import { readFileSync } from "node:fs";
import { dirname, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const root = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const source = readFileSync(resolve(root, "src/styles/tokens.css"), "utf8");

/* ------------------------------------------------------------------ parse */

/** Collects `--name: value` declarations from every `:root {}` / `.dark {}` block. */
function collectScope(name) {
  const blockPattern = new RegExp(`^\\${name}\\s*\\{([\\s\\S]*?)^\\}`, "gm");
  const declarationPattern = /(--[a-z0-9-]+):\s*([^;]+);/g;
  const scope = {};

  for (const block of source.matchAll(blockPattern)) {
    for (const [, property, value] of block[1].matchAll(declarationPattern)) {
      scope[property] = value.trim();
    }
  }
  return scope;
}

const lightScope = collectScope(":root");
const darkScope = { ...lightScope, ...collectScope(".dark") };

/** Follows `var(--x)` chains to a literal value. */
function resolveToken(scope, name, depth = 0) {
  const raw = scope[name];
  if (raw === undefined) return undefined;
  if (depth > 12) throw new Error(`Circular var() chain at ${name}`);

  const reference = /^var\(\s*(--[a-z0-9-]+)\s*\)$/.exec(raw);
  return reference ? resolveToken(scope, reference[1], depth + 1) : raw;
}

/* --------------------------------------------------------------- contrast */

function toRgb(value) {
  const hex = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(value);
  if (!hex) return null;

  let digits = hex[1];
  if (digits.length === 3) digits = digits.replace(/./g, (char) => char + char);

  return [0, 2, 4].map((offset) => Number.parseInt(digits.slice(offset, offset + 2), 16));
}

function relativeLuminance([r, g, b]) {
  const [rl, gl, bl] = [r, g, b].map((channel) => {
    const c = channel / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * rl + 0.7152 * gl + 0.0722 * bl;
}

function contrastRatio(foreground, background) {
  const [lighter, darker] = [relativeLuminance(foreground), relativeLuminance(background)].sort(
    (a, b) => b - a,
  );
  return (lighter + 0.05) / (darker + 0.05);
}

/* ------------------------------------------------------------------ pairs */

const BODY = 4.5; // normal-size text
const UI = 3; // large text, boundaries, focus indicators

const pairs = [
  ["body text on page", "foreground", "background", BODY],
  ["body text on surface", "foreground", "surface", BODY],
  ["body text on card", "card-foreground", "card", BODY],
  ["body text on popover", "popover-foreground", "popover", BODY],
  ["muted text on page", "muted-foreground", "background", BODY],
  ["muted text on surface", "muted-foreground", "surface", BODY],
  ["muted text on card", "muted-foreground", "card", BODY],
  ["subtle text on surface", "subtle-foreground", "surface", BODY],
  ["subtle text on card", "subtle-foreground", "card", BODY],
  ["primary button label", "primary-foreground", "primary", BODY],
  ["primary button label (hover)", "primary-foreground", "primary-hover", BODY],
  ["primary button label (active)", "primary-foreground", "primary-active", BODY],
  ["brand link on page", "primary-text", "background", BODY],
  ["brand link on surface", "primary-text", "surface", BODY],
  ["brand link on card", "primary-text", "card", BODY],
  ["brand link on soft brand", "primary-soft-foreground", "primary-soft", BODY],
  ["gold button label", "brand-accent-foreground", "brand-accent", BODY],
  ["gold button label (hover)", "brand-accent-foreground", "brand-accent-hover", BODY],
  ["gold text on page", "accent-text", "background", BODY],
  ["gold text on surface", "accent-text", "surface", BODY],
  ["gold text on soft gold", "accent-text", "accent-soft", BODY],
  ["secondary text on secondary", "secondary-foreground", "secondary", BODY],
  ["accent text on accent", "accent-foreground", "accent", BODY],
  ["destructive text on page", "destructive", "background", BODY],
  ["destructive text on surface", "destructive", "surface", BODY],
  ["destructive solid label", "destructive-foreground", "destructive", BODY],

  ["input boundary vs surface", "input", "surface", UI],
  ["input boundary vs page", "input", "background", UI],
  ["focus ring vs surface", "ring", "surface", UI],
  ["focus ring vs page", "ring", "background", UI],

  ["success badge text", "success-foreground", "success", BODY],
  ["success solid label", "success-solid-foreground", "success-solid", BODY],
  ["warning badge text", "warning-foreground", "warning", BODY],
  ["warning solid label", "warning-solid-foreground", "warning-solid", BODY],
  ["danger badge text", "danger-foreground", "danger", BODY],
  ["danger solid label", "danger-solid-foreground", "danger-solid", BODY],
  ["info badge text", "info-foreground", "info", BODY],
  ["info solid label", "info-solid-foreground", "info-solid", BODY],
  ["neutral badge text", "neutral-foreground", "neutral", BODY],

  ["exam correct", "exam-correct-foreground", "exam-correct", BODY],
  ["exam incorrect", "exam-incorrect-foreground", "exam-incorrect", BODY],
  ["exam unanswered", "exam-unanswered-foreground", "exam-unanswered", BODY],
  ["exam flagged", "exam-flagged-foreground", "exam-flagged", BODY],

  ["difficulty easy", "difficulty-easy-foreground", "difficulty-easy", BODY],
  ["difficulty medium", "difficulty-medium-foreground", "difficulty-medium", BODY],
  ["difficulty hard", "difficulty-hard-foreground", "difficulty-hard", BODY],

  ["status draft", "status-draft-foreground", "status-draft", BODY],
  ["status pending", "status-pending-foreground", "status-pending", BODY],
  ["status verified", "status-verified-foreground", "status-verified", BODY],
  ["status rejected", "status-rejected-foreground", "status-rejected", BODY],
  ["status archived", "status-archived-foreground", "status-archived", BODY],
];

/* ------------------------------------------------------------------- run */

let failures = 0;

for (const [mode, scope] of [
  ["light", lightScope],
  ["dark", darkScope],
]) {
  const rows = [];

  for (const [label, foregroundToken, backgroundToken, minimum] of pairs) {
    const foregroundValue = resolveToken(scope, `--${foregroundToken}`);
    const backgroundValue = resolveToken(scope, `--${backgroundToken}`);
    const foreground = foregroundValue && toRgb(foregroundValue);
    const background = backgroundValue && toRgb(backgroundValue);

    if (!foreground || !background) {
      rows.push({ label, ratio: null, minimum, ok: false, note: "unresolvable" });
      failures += 1;
      continue;
    }

    const ratio = contrastRatio(foreground, background);
    const ok = ratio >= minimum;
    if (!ok) failures += 1;
    rows.push({ label, ratio, minimum, ok, note: `${foregroundValue} on ${backgroundValue}` });
  }

  console.log(`\n${mode.toUpperCase()} MODE`);
  for (const row of rows) {
    const mark = row.ok ? "PASS" : "FAIL";
    const value = row.ratio === null ? "  n/a " : row.ratio.toFixed(2).padStart(6);
    console.log(`  ${mark}  ${value}:1  ${row.minimum}:1  ${row.label.padEnd(32)} ${row.note}`);
  }
}

console.log("");
if (failures > 0) {
  console.error(`Contrast audit FAILED — ${failures} pair(s) below WCAG AA.`);
  process.exit(1);
}
console.log(`Contrast audit PASSED — ${pairs.length} pairs × 2 modes at WCAG AA.`);
