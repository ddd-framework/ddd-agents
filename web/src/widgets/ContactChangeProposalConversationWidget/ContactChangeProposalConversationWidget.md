---
name: ContactChangeProposal
emitter: tool
summary: A contact write exactly as it will run — a new contact, each field before → after, the person deleted, a merge with gains and losses, or a label's people — with Run and Discard.
description: Written by the connection gate (never by the model) for each contact write (`createContact`, `updateContact`, `deleteContact`, `mergeContacts`, `changeContactGroupMembers`), bound to the stored step that waits for the owner's click, or in an unattended run to the approval request. Inside the proposal frame (state chip, "changed meanwhile", the outcome, Run / Discard through the step-confirmation port) it shows the kind of change with the account chip, the person and the agent's one-line reason (plain text), then the change itself — CREATE the new contact's fields, UPDATE each changed field with the old value struck and the new one marked (an emptied field reads "(empty)"), DELETE the fields that go, MERGE the donor (deleted afterwards) beside the survivor with what it takes over and what is lost, LINK/UNLINK the label (marked when new) with the people added and removed. Delete and merge are drawn as destructive. A block bound to nothing or naming an unknown kind renders nothing.
---

# ContactChangeProposalConversationWidget

## Description
The body sits inside `StepProposalShell`, which owns the state, the buttons and the "as of" line. The head (the
shell's `header` slot, the state chip on its first line, the body under it at full width) shows the person's initials
(a merge, a label change or a link without a person: the kind's mark), the kind of change ("New contact", "Change a
contact", "Delete a contact", "Merge two contacts", "Change a label") beside the account chip (`ConnectionChip`), and
the person's name (a merge: "donor → survivor"; muted for a delete). The body starts with the agent's reason — one line why, the write tool's `reason`, shown as written behind a quiet rule. E-mails, numbers
and addresses show each value with its type (Work, Mobile …) on both sides of a change, for a deleted person and on
the merge tiles.

- **CREATE**: one row per field of the new contact (organization, job title, e-mails, numbers, addresses, birthday,
  websites, notes, labels), only the new value. Run: "Save the contact".
- **UPDATE**: one row per changed field (`changes`): field name, the old value struck, an arrow, the new value on a
  soft success tint. Run: "Save the change".
- **DELETE**: one row per field the person carries, only the old value. Run: "Delete the contact" (destructive).
- **MERGE**: the title "donor → survivor", two flat tiles — the donor with "Deleted after the merge", the survivor
  with "Stays and takes over:" and one "+ field: value" line per gain — then the losses ("Lost: field “value”", the
  donor's photo as its own line) or "Nothing is lost.". Run: "Merge the contacts" (destructive).
- **LINK / UNLINK**: the label with a "New label" chip when it is created, "Add %name%" and "Remove %name%" per
  person, and "and %count% more person" for people past the cap. Run: "Change the group".

Values are the owner's data, shown as written; field names and interface lines are text keys.

## Data structure
```ts
interface ContactChangeProposalPayload {
  stepConfirmationId?: number;  // bound to a stored step (attended) …
  approvalRequestId?: number;   // … or to an approval request (unattended)
  contentHash: string;
  changeKind: "CREATE" | "UPDATE" | "DELETE" | "MERGE" | "LINK" | "UNLINK";
  connection?: string;          // the account the step runs through (chip)
  connectionAddress?: string;
  provider?: string;
  contactName?: string;
  contactId?: string;
  reason?: string;              // the agent's one line why, plain text, at most 200 characters
  changes?: Array<{             // UPDATE
    field: string; before: string; after: string;
    beforeValues?: string[]; beforeTypes?: string[];   // a typed list with a type on either side
    afterValues?: string[]; afterTypes?: string[];
  }>;
  contact?: ContactFields;                                                 // CREATE, DELETE (ContactCard's contact)
  donor?: { contactId?: string; name: string; emailAddresses?: string[]; emailAddressTypes?: string[]; phoneNumbers?: string[]; phoneNumberTypes?: string[]; organization?: string };
  survivor?: { /* as donor */ gains?: Array<{ field: string; value: string }> };
  losses?: Array<{ field: string; value: string }>;                         // MERGE
  group?: { groupId?: string; name: string; isNew: boolean };              // LINK, UNLINK
  addContacts?: Array<{ contactId: string; name: string }>;                // at most 25
  removeContacts?: Array<{ contactId: string; name: string }>;             // at most 25
  unnamedMemberCount?: number;
  readAt?: string;
}
```

## Test ids
`contact-change-proposal-widget` (root, with the shell's `-run`, `-discard`, `-status`, `-changed`, `-result`,
`-problem`, `-awaiting-approval`, `-unavailable`, `-loading`, `-as-of`), `-kind`, `-connection`, `-name`, `-reason`,
`-change-<field>` with `-before` / `-after` (a typed list: `-before-value-<i>` / `-after-value-<i>` with `-type`),
`-donor` (`-donor-type`), `-survivor` (`-survivor-type`), `-survivor-gain-<i>`, `-losses`, `-loss-<i>`, `-group`,
`-member-<contactId>`, `-unnamed-members`.
