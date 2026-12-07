import { useMemo } from "react";
import { Text } from "../../provider/components";
import { ModelText } from "../../kit/ModelText/ModelText";
import { AgentsLink } from "../../provider/link-navigation";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetStatusChip, WidgetSurface } from "../_shared/modern";
import { ConnectionChip } from "../_shared/connections/ConnectionChip";
import { SnapshotAsOf } from "../_shared/connections/SnapshotAsOf";
import { SnapshotBody, SnapshotReconnectNotice } from "../_shared/connections/SnapshotReconnectNotice";
import { useSnapshotConnection } from "../_shared/connections/use-snapshot-connection";
import { connectionProviderName } from "../_shared/connections/connection-values";
import { ContactAvatar } from "./ContactAvatar/ContactAvatar";
import { ContactCardDetails } from "./ContactCardDetails/ContactCardDetails";
import { type ContactCardPayload, parseContactCardPayload } from "./shared/contact-card-payload";
import { CONTACT_SOURCE_NAME, CONTACT_SOURCE_READ_ONLY_LINE, readSafeWebLink } from "./shared/contact-values";
import styles from "./ContactCardConversationWidget.module.scss";

const TEST_ID = "contact-card-widget";

/**
 * `ContactCard` (written by `getContact`, never by the model): one person of a connected address book as it was read —
 * initials (never a photo), name, job and organization, the source and the account, e-mails and numbers (copyable),
 * addresses (each with its type: Work, Mobile …), birthday, websites (as text, never loaded), labels, notes (plain text, long ones folded), the "as of" line
 * and the person's page at the provider. Data-complete: nothing is read again. A block without a named person renders
 * nothing.
 */
export const ContactCardConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload } = props;
  const parsedPayload = useMemo(() => parseContactCardPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block names no person" : undefined,
  );
  if (parsedPayload === null) return null;
  return <ContactCardBody card={parsedPayload} />;
};

interface ContactCardBodyProps {
  card: ContactCardPayload;
}

const ContactCardBody = ({ card }: ContactCardBodyProps) => {
  const { contact } = card;
  const roleLine = [contact.jobTitle, contact.organization].filter((part): part is string => part !== null).join(" · ");
  const readOnlyLine = CONTACT_SOURCE_READ_ONLY_LINE[contact.source] ?? null;
  const webLink = readSafeWebLink(contact.webLink);
  const snapshotConnection = useSnapshotConnection(card.connectionId);
  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root} data-source={contact.source}>
        <div className={styles.head}>
          <ContactAvatar name={contact.name} testId={`${TEST_ID}-avatar`} />
          <div className={styles.identity}>
            <ModelText role="body" weight="bold" testId={`${TEST_ID}-name`}>
              {contact.name}
            </ModelText>
            {roleLine !== "" ? (
              <ModelText role="caption" color="var(--agents-fg-light)" testId={`${TEST_ID}-organization`}>
                {roleLine}
              </ModelText>
            ) : null}
            <div className={styles.chips}>
              <span data-testid={`${TEST_ID}-source`}>
                <WidgetStatusChip tone="neutral" compact>
                  {CONTACT_SOURCE_NAME[contact.source]}
                </WidgetStatusChip>
              </span>
              {card.connection !== null ? (
                <ConnectionChip name={card.connection} provider={card.provider} address={card.connectionAddress} testId={`${TEST_ID}-connection`} />
              ) : null}
            </div>
          </div>
        </div>
        <SnapshotBody isStale={snapshotConnection.needsReconnect} testId={`${TEST_ID}-body`}>
          <ContactCardDetails contact={contact} testId={TEST_ID} />
        </SnapshotBody>
        <SnapshotReconnectNotice snapshotConnection={snapshotConnection} testId={TEST_ID} />
        {readOnlyLine !== null ? (
          <Text role="caption" color="var(--agents-fg-light)" testId={`${TEST_ID}-read-only`}>
            {readOnlyLine}
          </Text>
        ) : null}
        <div className={styles.footer}>
          <SnapshotAsOf readAt={card.readAt} testId={`${TEST_ID}-as-of`} />
          {webLink !== null ? (
            <AgentsLink className={styles.openLink} href={webLink} data-testid={`${TEST_ID}-open`}>
              <Text role="caption" weight="medium" color="var(--agents-fg-cta)" replacements={{ provider: connectionProviderName(card.provider) }}>
                {"Open at %provider%"}
              </Text>
            </AgentsLink>
          ) : null}
        </div>
      </div>
    </WidgetSurface>
  );
};
