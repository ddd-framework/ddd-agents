import { useState } from "react";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useIsReadOnlyTranscript } from "../../renderer/ConversationTranscriptReadOnlyContext";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import styles from "./trace-steps.module.scss";

/** A tool call of the turn that waits for the owner's approval. */
export interface ConsentRequestCardCall {
  /** The tool in words ("Create support directive"); the tool's name when there are none. */
  title: string;
  /** What the call would do, as the step narrated it. */
  line?: string | null;
}

export interface ConsentRequestCardProps {
  /** The conversation the turn belongs to: the card acts only inside the live chat of that conversation. */
  conversationId: number;
  /** The message that started the turn: once the owner wrote after it, the request is answered and the card goes. */
  turnMessageId: number;
  calls: ConsentRequestCardCall[];
  isCompact?: boolean;
}

/**
 * The card of a turn that ended on a tool call held for the owner's approval: what would run, and two buttons that
 * answer the agent's question in the owner's words, as an explicit yes to exactly the described step (the server's
 * consent check accepts nothing less) or a clear no. The agent reads the answer
 * like any reply; the call runs only after a yes. Outside the live chat (the analysis view), in a chat the reader may
 * only read and once the owner wrote after the turn, the card is not shown: the step's "waits for approval" badge
 * tells the story there.
 */
export const ConsentRequestCard = (props: ConsentRequestCardProps) => {
  const { conversationId, turnMessageId, calls, isCompact = false } = props;
  const widgetContext = useConversationWidgetContext();
  const [sentAnswer, setSentAnswer] = useState<"yes" | "no" | null>(null);
  // a reader who may only read answers nothing: the step's "waits for approval" badge tells the story
  const isReadOnlyTranscript = useIsReadOnlyTranscript();
  if (calls.length === 0 || widgetContext.conversationId !== conversationId || isReadOnlyTranscript) return null;
  const messages = widgetContext.messages ?? [];
  const turnPosition = messages.findIndex((message) => message.id === turnMessageId);
  const isAnswered = turnPosition >= 0 && messages.slice(turnPosition + 1).some((message) => message.role === "USER" && message.messageType !== "SIGNAL");
  if (isAnswered && sentAnswer === null) return null;

  const answer = (choice: "yes" | "no") => {
    if (sentAnswer !== null) return;
    setSentAnswer(choice);
    // The server's consent check takes only an explicit yes to exactly the step the agent described (checked live: this
    // wording in German passes, a bare "yes, go ahead" does not).
    void widgetContext.sendMessageToChat(
      choice === "yes"
        ? translateText("Yes, I explicitly approve this step, exactly as you described it.")
        : translateText("No, please don't run this step."),
    );
  };
  const heading =
    calls.length === 1
      ? translateText("Approve: %action%?", { action: calls[0].title })
      : translateText("Approve %count% actions?", { count: calls.length });

  return (
    <div className={classNames(styles.consentCard, isCompact && styles.consentCardCompact)} data-testid="trace-consent-request">
      <div className={styles.consentHead}>
        <Icon name="stepWaiting" pixelSize={14} />
        <span className={styles.consentTitle}>{heading}</span>
        <span className={classNames(styles.badge, styles.badgeWarning)}>{translateText("waits for you")}</span>
      </div>
      {calls.some((call) => call.line) ? (
        <ul className={styles.consentCalls}>
          {calls.map((call, position) => (
            // biome-ignore lint/suspicious/noArrayIndexKey: the calls of one turn keep their order
            <li key={position}>{calls.length > 1 ? <b>{call.title}: </b> : null}{call.line}</li>
          ))}
        </ul>
      ) : null}
      <div className={styles.consentActions}>
        <button type="button" className={styles.consentApprove} disabled={sentAnswer !== null} onClick={() => answer("yes")}>
          {translateText("Approve")}
        </button>
        <button type="button" className={styles.consentDecline} disabled={sentAnswer !== null} onClick={() => answer("no")}>
          {translateText("Don't run it")}
        </button>
        <span className={styles.consentNote}>
          {sentAnswer === null ? translateText("Runs only after your approval.") : translateText("Your answer was sent.")}
        </span>
      </div>
    </div>
  );
};
