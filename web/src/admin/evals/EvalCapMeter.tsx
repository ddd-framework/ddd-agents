import { getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { CircleAlert, TriangleAlert } from "lucide-react";
import type { ReactNode } from "react";
import { budgetMeterLevelOf } from "../control-panel/budget-meters";
import { formatShare, formatUsdAmount } from "../control-panel/control-panel-statistics";

/** A mark on the meter: where an amount (the estimate, the projection) lies against the cap. */
export interface EvalCapMeterMark {
  key: string;
  /** Already translated ("Estimate", "Projection"). */
  label: string;
  valueInUSD: number;
}

export interface EvalCapMeterProps {
  /** The amount measured against the cap (the cost so far; on the start screen the estimate). */
  valueInUSD: number;
  /** The cap; null = no cap (the meter shows the amount alone). */
  capInUSD: number | null;
  /** What the amount is, already translated; default "Cost so far". */
  label?: ReactNode;
  /** Marks on the meter, named in the line below it. */
  marks?: readonly EvalCapMeterMark[];
  /** Under the meter, already translated. */
  footnote?: ReactNode;
  className?: string;
}

const FILL_CLASS_NAMES = {
  none: "bg-[color:var(--series-1,var(--brand))]",
  normal: "bg-[color:var(--series-1,var(--brand))]",
  warning: "bg-warning",
  over: "bg-destructive",
} as const;

/**
 * An amount against the cap of an eval run: "$14.33 of $35.00 cap" with its share, a meter filled to the share (the
 * level of the budget meters: warning from 80 %, over at 100 %), marks for the estimate and the projection, and the
 * headroom or the amount over the cap. Colour never stands alone: the level is named in the text.
 */
export const EvalCapMeter = ({ valueInUSD, capInUSD, label, marks = [], footnote, className }: EvalCapMeterProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const cap = capInUSD !== null && capInUSD > 0 ? capInUSD : null;
  const level = budgetMeterLevelOf(valueInUSD, cap);
  const scale = Math.max(cap ?? 0, valueInUSD, ...marks.map((mark) => mark.valueInUSD));
  const percentOf = (amount: number): number => (scale > 0 ? Math.min(100, Math.max(0, (amount / scale) * 100)) : 0);
  const valueText = formatUsdAmount(valueInUSD, locale);
  const capText = cap !== null ? formatUsdAmount(cap, locale) : null;
  const difference = cap !== null ? Math.round((cap - valueInUSD) * 100) / 100 : null;
  return (
    <div data-slot="eval-cap-meter" data-level={level} className={cn("min-w-0 space-y-1.5", className)}>
      <div className="flex flex-wrap items-baseline gap-x-3 gap-y-0.5">
        <span className="min-w-0 flex-1 text-xs text-muted-foreground">{label ?? t("Cost so far", { context: "agent-eval-cost" })}</span>
        <span className="text-sm tabular-nums">
          <span className="text-lg font-semibold">{valueText}</span>
          {capText !== null && <span className="text-muted-foreground"> {t("of %cap% cap", { replacements: { cap: capText } })}</span>}
        </span>
      </div>
      <div
        role="meter"
        aria-label={typeof label === "string" ? label : t("Cost so far", { context: "agent-eval-cost" })}
        aria-valuemin={0}
        aria-valuemax={cap ?? undefined}
        aria-valuenow={valueInUSD}
        aria-valuetext={capText !== null ? t("%spent% of %cap%", { replacements: { spent: valueText, cap: capText } }) : valueText}
        className="relative h-2.5 w-full overflow-hidden rounded-full bg-muted"
      >
        <div className={cn("h-full rounded-full", FILL_CLASS_NAMES[level])} style={{ width: `${percentOf(valueInUSD)}%` }} />
        {cap !== null && scale > cap && <span aria-hidden data-slot="eval-cap-meter-cap" className="absolute inset-y-0 w-0.5 bg-foreground" style={{ left: `${percentOf(cap)}%` }} />}
        {marks.map((mark) => (
          <span key={mark.key} aria-hidden data-slot="eval-cap-meter-mark" className="absolute inset-y-0 w-0.5 bg-foreground/60" style={{ left: `calc(${percentOf(mark.valueInUSD)}% - 1px)` }} />
        ))}
      </div>
      <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 text-xs text-muted-foreground tabular-nums">
        <span className="flex flex-wrap gap-x-3">
          {marks.map((mark) => (
            <span key={mark.key}>
              {mark.label} {formatUsdAmount(mark.valueInUSD, locale)}
            </span>
          ))}
        </span>
        {difference !== null && (
          <span className={cn("inline-flex items-center gap-1", level === "over" && "font-semibold text-destructive", level === "warning" && "font-semibold text-warning")}>
            {level === "over" && <CircleAlert aria-hidden className="size-3.5" />}
            {level === "warning" && <TriangleAlert aria-hidden className="size-3.5" />}
            {difference >= 0
              ? t("%share% of the cap · %headroom% left", { replacements: { share: formatShare(cap !== null ? valueInUSD / cap : null, locale), headroom: formatUsdAmount(difference, locale) } })
              : t("%over% over the cap", { replacements: { over: formatUsdAmount(-difference, locale) } })}
          </span>
        )}
      </div>
      {footnote !== undefined && footnote !== null && <p className="text-xs text-muted-foreground">{footnote}</p>}
    </div>
  );
};
