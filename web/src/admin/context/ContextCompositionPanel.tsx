import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge } from "@mgamadeus/ddd-admin-ui/primitives";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { Maximize2 } from "lucide-react";
import { type ReactNode, useMemo, useState } from "react";
import { DetailModal } from "../blocks/DetailModal";
import { ProportionBar, type ProportionBarSegment } from "../blocks/ProportionBar";
import { formatTokenFigure } from "../blocks/token-figure";
import { TokenFigure } from "../blocks/TokenFigure";
import type { AgentInspectContextApi } from "./agent-inspect-context-api";
import { CompactionThresholdBanner } from "./CompactionThresholdBanner";
import {
  type AgentContextCompositionEntry,
  type AgentContextSegmentView,
  agentContextCompositionOf,
  agentContextSegmentViewsToText,
  buildAgentContextCompositionEntries,
  buildAgentContextEntrySegmentViews,
  buildAgentContextSegmentViews,
  summarizeAgentContextComposition,
} from "../../context-composition/context-composition-grouping";
import { translateAgentContextEntryLabel } from "../../context-composition/context-segment-label-texts";
import { ContextSegmentList } from "./ContextSegmentList";

export interface ContextCompositionPanelProps {
  /** `createAgentInspectContextApi(…)` of the host. */
  api: AgentInspectContextApi;
  conversationId: number | string;
  /** The message whose model call is broken down (an assistant message; another message has no composition). */
  messageId: number | string;
  /**
   * Shows the conversation's compaction threshold above the bar (which threshold applies, where it comes from, whether
   * compaction is due) when the answer carries one. For the panel at the top of a conversation; per-message panels
   * leave it off.
   */
  showCompactionThreshold?: boolean;
  /** Draws a markdown text of a segment; default the admin UI's markdown preview for texts of unknown origin. */
  renderMarkdown?: (source: string) => ReactNode;
  className?: string;
}

/** What the detail modal shows: the segments, and the title above them. */
interface OpenDetail {
  title: string;
  segments: AgentContextSegmentView[];
}

/**
 * What one model call was made of: every part of the system message, the tool schemas and the wire messages as one
 * bar weighed by tokens, a legend with the tokens of each part, and the texts on a click. Structural parts are single
 * entries; the wire messages are grouped by role ("Tool calls ×13"), so a long conversation stays readable. A click
 * on a part of the bar or on a legend entry opens its text in a large modal (markdown, or a tree for JSON; raw;
 * copy); "View whole context" opens every segment in the order the model read it. The panel says whether the
 * breakdown is what was sent or a reconstruction from the stored rows and the current prompt, skills and memory.
 */
export const ContextCompositionPanel = ({ api, conversationId, messageId, showCompactionThreshold = false, renderMarkdown, className }: ContextCompositionPanelProps) => {
  const { t } = useTranslate();
  const query = api.useContextCompositionQuery({ conversationId, messageId });
  const [openDetail, setOpenDetail] = useState<OpenDetail | null>(null);
  // Memoized: the reader builds a new object when the answer carries the reconstruction mark beside the breakdown.
  const composition = useMemo(() => agentContextCompositionOf(query.data), [query.data]);
  const threshold = showCompactionThreshold ? (query.data?.compactionThreshold ?? null) : null;
  const entries = useMemo(() => buildAgentContextCompositionEntries(composition), [composition]);
  const summary = useMemo(() => summarizeAgentContextComposition(composition), [composition]);

  const entryLabelOf = (entry: AgentContextCompositionEntry): string => translateAgentContextEntryLabel(entry, t);
  const barSegments: ProportionBarSegment[] = entries.map((entry) => ({
    key: entry.key,
    value: entry.tokenCount,
    colorClassName: entry.colorClassName,
    label: entryLabelOf(entry),
    badge: entry.segmentCount > 1 ? `×${entry.segmentCount}` : undefined,
    // an estimated part carries the estimate mark in its value
    valueText: formatTokenFigure(entry.tokenCount, { isEstimate: entry.isEstimate, locale: getUiLocale() }),
  }));
  const openEntry = (key: string) => {
    const entry = entries.find((candidate) => candidate.key === key);
    if (!entry) return;
    setOpenDetail({ title: entry.segmentCount > 1 ? `${entryLabelOf(entry)} ×${entry.segmentCount}` : entryLabelOf(entry), segments: buildAgentContextEntrySegmentViews(entry) });
  };

  if (query.isLoading) {
    return (
      <div data-slot="context-composition" className={cn("space-y-2", className)}>
        <Skeleton className="h-5 w-full rounded-md" />
        <Skeleton className="h-4 w-2/3" />
      </div>
    );
  }
  if (query.isError) {
    return (
      <StatusCallout
        size="compact"
        tone="destructive"
        className={className}
        title={t("The context composition could not be loaded.")}
        description={normalizeDddError(query.error, "").message}
      />
    );
  }

  const isUnavailable = composition === null || composition.isUnavailable === true || summary.segmentCount === 0;
  return (
    <div data-slot="context-composition" className={cn("min-w-0 space-y-3", className)}>
      {threshold !== null && <CompactionThresholdBanner threshold={threshold} />}
      {isUnavailable ? (
        <p data-slot="context-composition-unavailable" className="text-sm text-muted-foreground">
          {t("No composition for this message: it made no model call (no request snapshot).")}
        </p>
      ) : (
        <>
          <ProportionBar
            aria-label={t("Context of this model call by segment, in tokens")}
            segments={barSegments}
            onSegmentSelect={openEntry}
          />
          <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
            <span data-slot="context-composition-summary">
              {t("{count, plural, one {# segment} other {# segments}}", { count: summary.segmentCount })} (
              {t("{count, plural, one {# raw message} other {# raw messages}}", { count: summary.messageSegmentCount })}) ·{" "}
              <TokenFigure value={summary.totalTokens} isEstimate={summary.isEstimate} suffix={t("tokens")} className="text-foreground" />
            </span>
            {composition?.isReconstructed === true && (
              <Badge
                variant="warning"
                data-slot="context-composition-origin"
                title={t("Rebuilt from the stored messages and the current prompt, skills and memory. It may differ from what was sent if those changed since.")}
              >
                {t("Reconstructed", { context: "agent-context" })}
              </Badge>
            )}
            {composition?.isReconstructed === false && (
              <Badge variant="success" data-slot="context-composition-origin" title={t("The breakdown of the request as it was sent to the model.")}>
                {t("As sent", { context: "agent-context" })}
              </Badge>
            )}
            <button
              type="button"
              data-slot="context-composition-whole"
              onClick={() => setOpenDetail({ title: t("Whole context of this model call"), segments: buildAgentContextSegmentViews(composition, entries) })}
              className="ml-auto inline-flex items-center gap-1 rounded-sm font-medium text-primary-emphasis underline-offset-2 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
            >
              <Maximize2 aria-hidden className="size-3.5" />
              {t("View whole context")}
            </button>
          </div>
        </>
      )}
      <DetailModal
        open={openDetail !== null}
        onOpenChange={(isOpen) => {
          if (!isOpen) setOpenDetail(null);
        }}
        title={openDetail?.title ?? ""}
        description={
          openDetail && openDetail.segments.length > 1
            ? t("{count, plural, one {# segment} other {# segments}}", { count: openDetail.segments.length })
            : undefined
        }
        copyText={() => agentContextSegmentViewsToText(openDetail?.segments ?? [])}
      >
        {(view) => <ContextSegmentList segments={openDetail?.segments ?? []} view={view} renderMarkdown={renderMarkdown} />}
      </DetailModal>
    </div>
  );
};
