import { formatUiNumber, getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import type { ReactNode } from "react";
import { ProportionBar, type ProportionBarSegment } from "../blocks/ProportionBar";
import { SERIES_FILL_CLASS_NAMES, type SeriesFillSlot } from "../blocks/series-fill-classes";
import { formatUsdAmount } from "../control-panel/control-panel-statistics";
import { AGENT_EVAL_ESTIMATE_PART_DEFINITIONS, type EvalCostLine, isKnownAgentEvalEstimatePart } from "./agent-evals-format";

export interface EvalCostBreakdownProps {
  /** The lines (`evalCostLinesOfEstimate(estimate)` or `evalCostLinesOfRunCosts(runCosts)`). */
  lines: readonly EvalCostLine[];
  /** The agent's display name in the agent's lines ("%agentName% on %modelName%"); default "Agent". */
  agentName?: string;
  /** The host's display name of a model by its catalog name; null = the catalog name. */
  describeModelName?: (modelName: string) => string | null;
  /** The sum line's label, already translated; default "Estimate". */
  totalLabel?: ReactNode;
  /** The sum; default the sum of the lines. */
  totalInUSD?: number;
  /** Under the sum's label (units assumed, the range), already translated. */
  totalDetail?: ReactNode;
  /** The case runs and where each line's unit comes from (measured, assumed, default). Default `true`. */
  showUnits?: boolean;
  /** The parts as one bar above the lines. Default `true`. */
  showBar?: boolean;
  className?: string;
}

const PART_FILL_SLOTS: Readonly<Record<string, SeriesFillSlot>> = {
  AGENT: "series1",
  JUDGE: "series2",
  SIMULATED_OWNER: "series3",
  DECISION_MODEL: "series4",
  ADVISOR: "series5",
  OTHER: "neutral",
};

/**
 * What a run costs, line by line: who runs (the agent per model, the judge, the simulated user, the decision model, the
 * advisor, the rest), how many case runs each line prices and where its unit comes from — measured in former runs,
 * assumed from the model's mean, or the default unit — and what it costs, with the sum below. The same lines on the
 * start screen, in the confirmation, on a phone and on a running run (measured cost by part, without units).
 */
export const EvalCostBreakdown = ({ lines, agentName, describeModelName, totalLabel, totalInUSD, totalDetail, showUnits = true, showBar = true, className }: EvalCostBreakdownProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const shownAgentName = agentName !== undefined && agentName.trim() !== "" ? agentName : t("Agent", { context: "agent-eval-cost-part" });
  const labelOf = (line: EvalCostLine): string => {
    if (!isKnownAgentEvalEstimatePart(line.part)) return line.part;
    if (line.part === "AGENT") {
      if (line.modelName === null) return shownAgentName;
      return t(AGENT_EVAL_ESTIMATE_PART_DEFINITIONS.AGENT.label, { context: "agent-eval-cost-part", replacements: { agentName: shownAgentName, modelName: describeModelName?.(line.modelName) ?? line.modelName } });
    }
    return t(AGENT_EVAL_ESTIMATE_PART_DEFINITIONS[line.part].label, { context: "agent-eval-cost-part" });
  };
  const unitsOf = (line: EvalCostLine): ReactNode => {
    if (line.unitSource === null) return null;
    const pieces: { key: string; text: string; isAssumption: boolean }[] = [];
    if (line.measuredCaseRuns > 0) pieces.push({ key: "measured", text: t("%count% measured", { replacements: { count: formatUiNumber(line.measuredCaseRuns) } }), isAssumption: false });
    if (line.assumedCaseRuns > 0) pieces.push({ key: "assumed", text: t("%count% assumed", { replacements: { count: formatUiNumber(line.assumedCaseRuns) } }), isAssumption: true });
    if (line.defaultCaseRuns > 0) pieces.push({ key: "default", text: t("%count% at the default unit", { replacements: { count: formatUiNumber(line.defaultCaseRuns) } }), isAssumption: true });
    if (pieces.length === 0) {
      if (line.unitSource === "MEASURED") pieces.push({ key: "measured", text: t("measured", { context: "agent-eval-unit" }), isAssumption: false });
      else if (line.unitSource === "ASSUMED") pieces.push({ key: "assumed", text: t("assumed", { context: "agent-eval-unit" }), isAssumption: true });
      else if (line.unitSource === "DEFAULT") pieces.push({ key: "default", text: t("default unit", { context: "agent-eval-unit" }), isAssumption: true });
    }
    return pieces.map((piece) => (
      <span key={piece.key} data-unit={piece.key} className={cn(piece.isAssumption && "font-medium text-warning")}>
        {piece.text}
      </span>
    ));
  };
  const sum = totalInUSD ?? lines.reduce((total, line) => total + line.costInUSD, 0);
  const segments: ProportionBarSegment[] = lines
    .filter((line) => line.costInUSD > 0)
    .map((line, index) => {
      const steps = SERIES_FILL_CLASS_NAMES[PART_FILL_SLOTS[line.part] ?? "neutral"];
      // the agent's lines of several models share a hue and take the next step each
      return { key: line.key, value: line.costInUSD, colorClassName: steps[line.part === "AGENT" ? index % steps.length : 0], label: labelOf(line), valueText: formatUsdAmount(line.costInUSD, locale) };
    });

  return (
    <div data-slot="eval-cost-breakdown" className={cn("min-w-0 space-y-3", className)}>
      {showBar && segments.length > 1 && <ProportionBar segments={segments} aria-label={t("Cost by part")} size="sm" showLegend={false} />}
      <ul className="divide-y divide-border">
        {lines.map((line) => {
          const definition = isKnownAgentEvalEstimatePart(line.part) ? AGENT_EVAL_ESTIMATE_PART_DEFINITIONS[line.part] : null;
          const units = showUnits ? unitsOf(line) : null;
          return (
            <li key={line.key} data-slot="eval-cost-line" data-part={line.part} data-unit-source={line.unitSource ?? ""} className="flex items-start gap-3 py-2">
              <span className="min-w-0 flex-1">
                <span className="block text-sm font-medium break-words">{labelOf(line)}</span>
                <span className="flex flex-wrap gap-x-2 text-xs text-muted-foreground">
                  {definition !== null && <span>{t(definition.detail, { context: "agent-eval-cost-part" })}</span>}
                  {showUnits && line.caseRuns !== null && line.caseRuns > 0 && (
                    <span>
                      {t("{count, plural, one {# case run} other {# case runs}}", { count: line.caseRuns })}
                      {line.unitCostInUSD !== null && line.unitCostInUSD > 0 && ` · ${t("%unit% each", { replacements: { unit: formatUsdAmount(line.unitCostInUSD, locale) } })}`}
                    </span>
                  )}
                  {units}
                </span>
              </span>
              <span className="shrink-0 text-sm tabular-nums">{formatUsdAmount(line.costInUSD, locale)}</span>
            </li>
          );
        })}
        <li data-slot="eval-cost-total" className="flex items-start gap-3 pt-2.5 pb-1">
          <span className="min-w-0 flex-1">
            <span className="block text-sm font-semibold">{totalLabel ?? t("Estimate", { context: "agent-eval-cost" })}</span>
            {totalDetail !== undefined && totalDetail !== null && <span className="block text-xs text-muted-foreground">{totalDetail}</span>}
          </span>
          <span className="shrink-0 text-base font-semibold tabular-nums">{formatUsdAmount(sum, locale)}</span>
        </li>
      </ul>
    </div>
  );
};
