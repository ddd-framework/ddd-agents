import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge, cn, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { Maximize2 } from "lucide-react";
import { type ReactNode, useMemo, useState } from "react";
import { DetailModal } from "../blocks/DetailModal";
import { formatTokenFigure } from "../blocks/token-figure";
import { TokenFigure } from "../blocks/TokenFigure";
import type { AgentInspectContextApi } from "../context/agent-inspect-context-api";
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
import { ContextSegmentList } from "../context/ContextSegmentList";

export interface RequestCompositionRowsProps {
  api: AgentInspectContextApi;
  conversationId: number | string;
  messageId: number | string;
  renderMarkdown?: (source: string) => ReactNode;
}

/** What the detail modal shows: the segments, and the title above them. */
interface OpenDetail {
  title: string;
  segments: AgentContextSegmentView[];
}

/**
 * The composition of one sent request as rows, in the order of the request: the segment (role groups of the message tail
 * with their count), a meter of its share and its tokens. A row opens the texts of its segments; the line below sums
 * the segments, says whether the breakdown was rebuilt and opens the whole context.
 */
export const RequestCompositionRows = ({ api, conversationId, messageId, renderMarkdown }: RequestCompositionRowsProps) => {
  const { t } = useTranslate();
  const query = api.useContextCompositionQuery({ conversationId, messageId });
  const [openDetail, setOpenDetail] = useState<OpenDetail | null>(null);
  const composition = useMemo(() => agentContextCompositionOf(query.data), [query.data]);
  const entries = useMemo(() => buildAgentContextCompositionEntries(composition), [composition]);
  const summary = useMemo(() => summarizeAgentContextComposition(composition), [composition]);
  const locale = getUiLocale();

  const labelOf = (entry: AgentContextCompositionEntry): string => translateAgentContextEntryLabel(entry, t);

  if (query.isLoading) {
    return (
      <div className="space-y-2">
        {[0, 1, 2, 3].map((row) => (
          <Skeleton key={row} className="h-6 w-full" />
        ))}
      </div>
    );
  }
  if (query.isError) {
    return (
      <StatusCallout
        size="compact"
        tone="destructive"
        title={t("The context composition could not be loaded.")}
        description={normalizeDddError(query.error, "").message}
      />
    );
  }
  if (composition === null || composition.isUnavailable === true || summary.segmentCount === 0) {
    return <p className="text-sm text-muted-foreground">{t("No composition for this message: it made no model call (no request snapshot).")}</p>;
  }

  const total = Math.max(summary.totalTokens, 1);
  return (
    <div className="min-w-0" data-testid="agent-request-composition-rows">
      <ul className="divide-y divide-border border-y border-border">
        {entries.map((entry) => {
          const share = (entry.tokenCount / total) * 100;
          const label = labelOf(entry);
          return (
            <li key={entry.key}>
              <button
                type="button"
                onClick={() =>
                  setOpenDetail({ title: entry.segmentCount > 1 ? `${label} ×${entry.segmentCount}` : label, segments: buildAgentContextEntrySegmentViews(entry) })
                }
                className="flex w-full items-center gap-3 py-2 text-left text-sm outline-none hover:bg-tint focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
              >
                <span className="min-w-0 flex-1 truncate" title={label}>
                  {label}
                  {entry.segmentCount > 1 ? <span className="ml-1 text-muted-foreground">×{entry.segmentCount}</span> : null}
                </span>
                <span aria-hidden className="h-1.5 w-40 shrink-0 overflow-hidden rounded-full bg-muted">
                  <span className={cn("block h-full rounded-full", entry.colorClassName)} style={{ width: `${Math.max(share, 1)}%` }} />
                </span>
                <span className="w-24 shrink-0 text-right font-mono text-xs tabular-nums">
                  {formatTokenFigure(entry.tokenCount, { isEstimate: entry.isEstimate, locale })}
                  <span className="ml-1 text-muted-foreground">{share < 1 ? "<1" : formatUiNumber(Math.round(share))} %</span>
                </span>
              </button>
            </li>
          );
        })}
      </ul>
      <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
        <span>
          {t("{count, plural, one {# segment} other {# segments}}", { count: summary.segmentCount })} ·{" "}
          <TokenFigure value={summary.totalTokens} isEstimate={summary.isEstimate} suffix={t("tokens")} className="text-foreground" />
        </span>
        {composition.isReconstructed === true ? (
          <Badge
            variant="warning"
            title={t("Rebuilt from the stored messages and the current prompt, skills and memory. It may differ from what was sent if those changed since.")}
          >
            {t("Reconstructed", { context: "agent-context" })}
          </Badge>
        ) : null}
        <button
          type="button"
          onClick={() => setOpenDetail({ title: t("Whole context of this model call"), segments: buildAgentContextSegmentViews(composition, entries) })}
          className="ml-auto inline-flex items-center gap-1 rounded-sm font-medium text-primary-emphasis underline-offset-2 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
        >
          <Maximize2 aria-hidden className="size-3.5" />
          {t("View whole context")}
        </button>
      </div>
      <DetailModal
        open={openDetail !== null}
        onOpenChange={(isOpen) => {
          if (!isOpen) setOpenDetail(null);
        }}
        title={openDetail?.title ?? ""}
        description={
          openDetail && openDetail.segments.length > 1 ? t("{count, plural, one {# segment} other {# segments}}", { count: openDetail.segments.length }) : undefined
        }
        copyText={() => agentContextSegmentViewsToText(openDetail?.segments ?? [])}
      >
        {(view) => <ContextSegmentList segments={openDetail?.segments ?? []} view={view} renderMarkdown={renderMarkdown} />}
      </DetailModal>
    </div>
  );
};
