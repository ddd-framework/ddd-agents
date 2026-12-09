import { type HTMLAttributes, type ReactNode, useMemo } from "react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { AgentsProvider } from "../../provider/AgentsProvider";
import { classNames } from "../../provider/class-names";
import { type ConversationWidgetCallbacks, StandaloneConversationWidgetProvider } from "../../renderer/ConversationWidgetCallbacksContext";
import { ConversationTranscriptReadOnlyContext } from "../../renderer/ConversationTranscriptReadOnlyContext";
import { ConversationMessageUser, type ConversationMessageUserTheme } from "../ConversationMessage/ConversationMessageUser/ConversationMessageUser";
import { ConversationMessageWidgets } from "../ConversationMessage/ConversationMessageWidgets/ConversationMessageWidgets";
import styles from "./ConversationTranscript.module.scss";
import { Text } from "../../provider/components";
import { escapePlainTextForText } from "../../provider/environment";
import { splitComposerWidgetFencesFromMessageText } from "../../renderer/composer-widget-fence";
import { ConversationMessageUserWidgets } from "../ConversationMessage/ConversationMessageUser/ConversationMessageUserWidgets";

export interface ConversationTranscriptScopeProps {
  /**
   * The reader's read-only client (`createReadOnlyConversationClient`): the widgets read through it (a step's stored
   * state, the change signal), never through the owner's routes.
   */
  client: AgentsConversationClient;
  /** The conversation the messages belong to (the widgets name it in their reads). */
  conversationId: number;
  /** The agent space of the conversation, for widgets that hydrate from it. */
  agentSpaceKey?: number;
  /** Attributes of the element around the messages, e.g. the selector of the host's mapping of the `--agents-*` colours. */
  frameAttributes?: Readonly<Record<string, string>>;
  className?: string;
  children: ReactNode;
}

/**
 * The frame of a read-only transcript: the agent chat's message rendering (markdown, the widget registry, picture tiles
 * with the file viewer, step confirmations) for a reader who only looks at a conversation — an admin's inspection or
 * the transcript of a chat connection. Inside it every widget is read-only: it shows its stored answer, no control
 * triggers anything; reading stays (open a picture, sort a table, download a file). The pictures come through the
 * host's `FilePreviewSource`, under the reader's own rights.
 */
export const ConversationTranscriptScope = ({ client, conversationId, agentSpaceKey, frameAttributes, className, children }: ConversationTranscriptScopeProps) => {
  const callbacks = useMemo<Partial<ConversationWidgetCallbacks>>(
    () => ({ conversationId, chatAgentSpaceKey: agentSpaceKey, hostHasCanvasSurface: false, isConversationClosed: false }),
    [conversationId, agentSpaceKey],
  );
  return (
    <AgentsProvider client={client}>
      <StandaloneConversationWidgetProvider callbacks={callbacks}>
        <ConversationTranscriptReadOnlyContext.Provider value>
          <div className={classNames(styles.scope, className)} data-testid="conversation-transcript" {...(frameAttributes as HTMLAttributes<HTMLDivElement>)}>
            {children}
          </div>
        </ConversationTranscriptReadOnlyContext.Provider>
      </StandaloneConversationWidgetProvider>
    </AgentsProvider>
  );
};

export type ConversationTranscriptMessageRole = "USER" | "ASSISTANT" | "PERSON";

/**
 * A person's message in a group chat (a chat connection's transcript, where the reader's frame names the author):
 * the plain text as written, its files as the chat's tiles, left-aligned, no bubble.
 */
const ConversationTranscriptPersonMessage = ({ text, messageId }: { text: string; messageId?: number | string | null }) => {
  const { text: proseText, widgets } = useMemo(() => splitComposerWidgetFencesFromMessageText(text), [text]);
  return (
    <div className={styles.person} data-testid="conversation-transcript-person">
      {proseText !== "" ? (
        <Text allowNewLines translate={false} color="var(--agents-fg)">
          {escapePlainTextForText(proseText)}
        </Text>
      ) : null}
      {widgets.length > 0 ? (
        <div className={styles.personWidgets}>
          <ConversationMessageUserWidgets widgets={widgets} messageId={messageId ?? undefined} />
        </div>
      ) : null}
    </div>
  );
};

export interface ConversationTranscriptMessageProps {
  /**
   * `USER`: the owner's message as the chat's bubble, its files as tiles; `PERSON`: a person's message of a group chat,
   * plain and left-aligned; `ASSISTANT`: the agent's answer.
   */
  role: ConversationTranscriptMessageRole;
  /** The text as stored, with its widget blocks (never the envelope the model reads). */
  text: string;
  /** The id of the stored message: the widgets of the message name it. */
  messageId?: number | string | null;
  /** Above the message: e.g. a chip of where it came from, an author line. */
  head?: ReactNode;
  /** The bubble's look of a person's message (the chat's themes). */
  userMessageTheme?: ConversationMessageUserTheme;
  className?: string;
}

/**
 * One message of a read-only transcript, rendered exactly as the agent chat renders it (inside
 * `ConversationTranscriptScope`): the owner's bubble with its picture tiles, the answer's markdown with its widgets
 * read-only.
 */
export const ConversationTranscriptMessage = ({ role, text, messageId, head, userMessageTheme = "default", className }: ConversationTranscriptMessageProps) => (
  <div className={classNames(styles.message, className)} data-role={role} data-message-id={messageId ?? undefined} data-testid="conversation-transcript-message">
    {head ? <div className={styles.head}>{head}</div> : null}
    {role === "USER" ? (
      <ConversationMessageUser text={text} theme={userMessageTheme} messageId={messageId ?? undefined} />
    ) : role === "PERSON" ? (
      <ConversationTranscriptPersonMessage text={text} messageId={messageId} />
    ) : (
      <ConversationMessageWidgets message={text} messageId={messageId ?? undefined} interactive={false} justDelivered={false} hideAssistantMeta />
    )}
  </div>
);
