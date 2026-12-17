import { createContext } from "react";

/**
 * The signal sources whose rows tell that a stored step changed state on the server without a click on a mounted card:
 * `STEP_CONFIRMATION` (a click elsewhere, or the owner's typed agreement ran the step), `STEP_NOT_CONFIRMED_BY_MESSAGE`
 * (the owner's message did not run it; another card may have been answered meanwhile) and `STEP_CONFIRMATIONS_ENDED`
 * (the steps expired).
 */
export const STEP_STATE_SIGNAL_SOURCES: readonly string[] = ["STEP_CONFIRMATION", "STEP_NOT_CONFIRMED_BY_MESSAGE", "STEP_CONFIRMATIONS_ENDED"];

/** The parts of a chat message the refresh key reads. */
interface StepStateSignalCandidate {
  id?: number | string | null;
  messageType?: string | null;
  signalSource?: string | null;
}

/**
 * The key of the step-state signals among `messages`: the ids of every SIGNAL row of {@see STEP_STATE_SIGNAL_SOURCES},
 * in order ("" without one). It changes exactly when such a row arrives, so the mounted step cards read their step
 * again then. Pure.
 */
export const buildStepConfirmationRefreshKey = (messages: readonly StepStateSignalCandidate[] | null | undefined): string => {
  const signalIds: string[] = [];
  for (const message of messages ?? []) {
    if (message.messageType === "SIGNAL" && STEP_STATE_SIGNAL_SOURCES.includes(message.signalSource ?? "")) {
      signalIds.push(String(message.id ?? `pending-${signalIds.length}`));
    }
  }
  return signalIds.join(",");
};

/**
 * The refresh key of the step cards in reach ({@see buildStepConfirmationRefreshKey()}): the message list provides it,
 * every step card ({@see useStepConfirmation}) reads its step again when it changes while the step still waits or
 * runs. Outside a list the key stays "" and nothing is read again.
 */
export const StepConfirmationRefreshContext = createContext<string>("");
