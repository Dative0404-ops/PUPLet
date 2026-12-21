import {
  BarElement,
  CategoryScale,
  Chart as ChartJS,
  LinearScale,
  Tooltip,
  type ChartOptions,
} from "chart.js";
import { Bar } from "react-chartjs-2";
import { cn } from "cn";
import { masteryStatus } from "@/lib/dashboard";
import { useTheme } from "@/lib/theme";

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip);

/**
 * Read a design token's computed value.
 *
 * Chart.js paints to a canvas, so it cannot be handed a Tailwind class — it
 * needs a real colour string. Reading the variables keeps this file free of
 * literals (tokens.css stays the single source of truth) and means the chart
 * inherits whatever the tokens resolve to in the current mode.
 */
function token(name: string): string {
  return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

type Palette = {
  weak: string;
  developing: string;
  strong: string;
  grid: string;
  tick: string;
};

/**
 * The palette is read on every render rather than memoised. `useTheme()` makes
 * this component re-render the moment the mode flips, by which point `.dark`
 * is already on `<html>` — so a fresh read is both correct and cheap.
 */
function readPalette(): Palette {
  return {
    weak: token("--danger-solid"),
    developing: token("--warning-solid"),
    strong: token("--success-solid"),
    grid: token("--border"),
    tick: token("--muted-foreground"),
  };
}

function barColor(value: number, palette: Palette): string {
  return palette[masteryStatus(value)];
}

type BarChartProps = {
  labels: string[];
  /** Percentages, 0–100. */
  values: number[];
  /** The chart's description for assistive tech; the canvas itself is opaque. */
  label: string;
  /** Shown in place of the chart when there is nothing to plot. */
  emptyLabel?: string;
  /** What a bar's value measures, for the tooltip. Defaults to "mastery". */
  valueLabel?: string;
  className?: string;
};

/**
 * A horizontal bar chart of mastery percentages.
 *
 * Horizontal because the categories are topic and subject names, which are long
 * and read far better along the side than rotated under the axis. Bars are
 * coloured by the band they fall into, so the shape of the chart says the same
 * thing the numbers do.
 */
function BarChart({ labels, values, label, emptyLabel, valueLabel, className }: BarChartProps) {
  // Subscribing to the theme is what schedules the repaint on a mode switch.
  useTheme();

  if (labels.length === 0) {
    return (
      <div
        className={cn(
          "flex h-64 items-center justify-center rounded-lg border border-dashed border-border-strong text-sm text-muted-foreground",
          className,
        )}
      >
        {emptyLabel ?? "Nothing to plot yet."}
      </div>
    );
  }

  const palette = readPalette();

  const options: ChartOptions<"bar"> = {
    indexAxis: "y",
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        callbacks: {
          label: (item) => `${item.parsed.x}% ${valueLabel ?? "mastery"}`,
        },
      },
    },
    scales: {
      x: {
        min: 0,
        max: 100,
        grid: { color: palette.grid },
        border: { display: false },
        ticks: { color: palette.tick, stepSize: 25, callback: (value) => `${value}%` },
      },
      y: {
        grid: { display: false },
        border: { display: false },
        ticks: { color: palette.tick, autoSkip: false },
      },
    },
  };

  return (
    <div role="img" aria-label={label} className={cn("h-64", className)}>
      <Bar
        options={options}
        data={{
          labels,
          datasets: [
            {
              data: values,
              backgroundColor: values.map((value) => barColor(value, palette)),
              borderRadius: 4,
              maxBarThickness: 18,
            },
          ],
        }}
      />
    </div>
  );
}

export { BarChart };
