// The share of a part as text, for the admin `ProportionBar` and the chat's context legend (`AgentChatContextPanel`).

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
