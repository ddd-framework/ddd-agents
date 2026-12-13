import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { ConversationOptimisationGoal } from "../../contract/conversation";
import type { AgentChatStartOptimisationGoalsSource } from "../controller/AgentChatController";

export interface UseStartOptimisationGoalsOptions {
  /**
   * The shown conversation; null while the chat is empty. Every change resets the choice to the host's default: the
   * start (null → the new id) and a new conversation (an id → null) alike. A "new conversation" from an empty chat
   * (null → null) changes nothing here: the host calls `resetGoals()` there itself.
   */
  conversationId: number | null;
}

export interface StartOptimisationGoalsState {
  /**
   * The goals chosen for the next start, the first the most important; null = the host's default. A start that took
   * them keeps them shown while it runs, until the conversation id changes.
   */
  chosenGoals: ConversationOptimisationGoal[] | null;
  /** Chooses the goals of the next start; [] = back to the host's default. */
  chooseGoals: (goals: ConversationOptimisationGoal[]) => void;
  /**
   * Back to the host's default. A host calls it on its own "new conversation" when the id does not change (an empty
   * chat, null → null), which resets nothing by itself.
   */
  resetGoals: () => void;
  /** The source `AgentChat` / `AgentChatController` read when the first send starts the conversation (stable); a read takes the choice. */
  startOptimisationGoalsSource: AgentChatStartOptimisationGoalsSource;
}

/**
 * The optimisation goals before a conversation exists: holds the choice for ONE start and feeds it to the chat as
 * `startOptimisationGoalsSource`, so the first answer already runs under it. The start that reads the choice takes it:
 * the goals stay shown while the start runs, a second start does not read them again, a failed start gives them back
 * (`reportStartFailed`) and the conversation id the start brings resets the choice to the default. Once the
 * conversation exists its goals are {@link useConversationOptimisationGoals}'s, seeded at once from the start's answer.
 * A "new conversation" from an empty chat (the id stays null) resets nothing by itself: the host calls `resetGoals()`.
 * The server ignores the goals of an account without the right and answers the goals that apply
 * (`StartedConversation.optimisationGoals`). Draws nothing: a host renders the choice with
 * `AgentOptimisationGoalsPicker` or its own control.
 */
export const useStartOptimisationGoals = (options: UseStartOptimisationGoalsOptions): StartOptimisationGoalsState => {
  const { conversationId } = options;
  // what the chip shows: the choice, also while a start that took it runs
  const [chosenGoals, setChosenGoals] = useState<ConversationOptimisationGoal[] | null>(null);
  // the choice the next start reads (null once a start took it); written only with the shown choice or by a start
  const goalsForNextStartRef = useRef<ConversationOptimisationGoal[] | null>(null);
  // the goals a running start took: given back when it fails
  const goalsOfRunningStartRef = useRef<ConversationOptimisationGoal[] | null>(null);

  const isFirstRenderRef = useRef(true);
  useEffect(() => {
    if (isFirstRenderRef.current) {
      isFirstRenderRef.current = false;
      return;
    }
    goalsForNextStartRef.current = null;
    goalsOfRunningStartRef.current = null;
    setChosenGoals(null);
  }, [conversationId]);

  const chooseGoals = useCallback((goals: ConversationOptimisationGoal[]) => {
    const nextGoals = goals.length === 0 ? null : [...goals];
    goalsForNextStartRef.current = nextGoals;
    goalsOfRunningStartRef.current = null;
    setChosenGoals(nextGoals);
  }, []);
  const resetGoals = useCallback(() => {
    goalsForNextStartRef.current = null;
    goalsOfRunningStartRef.current = null;
    setChosenGoals(null);
  }, []);
  const startOptimisationGoalsSource = useMemo<AgentChatStartOptimisationGoalsSource>(
    () => ({
      readOptimisationGoalsForStart: () => {
        // the choice is for ONE start: the start that reads it takes it; it stays shown until the start's id arrives
        const goalsOfStart = goalsForNextStartRef.current;
        if (goalsOfStart === null) return undefined;
        goalsForNextStartRef.current = null;
        goalsOfRunningStartRef.current = goalsOfStart;
        return [...goalsOfStart];
      },
      reportStartFailed: () => {
        // no conversation was opened: the next send runs on the goals the owner sees, not on the default
        const goalsOfFailedStart = goalsOfRunningStartRef.current;
        goalsOfRunningStartRef.current = null;
        if (goalsOfFailedStart === null || goalsForNextStartRef.current !== null) return;
        goalsForNextStartRef.current = goalsOfFailedStart;
        setChosenGoals(goalsOfFailedStart);
      },
    }),
    [],
  );

  return { chosenGoals, chooseGoals, resetGoals, startOptimisationGoalsSource };
};
