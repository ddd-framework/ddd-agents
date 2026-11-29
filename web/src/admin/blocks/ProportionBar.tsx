import { getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Tooltip, TooltipContent, TooltipTrigger } from "@mgamadeus/ddd-admin-ui/primitives";
import { type ReactNode, useMemo, useState } from "react";
import { computeProportionShares, formatProportionShare } from "./proportion-bar";

/** One part of the whole a `ProportionBar` draws. */
export interface ProportionBarSegment {
  /** Stable identity of the part (the argument of `onSegmentSelect`). */
  key: string;
  /** The part's size; the bar weighs the parts by it. */
  value: number;
  /** The fill as a colour token class (`bg-primary`, a class of `SERIES_FILL_CLASS_NAMES`); never a colour value. */
  colorClassName: string;
  /** The part's name, already translated. */
  label: string;
  /** After the label in the legend (a count such as `×3`), already translated. */
  badge?: ReactNode;
  /** The value as text; default `formatValue(value)`. */
  valueText?: string;
}

export interface ProportionBarProps {
  segments: readonly ProportionBarSegment[];
  /** Accessible name of the bar: what the whole is ("Context of this model call by segment"). */
  "aria-label": string;
  /** With it every part of the bar and every legend chip is a button calling it. */
  onSegmentSelect?: (key: string) => void;
  /** The value of a part as text (bar tooltip, legend); default the grouped number in the UI language's locale. */
  formatValue?: (value: number) => string;
  /** The legend below the bar: colour mark, label, value and share per part. Default `true`. */
  showLegend?: boolean;
  /** The share after the value in the legend (`12%`). Default `true`. */
  showShare?: boolean;
  /** `sm`: a 6 px line for a table row. `md` (default): a 20 px bar. */
  size?: "sm" | "md";
  /** The smallest width in percent a part with a value takes. Default 0.75. */
  minimumWidthPercent?: number;
  className?: string;
  legendClassName?: string;
}

const formatGroupedNumber = (value: number): string => new Intl.NumberFormat(getUiLocale(), { maximumFractionDigits: 0 }).format(value);

/**
 * Parts of one whole as a single horizontal bar, each part as wide as its share, with a 2 px gap between parts, and
 * a legend that names every part with its value and share. Colour never stands alone: every part is named in the
 * legend and in its tooltip, and pointing at a legend entry marks its part in the bar. With `onSegmentSelect` the
 * parts and the legend entries are buttons (one tab stop each, the name says label, value and share); without it the
 * bar is one image with a text alternative and the legend a plain list.
 */
export const ProportionBar = ({
  segments,
  "aria-label": ariaLabel,
  onSegmentSelect,
  formatValue = formatGroupedNumber,
  showLegend = true,
  showShare = true,
  size = "md",
  minimumWidthPercent,
  className,
  legendClassName,
}: ProportionBarProps) => {
  // re-renders on a language change, so numbers and shares follow the active language
  useTranslate();
  const [highlightedKey, setHighlightedKey] = useState<string | null>(null);
  const shares = useMemo(
    () => computeProportionShares(segments, { minimumWidthPercent }),
    [segments, minimumWidthPercent],
  );
  const locale = getUiLocale();
  const parts = segments.map((segment, index) => {
    const share = shares[index];
    const valueText = segment.valueText ?? formatValue(share?.value ?? 0);
    const shareText = formatProportionShare(share?.share ?? 0, locale);
    return { segment, widthPercent: share?.widthPercent ?? 0, valueText, shareText, name: `${segment.label}: ${valueText} (${shareText})` };
  });
  const isInteractive = onSegmentSelect !== undefined;
  const dimmedClassName = (key: string) => (highlightedKey !== null && highlightedKey !== key ? "opacity-35" : undefined);

  return (
    <div data-slot="proportion-bar" className={cn("min-w-0", className)}>
      <div
        role={isInteractive ? "group" : "img"}
        aria-label={isInteractive ? ariaLabel : `${ariaLabel}: ${parts.map((part) => part.name).join("; ")}`}
        className={cn("flex w-full gap-0.5 overflow-hidden", size === "sm" ? "h-1.5 rounded-full" : "h-5 rounded-md")}
      >
        {parts.map(({ segment, widthPercent, name, valueText, shareText }) => {
          if (widthPercent <= 0) return null;
          const partClassName = cn(
            "h-full min-w-[3px] rounded-[2px] transition-opacity",
            segment.colorClassName,
            dimmedClassName(segment.key),
          );
          const partStyle = { flex: `${widthPercent} 1 0%` };
          const tooltip = (
            <TooltipContent>
              <span className="font-medium">{segment.label}</span>
              <span className="tabular-nums">
                {" "}
                · {valueText} · {shareText}
              </span>
            </TooltipContent>
          );
          return (
            <Tooltip key={segment.key}>
              <TooltipTrigger asChild>
                {isInteractive ? (
                  <button
                    type="button"
                    data-proportion-key={segment.key}
                    aria-label={name}
                    className={cn(partClassName, "cursor-pointer outline-none hover:brightness-110 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset")}
                    style={partStyle}
                    onClick={() => onSegmentSelect(segment.key)}
                    onPointerEnter={() => setHighlightedKey(segment.key)}
                    onPointerLeave={() => setHighlightedKey(null)}
                  />
                ) : (
                  <span data-proportion-key={segment.key} aria-hidden className={partClassName} style={partStyle} />
                )}
              </TooltipTrigger>
              {tooltip}
            </Tooltip>
          );
        })}
      </div>
      {showLegend && (
        <ul data-slot="proportion-bar-legend" aria-label={isInteractive ? undefined : ariaLabel} className={cn("mt-2 flex flex-wrap gap-1.5", legendClassName)}>
          {parts.map(({ segment, valueText, shareText, name }) => {
            const content = (
              <>
                <span aria-hidden className={cn("size-2.5 shrink-0 rounded-[3px]", segment.colorClassName)} />
                <span className="min-w-0 truncate text-foreground">{segment.label}</span>
                {segment.badge !== undefined && segment.badge !== null && <span className="font-medium text-muted-foreground">{segment.badge}</span>}
                <span className="shrink-0 text-muted-foreground tabular-nums">
                  {valueText}
                  {showShare && ` · ${shareText}`}
                </span>
              </>
            );
            const chipClassName = "inline-flex max-w-full items-center gap-1.5 rounded-md border bg-card px-2 py-0.5 text-xs";
            return (
              <li key={segment.key} className="min-w-0 max-w-full">
                {isInteractive ? (
                  <button
                    type="button"
                    data-proportion-legend-key={segment.key}
                    title={name}
                    className={cn(chipClassName, "cursor-pointer outline-none hover:bg-tint focus-visible:ring-2 focus-visible:ring-ring")}
                    onClick={() => onSegmentSelect(segment.key)}
                    onPointerEnter={() => setHighlightedKey(segment.key)}
                    onPointerLeave={() => setHighlightedKey(null)}
                    onFocus={() => setHighlightedKey(segment.key)}
                    onBlur={() => setHighlightedKey(null)}
                  >
                    {content}
                  </button>
                ) : (
                  <span
                    data-proportion-legend-key={segment.key}
                    title={name}
                    className={chipClassName}
                    onPointerEnter={() => setHighlightedKey(segment.key)}
                    onPointerLeave={() => setHighlightedKey(null)}
                  >
                    {content}
                  </span>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
};
