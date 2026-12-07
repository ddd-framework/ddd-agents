import { useEffect, useState } from "react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import type { ConversationContextComposition } from "../../contract/conversation-trace";

/** How full the model's context was at the newest model call of the shown conversation. */
export interface LatestContextFill {
  /** The message whose model call the figures are of. */
  messageId: number;
  /** The share of the compaction threshold in use, 0–100. */
  percent: number;
  usedTokens: number | null;
  contextWindowTokens: number | null;
}

/** The fill of one composition; null when the server names no share. */
export const contextFillOfComposition = (messageId: number, composition: ConversationContextComposition): LatestContextFill | null =>
  composition.fillPercent === null
    ? null
    : { messageId, percent: composition.fillPercent, usedTokens: composition.totalTokens, contextWindowTokens: composition.contextWindowTokens };

/**
 * The context's fill at the newest model call, for the package's `ContextRing` in the composer: read with the client's
 * `getMessageContextComposition` (`AgentConversationTraceTrait`, a DEBUG read) once per message while `isEnabled` (the
 * debug gate, `resolveCanSeeAgentDebugParts`). The figure of the call before stays until the new one is in; a failed
 * read (no debug right, no stored call) or a client without the read leaves none.
 */
export const useLatestContextFill = (
  client: Pick<AgentsConversationClient, "getMessageContextComposition"> | null | undefined,
  conversationId: number | null,
  messageId: number | null,
  isEnabled: boolean,
): LatestContextFill | null => {
  const [fill, setFill] = useState<{ conversationId: number; fill: LatestContextFill | null } | null>(null);
  const readComposition = client?.getMessageContextComposition;
  useEffect(() => {
    if (!isEnabled || conversationId === null || messageId === null || !readComposition) return undefined;
    let isCurrent = true;
    readComposition(conversationId, messageId)
      .then((composition) => {
        if (isCurrent) setFill({ conversationId, fill: contextFillOfComposition(messageId, composition) });
      })
      .catch(() => {
        // the figure is an extra of the debug view: without it the ring is not shown
        if (isCurrent) setFill((previous) => (previous?.conversationId === conversationId ? previous : null));
      });
    return () => {
      isCurrent = false;
    };
  }, [readComposition, conversationId, messageId, isEnabled]);
  return isEnabled && fill !== null && fill.conversationId === conversationId ? fill.fill : null;
};
