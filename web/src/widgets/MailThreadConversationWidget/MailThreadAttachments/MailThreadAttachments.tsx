import { useAgentsOwnerSettings } from "../../../provider/AgentsProvider";
import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { formatMailAttachmentSize } from "../../_shared/mail/mail-values";
import type { MailThreadAttachment } from "../shared/mail-thread-payload";
import styles from "./MailThreadAttachments.module.scss";

export interface MailThreadAttachmentsProps {
  attachments: MailThreadAttachment[];
  /** The list's QA test id (`…-message-<messageId>-attachments`); an item is `<testId>-<index>`. */
  testId: string;
}

/** The attachments of one mail as tiles: a file icon, the name and the size. Names only: nothing is opened or loaded. */
export const MailThreadAttachments = (props: MailThreadAttachmentsProps) => {
  const { attachments, testId } = props;
  const { locale } = useAgentsOwnerSettings();
  return (
    <ul className={styles.attachments} data-testid={testId}>
      {attachments.map((attachment, attachmentIndex) => (
        <li key={`${attachmentIndex}-${attachment.fileName}`} className={styles.attachment} data-testid={`${testId}-${attachmentIndex}`}>
          <Icon name={attachment.mimeType?.startsWith("image/") ? "image" : "file"} size="small" color="var(--agents-fg-light)" />
          <span className={styles.attachmentText}>
            <Text role="caption" weight="medium" translate={false} ellipsis>
              {escapePlainTextForText(attachment.fileName)}
            </Text>
            {attachment.sizeBytes !== null ? (
              <Text role="caption" color="var(--agents-fg-light)" translate={false}>
                {formatMailAttachmentSize(attachment.sizeBytes, locale || undefined)}
              </Text>
            ) : null}
          </span>
        </li>
      ))}
    </ul>
  );
};
