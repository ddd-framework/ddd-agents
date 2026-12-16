import type { ConversationStepConfirmation, ConversationStepConfirmationStatus } from "../../../contract/conversation";
import { Text } from "../../../provider/components";

/** The channel of a step the owner's typed message in the chat confirmed (`AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED`). */
export const STEP_CONFIRMATION_CHANNEL_TYPED = "TYPED";

/** The states of a step that was confirmed: it runs, ran or failed when it ran. */
const CONFIRMED_STATUSES: ReadonlySet<ConversationStepConfirmationStatus> = new Set(["RUNNING", "EXECUTED", "FAILED"]);

/** Whether the step was confirmed by the owner's typed message in the chat (not by its button). */
export const isStepConfirmedInChat = (stepConfirmation: ConversationStepConfirmation | null, shownStatus: ConversationStepConfirmationStatus | null): boolean =>
  stepConfirmation !== null &&
  stepConfirmation.confirmationChannel === STEP_CONFIRMATION_CHANNEL_TYPED &&
  shownStatus !== null &&
  CONFIRMED_STATUSES.has(shownStatus);

/**
 * The quiet line of a stored step the owner confirmed by writing in the chat instead of clicking its button; nothing
 * for a clicked or waiting step.
 */
export const StepConfirmedInChatLine = ({
  stepConfirmation,
  shownStatus,
  testId,
}: {
  stepConfirmation: ConversationStepConfirmation | null;
  shownStatus: ConversationStepConfirmationStatus | null;
  testId: string;
}) =>
  isStepConfirmedInChat(stepConfirmation, shownStatus) ? (
    <Text role="caption" color="var(--agents-fg-light)" testId={`${testId}-confirmed-in-chat`}>
      Confirmed by your message in the chat
    </Text>
  ) : null;
