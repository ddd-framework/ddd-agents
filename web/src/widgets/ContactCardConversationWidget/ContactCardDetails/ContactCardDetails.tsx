import { useState } from "react";
import { useAgentsOwnerSettings } from "../../../provider/AgentsProvider";
import { Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { ModelText } from "../../../kit/ModelText/ModelText";
import { WidgetStatusChip } from "../../_shared/modern";
import { ContactValueRow } from "../ContactValueRow/ContactValueRow";
import type { ContactFields } from "../shared/contact-card-payload";
import { CONTACT_FIELD_ICON, formatContactBirthday } from "../shared/contact-values";
import styles from "./ContactCardDetails.module.scss";

export interface ContactCardDetailsProps {
  contact: ContactFields;
  /**
   * The prefix of the parts' QA test ids: `-email-<i>`, `-phone-<i>`, `-address-<i>`, `-birthday`, `-website-<i>` (each
   * with `-value`, `-type`, `-copy`), `-groups`, `-notes`, `-notes-toggle`.
   */
  testId: string;
}

/** Notes longer than this fold to three lines with "Show more". */
const NOTES_FOLD_CHARACTERS = 240;

/**
 * The body of a person's card: one row per e-mail, number and address with its type, the birthday, the websites (text,
 * never links), the labels and the notes (plain text, long ones folded). Shared by `ContactCard` and the inline expand
 * of a `ContactsList` row. Renders nothing for a person without any of them.
 */
export const ContactCardDetails = (props: ContactCardDetailsProps) => {
  const { contact, testId } = props;
  const { dateLocale, locale } = useAgentsOwnerSettings();
  const [isNotesExpanded, setIsNotesExpanded] = useState(false);
  const isNotesFoldable = contact.notes !== null && contact.notes.length > NOTES_FOLD_CHARACTERS;
  const hasValues =
    contact.emailAddresses.length + contact.phoneNumbers.length + contact.addresses.length + contact.websites.length > 0 || contact.birthday !== null;
  return (
    <>
      {hasValues ? (
        <ul className={styles.values}>
          {contact.emailAddresses.map((emailAddress, index) => (
            <ContactValueRow
              key={`email-${index}`}
              icon="mail"
              value={emailAddress}
              type={contact.emailAddressTypes[index]}
              canCopy
              testId={`${testId}-email-${index}`}
            />
          ))}
          {contact.phoneNumbers.map((phoneNumber, index) => (
            <ContactValueRow
              key={`phone-${index}`}
              icon="phone"
              value={phoneNumber}
              type={contact.phoneNumberTypes[index]}
              canCopy
              testId={`${testId}-phone-${index}`}
            />
          ))}
          {contact.addresses.map((address, index) => (
            <ContactValueRow
              key={`address-${index}`}
              icon={CONTACT_FIELD_ICON.addresses ?? "location"}
              value={address}
              type={contact.addressTypes[index]}
              canCopy
              testId={`${testId}-address-${index}`}
            />
          ))}
          {contact.birthday !== null ? (
            <ContactValueRow
              icon={CONTACT_FIELD_ICON.birthday ?? "calendar"}
              value={formatContactBirthday(contact.birthday, dateLocale || locale || undefined)}
              testId={`${testId}-birthday`}
            />
          ) : null}
          {contact.websites.map((website, index) => (
            <ContactValueRow key={`website-${index}`} icon={CONTACT_FIELD_ICON.websites ?? "link"} value={website} canCopy testId={`${testId}-website-${index}`} />
          ))}
        </ul>
      ) : null}
      {contact.groups.length > 0 ? (
        <div className={styles.groups} data-testid={`${testId}-groups`}>
          {contact.groups.map((groupName) => (
            <WidgetStatusChip key={groupName} tone="info" compact translate={false}>
              {escapePlainTextForText(groupName)}
            </WidgetStatusChip>
          ))}
        </div>
      ) : null}
      {contact.notes !== null ? (
        <div className={styles.notes}>
          <div className={isNotesFoldable && !isNotesExpanded ? styles.notesFolded : undefined}>
            <ModelText role="caption" color="var(--agents-fg-light)" allowNewLines testId={`${testId}-notes`}>
              {contact.notes}
            </ModelText>
          </div>
          {isNotesFoldable ? (
            <button
              type="button"
              className={styles.notesToggle}
              aria-expanded={isNotesExpanded}
              onClick={() => setIsNotesExpanded((wasExpanded) => !wasExpanded)}
              data-testid={`${testId}-notes-toggle`}
            >
              <Text role="caption" weight="medium" color="var(--agents-fg-light)">
                {isNotesExpanded ? "Show less" : "Show more"}
              </Text>
            </button>
          ) : null}
        </div>
      ) : null}
    </>
  );
};
