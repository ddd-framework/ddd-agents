import React from "react";
import styles from "./ConversationMessageInputAttachmentsPreviewStrip.module.scss";
import { classNames } from "../../../provider/class-names";
import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { useAgentsPhoneLayout } from "../../phone/phone-layout";
import {
  ConversationMessageInputAttachmentPreview,
  ConversationMessageInputAttachmentPreviewWidget,
} from "./ConversationMessageInputAttachmentPreviewWidget";

export interface ConversationMessageInputAttachmentsPreviewStripProps {
  attachments: ConversationMessageInputAttachmentPreview[];
  onRemoveAttachment: (attachmentId: string) => void;
  /** Uploads a failed attachment again; on a phone a failed row offers it beside the remove button. */
  onRetryAttachment?: (attachmentId: string) => void;
  testId?: string;
}

/**
 * Horizontal strip of attachment cards above the chat input's text area. Grows in / shrinks out
 * with the grid-rows 0fr→1fr reveal (same trick as the selection chip) instead of popping; scrolls
 * horizontally when the cards outgrow the input's width.
 */
export const ConversationMessageInputAttachmentsPreviewStrip = (
  props: ConversationMessageInputAttachmentsPreviewStripProps,
) => {
  const { attachments, onRemoveAttachment, onRetryAttachment, testId = "chat-input-attachments" } = props;
  const texts = useAgentsTexts();
  const isPhoneLayout = useAgentsPhoneLayout();

  if (isPhoneLayout) {
    // The phone layout: a line with the count and what is still open, then one 44 px row per file; three rows show
    // (two while the keyboard is up), more scroll inside the list.
    if (attachments.length === 0) return null;
    const uploadingCount = attachments.filter((attachment) => attachment.uploadStatus === "uploading").length;
    const failedCount = attachments.filter((attachment) => attachment.uploadStatus === "failed").length;
    const countLine = [
      texts.translate("%count% file", { count: attachments.length }, attachments.length === 1 ? "one" : "other"),
      uploadingCount > 0 ? texts.translate("%count% uploading", { count: uploadingCount }) : null,
    ]
      .filter((part): part is string => part !== null)
      .join(" · ");
    return (
      <div className={styles.phoneList} data-testid={`${testId}-strip`}>
        <div className={styles.phoneCountLine} data-testid={`${testId}-count`}>
          <span>{countLine}</span>
          {failedCount > 0 ? (
            <span className={styles.phoneFailedCount}>{texts.translate("%count% not uploaded", { count: failedCount })}</span>
          ) : null}
        </div>
        <div className={styles.phoneRows} data-testid={`${testId}-list`}>
          {attachments.map((attachment) => (
            <ConversationMessageInputAttachmentPreviewWidget
              key={attachment.attachmentId}
              attachment={attachment}
              onRemove={() => onRemoveAttachment(attachment.attachmentId)}
              onRetry={onRetryAttachment ? () => onRetryAttachment(attachment.attachmentId) : undefined}
              testId={`${testId}-${attachment.attachmentId}`}
            />
          ))}
        </div>
      </div>
    );
  }

  return (
    <div
      className={classNames(styles.stripReveal, { [styles.stripRevealOpen]: attachments.length > 0 })}
      data-testid={`${testId}-strip`}
    >
      <div className={styles.stripRevealInner}>
        <div className={styles.strip}>
          {attachments.map((attachment) => (
            <ConversationMessageInputAttachmentPreviewWidget
              key={attachment.attachmentId}
              attachment={attachment}
              onRemove={() => onRemoveAttachment(attachment.attachmentId)}
              testId={`${testId}-${attachment.attachmentId}`}
            />
          ))}
        </div>
      </div>
    </div>
  );
};
