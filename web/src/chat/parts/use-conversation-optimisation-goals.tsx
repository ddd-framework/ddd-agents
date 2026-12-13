import { useCallback, useEffect, useRef, useState } from "react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type { ConversationOptimisationGoal, ConversationOptimisationGoals } from "../../contract/conversation";

export interface UseConversationOptimisationGoalsOptions {
  /** The shown conversation; null: nothing is read (a new conversation runs under the host's default). */
  conversationId: number | null;
  /** The conversation client; default the one of the chat around (`AgentsProvider`, `AgentChat`). */
  client?: AgentsConversationClient | null;
}

export interface ConversationOptimisationGoalsState {
  /** The client offers the goals routes (`hasOptimisationGoalsRoute`). Without them a host shows no goals control. */
  isAvailable: boolean;
  /** The goals of the shown conversation as last read or stored; null before the first read and without a conversation. */
  optimisationGoals: ConversationOptimisationGoals | null;
  /** A read or a change is under way. */
  isLoading: boolean;
  /** The last read or change failed (a 403 of an account without the right included). */
  hasFailed: boolean;
  /** Stores the goals of the shown conversation (the first the most important; [] = the host's default). Undefined unless a change is possible now. */
  changeGoals?: (goals: ConversationOptimisationGoal[]) => Promise<void>;
}

/**
 * The optimisation goals of the shown conversation, beside the model picker: reads them with
 * `getConversationOptimisationGoals` and offers `changeGoals` when the caller may change them (`mayChange`, the account
 * right `setOptimisationGoals`). Draws nothing: a host renders them with {@link AgentOptimisationGoalsPicker} or its own control.
 */
export const useConversationOptimisationGoals = (options: UseConversationOptimisationGoalsOptions): ConversationOptimisationGoalsState => {
  const contextClient = useOptionalAgentsConversationClient();
  const client = options.client ?? contextClient;
  const { conversationId } = options;
  const getConversationOptimisationGoals = client?.getConversationOptimisationGoals;
  const changeConversationOptimisationGoals = client?.changeConversationOptimisationGoals;
  const [optimisationGoals, setOptimisationGoals] = useState<ConversationOptimisationGoals | null>(null);
  const [isLoading, setLoading] = useState(false);
  const [hasFailed, setFailed] = useState(false);
  // the conversation shown now: a change's answer that arrives after a switch belongs to another conversation
  const shownConversationIdRef = useRef<number | null>(conversationId);
  shownConversationIdRef.current = conversationId;

  useEffect(() => {
    setOptimisationGoals(null);
    setFailed(false);
    // a change still running for the conversation shown before no longer counts as loading
    setLoading(false);
    if (conversationId === null || !getConversationOptimisationGoals) return;
    let isCurrent = true;
    setLoading(true);
    getConversationOptimisationGoals(conversationId)
      .then((readGoals) => {
        if (isCurrent) setOptimisationGoals(readGoals);
      })
      .catch(() => {
        if (isCurrent) setFailed(true);
      })
      .finally(() => {
        if (isCurrent) setLoading(false);
      });
    return () => {
      isCurrent = false;
    };
  }, [conversationId, getConversationOptimisationGoals]);

  const changeGoals = useCallback(
    async (goals: ConversationOptimisationGoal[]) => {
      if (conversationId === null || !changeConversationOptimisationGoals) return;
      const isStillShown = () => shownConversationIdRef.current === conversationId;
      setLoading(true);
      setFailed(false);
      try {
        const storedGoals = await changeConversationOptimisationGoals(conversationId, goals);
        if (isStillShown()) setOptimisationGoals(storedGoals);
      } catch {
        if (isStillShown()) setFailed(true);
      } finally {
        if (isStillShown()) setLoading(false);
      }
    },
    [conversationId, changeConversationOptimisationGoals],
  );

  return {
    isAvailable: getConversationOptimisationGoals !== undefined,
    optimisationGoals,
    isLoading,
    hasFailed,
    changeGoals: optimisationGoals?.mayChange === true && changeConversationOptimisationGoals !== undefined ? changeGoals : undefined,
  };
};
