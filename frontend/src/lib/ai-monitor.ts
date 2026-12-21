/**
 * The AI monitor's wire shape, mirroring the Laravel service.
 *
 * Built from two sources that already exist: `ai_usage_logs` is the spend
 * ledger and `failed_jobs` is the queue's own record of work that gave up.
 * Nothing here writes, and the figures are the same the AI budget gate guards
 * against, so the dashboard and the cap can never disagree. Keep this file in
 * step with `App\Services\AiMonitorService::overview()`.
 */

/** Headline usage: calls, tokens, spend and where the calls came from. */
export type AiUsage = {
  calls: number;
  prompt_tokens: number;
  completion_tokens: number;
  total_tokens: number;
  cost_total_usd: number;
  cost_month_to_date_usd: number;
  /** Zero means uncapped — the AI budget gate is open. */
  monthly_cap_usd: number;
  by_source: {
    generation: number;
    verification: number;
    chat: number;
  };
  last_call_at: string | null;
};

/** Spend and call volume for one day. Every day in the window appears. */
export type AiCostDay = {
  /** `YYYY-MM-DD`. */
  date: string;
  calls: number;
  total_tokens: number;
  cost_usd: number;
};

/** Spend and tokens per provider/model, dearest first. */
export type AiCostModel = {
  provider: string;
  model: string;
  calls: number;
  total_tokens: number;
  cost_usd: number;
};

/** How one origin's items split across the editorial states. */
export type OriginSplit = {
  total: number;
  verified: number;
  pending: number;
  draft: number;
  archived: number;
};

/** The bank's AI-drafted versus manually authored split. */
export type GeneratedVsManual = {
  ai: OriginSplit;
  manual: OriginSplit;
  total: number;
  /** AI items as a percentage of the whole bank, 0–100. */
  ai_share: number;
};

/** One queue job that gave up, with the first line of its exception. */
export type FailedJob = {
  uuid: string;
  queue: string;
  failed_at: string;
  exception: string;
};

export type AiMonitorOverview = {
  generated_at: string;
  usage: AiUsage;
  cost_per_day: AiCostDay[];
  cost_per_model: AiCostModel[];
  generated_vs_manual: GeneratedVsManual;
  failed_jobs: { total: number; recent: FailedJob[] };
};

export type AiMonitorPayload = { data: AiMonitorOverview };

/**
 * Whether the AI budget gate is currently refusing further work.
 *
 * The gate opens above a positive cap; a cap of zero means uncapped, so a
 * zero-cap platform is never "over budget".
 */
export function isOverBudget(usage: AiUsage): boolean {
  return usage.monthly_cap_usd > 0 && usage.cost_month_to_date_usd >= usage.monthly_cap_usd;
}

/** The share of the monthly cap already spent, 0–100. Uncapped reads as 0. */
export function capUsagePercent(usage: AiUsage): number {
  if (usage.monthly_cap_usd <= 0) return 0;
  return Math.min(100, (usage.cost_month_to_date_usd / usage.monthly_cap_usd) * 100);
}
