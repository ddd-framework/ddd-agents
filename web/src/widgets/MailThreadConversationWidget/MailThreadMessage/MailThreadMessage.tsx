import { useAgentsOwnerSettings } from "../../../provider/AgentsProvider";
import { textKey } from "../../../provider/text-key";
import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { readServerMoment } from "../../_shared/step-proposal/step-confirmation-state";
import { WidgetStatusChip } from "../../_shared/modern";
import { formatMailDateTime, readMailInitials } from "../../_shared/mail/mail-values";
import { MailThreadAttachments } from "../MailThreadAttachments/MailThreadAttachments";
import type { MailThreadItem } from "../shared/mail-thread-payload";
import { readPersonTone } from "../../_shared/person-tone";
import styles from "./MailThreadMessage.module.scss";

export interface MailThreadMessageProps {
  message: MailThreadItem;
  /** Whether the mail is open (its body and attachments shown) or folded to one line. */
  isExpanded: boolean;
  onToggle: () => void;
  /** The mail's QA test id (`mail-thread-widget-message-<messageId>`); its parts are `<testId>-<part>`. */
  testId: string;
}

/**
 * One mail of a thread. Its head is the toggle (initials, sender, the "not verified" mark, the date; folded: the start
 * of the body); open, it shows the recipients, the body as plain text (links stay text, nothing loads) and the
 * attachments.
 */
export const MailThreadMessage = (props: MailThreadMessageProps) => {
  const { message, isExpanded, onToggle, testId } = props;
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const sentMoment = readServerMoment(message.sentAt);
  const recipients = [...message.to, ...message.cc].join(", ");
  const foldedLine = message.bodyText.replace(/\s+/g, " ").trim();
  return (
    <article className={styles.message} data-expanded={isExpanded} data-testid={testId}>
      <button type="button" className={styles.toggle} aria-expanded={isExpanded} onClick={onToggle} data-testid={`${testId}-toggle`}>
        <span className={styles.initials} data-tone={readPersonTone(message.from || message.fromName || "")} aria-hidden>
          <Text role="caption" weight="bold" color="inherit" translate={false}>
            {escapePlainTextForText(readMailInitials(message.fromName, message.from))}
          </Text>
        </span>
        <span className={styles.headText}>
          <span className={styles.senderLine}>
            <Text role="help" weight="bold" translate={false} ellipsis>
              {escapePlainTextForText(message.fromName ?? message.from)}
            </Text>
            {isExpanded && message.fromName !== null && message.from !== "" ? (
              <Text role="caption" color="var(--agents-fg-light)" translate={false} ellipsis>
                {escapePlainTextForText(message.from)}
              </Text>
            ) : null}
          </span>
          {isExpanded ? (
            recipients !== "" ? (
              <Text role="caption" color="var(--agents-fg-light)" replacements={{ recipients: escapePlainTextForText(recipients) }} ellipsis>
                {"to %recipients%"}
              </Text>
            ) : null
          ) : (
            <Text role="caption" color="var(--agents-fg-light)" translate={false} ellipsis>
              {escapePlainTextForText(foldedLine)}
            </Text>
          )}
        </span>
        <span className={styles.headEnd}>
          {!message.senderAuthenticated ? (
            <span data-testid={`${testId}-unverified`}>
              <WidgetStatusChip tone="warning" compact>
                {textKey("Sender not verified")}
              </WidgetStatusChip>
            </span>
          ) : null}
          {message.attachments.length > 0 && !isExpanded ? <Icon name="file" size="small" color="var(--agents-fg-light)" /> : null}
          {sentMoment !== null ? (
            <Text role="caption" color="var(--agents-fg-light)" translate={false}>
              {formatMailDateTime(sentMoment, dateLocale || locale || undefined, timeZone || undefined)}
            </Text>
          ) : null}
        </span>
      </button>
      {isExpanded ? (
        <div className={styles.content}>
          <div className={styles.body} data-testid={`${testId}-body`}>
            <Text role="help" translate={false} allowNewLines>
              {escapePlainTextForText(message.bodyText)}
            </Text>
          </div>
          {message.isTruncated ? (
            <Text role="caption" color="var(--agents-fg-light)" testId={`${testId}-truncated`}>
              The text is longer; the rest is in the mailbox.
            </Text>
          ) : null}
          {message.attachments.length > 0 ? <MailThreadAttachments attachments={message.attachments} testId={`${testId}-attachments`} /> : null}
        </div>
      ) : null}
    </article>
  );
};
