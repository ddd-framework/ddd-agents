import { Icon, Text } from "../../provider/components";
import styles from "../ConversationClosedBar/ConversationClosedBar.module.scss";

export interface ConversationReadOnlyBarProps {
  /** The status line; a text key. Default "You can read this conversation, but not write in it.". */
  text?: string;
}

/**
 * The package default in place of the composer on a conversation the signed-in reader may only read (a colleague's
 * conversation in a space both can see; the server answers every write with 404): `AgentChatController`'s
 * `isReadOnlyForReader`. A status line, no action — a host that offers one (e.g. "Start your own conversation")
 * passes it as `inputReplacementSlot`.
 */
export const ConversationReadOnlyBar = (props: ConversationReadOnlyBarProps) => {
  const { text = "You can read this conversation, but not write in it." } = props;
  return (
    <div className={styles.bar} data-testid="agent-chat-read-only-bar">
      <Icon name="visibility" color="--agents-fg-light" />
      <Text>{text}</Text>
    </div>
  );
};
