import { formatUiNumber, getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Badge } from "@mgamadeus/ddd-admin-ui/primitives";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { TokenFigure } from "../blocks/TokenFigure";
import type { AgentCompactionThreshold } from "../../context-composition/agent-inspect-context-types";

export interface CompactionThresholdBannerProps {
  threshold: AgentCompactionThreshold;
  className?: string;
}

/** The context's fill of the threshold in whole percent, or `null` when one of the two is unknown. */
export const compactionThresholdFillPercentOf = (threshold: AgentCompactionThreshold): number | null => {
  const limit = threshold.thresholdTokens ?? 0;
  const current = threshold.latestContextInputTokens;
  if (limit <= 0 || current === null || current === undefined) return null;
  return Math.round((current / limit) * 100);
};

/**
 * The compaction threshold in effect for the conversation: its size, whether compaction is due, where the threshold
 * comes from (an override on the conversation, the purpose's context budget, the model, the default), how full the
 * context is now and how many compaction nodes exist.
 */
export const CompactionThresholdBanner = ({ threshold, className }: CompactionThresholdBannerProps) => {
  const { t } = useTranslate();
  const limit = threshold.thresholdTokens ?? 0;
  const current = threshold.latestContextInputTokens ?? null;
  const fillPercent = compactionThresholdFillPercentOf(threshold);
  const fillShareText = fillPercent === null ? "" : new Intl.NumberFormat(getUiLocale(), { style: "percent", maximumFractionDigits: 0 }).format(fillPercent / 100);
  const isDue = threshold.isDue === true;
  const sourceText = (() => {
    switch (threshold.source) {
      case "conversationOverride":
        return t("Source: override on this conversation (trigger at %tokens% tokens).", {
          replacements: { tokens: formatUiNumber(threshold.conversationTriggerTokens ?? limit) },
        });
      case "purposeContextBudget":
        return t("Source: context budget of the purpose %purpose% (%tokens% tokens, within the model's window).", {
          replacements: { purpose: threshold.purposeName ?? "?", tokens: formatUiNumber(threshold.purposeContextBudgetTokens ?? limit) },
        });
      case "modelEffective":
        return t("Source: effective context of the model %model% (without a model the default would be %tokens% tokens).", {
          replacements: { model: threshold.modelName ?? "?", tokens: formatUiNumber(threshold.defaultFallbackTokens ?? 0) },
        });
      default:
        return t("Source: default (no model override on this conversation).");
    }
  })();
  return (
    <div data-slot="compaction-threshold" className={cn("rounded-xl border bg-card px-3 py-2.5", className)}>
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
        <span className="text-sm font-medium">
          {t("Compaction threshold")}: <TokenFigure value={limit} isEstimate={false} suffix={t("tokens")} />
        </span>
        <Badge variant={isDue ? "warning" : "success"}>{isDue ? t("Compaction is due") : t("Under the threshold")}</Badge>
      </div>
      {fillPercent !== null && (
        <div
          role="meter"
          aria-label={t("Context fill of the compaction threshold")}
          aria-valuemin={0}
          aria-valuemax={100}
          aria-valuenow={Math.min(100, fillPercent)}
          aria-valuetext={fillShareText}
          className="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-muted"
        >
          <div className={cn("h-full rounded-full", isDue ? "bg-warning" : "bg-success")} style={{ width: `${Math.min(100, Math.max(0, fillPercent))}%` }} />
        </div>
      )}
      <p className="mt-2 text-xs text-muted-foreground">
        {t("Context now")}: {current === null ? "—" : <TokenFigure value={current} suffix={t("tokens")} />}
        {fillPercent !== null && ` (${t("%share% of the threshold", { replacements: { share: fillShareText } })})`}
        {" · "}
        {t("Compaction nodes")}: {formatUiNumber(threshold.compactionNodeCount ?? 0)}
      </p>
      <p className="mt-0.5 text-xs text-muted-foreground">{sourceText}</p>
    </div>
  );
};
