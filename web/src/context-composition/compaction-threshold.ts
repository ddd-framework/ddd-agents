import { textKey } from "../provider/text-key";
import type { AgentCompactionThreshold } from "./agent-inspect-context-types";
import type { AgentContextTranslateFn } from "./context-segment-label-texts";

// The compaction threshold as both context breakdowns show it (the admin `CompactionThresholdBanner`, the chat's
// `AgentChatContextPanel`): how full the context is against it, and where it comes from.

/** The context's fill of the threshold in whole percent, or `null` when one of the two is unknown. */
export const compactionThresholdFillPercentOf = (threshold: AgentCompactionThreshold): number | null => {
  const limit = threshold.thresholdTokens ?? 0;
  const current = threshold.latestContextInputTokens;
  if (limit <= 0 || current === null || current === undefined) return null;
  return Math.round((current / limit) * 100);
};

/** A fill in whole percent as the locale writes a percentage (`21%`, German `21 %`). */
export const formatCompactionThresholdFillShare = (fillPercent: number, locale?: string): string =>
  new Intl.NumberFormat(locale, { style: "percent", maximumFractionDigits: 0 }).format(fillPercent / 100);

const SOURCE_OVERRIDE = textKey("Source: override on this conversation (trigger at %tokens% tokens).");
const SOURCE_PURPOSE = textKey("Source: context budget of the purpose %purpose% (%tokens% tokens, within the model's window).");
const SOURCE_MODEL = textKey("Source: effective context of the model %model% (without a model the default would be %tokens% tokens).");
const SOURCE_DEFAULT = textKey("Source: default (no model override on this conversation).");

/**
 * Where the threshold comes from, in words: an override on the conversation, the purpose's context budget, the model's
 * effective context, the default. `formatNumber` writes the token counts.
 */
export const describeCompactionThresholdSource = (
  threshold: AgentCompactionThreshold,
  translate: AgentContextTranslateFn,
  formatNumber: (value: number) => string,
): string => {
  const limit = threshold.thresholdTokens ?? 0;
  switch (threshold.source) {
    case "conversationOverride":
      return translate(SOURCE_OVERRIDE, { replacements: { tokens: formatNumber(threshold.conversationTriggerTokens ?? limit) } });
    case "purposeContextBudget":
      return translate(SOURCE_PURPOSE, {
        replacements: { purpose: threshold.purposeName ?? "?", tokens: formatNumber(threshold.purposeContextBudgetTokens ?? limit) },
      });
    case "modelEffective":
      return translate(SOURCE_MODEL, { replacements: { model: threshold.modelName ?? "?", tokens: formatNumber(threshold.defaultFallbackTokens ?? 0) } });
    default:
      return translate(SOURCE_DEFAULT);
  }
};
