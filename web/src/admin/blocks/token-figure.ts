export interface TokenFigureFormatOptions {
  /** `true` (default): the figure is an estimate and carries the mark `≈`. */
  isEstimate?: boolean;
  /** The `Intl` locale of the digits' grouping; default the runtime's. */
  locale?: string;
}

/** A token count as text: grouped digits in `locale`, `≈` before an estimate (`≈7,505`), `—` without a number. */
export const formatTokenFigure = (value: number | null | undefined, options: TokenFigureFormatOptions = {}): string => {
  if (value === null || value === undefined || !Number.isFinite(value)) return "—";
  const digits = new Intl.NumberFormat(options.locale, { maximumFractionDigits: 0 }).format(Math.round(value));
  return (options.isEstimate ?? true) ? `≈${digits}` : digits;
};
