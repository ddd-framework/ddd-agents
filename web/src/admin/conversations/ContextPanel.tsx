import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Card, CardContent, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { useMemo } from "react";
import { readTraceMoment } from "../../chat/trace/trace-format";
import { wireElementsOf } from "../wire/admin-wire";
import { ContextCompositionPanel } from "../context/ContextCompositionPanel";
import { mapAgentInspectTrace } from "./agent-inspect-mappers";
import { CompactionNodeLine } from "./ConversationTurns";
import { useAgentInspectScope } from "./inspect-scope";
import { AGENT_INSPECT_TURN_PAGE_SIZE, newestAgentInspectModelCallMessageId } from "./turn-paging";

export interface ContextPanelProps {
  /** The page of turns the conversation tab reads first; the same number shares its answer. */
  turnPageSize?: number;
}

/**
 * The context of a conversation as it stands: what the newest model call was sent (the composition with the
 * compaction threshold) and the compaction nodes written so far, newest first.
 */
export const ContextPanel = ({ turnPageSize = AGENT_INSPECT_TURN_PAGE_SIZE }: ContextPanelProps) => {
  const { t } = useTranslate();
  const { api, conversationId, level, locale, renderMarkdown } = useAgentInspectScope();
  const traceQuery = api.useTraceQuery({ conversationId, detailLevel: level, limit: turnPageSize, includeTruncated: false });
  const nodesQuery = api.useCompactionNodesQuery({ conversationId });
  const newestMessageId = useMemo(() => (traceQuery.data ? newestAgentInspectModelCallMessageId(mapAgentInspectTrace(traceQuery.data).turns) : null), [traceQuery.data]);
  const nodes = useMemo(
    () =>
      wireElementsOf(nodesQuery.data?.compactionNodes).sort(
        (first, second) => (readTraceMoment(second.createdAt) ?? 0) - (readTraceMoment(first.createdAt) ?? 0) || (second.compactionNodeId ?? 0) - (first.compactionNodeId ?? 0),
      ),
    [nodesQuery.data],
  );

  return (
    <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]" data-testid="agent-context-panel">
      <Card className="gap-0 self-start py-0">
        <CardContent className="flex flex-col gap-3 px-5 py-4">
          <div>
            <h3 className="text-sm font-bold">{t("Context of the newest model call")}</h3>
            <p className="text-xs text-muted-foreground">{t("What the model was sent the last time it was asked, part by part.")}</p>
          </div>
          {traceQuery.isError ? (
            <StatusCallout size="compact" tone="destructive" title={normalizeDddError(traceQuery.error, t("The trace could not be loaded.")).message} />
          ) : traceQuery.data === undefined ? (
            <Skeleton className="h-40 w-full" />
          ) : newestMessageId === null ? (
            <p className="text-sm text-muted-foreground">{t("The conversation holds no model call yet.")}</p>
          ) : (
            <ContextCompositionPanel key={newestMessageId} api={api.context} conversationId={conversationId} messageId={newestMessageId} showCompactionThreshold renderMarkdown={renderMarkdown} />
          )}
        </CardContent>
      </Card>

      <Card className="gap-0 self-start py-0">
        <CardContent className="flex flex-col gap-3 px-5 py-4">
          <div>
            <h3 className="text-sm font-bold">{t("Compaction nodes")}</h3>
            <p className="text-xs text-muted-foreground">{t("Summaries that stand for older messages in the context, newest first.")}</p>
          </div>
          {nodesQuery.isError ? (
            <StatusCallout size="compact" tone="destructive" title={normalizeDddError(nodesQuery.error, t("The compaction nodes could not be loaded.")).message} />
          ) : nodesQuery.data === undefined ? (
            <Skeleton className="h-24 w-full" />
          ) : nodes.length === 0 ? (
            <p className="text-sm text-muted-foreground">{t("Nothing was compacted: the model still reads every message.")}</p>
          ) : (
            <ol className="flex flex-col gap-2" data-testid="agent-context-compaction-nodes">
              {nodes.map((node, position) => {
                const createdAt = readTraceMoment(node.createdAt);
                return (
                  <li key={node.compactionNodeId ?? position} className="flex flex-col gap-1">
                    {createdAt !== null ? (
                      <span className="text-xs text-muted-foreground tabular-nums">{new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short" }).format(createdAt)}</span>
                    ) : null}
                    <CompactionNodeLine node={node} />
                  </li>
                );
              })}
            </ol>
          )}
        </CardContent>
      </Card>
    </div>
  );
};
