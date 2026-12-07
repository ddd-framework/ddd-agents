import { useMemo, useRef, useState } from "react";
import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { Button } from "../../../provider/components";
import { useConversationWidgetContext } from "../../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../../renderer/ConversationWidgetRenderContext";
import type { PayloadConversationWidgetProps } from "../../../renderer/conversation-widget-props";
import { WidgetSurface } from "../../_shared/modern";
import { isSentMailDraftPreviewOf, type MailDraftPreviewPayload } from "../mail-draft-preview-payload";
import { MailDraftPreviewBody } from "../MailDraftPreviewBody/MailDraftPreviewBody";
import styles from "./MailDraftPreviewWithSendButton.module.scss";

export interface MailDraftPreviewWithSendButtonProps {
  preview: MailDraftPreviewPayload;
  interactive: boolean;
  messageId: PayloadConversationWidgetProps["messageId"];
  /** The widget's root QA test id; the parts are `<testId>-<part>`. */
  testId: string;
}

/** The unbound preview: the mail and, for a DRAFT, the one send button that posts its label as the owner's message. */
export const MailDraftPreviewWithSendButton = (props: MailDraftPreviewWithSendButtonProps) => {
  const { preview, interactive, messageId, testId } = props;
  const { sendMessageToChat, messages } = useConversationWidgetContext();
  const texts = useAgentsTexts();
  const isEmailRender = useIsEmailWidgetRender();
  const [isSending, setIsSending] = useState(false);
  const [isSendAccepted, setIsSendAccepted] = useState(false);
  const isSendingRef = useRef(false);

  // `messages` is ordered oldest → newest: everything past the host message is a later row.
  const laterMessages = useMemo(() => {
    if (!messages || messageId === undefined) return [];
    const hostIndex = messages.findIndex((message) => String(message.id) === String(messageId));
    return hostIndex === -1 ? [] : messages.slice(hostIndex + 1);
  }, [messages, messageId]);
  const isFollowedBySent = useMemo(
    () => laterMessages.some((message) => isSentMailDraftPreviewOf(message.message, preview.contentHash)),
    [laterMessages, preview.contentHash],
  );
  const isAnswered = laterMessages.some((message) => message.role === "USER");
  const isDraft = preview.status === "DRAFT";
  const isSendBusy = isSending || isSendAccepted;
  const showsSendButton = isDraft && !isEmailRender && !isFollowedBySent && (isSendAccepted || (interactive && !isAnswered));

  const send = async () => {
    if (isSendingRef.current || isSendAccepted) return;
    isSendingRef.current = true;
    setIsSending(true);
    try {
      // The label the owner reads is the message: their confirmation, in their language.
      const result = await sendMessageToChat(texts.translate("Send"));
      // `true` or `void` (a host that does not report) both count as accepted.
      if (result !== false) setIsSendAccepted(true);
    } catch {
      setIsSendAccepted(false);
    } finally {
      isSendingRef.current = false;
      setIsSending(false);
    }
  };

  return (
    <WidgetSurface testId={testId}>
      <div className={styles.root}>
        <MailDraftPreviewBody preview={preview} testId={testId} />
        {showsSendButton ? (
          <div className={styles.actions}>
            <Button
              size="small"
              variant="primary"
              icon="arrowRight"
              iconPosition="right"
              onClick={send}
              disabled={isSendBusy}
              isLoading={isSending}
              testId={`${testId}-send`}
            >
              {isSendBusy ? "Sending…" : "Send"}
            </Button>
          </div>
        ) : null}
      </div>
    </WidgetSurface>
  );
};
