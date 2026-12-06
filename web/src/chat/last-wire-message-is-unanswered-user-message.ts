import { getFurtherSignalSourcesThatOweNoWork } from "../provider/environment";
import type { ChatMessage } from "./chat-message";

/** The phone call's started / ended markers — the call marker chip, structural context, never owed work. */
export const PHONE_CALL_LIFECYCLE_SIGNAL_SOURCES: readonly string[] = ["PHONE_CALL_STARTED", "PHONE_CALL_ENDED"];
/** The loop dropped a repeat of an already delivered text — bookkeeping behind the agent's answer, never owed work. */
const REPEATED_TEXT_SUPPRESSED_SIGNAL_SOURCE = "REPEATED_TEXT_SUPPRESSED";
/** The platform wrote a widget on its own (e.g. a follow-up question under the final text) — a notice, never owed work. */
const PLATFORM_WIDGET_EMITTED_SIGNAL_SOURCE = "PLATFORM_WIDGET_EMITTED";
/** The frontend's render report of a message's widgets — context for the next turn, never owed work. */
const FRONTEND_WIDGET_RENDER_REPORT_SIGNAL_SOURCE = "FRONTEND_WIDGET_RENDER_REPORT";
/**
 * The marker of the final text of a turn the owner stopped — it sits on an assistant TEXT row, never on a SIGNAL row,
 * and owes no work; listed because the backend registry answers `owesWork() === false` for it (the parity fixture).
 */
const TURN_STOPPED_BY_OWNER_SIGNAL_SOURCE = "TURN_STOPPED_BY_OWNER";
/**
 * The SIGNAL rows that owe no work — the backend's `owesWork() === false` on a SIGNAL row, pinned by
 * `signal-source-parity.json` (`_signal-source-parity.spec.ts`).
 */
export const SIGNAL_SOURCES_THAT_OWE_NO_WORK: readonly string[] = [
  ...PHONE_CALL_LIFECYCLE_SIGNAL_SOURCES,
  REPEATED_TEXT_SUPPRESSED_SIGNAL_SOURCE,
  PLATFORM_WIDGET_EMITTED_SIGNAL_SOURCE,
  FRONTEND_WIDGET_RENDER_REPORT_SIGNAL_SOURCE,
  TURN_STOPPED_BY_OWNER_SIGNAL_SOURCE,
];

/** The sources another package registered as owing no work (`registerSignalSourcesThatOweNoWork`) */
const registeredSignalSourcesThatOweNoWork = new Set<string>();

/**
 * Registers sources of a package beside this one whose SIGNAL rows owe no work (its backend registry answers
 * `owesWork() === false`), so a package registers its own once at import; an app lists its own in
 * `AgentsEnvironment.furtherSignalSourcesThatOweNoWork`.
 */
export const registerSignalSourcesThatOweNoWork = (...signalSources: string[]): void => {
  for (const signalSource of signalSources) {
    if (signalSource.trim() !== "") registeredSignalSourcesThatOweNoWork.add(signalSource);
  }
};

/** Whether a SIGNAL row of `signalSource` owes no work: the package's own, a registered one or the app's further ones. */
export const isSignalSourceThatOwesNoWork = (signalSource: string | undefined | null): boolean =>
  signalSource != null &&
  (SIGNAL_SOURCES_THAT_OWE_NO_WORK.includes(signalSource) ||
    registeredSignalSourcesThatOweNoWork.has(signalSource) ||
    getFurtherSignalSourcesThatOweNoWork().includes(signalSource));

/**
 * Whether the newest WIRE message is the customer's own, still unanswered — the backend's `hasUnansweredInboundMessage`
 * seen from the frontend, walked the same way: ERROR / CHECKPOINT rows are bookkeeping (never rendered, never an
 * answer); a TOOL_MESSAGE (a tool's own widget to the customer, stored role ASSISTANT) is NOT the agent's answer — a
 * customer question followed only by a tool's status widget stays owed; the phone-call lifecycle chips are structural
 * context, never owed work, and so is the platform's notice that it wrote a widget on its own; any other trailing SIGNAL (a widget click, a memory-conflict clarify) IS owed work, exactly
 * like a user message. Only then does a failed run have something to RETRY — the persisted
 * message is re-driven server-side instead of asking the customer to send it again. A walk that diverges from the
 * backend's shows the error card without the button while the backend would accept the retry — keep the two in step.
 *
 * The slice keeps `messages` ordered by `indexInConversation`; the sort here is belt-and-suspenders for a caller that
 * hands in an unordered page, not a fix for an upstream ordering defect.
 */
export const lastWireMessageIsUnansweredUserMessage = (messages: ChatMessage[] | null): boolean => {
  if (!messages?.length) {
    return false;
  }
  const sorted = [...messages].sort((a, b) => (a.indexInConversation ?? 0) - (b.indexInConversation ?? 0));
  for (let position = sorted.length - 1; position >= 0; position--) {
    const message = sorted[position];
    if (
      message.messageType === "ERROR" ||
      message.messageType === "CHECKPOINT" ||
      message.messageType === "TOOL_MESSAGE"
    ) {
      continue;
    }
    if (message.messageType === "SIGNAL") {
      if (isSignalSourceThatOwesNoWork(message.signalSource)) {
        continue;
      }
      return true;
    }
    return message.authorType === "USER";
  }
  return false;
};
