import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type { ConversationTraceViewPolicy } from "../../contract/conversation-trace";
import { ContextRing } from "../trace/ContextRing";
import { resolveCanSeeAgentDebugParts } from "./agent-debug-parts";
import { useLatestContextFill } from "./use-latest-context-fill";

export interface AgentContextFillRingProps {
  conversationId: number | null;
  /** The message of the newest model call (the newest assistant message); null shows nothing. */
  messageId: number | null;
  /** The host's debug gate; default the rule of `traceViewPolicy` (the DEBUG level allowed). */
  canSeeAgentDebugParts?: boolean;
  /** The conversation's trace view policy (`AgentsConversation.traceViewPolicy`), for the default gate. */
  traceViewPolicy?: ConversationTraceViewPolicy | null;
  /** The conversation client; default the one of the chat around. */
  client?: AgentsConversationClient | null;
  /** Opens what fills the context (the host's `AgentContextDialog`); with it the ring is a button. */
  onOpenContext?: (messageId: number) => void;
  /** Edge length of the ring in px. Default 26. */
  size?: number;
  className?: string;
}

/**
 * The context ring of the composer: how full the model's context was at the newest model call, for a reader who may
 * see the agent's debug parts. Nothing is drawn without the gate, without a call or without a figure.
 */
export const AgentContextFillRing = (props: AgentContextFillRingProps) => {
  const { conversationId, messageId, canSeeAgentDebugParts, traceViewPolicy, onOpenContext, size, className } = props;
  const contextClient = useOptionalAgentsConversationClient();
  const client = props.client ?? contextClient;
  const isEnabled = resolveCanSeeAgentDebugParts(canSeeAgentDebugParts, traceViewPolicy);
  const fill = useLatestContextFill(client, conversationId, messageId, isEnabled);
  if (fill === null) return null;
  return (
    <ContextRing
      percent={fill.percent}
      usedTokens={fill.usedTokens}
      contextWindowTokens={fill.contextWindowTokens}
      size={size}
      className={className}
      onClick={onOpenContext ? () => onOpenContext(fill.messageId) : undefined}
    />
  );
};
