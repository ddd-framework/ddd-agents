import { formatUiNumber, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { useId } from "react";
import type { AgentInspectRoundCount } from "./agent-inspect-types";

/** Up to this many rounds the filter shows chips; more rounds get a select. */
export const ROUND_FILTER_MAX_CHIPS = 5;

export interface RoundFilterProps {
  /** The counts per round, oldest first. */
  roundCounts: readonly AgentInspectRoundCount[];
  /** The count over every round ("All rounds 74"); null leaves it out. */
  allCount: number | null;
  /** The chosen round; null for every round. */
  value: number | null;
  onChange: (turnNumber: number | null) => void;
  className?: string;
}

/** The class of a filter chip of the tabs, active or not. */
export const filterChipClassName = (isActive: boolean) =>
  cn(
    "inline-flex h-7 shrink-0 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold transition-colors",
    isActive ? "bg-foreground text-background dark:bg-brand-emphasis dark:text-background" : "bg-card text-foreground shadow-[inset_0_0_0_1px_var(--input)] hover:bg-muted",
  );

/**
 * The round filter of a tab: "All rounds" and a chip per round with its count; from six rounds
 * on a select. The tabs stay sums over the conversation; the filter narrows them to one round.
 */
export const RoundFilter = ({ roundCounts, allCount, value, onChange, className }: RoundFilterProps) => {
  const { t } = useTranslate();
  const selectId = useId();
  if (roundCounts.length <= 1 && value === null) return null;
  const label = t("Round", { context: "agent-round-filter" });
  const allLabel = t("All rounds", { context: "agent-round-filter" });
  if (roundCounts.length > ROUND_FILTER_MAX_CHIPS) {
    return (
      <div className={cn("flex flex-wrap items-center gap-2 text-xs", className)} data-testid="agent-round-filter">
        <label htmlFor={selectId} className="font-semibold text-muted-foreground">
          {label}
        </label>
        <select
          id={selectId}
          className="h-8 rounded-lg border border-input bg-card px-2 text-xs font-semibold"
          value={value === null ? "" : String(value)}
          onChange={(event) => onChange(event.target.value === "" ? null : Number(event.target.value))}
        >
          <option value="">{allCount !== null ? `${allLabel} (${formatUiNumber(allCount)})` : allLabel}</option>
          {roundCounts.map((roundCount) => (
            <option key={roundCount.turnNumber} value={roundCount.turnNumber}>
              {t("Round %number%", { context: "agent-round", replacements: { number: roundCount.turnNumber } })} ({formatUiNumber(roundCount.count)})
            </option>
          ))}
        </select>
      </div>
    );
  }
  return (
    <div className={cn("flex min-w-0 items-center gap-1.5 overflow-x-auto pb-0.5", className)} role="group" aria-label={label} data-testid="agent-round-filter">
      <span className="shrink-0 text-xs font-semibold text-muted-foreground">{label}</span>
      <button type="button" className={filterChipClassName(value === null)} aria-pressed={value === null} onClick={() => onChange(null)}>
        {allLabel}
        {allCount !== null ? <span className="tabular-nums opacity-70">{formatUiNumber(allCount)}</span> : null}
      </button>
      {roundCounts.map((roundCount) => (
        <button
          key={roundCount.turnNumber}
          type="button"
          className={filterChipClassName(value === roundCount.turnNumber)}
          aria-pressed={value === roundCount.turnNumber}
          onClick={() => onChange(roundCount.turnNumber)}
          data-turn-number={roundCount.turnNumber}
        >
          {t("Round %number%", { context: "agent-round", replacements: { number: roundCount.turnNumber } })}
          <span className="tabular-nums opacity-70">{formatUiNumber(roundCount.count)}</span>
        </button>
      ))}
    </div>
  );
};
