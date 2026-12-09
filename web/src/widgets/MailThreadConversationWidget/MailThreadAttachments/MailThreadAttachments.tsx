import { useAgentsOwnerSettings } from "../../../provider/AgentsProvider";
import { Icon, Text } from "../../../provider/components";
import type { AgentsIconName } from "../../../provider/components/types";
import { escapePlainTextForText } from "../../../provider/environment";
import { textKey } from "../../../provider/text-key";
import { formatMailAttachmentSize } from "../../_shared/mail/mail-values";
import type { MailThreadAttachment } from "../shared/mail-thread-payload";
import styles from "./MailThreadAttachments.module.scss";

export interface MailThreadAttachmentsProps {
  attachments: MailThreadAttachment[];
  /** The list's QA test id (`…-message-<messageId>-attachments`); an item is `<testId>-<index>`. */
  testId: string;
}

/** The icon of one attachment: a mail in the mail, a picture, any other file. */
const iconOfAttachment = (attachment: MailThreadAttachment): AgentsIconName => {
  if (attachment.isMessage) return "mail";
  return attachment.mimeType?.startsWith("image/") ? "image" : "file";
};

/**
 * The attachments of one mail as tiles: a file icon, the name and the size. The files the sender attached come first;
 * a picture placed in the mail's text (a logo in a signature, a photo in the body) follows, muted, marked "In the text";
 * a mail attached to the mail (`.eml`) carries the mail icon and "Mail". Names only: nothing is opened or loaded.
 */
export const MailThreadAttachments = (props: MailThreadAttachmentsProps) => {
  const { attachments, testId } = props;
  const { locale } = useAgentsOwnerSettings();
  const orderedAttachments = [...attachments.filter((attachment) => !attachment.isInline), ...attachments.filter((attachment) => attachment.isInline)];
  return (
    <ul className={styles.attachments} data-testid={testId}>
      {orderedAttachments.map((attachment, attachmentIndex) => (
        <li
          key={`${attachmentIndex}-${attachment.fileName}`}
          className={attachment.isInline ? `${styles.attachment} ${styles.attachmentInline}` : styles.attachment}
          data-testid={`${testId}-${attachmentIndex}`}
          data-attachment-kind={attachment.isInline ? "inline" : attachment.isMessage ? "message" : "file"}
        >
          <Icon name={iconOfAttachment(attachment)} size="small" color="var(--agents-fg-light)" />
          <span className={styles.attachmentText}>
            <Text role="caption" weight="medium" translate={false} ellipsis>
              {escapePlainTextForText(attachment.fileName)}
            </Text>
            <span className={styles.attachmentFacts}>
              {attachment.isMessage ? (
                <Text role="caption" color="var(--agents-fg-light)" testId={`${testId}-${attachmentIndex}-message`}>
                  {textKey("Mail")}
                </Text>
              ) : null}
              {attachment.sizeBytes !== null ? (
                <Text role="caption" color="var(--agents-fg-light)" translate={false}>
                  {formatMailAttachmentSize(attachment.sizeBytes, locale || undefined)}
                </Text>
              ) : null}
            </span>
          </span>
          {attachment.isInline ? (
            <span className={styles.inlineMark} data-testid={`${testId}-${attachmentIndex}-inline`}>
              <Text role="caption" weight="medium" color="var(--agents-fg-light)">
                {textKey("In the text")}
              </Text>
            </span>
          ) : null}
        </li>
      ))}
    </ul>
  );
};
