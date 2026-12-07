import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { ModelText } from "../../../kit/ModelText/ModelText";
import { WidgetStatusChip } from "../../_shared/modern";
import type { ContactGroupChange, ContactGroupMember } from "../shared/contact-change-proposal-payload";
import styles from "./ContactGroupMembersChange.module.scss";

export interface ContactGroupMembersChangeProps {
  group: ContactGroupChange;
  addContacts: ContactGroupMember[];
  removeContacts: ContactGroupMember[];
  /** People past the cap, not named. */
  unnamedMemberCount: number;
  /** The widget's root test id; the label is `-group`, each person `-member-<contactId>`. */
  testId: string;
}

/** A change of a label's members: the label (marked when it is new), the people added and the people removed. */
export const ContactGroupMembersChange = (props: ContactGroupMembersChangeProps) => {
  const { group, addContacts, removeContacts, unnamedMemberCount, testId } = props;
  return (
    <div className={styles.root}>
      <div className={styles.group} data-testid={`${testId}-group`}>
        <Icon name="tag" size="small" />
        <ModelText role="help" weight="bold">
          {group.name}
        </ModelText>
        {group.isNew ? (
          <WidgetStatusChip tone="info" compact>
            New label
          </WidgetStatusChip>
        ) : null}
      </div>
      {addContacts.length > 0 || removeContacts.length > 0 ? (
        <ul className={styles.members}>
          {addContacts.map((member) => (
            <li key={`add-${member.contactId}`} className={styles.member} data-change="add" data-testid={`${testId}-member-${member.contactId}`}>
              <Icon name="add" size="small" />
              <Text role="help" replacements={{ name: escapePlainTextForText(member.name) }}>
                {"Add %name%"}
              </Text>
            </li>
          ))}
          {removeContacts.map((member) => (
            <li key={`remove-${member.contactId}`} className={styles.member} data-change="remove" data-testid={`${testId}-member-${member.contactId}`}>
              <Icon name="remove" size="small" />
              <Text role="help" replacements={{ name: escapePlainTextForText(member.name) }}>
                {"Remove %name%"}
              </Text>
            </li>
          ))}
        </ul>
      ) : null}
      {unnamedMemberCount > 0 ? (
        <Text
          role="caption"
          color="var(--agents-fg-light)"
          replacements={{ count: unnamedMemberCount }}
          context={unnamedMemberCount === 1 ? "one" : "other"}
          testId={`${testId}-unnamed-members`}
        >
          {"and %count% more person"}
        </Text>
      ) : null}
    </div>
  );
};
