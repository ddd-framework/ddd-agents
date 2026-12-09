import { useAgentsOwnerSettings, useAgentsTexts } from "../../../../provider/AgentsProvider";
import { textKey } from "../../../../provider/text-key";
import { Icon, Text } from "../../../../provider/components";
import { escapePlainTextForText } from "../../../../provider/environment";
import { readServerMoment } from "../../../_shared/step-proposal/step-confirmation-state";
import { WidgetStatusChip } from "../../../_shared/modern";
import type { MailMessagesItem } from "../../shared/mail-messages-payload";
import { formatMailMoment, readMailInitials } from "../../../_shared/mail/mail-values";
import { readPersonTone } from "../../../_shared/person-tone";
import styles from "./MailMessageRowContent.module.scss";

export interface MailMessageRowContentProps {
  message: MailMessagesItem;
  /** The row's QA test id; the parts are `<testId>-<part>`. */
  testId: string;
}

/**
 * What a mail row shows: the sender's initials; the sender, the attachment and "not verified" marks and the date; the
 * subject with the unread dot; one line of the snippet. Every text of the mail is the sender's: plain text.
 */
export const MailMessageRowContent = (props: MailMessageRowContentProps) => {
  const { message, testId } = props;
  const texts = useAgentsTexts();
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const sentMoment = readServerMoment(message.sentAt);
  return (
    <span className={styles.content}>
      <span className={styles.initials} data-tone={readPersonTone(message.from || message.fromName || "")} aria-hidden>
        <Text role="caption" weight="bold" color="inherit" translate={false}>
          {escapePlainTextForText(readMailInitials(message.fromName, message.from))}
        </Text>
      </span>
      <span className={styles.text}>
        <span className={styles.topLine}>
          <span className={styles.sender}>
            <Text role="help" weight={message.isUnread ? "bold" : "medium"} translate={false} ellipsis testId={`${testId}-from`}>
              {escapePlainTextForText(message.fromName ?? message.from)}
            </Text>
          </span>
          {!message.senderAuthenticated ? (
            <span className={styles.mark} data-testid={`${testId}-unverified`}>
              <WidgetStatusChip tone="warning" compact>
                {textKey("Sender not verified")}
              </WidgetStatusChip>
            </span>
          ) : null}
          {message.hasAttachments ? (
            <span className={styles.mark} role="img" aria-label={texts.translate("Has attachments")} data-testid={`${testId}-attachments`}>
              <Icon name="file" size="small" color="var(--agents-fg-light)" />
            </span>
          ) : null}
          {sentMoment !== null ? (
            <span className={styles.mark}>
              <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-sent-at`}>
                {formatMailMoment(sentMoment, Date.now(), dateLocale || locale || undefined, timeZone || undefined)}
              </Text>
            </span>
          ) : null}
        </span>
        <span className={styles.subjectLine}>
          {message.isUnread ? (
            <span className={styles.unreadDot} role="img" aria-label={texts.translate("Unread")} data-testid={`${testId}-unread`} />
          ) : null}
          <Text role="help" weight={message.isUnread ? "bold" : "regular"} translate={false} ellipsis testId={`${testId}-subject`}>
            {escapePlainTextForText(message.subject)}
          </Text>
        </span>
        {message.snippet !== "" ? (
          <Text role="caption" color="var(--agents-fg-light)" translate={false} ellipsis testId={`${testId}-snippet`}>
            {escapePlainTextForText(message.snippet)}
          </Text>
        ) : null}
      </span>
    </span>
  );
};
