import { useMemo } from "react";
import type { AgentsIconName } from "../../provider/components";
import { textKey } from "../../provider/text-key";
import { ModelText } from "../../kit/ModelText/ModelText";
import { mayUseServerGuardedControls, type PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { StepProposalShell } from "../_shared/step-proposal/StepProposalShell";
import { ContactChangeProposalHead } from "./ContactChangeProposalHead/ContactChangeProposalHead";
import { ContactFieldChangeRow } from "./ContactFieldChangeRow/ContactFieldChangeRow";
import { ContactGroupMembersChange } from "./ContactGroupMembersChange/ContactGroupMembersChange";
import { ContactMergeSides } from "./ContactMergeSides/ContactMergeSides";
import {
  buildContactFieldChanges,
  type ContactChangeKind,
  type ContactChangeProposalPayload,
  parseContactChangeProposalPayload,
} from "./shared/contact-change-proposal-payload";
import styles from "./ContactChangeProposalConversationWidget.module.scss";

const TEST_ID = "contact-change-proposal-widget";

/** What each kind of change is called above the person, its run button and its icon. */
const CHANGE_KIND_LOOK: Readonly<Record<ContactChangeKind, { kindLabel: string; runLabel: string; icon: AgentsIconName; isDestructive: boolean }>> = {
  CREATE: { kindLabel: textKey("New contact"), runLabel: textKey("Save the contact"), icon: "add", isDestructive: false },
  UPDATE: { kindLabel: textKey("Change a contact"), runLabel: textKey("Save the change"), icon: "edit", isDestructive: false },
  DELETE: { kindLabel: textKey("Delete a contact"), runLabel: textKey("Delete the contact"), icon: "trash", isDestructive: true },
  MERGE: { kindLabel: textKey("Merge two contacts"), runLabel: textKey("Merge the contacts"), icon: "branch", isDestructive: true },
  LINK: { kindLabel: textKey("Change a label"), runLabel: textKey("Change the group"), icon: "tag", isDestructive: false },
  UNLINK: { kindLabel: textKey("Change a label"), runLabel: textKey("Change the group"), icon: "tag", isDestructive: false },
};

/**
 * `ContactChangeProposal` (written by the connection gate for a contact write, never by the model): the exact change
 * the owner runs or discards, under the account it runs through and the agent's one-line reason — a new contact, each changed field before → after, the person deleted, a merge (donor →
 * survivor, what it takes over, what is lost) or the people added to or removed from a label — inside the proposal
 * frame (`StepProposalShell`: the step's state, "changed meanwhile", Run / Discard through the step-confirmation port).
 * Delete and merge are drawn as destructive. A block bound to nothing renders nothing.
 */
export const ContactChangeProposalConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload } = props;
  // a stored step: the server's state decides the buttons, not the age of the message
  const interactive = mayUseServerGuardedControls(props);
  const parsedPayload = useMemo(() => parseContactChangeProposalPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block is bound to no step or names no known change" : undefined,
  );
  if (parsedPayload === null) return null;
  const look = CHANGE_KIND_LOOK[parsedPayload.changeKind];
  return (
    <StepProposalShell
      binding={parsedPayload.binding}
      runLabel={look.runLabel}
      runIcon={look.icon}
      isDestructive={look.isDestructive}
      interactive={interactive}
      testId={TEST_ID}
      header={<ContactChangeProposalHead proposal={parsedPayload} kindLabel={look.kindLabel} kindIcon={look.icon} testId={TEST_ID} />}
    >
      <ContactChangeProposalBody proposal={parsedPayload} />
    </StepProposalShell>
  );
};

interface ContactChangeProposalBodyProps {
  proposal: ContactChangeProposalPayload;
}

const ContactChangeProposalBody = ({ proposal }: ContactChangeProposalBodyProps) => {
  const fieldChanges =
    proposal.changeKind === "UPDATE"
      ? proposal.changes
      : (proposal.changeKind === "CREATE" || proposal.changeKind === "DELETE") && proposal.contact !== null
        ? buildContactFieldChanges(proposal.contact, proposal.changeKind === "DELETE")
        : [];
  return (
    <div className={styles.root} data-change-kind={proposal.changeKind}>
      {proposal.reason !== null ? (
        <div className={styles.reason}>
          <ModelText role="help" color="var(--agents-fg-light)" testId={`${TEST_ID}-reason`}>
            {proposal.reason}
          </ModelText>
        </div>
      ) : null}
      {proposal.changeKind === "MERGE" && proposal.donor !== null && proposal.survivor !== null ? (
        <ContactMergeSides donor={proposal.donor} survivor={proposal.survivor} losses={proposal.losses} testId={TEST_ID} />
      ) : null}
      {fieldChanges.length > 0 ? (
        <dl className={styles.changes}>
          {fieldChanges.map((change) => (
            <ContactFieldChangeRow
              key={change.field}
              change={change}
              showsEmptyAfter={proposal.changeKind !== "DELETE"}
              testId={`${TEST_ID}-change-${change.field}`}
            />
          ))}
        </dl>
      ) : null}
      {(proposal.changeKind === "LINK" || proposal.changeKind === "UNLINK") && proposal.group !== null ? (
        <ContactGroupMembersChange
          group={proposal.group}
          addContacts={proposal.addContacts}
          removeContacts={proposal.removeContacts}
          unnamedMemberCount={proposal.unnamedMemberCount}
          testId={TEST_ID}
        />
      ) : null}
    </div>
  );
};
