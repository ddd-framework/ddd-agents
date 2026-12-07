import { useState } from "react";
import { Button, Icon, Text } from "../../../provider/components";
import { escapePlainTextForText, translateText } from "../../../provider/environment";
import { ModelText } from "../../../kit/ModelText/ModelText";
import { WidgetStatusChip } from "../../_shared/modern";
import { ContactAvatar } from "../../ContactCardConversationWidget/ContactAvatar/ContactAvatar";
import { ContactCardDetails } from "../../ContactCardConversationWidget/ContactCardDetails/ContactCardDetails";
import { ContactValueType } from "../../ContactCardConversationWidget/ContactValueType/ContactValueType";
import { CONTACT_SOURCE_NAME } from "../../ContactCardConversationWidget/shared/contact-values";
import type { ContactsListRowFields } from "../shared/contacts-list-payload";
import styles from "./ContactsListRow.module.scss";

export interface ContactsListRowProps {
  row: ContactsListRowFields;
  /**
   * The row's QA test id (`contacts-list-widget-contact-<contactId>`); its parts are `-name`, `-email` (`-email-type`),
   * `-phone` (`-phone-type`), `-organization`, `-source`, `-connection`, `-same-email`, `-expand` and `-details`.
   */
  testId: string;
}

/**
 * One person of the list: initials, name, then e-mail and number (each with its type) and organization — the person's
 * own data, never translated — and the source with the connection in a list over several connections. A row that shares
 * an e-mail with other listed rows names them ("same e-mail as", a hint only). A row whose read returned more than it
 * shows expands in place to the card body (no read of its own).
 */
export const ContactsListRow = (props: ContactsListRowProps) => {
  const { row, testId } = props;
  const [isExpanded, setIsExpanded] = useState(false);
  return (
    <li className={styles.row} data-source={row.source} data-testid={testId}>
      <div className={styles.summary}>
        <ContactAvatar name={row.name} size="small" />
        <span className={styles.text}>
          <ModelText role="help" weight="bold" testId={`${testId}-name`}>
            {row.name}
          </ModelText>
          <span className={styles.meta}>
            {row.primaryEmail !== null ? (
              <span className={styles.value}>
                <ModelText role="caption" color="var(--agents-fg-light)" testId={`${testId}-email`}>
                  {row.primaryEmail}
                </ModelText>
                <ContactValueType type={row.primaryEmailType} testId={`${testId}-email-type`} />
              </span>
            ) : null}
            {row.primaryPhone !== null ? (
              <span className={styles.value}>
                <ModelText role="caption" color="var(--agents-fg-light)" testId={`${testId}-phone`}>
                  {row.primaryPhone}
                </ModelText>
                <ContactValueType type={row.primaryPhoneType} testId={`${testId}-phone-type`} />
              </span>
            ) : null}
            {row.organization !== null ? (
              <ModelText role="caption" color="var(--agents-fg-light)" testId={`${testId}-organization`}>
                {row.organization}
              </ModelText>
            ) : null}
          </span>
          {row.sameEmailAs.length > 0 ? (
            <span className={styles.sameEmail} data-testid={`${testId}-same-email`}>
              <Icon name="info" size="small" />
              <Text role="caption" color="var(--agents-fg-light)" replacements={{ names: escapePlainTextForText(row.sameEmailAs.join(", ")) }}>
                {"Same e-mail as %names%"}
              </Text>
            </span>
          ) : null}
        </span>
        <span className={styles.trailing}>
          <span data-testid={`${testId}-source`}>
            <WidgetStatusChip tone="neutral" compact>
              {CONTACT_SOURCE_NAME[row.source]}
            </WidgetStatusChip>
          </span>
          {row.connection !== null ? (
            <ModelText role="caption" color="var(--agents-fg-light)" testId={`${testId}-connection`}>
              {row.connection}
            </ModelText>
          ) : null}
        </span>
        {row.details !== null ? (
          <span className={styles.expand}>
            <Button
              size="small"
              variant="muted"
              icon={isExpanded ? "caretUp" : "caretDown"}
              pressed={isExpanded}
              onClick={() => setIsExpanded((wasExpanded) => !wasExpanded)}
              ariaLabel={isExpanded ? translateText("Hide the details of %name%", { name: row.name }) : translateText("Show the details of %name%", { name: row.name })}
              testId={`${testId}-expand`}
            />
          </span>
        ) : null}
      </div>
      {row.details !== null && isExpanded ? (
        <div className={styles.details} data-testid={`${testId}-details`}>
          {row.details.jobTitle !== null ? (
            <ModelText role="caption" color="var(--agents-fg-light)" testId={`${testId}-details-job-title`}>
              {row.details.jobTitle}
            </ModelText>
          ) : null}
          <ContactCardDetails contact={row.details} testId={`${testId}-details`} />
        </div>
      ) : null}
    </li>
  );
};
