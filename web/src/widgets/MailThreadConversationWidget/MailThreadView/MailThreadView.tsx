import { useState } from "react";
import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { AgentsLink } from "../../../provider/link-navigation";
import { ConnectionChip } from "../../_shared/connections/ConnectionChip";
import { SnapshotAsOf } from "../../_shared/connections/SnapshotAsOf";
import { SnapshotReconnectNotice } from "../../_shared/connections/SnapshotReconnectNotice";
import { useSnapshotConnection } from "../../_shared/connections/use-snapshot-connection";
import { MailThreadMessage } from "../MailThreadMessage/MailThreadMessage";
import type { MailThreadPayload } from "../shared/mail-thread-payload";
import styles from "./MailThreadView.module.scss";

export interface MailThreadViewProps {
  thread: MailThreadPayload;
  /** The QA test id the parts hang off (`mail-thread-widget`, in the canvas `mail-thread-widget-canvas`). */
  testId: string;
}

/**
 * The thread itself, in the chat or in the canvas: the subject, how many mails and the connection's chip; the mails
 * oldest first, each folded to one line except the newest, which is open; the "as of" line and the link to the
 * provider's page. The owner opens and folds any mail. A connection found expired or revoked at the live read adds the
 * notice with "Connect again"; the stored mails stay readable.
 */
export const MailThreadView = (props: MailThreadViewProps) => {
  const { thread, testId } = props;
  const { connectionId, connection, connectionAddress, provider, subject, messages, omittedMessageCount, webLink, readAt } = thread;
  const snapshotConnection = useSnapshotConnection(connectionId);
  const newestMessageId = messages[messages.length - 1]?.messageId ?? null;
  const [expandedMessageIds, setExpandedMessageIds] = useState<ReadonlySet<string>>(() => new Set(newestMessageId !== null ? [newestMessageId] : []));
  const mailCount = messages.length + omittedMessageCount;

  const toggleMessage = (messageId: string) =>
    setExpandedMessageIds((expandedBefore) => {
      const expandedAfter = new Set(expandedBefore);
      if (expandedAfter.has(messageId)) expandedAfter.delete(messageId);
      else expandedAfter.add(messageId);
      return expandedAfter;
    });

  return (
    <div className={styles.root}>
      <div className={styles.head}>
        <div className={styles.headText}>
          {subject !== "" ? (
            <Text role="body" weight="medium" translate={false} testId={`${testId}-subject`}>
              {escapePlainTextForText(subject)}
            </Text>
          ) : (
            <Text role="body" weight="medium" testId={`${testId}-subject`}>
              Mail thread
            </Text>
          )}
          <Text
            role="caption"
            color="var(--agents-fg-light)"
            replacements={{ count: mailCount }}
            context={mailCount === 1 ? "one" : "other"}
            testId={`${testId}-count`}
          >
            {"%count% mail"}
          </Text>
        </div>
        {connection !== null || connectionAddress !== null ? (
          <ConnectionChip name={connection ?? connectionAddress ?? ""} address={connectionAddress} provider={provider} testId={`${testId}-connection`} />
        ) : null}
      </div>
      {omittedMessageCount > 0 ? (
        <Text
          role="caption"
          color="var(--agents-fg-light)"
          replacements={{ count: omittedMessageCount }}
          context={omittedMessageCount === 1 ? "one" : "other"}
          testId={`${testId}-omitted`}
        >
          {"%count% older mail is not shown here"}
        </Text>
      ) : null}
      <div className={styles.messages}>
        {messages.map((message) => (
          <MailThreadMessage
            key={message.messageId}
            message={message}
            isExpanded={expandedMessageIds.has(message.messageId)}
            onToggle={() => toggleMessage(message.messageId)}
            testId={`${testId}-message-${message.messageId}`}
          />
        ))}
      </div>
      <SnapshotReconnectNotice snapshotConnection={snapshotConnection} testId={testId} />
      <div className={styles.footer}>
        <SnapshotAsOf readAt={readAt} testId={`${testId}-as-of`} />
        {webLink !== null ? (
          <AgentsLink href={webLink} className={styles.open} data-testid={`${testId}-open`}>
            <Icon name="external" size="small" />
            <Text role="caption" weight="medium" color="var(--agents-fg-cta, var(--agents-fg))">
              Open in the mailbox
            </Text>
          </AgentsLink>
        ) : null}
      </div>
    </div>
  );
};
