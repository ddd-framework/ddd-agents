import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { Icon, InteractiveSurface, LoadingSpinner } from "../../../provider/components";
import { AgentsLink } from "../../../provider/link-navigation";
import type { MailMessagesItem } from "../shared/mail-messages-payload";
import { MailMessageRowContent } from "./MailMessageRowContent/MailMessageRowContent";
import styles from "./MailMessageRow.module.scss";

export interface MailMessageRowProps {
  message: MailMessagesItem;
  /** The row can be picked now (a pickable thread, an interactive message, no pick sent yet). */
  isPickable: boolean;
  /** The owner picked this row's thread: the row is outlined. */
  isPicked: boolean;
  /** The pick of this row is being sent. */
  isPending: boolean;
  /** Picks the row's thread (posts the stored sentence). */
  onPick: () => void;
  /** The row's QA test id (`mail-messages-widget-message-<messageId>`); its parts are `<testId>-<part>`. */
  testId: string;
}

/**
 * One mail of a search. A pickable row is one button (`-pick`) around the mail: the owner picks the thread to have the
 * agent read it; the picked row stays outlined. The link to the provider's page (`-open`) stays beside it, never
 * inside the button.
 */
export const MailMessageRow = (props: MailMessageRowProps) => {
  const { message, isPickable, isPicked, isPending, onPick, testId } = props;
  const texts = useAgentsTexts();
  return (
    <li className={styles.row} data-unread={message.isUnread} data-picked={isPicked} data-testid={testId}>
      {isPickable || isPicked ? (
        <InteractiveSurface hoverable={isPickable} className={styles.surface}>
          <button
            type="button"
            className={styles.pick}
            onClick={onPick}
            disabled={!isPickable}
            aria-pressed={isPicked}
            title={texts.translate("Read this mail thread")}
            data-testid={`${testId}-pick`}
          >
            <MailMessageRowContent message={message} testId={testId} />
            {isPending ? <LoadingSpinner /> : null}
          </button>
        </InteractiveSurface>
      ) : (
        <div className={styles.still}>
          <MailMessageRowContent message={message} testId={testId} />
        </div>
      )}
      {message.webLink !== null ? (
        <AgentsLink
          href={message.webLink}
          className={styles.open}
          aria-label={texts.translate("Open in the mailbox")}
          title={texts.translate("Open in the mailbox")}
          data-testid={`${testId}-open`}
        >
          <Icon name="external" size="small" />
        </AgentsLink>
      ) : null}
    </li>
  );
};
