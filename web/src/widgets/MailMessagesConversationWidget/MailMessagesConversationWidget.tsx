import { useMemo, useRef, useState } from "react";
import { escapePlainTextForText } from "../../provider/environment";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../renderer/ConversationWidgetRenderContext";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetSurface } from "../_shared/modern";
import { CapabilityMark } from "../_shared/connections/CapabilityMark";
import { ConnectionChip } from "../_shared/connections/ConnectionChip";
import { ConnectionWidgetMessage } from "../_shared/connections/ConnectionWidgetMessage";
import { SnapshotAsOf } from "../_shared/connections/SnapshotAsOf";
import { SnapshotBody, SnapshotReconnectNotice } from "../_shared/connections/SnapshotReconnectNotice";
import { useSnapshotConnection } from "../_shared/connections/use-snapshot-connection";
import { Icon, Text } from "../../provider/components";
import { MailMessageRow } from "./MailMessageRow/MailMessageRow";
import { buildMailMessagesPickSentence, isPickableThreadId, type MailMessagesItem, parseMailMessagesPayload } from "./shared/mail-messages-payload";
import styles from "./MailMessagesConversationWidget.module.scss";

const TEST_ID = "mail-messages-widget";

/**
 * `MailMessages` (written by the mail tool's search, never by the model): the mails one search found in one mailbox,
 * newest first, as read at one moment. A snapshot: the block carries every mail and the widget reads no mailbox. The
 * head names the connection, each row the sender, subject, snippet, date and its marks (unread, attachments, a sender
 * the receiving server did not verify); a row links to the provider's own page when the block carries it. Mail text
 * is the senders' and is shown as plain text.
 *
 * The owner may pick one thread (a row is a button while the message is interactive): the pick is posted as the
 * owner's widget click (`injectSignal`) with the stored sentence `MailMessagesConversationWidget::readAnswer()` reads
 * (`mail-messages-widget-contract.json`), and the agent reads that thread. The picked row stays outlined. No reply,
 * archive or "mark read": the agent proposes in its own words.
 *
 * The head carries the headline the search was named with in the owner's words (`title`, else "Mails"); the footer the
 * count, the search and "as of". The list is read live once for its connection (`useSnapshotConnection`): an expired
 * connection or a revoked grant dims the stored rows, takes away the pick and offers "Connect again".
 */
export const MailMessagesConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, interactive = false } = props;
  const parsedPayload = useMemo(() => parseMailMessagesPayload(payload), [payload]);
  const { injectSignal } = useConversationWidgetContext();
  const isEmailRender = useIsEmailWidgetRender();
  const [pickedThreadId, setPickedThreadId] = useState<string | null>(null);
  const [pendingThreadId, setPendingThreadId] = useState<string | null>(null);
  const [pickFailed, setPickFailed] = useState(false);
  const pendingRef = useRef(false);
  const snapshotConnection = useSnapshotConnection(parsedPayload?.connectionId ?? null);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block carries no list of mails" : undefined,
  );
  if (parsedPayload === null) return null;
  const { connection, connectionAddress, provider, title, query, messages, hasMore, readAt } = parsedPayload;
  const canPick = interactive && !isEmailRender && !snapshotConnection.needsReconnect && pickedThreadId === null && pendingThreadId === null;

  const pick = async (message: MailMessagesItem) => {
    if (!canPick || !isPickableThreadId(message.threadId) || pendingRef.current) return;
    const threadId = message.threadId;
    pendingRef.current = true;
    setPendingThreadId(threadId);
    setPickFailed(false);
    try {
      const accepted = await injectSignal(buildMailMessagesPickSentence(threadId));
      if (accepted !== false) setPickedThreadId(threadId);
      else setPickFailed(true);
    } catch {
      setPickFailed(true);
    } finally {
      pendingRef.current = false;
      setPendingThreadId(null);
    }
  };

  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root}>
        <div className={styles.head}>
          <div className={styles.headText}>
            <CapabilityMark provider={provider} capability="MAIL" testId={`${TEST_ID}-capability`} />
            {title !== null ? (
              <Text role="body" weight="medium" translate={false} testId={`${TEST_ID}-title`}>
                {escapePlainTextForText(title)}
              </Text>
            ) : (
              <Text role="body" weight="medium" testId={`${TEST_ID}-title`}>
                Mails
              </Text>
            )}
          </div>
          {connection !== null || connectionAddress !== null ? (
            <ConnectionChip name={connection ?? connectionAddress ?? ""} address={connectionAddress} provider={provider} testId={`${TEST_ID}-connection`} />
          ) : null}
        </div>
        {messages.length === 0 ? (
          <ConnectionWidgetMessage kind="empty" testId={`${TEST_ID}-empty`}>
            <Text role="help">No mails found.</Text>
          </ConnectionWidgetMessage>
        ) : (
          <SnapshotBody isStale={snapshotConnection.needsReconnect} testId={`${TEST_ID}-body`}>
            <ul className={styles.list} data-testid={`${TEST_ID}-messages`}>
              {messages.map((message) => (
                <MailMessageRow
                  key={message.messageId}
                  message={message}
                  isPickable={canPick && isPickableThreadId(message.threadId)}
                  isPicked={pickedThreadId !== null && message.threadId === pickedThreadId}
                  isPending={pendingThreadId !== null && message.threadId === pendingThreadId}
                  onPick={() => void pick(message)}
                  testId={`${TEST_ID}-message-${message.messageId}`}
                />
              ))}
            </ul>
          </SnapshotBody>
        )}
        <SnapshotReconnectNotice snapshotConnection={snapshotConnection} testId={TEST_ID} />
        {pickFailed ? (
          <ConnectionWidgetMessage kind="error" testId={`${TEST_ID}-pick-failed`}>
            <Text role="help">The pick could not be sent. Try again.</Text>
          </ConnectionWidgetMessage>
        ) : null}
        <div className={styles.footer}>
          <div className={styles.footerFacts}>
            {messages.length > 0 ? (
              <Text
                role="caption"
                color="var(--agents-fg-light)"
                replacements={{ count: messages.length }}
                context={messages.length === 1 ? "one" : "other"}
                testId={`${TEST_ID}-count`}
              >
                {hasMore ? "%count% mail shown, the mailbox has more" : "%count% mail"}
              </Text>
            ) : null}
            {query !== null ? (
              <span className={styles.query}>
                <Icon name="search" size="small" />
                <Text role="caption" color="var(--agents-fg-light)" replacements={{ query: escapePlainTextForText(query) }} ellipsis testId={`${TEST_ID}-query`}>
                  {"Search: %query%"}
                </Text>
              </span>
            ) : null}
          </div>
          <SnapshotAsOf readAt={readAt} testId={`${TEST_ID}-as-of`} />
        </div>
      </div>
    </WidgetSurface>
  );
};
