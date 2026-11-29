/** One part of a whole, as the maths reads it. */
export interface ProportionValue {
  key: string;
  value: number;
}

/** A part with its share of the whole and its width in the bar. */
export interface ProportionShare {
  key: string;
  /** The value counted (a negative or non-finite value counts as 0). */
  value: number;
  /** The part's share of the sum, 0 … 1 (0 when the sum is 0). */
  share: number;
  /** The part's width in the bar in percent; the widths of all parts sum to 100 (all 0 for an empty list). */
  widthPercent: number;
}

export interface ProportionShareOptions {
  /**
   * The smallest width in percent a part with a value takes, so a tiny part stays visible and clickable. The other
   * parts shrink in proportion. Default 0.75.
   */
  minimumWidthPercent?: number;
}

const countedValueOf = (value: number): number => (Number.isFinite(value) && value > 0 ? value : 0);

/**
 * The shares and bar widths of the parts of a whole. A part without a value has share and width 0. A part whose share
 * is below the minimum width takes the minimum, and the parts above it give that width up in proportion; when even
 * the minimum does not fit for every part, the parts with a value share the bar equally. A sum of 0 gives every part
 * the same width (there is nothing to weigh), with share 0.
 */
export const computeProportionShares = (values: readonly ProportionValue[], options: ProportionShareOptions = {}): ProportionShare[] => {
  const minimumWidthPercent = Math.max(0, options.minimumWidthPercent ?? 0.75);
  const counted = values.map((part) => ({ key: part.key, value: countedValueOf(part.value) }));
  const total = counted.reduce((sum, part) => sum + part.value, 0);
  if (counted.length === 0) return [];
  if (total === 0) {
    return counted.map((part) => ({ key: part.key, value: 0, share: 0, widthPercent: 100 / counted.length }));
  }
  const withValue = counted.filter((part) => part.value > 0);
  if (withValue.length * minimumWidthPercent >= 100) {
    return counted.map((part) => ({
      key: part.key,
      value: part.value,
      share: part.value / total,
      widthPercent: part.value > 0 ? 100 / withValue.length : 0,
    }));
  }
  // Parts raised to the minimum are fixed; the rest share what is left in proportion. Raising one may push another
  // below the minimum, so repeat until no part changes sides.
  const raisedKeys = new Set<number>();
  let hasChanged = true;
  while (hasChanged) {
    hasChanged = false;
    const freeTotal = counted.reduce((sum, part, index) => (raisedKeys.has(index) ? sum : sum + part.value), 0);
    const freeWidth = 100 - raisedKeys.size * minimumWidthPercent;
    counted.forEach((part, index) => {
      if (raisedKeys.has(index) || part.value === 0) return;
      if ((part.value / freeTotal) * freeWidth < minimumWidthPercent) {
        raisedKeys.add(index);
        hasChanged = true;
      }
    });
  }
  const freeTotal = counted.reduce((sum, part, index) => (raisedKeys.has(index) ? sum : sum + part.value), 0);
  const freeWidth = 100 - raisedKeys.size * minimumWidthPercent;
  return counted.map((part, index) => ({
    key: part.key,
    value: part.value,
    share: part.value / total,
    widthPercent: part.value === 0 ? 0 : raisedKeys.has(index) ? minimumWidthPercent : (part.value / freeTotal) * freeWidth,
  }));
};

/**
 * A share as a percentage in `locale` (`12.4%`, German `12,4 %`): one decimal below 10 %, none from there, and
 * `<0.1%` for a share that would round to zero but is not zero.
 */
export const formatProportionShare = (share: number, locale?: string): string => {
  const safeShare = Number.isFinite(share) && share > 0 ? Math.min(share, 1) : 0;
  const smallest = 0.001;
  if (safeShare > 0 && safeShare < smallest) {
    return `<${new Intl.NumberFormat(locale, { style: "percent", minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(smallest)}`;
  }
  const fractionDigits = safeShare > 0 && safeShare < 0.1 ? 1 : 0;
  return new Intl.NumberFormat(locale, { style: "percent", minimumFractionDigits: fractionDigits, maximumFractionDigits: fractionDigits }).format(safeShare);
};
