import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { ConversationOptimisationGoal } from "../../contract/conversation";
import type { AgentChatStartOptimisationGoalsSource } from "../controller/AgentChatController";

export interface UseStartOptimisationGoalsOptions {
  /**
   * The shown conversation; null while the chat is empty. Every change resets the choice to the host's default: the
   * start (null → the new id) and a new conversation (an id → null) alike.
   */
  conversationId: number | null;
}

export interface StartOptimisationGoalsState {
  /** The goals chosen for the next start, the first the most important; null = the host's default. */
  chosenGoals: ConversationOptimisationGoal[] | null;
  /** Chooses the goals of the next start; [] = back to the host's default. */
  chooseGoals: (goals: ConversationOptimisationGoal[]) => void;
  /** Back to the host's default (what a host calls on its own "new conversation" when the id does not change). */
  resetGoals: () => void;
  /** The source `AgentChat` / `AgentChatController` read when the first send starts the conversation (stable); a read takes the choice. */
  startOptimisationGoalsSource: AgentChatStartOptimisationGoalsSource;
}

/**
 * The optimisation goals before a conversation exists: holds the choice for ONE start and feeds it to the chat as
 * `startOptimisationGoalsSource`, so the first answer already runs under it. The start that reads the choice takes it
 * (the next start runs on the host's default unless chosen again; a start that then fails needs a new choice), and it
 * goes back to the default when the shown conversation changes (a new conversation). Once the conversation exists its goals
 * are {@link useConversationOptimisationGoals}'s. The server ignores the goals of an account without the right and
 * answers the goals that apply (`StartedConversation.optimisationGoals`). Draws nothing: a host renders the choice with
 * `AgentOptimisationGoalsPicker` or its own control.
 */
export const useStartOptimisationGoals = (options: UseStartOptimisationGoalsOptions): StartOptimisationGoalsState => {
  const { conversationId } = options;
  const [chosenGoals, setChosenGoals] = useState<ConversationOptimisationGoal[] | null>(null);
  // read at send time: the source stays one object while the choice changes
  const chosenGoalsRef = useRef<ConversationOptimisationGoal[] | null>(null);
  chosenGoalsRef.current = chosenGoals;

  const isFirstRenderRef = useRef(true);
  useEffect(() => {
    if (isFirstRenderRef.current) {
      isFirstRenderRef.current = false;
      return;
    }
    chosenGoalsRef.current = null;
    setChosenGoals(null);
  }, [conversationId]);

  const chooseGoals = useCallback((goals: ConversationOptimisationGoal[]) => {
    const nextGoals = goals.length === 0 ? null : [...goals];
    chosenGoalsRef.current = nextGoals;
    setChosenGoals(nextGoals);
  }, []);
  const resetGoals = useCallback(() => {
    chosenGoalsRef.current = null;
    setChosenGoals(null);
  }, []);
  const startOptimisationGoalsSource = useMemo<AgentChatStartOptimisationGoalsSource>(
    () => ({
      readOptimisationGoalsForStart: () => {
        // the choice is for ONE start: the start that reads it takes it, the next start runs on the default again
        const goalsOfStart = chosenGoalsRef.current;
        if (goalsOfStart === null) return undefined;
        chosenGoalsRef.current = null;
        setChosenGoals(null);
        return [...goalsOfStart];
      },
    }),
    [],
  );

  return { chosenGoals, chooseGoals, resetGoals, startOptimisationGoalsSource };
};
