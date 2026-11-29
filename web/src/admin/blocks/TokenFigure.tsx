import { getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import type { ReactNode } from "react";
import { formatTokenFigure } from "./token-figure";

export interface TokenFigureProps {
  /** The token count; `null` / `undefined` shows a dash. */
  value: number | null | undefined;
  /** `true` (default): an estimate, marked `≈`. */
  isEstimate?: boolean;
  /** The `Intl` locale of the digits; default the locale of the active UI language. */
  locale?: string;
  /** Shown after the figure in the muted colour (a unit such as "tokens"), already translated. */
  suffix?: ReactNode;
  className?: string;
}

/** A token count in tabular digits: `≈7,505` for an estimate, `7,505` for an exact count, in the UI language's locale. */
export const TokenFigure = ({ value, isEstimate = true, locale, suffix, className }: TokenFigureProps) => {
  // re-renders on a language change, so the digits follow the active language
  useTranslate();
  return (
    <span data-slot="token-figure" className={cn("whitespace-nowrap tabular-nums", className)}>
      {formatTokenFigure(value, { isEstimate, locale: locale ?? getUiLocale() })}
      {suffix !== undefined && suffix !== null && <span className="text-muted-foreground"> {suffix}</span>}
    </span>
  );
};
