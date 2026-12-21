/**
 * Tailwind configuration — NON-COLOR structure only.
 *
 * COLOR POLICY
 * ------------
 * Every literal color lives in `src/styles/tokens.css` and is mapped into
 * Tailwind's `--color-*` namespace by the `@theme inline` block in
 * `src/index.css`. This file must never hold a color, so that "no hard-coded
 * colors" stays mechanically true.
 *
 * This file owns the structure that is not a design token: where to scan for
 * classes, the dark-mode strategy, the breakpoint ladder, and the font stacks.
 * The `fontFamily` entries below emit `font-sans` / `font-heading` / `font-mono`
 * utilities whose values are the `--font-*` variables declared in tokens.css.
 *
 * Loaded from src/index.css via `@config "../tailwind.config.ts"`.
 */

const config = {
  content: ["./index.html", "./src/**/*.{ts,tsx}"],

  /* Toggled by adding/removing `.dark` on <html> (see ThemeProvider). */
  darkMode: "class",

  theme: {
    extend: {
      /* Mobile-first ladder. `md` (48rem / 768px) is the switch point between
         the StudentLayout bottom tab bar and the desktop top nav. */
      screens: {
        xs: "30rem",
      },

      /* Values resolve to the tokens.css variables of the same name. */
      fontFamily: {
        sans: ["var(--font-sans)"],
        heading: ["var(--font-heading)"],
        mono: ["var(--font-mono)"],
      },
    },
  },

  plugins: [],
};

export default config;
