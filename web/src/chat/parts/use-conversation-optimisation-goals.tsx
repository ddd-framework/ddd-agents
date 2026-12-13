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
  /**
   * Stores the goals of the shown conversation (the first the most important; [] = the host's default). The chosen goals
   * are shown at once; a failed change shows the stored goals again and rejects (`hasFailed` true). Changes in a row run
   * one after the other. Undefined unless a change is possible now.
   */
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

  // the goals the server confirmed last (the roll-back target), the chain the changes run in, the changes not answered yet
  const confirmedGoalsRef = useRef<ConversationOptimisationGoals | null>(null);
  const changeChainRef = useRef<Promise<void>>(Promise.resolve());
  const pendingChangeCountRef = useRef(0);
  useEffect(() => {
    confirmedGoalsRef.current = optimisationGoals !== null && pendingChangeCountRef.current === 0 ? optimisationGoals : confirmedGoalsRef.current;
  }, [optimisationGoals]);
  useEffect(() => {
    // another conversation: its own chain, nothing to roll back to
    confirmedGoalsRef.current = null;
    changeChainRef.current = Promise.resolve();
    pendingChangeCountRef.current = 0;
  }, [conversationId]);

  const changeGoals = useCallback(
    (goals: ConversationOptimisationGoal[]): Promise<void> => {
      if (conversationId === null || !changeConversationOptimisationGoals) return Promise.resolve();
      const isStillShown = () => shownConversationIdRef.current === conversationId;
      // shown at once: the goals chosen, until the answer
      setOptimisationGoals((shownGoals) => (shownGoals === null ? shownGoals : { ...shownGoals, goals: [...goals], conversationGoals: [...goals] }));
      setLoading(true);
      setFailed(false);
      const isFirstPendingChange = pendingChangeCountRef.current === 0;
      pendingChangeCountRef.current += 1;
      const runChange = async () => {
      try {
        const storedGoals = await changeConversationOptimisationGoals(conversationId, goals);
        if (!isStillShown()) return;
        confirmedGoalsRef.current = storedGoals;
        // a later change still waiting keeps its own goals shown
        if (pendingChangeCountRef.current === 1) setOptimisationGoals(storedGoals);
      } catch (changeError) {
        if (isStillShown()) {
          setFailed(true);
          // back to what the server holds, unless a later change is still waiting
          if (pendingChangeCountRef.current === 1 && confirmedGoalsRef.current !== null) setOptimisationGoals(confirmedGoalsRef.current);
        }
        throw changeError;
      } finally {
        if (isStillShown()) {
          pendingChangeCountRef.current -= 1;
          if (pendingChangeCountRef.current === 0) setLoading(false);
        }
      }
      };
      // one change after the other: the server stores them in the order they were made (the first starts at once)
      const change = isFirstPendingChange ? runChange() : changeChainRef.current.catch(() => undefined).then(runChange);
      changeChainRef.current = change;
      return change;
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
