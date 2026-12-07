import type { AgentsIconName } from "../../../provider/components";
import { Icon, Text } from "../../../provider/components";
import { ModelText } from "../../../kit/ModelText/ModelText";
import { ConnectionChip } from "../../_shared/connections/ConnectionChip";
import { ContactAvatar } from "../../ContactCardConversationWidget/ContactAvatar/ContactAvatar";
import type { ContactChangeProposalPayload } from "../shared/contact-change-proposal-payload";
import styles from "./ContactChangeProposalHead.module.scss";

export interface ContactChangeProposalHeadProps {
  proposal: ContactChangeProposalPayload;
  /** The kind of change as a text key ("Change a contact"). */
  kindLabel: string;
  kindIcon: AgentsIconName;
  /** The widget's root test id; the parts are `<testId>-<part>`. */
  testId: string;
}

/**
 * The proposal's first lines, beside the step's state chip: the person's initials (a merge: its mark), the kind of
 * change with the account it runs through, then whom it changes — the person, a merge as "donor → survivor", a label
 * by its name.
 */
export const ContactChangeProposalHead = (props: ContactChangeProposalHeadProps) => {
  const { proposal, kindLabel, kindIcon, testId } = props;
  const isMerge = proposal.changeKind === "MERGE";
  const isLabelChange = proposal.changeKind === "LINK" || proposal.changeKind === "UNLINK";
  const personName = proposal.contactName ?? proposal.contact?.name ?? proposal.survivor?.name ?? null;
  const title =
    isMerge && proposal.donor !== null && proposal.survivor !== null
      ? `${proposal.donor.name} → ${proposal.survivor.name}`
      : isLabelChange
        ? null
        : personName;
  return (
    <div className={styles.root}>
      {isMerge || isLabelChange || personName === null ? (
        <span className={styles.mark} aria-hidden>
          <Icon name={kindIcon} size="small" />
        </span>
      ) : (
        <ContactAvatar name={personName} isMuted={proposal.changeKind === "DELETE"} testId={`${testId}-avatar`} />
      )}
      <div className={styles.lines}>
        <div className={styles.kicker}>
          <span className={styles.kind} data-testid={`${testId}-kind`}>
            {isMerge || isLabelChange || personName === null ? null : <Icon name={kindIcon} size="small" />}
            <Text role="caption" color="var(--agents-fg-light)">
              {kindLabel}
            </Text>
          </span>
          {proposal.connection !== null ? (
            <ConnectionChip name={proposal.connection} provider={proposal.provider} address={proposal.connectionAddress} testId={`${testId}-connection`} />
          ) : null}
        </div>
        {title !== null ? (
          <ModelText role="body" weight="bold" testId={`${testId}-name`}>
            {title}
          </ModelText>
        ) : null}
      </div>
    </div>
  );
};
