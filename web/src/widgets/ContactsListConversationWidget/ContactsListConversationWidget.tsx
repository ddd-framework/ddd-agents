import { useMemo } from "react";
import { Icon, Text } from "../../provider/components";
import { escapePlainTextForText } from "../../provider/environment";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetSurface } from "../_shared/modern";
import { ConnectionChip } from "../_shared/connections/ConnectionChip";
import { ConnectionWidgetMessage } from "../_shared/connections/ConnectionWidgetMessage";
import { SnapshotAsOf } from "../_shared/connections/SnapshotAsOf";
import { SnapshotBody, SnapshotReconnectNotice } from "../_shared/connections/SnapshotReconnectNotice";
import { useSnapshotConnection } from "../_shared/connections/use-snapshot-connection";
import { ContactsListRow } from "./ContactsListRow/ContactsListRow";
import { buildContactsListRowTestKey, type ContactsListPayload, parseContactsListPayload } from "./shared/contacts-list-payload";
import styles from "./ContactsListConversationWidget.module.scss";

const TEST_ID = "contacts-list-widget";

/**
 * `ContactsList` (written by `findContacts` and `listContactGroupMembers`, never by the model): the people a search or
 * a label of a connected address book holds, as they were read — one row each with initials, name, e-mail, number,
 * organization and source (and the connection in a search over several). The head names the search or the label and
 * the account, the footer the count and the "as of" line. Data-complete: nothing is read again. A block without a
 * `contacts` list renders nothing.
 */
export const ContactsListConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload } = props;
  const parsedPayload = useMemo(() => parseContactsListPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : parsedPayload.contacts.length === 0 ? "empty" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block carries no contacts list" : undefined,
  );
  if (parsedPayload === null) return null;
  return <ContactsListBody list={parsedPayload} />;
};

interface ContactsListBodyProps {
  list: ContactsListPayload;
}

const ContactsListBody = ({ list }: ContactsListBodyProps) => {
  const count = list.contacts.length;
  const isLabelList = list.groupId !== null && list.query === null;
  const query = list.query ?? "";
  const snapshotConnection = useSnapshotConnection(list.connectionId);
  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root}>
        <div className={styles.head}>
          <span className={styles.title}>
            <Icon name={isLabelList ? "tag" : "user"} size="small" />
            {isLabelList && list.groupName !== null ? (
              <Text role="body" weight="medium" replacements={{ groupName: escapePlainTextForText(list.groupName) }} testId={`${TEST_ID}-title`}>
                {"Label “%groupName%”"}
              </Text>
            ) : isLabelList ? (
              <Text role="body" weight="medium" testId={`${TEST_ID}-title`}>
                Members of a label
              </Text>
            ) : query !== "" ? (
              <Text role="body" weight="medium" replacements={{ query: escapePlainTextForText(query) }} testId={`${TEST_ID}-title`}>
                {"Contacts for “%query%”"}
              </Text>
            ) : (
              <Text role="body" weight="medium" testId={`${TEST_ID}-title`}>
                Contacts
              </Text>
            )}
          </span>
          {list.connection !== null ? (
            <ConnectionChip name={list.connection} provider={list.provider} address={list.connectionAddress} testId={`${TEST_ID}-connection`} />
          ) : null}
        </div>
        {count === 0 ? (
          <ConnectionWidgetMessage kind="empty" testId={`${TEST_ID}-empty`}>
            {isLabelList ? (
              <Text role="help">This label has no members you can see here.</Text>
            ) : query !== "" ? (
              <Text role="help" replacements={{ query: escapePlainTextForText(query) }}>
                {"No contact matches “%query%”."}
              </Text>
            ) : (
              <Text role="help">No contacts were found.</Text>
            )}
          </ConnectionWidgetMessage>
        ) : (
          <SnapshotBody isStale={snapshotConnection.needsReconnect} testId={`${TEST_ID}-body`}>
            <ul className={styles.rows}>
              {list.contacts.map((row, index) => (
                <ContactsListRow key={`${index}-${row.contactId}`} row={row} testId={`${TEST_ID}-contact-${buildContactsListRowTestKey(list.contacts, index)}`} />
              ))}
            </ul>
          </SnapshotBody>
        )}
        <SnapshotReconnectNotice snapshotConnection={snapshotConnection} testId={TEST_ID} />
        <div className={styles.footer}>
          {count > 0 ? (
            <Text role="caption" color="var(--agents-fg-light)" replacements={{ count }} context={count === 1 ? "one" : "other"} testId={`${TEST_ID}-count`}>
              {"%count% contact"}
            </Text>
          ) : null}
          {list.hasMore ? (
            <Text role="caption" color="var(--agents-fg-light)" testId={`${TEST_ID}-has-more`}>
              More people match than shown here.
            </Text>
          ) : null}
          <span className={styles.asOf}>
            <SnapshotAsOf readAt={list.readAt} testId={`${TEST_ID}-as-of`} />
          </span>
        </div>
      </div>
    </WidgetSurface>
  );
};
