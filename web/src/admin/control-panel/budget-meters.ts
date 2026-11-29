import { wireNumberOf } from "../wire/admin-wire";
import type { AgentBudgetMeter, AgentBudgetMeters } from "./agent-control-panel-types";

/** How full a meter is: `normal`, `warning` from 80 % of its cap, `over` from 100 %; `none` without a cap. */
export type BudgetMeterLevel = "none" | "normal" | "warning" | "over";

/** The share of a cap from which a meter warns. */
export const BUDGET_METER_WARNING_SHARE = 0.8;

/** One meter as the screen draws it. */
export interface BudgetMeterView {
  key: string;
  kind: string;
  accountId: number | null;
  /** The application's label; null = the screen names the meter by its kind. */
  label: string | null;
  /** Null: the application named a cap only. */
  spentInUSD: number | null;
  capInUSD: number | null;
  /** Spend per cap (may exceed 1); null without a cap or a spend. */
  shareOfCap: number | null;
  /** The spend per total spend, 0 to 1; null for the total meter itself, or without a total. */
  shareOfTotal: number | null;
  /** The filled part of the bar, 0 to 1: the share of the cap, else the share of the total. */
  fillFraction: number;
  level: BudgetMeterLevel;
}

const clampFraction = (value: number): number => (Number.isFinite(value) ? Math.min(1, Math.max(0, value)) : 0);

/** The level of a spend against its cap. */
export const budgetMeterLevelOf = (spentInUSD: number | null, capInUSD: number | null): BudgetMeterLevel => {
  if (capInUSD === null || capInUSD <= 0 || spentInUSD === null) return "none";
  const share = spentInUSD / capInUSD;
  return share >= 1 ? "over" : share >= BUDGET_METER_WARNING_SHARE ? "warning" : "normal";
};

const positiveOrNull = (value: unknown): number | null => {
  const number = wireNumberOf(value);
  return number !== null && number >= 0 ? number : null;
};

/** The view of one meter; `totalSpentInUSD` is the spend of the total meter. */
export const buildBudgetMeterView = (meter: AgentBudgetMeter, totalSpentInUSD: number | null): BudgetMeterView => {
  const kind = String(meter.kind ?? "TOTAL");
  const spentInUSD = positiveOrNull(meter.spentInUSD);
  const cap = positiveOrNull(meter.capInUSD);
  const capInUSD = cap !== null && cap > 0 ? cap : null;
  const shareOfCap = capInUSD !== null && spentInUSD !== null ? spentInUSD / capInUSD : null;
  const shareOfTotal = kind !== "TOTAL" && spentInUSD !== null && totalSpentInUSD !== null && totalSpentInUSD > 0 ? clampFraction(spentInUSD / totalSpentInUSD) : null;
  return {
    key: `${kind}_${meter.accountId ?? ""}`,
    kind,
    accountId: meter.accountId ?? null,
    label: typeof meter.label === "string" && meter.label.trim() !== "" ? meter.label.trim() : null,
    spentInUSD,
    capInUSD,
    shareOfCap,
    shareOfTotal,
    fillFraction: shareOfCap !== null ? clampFraction(shareOfCap) : kind === "TOTAL" ? (spentInUSD !== null && spentInUSD > 0 ? 1 : 0) : (shareOfTotal ?? 0),
    level: budgetMeterLevelOf(spentInUSD, capInUSD),
  };
};

/** The meters split as the screen lists them: the total and the scheduled runs first, then the accounts by spend. */
export interface BudgetMeterViews {
  general: BudgetMeterView[];
  accounts: BudgetMeterView[];
  hasCaps: boolean;
}

/** The meter views of a budgets answer. */
export const buildBudgetMeterViews = (budgets: AgentBudgetMeters | null | undefined): BudgetMeterViews => {
  const meters = budgets?.elements ?? [];
  const totalSpentInUSD = positiveOrNull(meters.find((meter) => String(meter.kind ?? "TOTAL") === "TOTAL")?.spentInUSD);
  const views = meters.map((meter) => buildBudgetMeterView(meter, totalSpentInUSD));
  const kindOrder = ["TOTAL", "SCHEDULED_RUNS"];
  return {
    general: views.filter((view) => view.kind !== "ACCOUNT").sort((first, second) => (kindOrder.indexOf(first.kind) + 99) % 99 - ((kindOrder.indexOf(second.kind) + 99) % 99)),
    accounts: views.filter((view) => view.kind === "ACCOUNT").sort((first, second) => (second.spentInUSD ?? 0) - (first.spentInUSD ?? 0)),
    hasCaps: budgets?.hasCaps === true || views.some((view) => view.capInUSD !== null),
  };
};
