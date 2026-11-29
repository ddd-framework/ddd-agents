import { assistantMessageHasRenderableMarkdown } from "../assistant-message-has-renderable-markdown";
import type { ChatMessage } from "../chat-message";
import { SIGNAL_SOURCES_THAT_OWE_NO_WORK } from "../last-wire-message-is-unanswered-user-message";

/**
 * Whether a message can start a turn of the agent: the owner's own message, or a signal that owes work (a widget
 * click, a nudge). Tool-result reports, bookkeeping rows (ERROR, CHECKPOINT) and the signals that owe no work never
 * start one. Which of these messages did start a turn is the server's word (its trace names the message of each
 * turn); the chat offers the per-turn slot after each of them.
 */
export const isTurnInitiatorMessage = (message: ChatMessage): boolean => {
  if (message.messageType === "ERROR" || message.messageType === "CHECKPOINT" || message.messageType === "TOOL_MESSAGE") {
    return false;
  }
  if (message.messageType === "SIGNAL") return !SIGNAL_SOURCES_THAT_OWE_NO_WORK.includes(message.signalSource ?? "");
  if (message.role !== "USER") return false;
  if (message.messageType === "TOOL_CALL") return false;
  return !(message.message ?? "").startsWith("/toolresult ");
};

/** The agent's answer to the owner: an assistant text the chat shows. */
const isAssistantAnswer = (message: ChatMessage): boolean =>
  message.role === "ASSISTANT" &&
  (message.messageType === "TEXT" || message.messageType == null) &&
  assistantMessageHasRenderableMarkdown(message.message);

export interface TurnsInFlight {
  /** The message that started the turn in flight; null when none runs or it is not known yet. */
  liveTurnMessageId: number | null;
  /** The owner's messages sent while that turn ran, still unanswered: the agent reads them after the current step. */
  queuedMessages: ChatMessage[];
}

const NO_TURN_IN_FLIGHT: TurnsInFlight = { liveTurnMessageId: null, queuedMessages: [] };

/**
 * The turn in flight and the owner's messages queued behind it, from the loaded messages. The messages that can start
 * a turn and stand after the agent's newest answer are the candidates: the one the activity read named
 * (`namedTurnMessageId`), else the oldest of them, started the turn in flight; every owner message after it waits.
 * Nothing is in flight while no turn runs.
 */
export const findTurnsInFlight = (
  messages: ChatMessage[] | null,
  isTurnRunning: boolean,
  namedTurnMessageId: number | null,
): TurnsInFlight => {
  if (!isTurnRunning || !messages?.length) return NO_TURN_IN_FLIGHT;
  let firstIndexAfterNewestAnswer = 0;
  for (let index = messages.length - 1; index >= 0; index -= 1) {
    if (isAssistantAnswer(messages[index])) {
      firstIndexAfterNewestAnswer = index + 1;
      break;
    }
  }
  const candidates = messages.slice(firstIndexAfterNewestAnswer).filter(isTurnInitiatorMessage);
  if (candidates.length === 0 && namedTurnMessageId === null) {
    // A turn runs, yet every message that can start one stands before the newest answer: an answer in parts (the agent
    // wrote a line and works on, a nudge of the loop follows), or the turn the server started for an owner message
    // that arrived during the previous turn (it stands above that turn's answer). Until the activity read names the
    // turn (one read window), the newest such message holds it, so the run's status line never drops out in between.
    const newestInitiator = messages.slice(0, firstIndexAfterNewestAnswer).filter(isTurnInitiatorMessage).at(-1);
    return { liveTurnMessageId: typeof newestInitiator?.id === "number" ? newestInitiator.id : null, queuedMessages: [] };
  }
  const namedPosition =
    namedTurnMessageId === null ? -1 : candidates.findIndex((candidate) => candidate.id === namedTurnMessageId);
  // A turn the activity read named but whose message stands before the newest answer (an answer in parts): every
  // candidate after that answer waits behind it.
  const isNamedBeforeCandidates = namedTurnMessageId !== null && namedPosition === -1;
  const livePosition = isNamedBeforeCandidates ? -1 : Math.max(namedPosition, 0);
  const liveCandidate = isNamedBeforeCandidates ? undefined : candidates[livePosition];
  const liveTurnMessageId = isNamedBeforeCandidates ? namedTurnMessageId : typeof liveCandidate?.id === "number" ? liveCandidate.id : null;
  return {
    liveTurnMessageId,
    // Only the owner's own words show as queued; a signal behind the running turn has no bubble.
    queuedMessages: candidates.slice(livePosition + 1).filter((candidate) => candidate.role === "USER" && candidate.messageType !== "SIGNAL"),
  };
};
