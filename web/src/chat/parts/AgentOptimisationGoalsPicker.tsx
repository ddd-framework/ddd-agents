import type { ButtonHTMLAttributes, ReactNode } from "react";
import { CONVERSATION_OPTIMISATION_GOALS, type ConversationOptimisationGoal } from "../../contract/conversation";
import { translateText } from "../../provider/environment";

export interface AgentOptimisationGoalsPickerProps {
  /** The goals chosen now, the first the most important. */
  goals: ConversationOptimisationGoal[];
  /** The goals offered; default every goal. */
  availableGoals?: readonly ConversationOptimisationGoal[];
  /** The new goals after a click: a chosen goal is removed, another is appended as the least important. */
  onGoalsChange: (goals: ConversationOptimisationGoal[]) => void;
  /** No change possible now (no right, a change under way): the buttons are disabled. Default false. */
  isDisabled?: boolean;
  /** The label of each goal; default the package texts "Cost", "Quality", "Speed". */
  renderGoalLabel?: (goal: ConversationOptimisationGoal) => ReactNode;
  /** The class of the group; the package sets none. */
  className?: string;
  /** The class of each button; the package sets none. */
  buttonClassName?: string;
  /**
   * More attributes of each button (data attributes, `title`, a `tabIndex`); the picker's own (`type`, `aria-pressed`,
   * `data-goal`, `data-rank`, `disabled`, `onClick`) win.
   */
  buttonProps?: ButtonHTMLAttributes<HTMLButtonElement> & { [dataAttribute: `data-${string}`]: string | undefined };
  /** The buttons are rows of an {@link AgentSheet} (`data-agents-sheet-row`): the sheet's arrow keys move through them. Default false. */
  isSheetRow?: boolean;
}

/** The package text of a goal ("Cost", "Quality", "Speed"). */
export const formatAgentOptimisationGoalLabel = (goal: ConversationOptimisationGoal): string =>
  goal === "COST" ? translateText("Cost") : goal === "QUALITY" ? translateText("Quality") : translateText("Speed");

/** The goals after a click on `goal`: a chosen goal is removed, another is appended as the least important. */
export const toggleAgentOptimisationGoal = (
  goals: readonly ConversationOptimisationGoal[],
  goal: ConversationOptimisationGoal,
): ConversationOptimisationGoal[] => (goals.includes(goal) ? goals.filter((chosenGoal) => chosenGoal !== goal) : [...goals, goal]);

/**
 * An unstyled primitive for the optimisation goals of a conversation: one toggle button per goal, `aria-pressed` and
 * `data-rank` (1 = the most important) on the chosen ones, no package styles. The package mounts it nowhere: a host
 * places it (beside its model picker, styled by `className`, `buttonClassName` and the data attributes) and feeds it from
 * {@link useConversationOptimisationGoals}.
 */
export const AgentOptimisationGoalsPicker = (props: AgentOptimisationGoalsPickerProps) => {
  const { goals, availableGoals = CONVERSATION_OPTIMISATION_GOALS, onGoalsChange, isDisabled = false, renderGoalLabel = formatAgentOptimisationGoalLabel } = props;
  return (
    <div role="group" aria-label={translateText("Optimise for")} className={props.className} data-agent-optimisation-goals="">
      {availableGoals.map((goal) => {
        const rank = goals.indexOf(goal) + 1;
        return (
          <button
            {...props.buttonProps}
            key={goal}
            type="button"
            className={props.buttonClassName ?? props.buttonProps?.className}
            data-agents-sheet-row={props.isSheetRow ? "" : props.buttonProps?.["data-agents-sheet-row"]}
            aria-pressed={rank > 0}
            data-goal={goal}
            data-rank={rank > 0 ? rank : undefined}
            disabled={isDisabled}
            onClick={() => onGoalsChange(toggleAgentOptimisationGoal(goals, goal))}
          >
            {renderGoalLabel(goal)}
          </button>
        );
      })}
    </div>
  );
};
