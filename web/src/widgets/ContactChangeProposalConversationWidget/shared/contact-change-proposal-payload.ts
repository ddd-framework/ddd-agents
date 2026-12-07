import { parseStepProposalBinding, readBlockFields, type StepProposalBinding } from "../../_shared/step-proposal/step-proposal-payload";
import {
  CONTACT_CARD_MAX_VALUES,
  type ContactFields,
  type ContactTypedValue,
  parseContactFields,
  readText,
  readTypedTextList,
  toTypedValues,
} from "../../ContactCardConversationWidget/shared/contact-card-payload";

/** The wire name the backend writes (`ContactChangeProposalConversationWidget::WIDGET_TYPE`). */
export const CONTACT_CHANGE_PROPOSAL_WIDGET_TYPE = "ContactChangeProposal";

/** The kinds of change, exactly `ContactChangeProposalConversationWidget::CHANGE_KINDS`. */
export const CONTACT_CHANGE_KINDS = ["CREATE", "UPDATE", "DELETE", "MERGE", "LINK", "UNLINK"] as const;

export type ContactChangeKind = (typeof CONTACT_CHANGE_KINDS)[number];

/** The most people a label change names per direction (`ContactChangeProposalConversationWidget::MAX_MEMBERS`). */
export const CONTACT_CHANGE_MAX_MEMBERS = 25;

/** The longest reason line (`ContactChangeProposalConversationWidget::MAX_REASON_CHARACTERS`). */
export const CONTACT_CHANGE_MAX_REASON_CHARACTERS = 200;

/** One field of a person before and after the change; '' = no value. */
export interface ContactFieldChange {
  field: string;
  before: string;
  after: string;
  /** A typed list whose values carry a type: the values with their types, before and after (else null: the text). */
  beforeValues: ContactTypedValue[] | null;
  afterValues: ContactTypedValue[] | null;
}

/** One value a merge moves or loses. */
export interface ContactFieldValue {
  field: string;
  value: string;
}

/** One side of a merge. */
export interface ContactMergeSide {
  contactId: string | null;
  name: string;
  emailAddresses: ContactTypedValue[];
  phoneNumbers: ContactTypedValue[];
  organization: string | null;
  /** What the survivor takes over from the donor (the survivor only). */
  gains: ContactFieldValue[];
}

/** One person a label change adds or removes. */
export interface ContactGroupMember {
  contactId: string;
  name: string;
}

/** The label of a label change. */
export interface ContactGroupChange {
  groupId: string | null;
  name: string;
  isNew: boolean;
}

/** The fields of a `ContactChangeProposal` block. */
export interface ContactChangeProposalPayload {
  binding: StepProposalBinding;
  changeKind: ContactChangeKind;
  /** The account the step runs through (the chip); null for a block written without it. */
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  /** The agent's one line why this change (plain text); null without one. */
  reason: string | null;
  contactName: string | null;
  contactId: string | null;
  /** UPDATE: the changed fields. */
  changes: ContactFieldChange[];
  /** CREATE: the new contact; DELETE: the contact deleted. */
  contact: ContactFields | null;
  /** MERGE: the donor (deleted) and the survivor. */
  donor: ContactMergeSide | null;
  survivor: ContactMergeSide | null;
  /** MERGE: what the merge loses. */
  losses: ContactFieldValue[];
  /** LINK / UNLINK: the label and the people. */
  group: ContactGroupChange | null;
  addContacts: ContactGroupMember[];
  removeContacts: ContactGroupMember[];
  /** People of the change past the cap, not named. */
  unnamedMemberCount: number;
}

const isRecord = (value: unknown): value is Record<string, unknown> => typeof value === "object" && value !== null && !Array.isArray(value);

const readString = (value: unknown): string => (typeof value === "string" ? value.trim() : "");

const readFieldValues = (value: unknown): ContactFieldValue[] =>
  (Array.isArray(value) ? value : [])
    .filter(isRecord)
    .map((entry) => ({ field: readString(entry.field), value: readString(entry.value) }))
    .filter((entry) => entry.field !== "");

const readMergeSide = (value: unknown): ContactMergeSide | null => {
  if (!isRecord(value)) return null;
  const name = readText(value.name);
  if (name === null) return null;
  return {
    contactId: readText(value.contactId),
    name,
    emailAddresses: readTypedTextList(value.emailAddresses, value.emailAddressTypes, CONTACT_CARD_MAX_VALUES),
    phoneNumbers: readTypedTextList(value.phoneNumbers, value.phoneNumberTypes, CONTACT_CARD_MAX_VALUES),
    organization: readText(value.organization),
    gains: readFieldValues(value.gains),
  };
};

const readMembers = (value: unknown): ContactGroupMember[] => {
  const members: ContactGroupMember[] = [];
  for (const entry of Array.isArray(value) ? value : []) {
    if (!isRecord(entry) || members.length >= CONTACT_CHANGE_MAX_MEMBERS) continue;
    const contactId = readText(entry.contactId);
    if (contactId === null) continue;
    members.push({ contactId, name: readText(entry.name) ?? contactId });
  }
  return members;
};

const readGroup = (value: unknown): ContactGroupChange | null => {
  if (!isRecord(value)) return null;
  const name = readText(value.name);
  if (name === null) return null;
  return { groupId: readText(value.groupId), name, isNew: value.isNew === true };
};

/**
 * The payload of a `ContactChangeProposal` block, or null when it is bound to nothing (a proposal is written only
 * bound) or names an unknown kind of change.
 */
export const parseContactChangeProposalPayload = (payload: string | undefined): ContactChangeProposalPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  const binding = parseStepProposalBinding(fields);
  if (binding === null || !(CONTACT_CHANGE_KINDS as readonly (string | null)[]).includes(binding.changeKind)) return null;
  const changes = (Array.isArray(fields.changes) ? fields.changes : [])
    .filter(isRecord)
    .map((entry) => ({
      field: readString(entry.field),
      before: readString(entry.before),
      after: readString(entry.after),
      beforeValues: Array.isArray(entry.beforeValues) ? readTypedTextList(entry.beforeValues, entry.beforeTypes, CONTACT_CARD_MAX_VALUES) : null,
      afterValues: Array.isArray(entry.afterValues) ? readTypedTextList(entry.afterValues, entry.afterTypes, CONTACT_CARD_MAX_VALUES) : null,
    }))
    .filter((entry) => entry.field !== "");
  const reason = readText(fields.reason);
  const unnamedMemberCount = typeof fields.unnamedMemberCount === "number" && fields.unnamedMemberCount > 0 ? Math.floor(fields.unnamedMemberCount) : 0;
  return {
    binding,
    changeKind: binding.changeKind as ContactChangeKind,
    connection: readText(fields.connection),
    connectionAddress: readText(fields.connectionAddress),
    provider: readText(fields.provider),
    reason: reason !== null ? reason.replace(/\s+/gu, " ").slice(0, CONTACT_CHANGE_MAX_REASON_CHARACTERS) : null,
    contactName: readText(fields.contactName),
    contactId: readText(fields.contactId),
    changes,
    contact: parseContactFields(fields.contact),
    donor: readMergeSide(fields.donor),
    survivor: readMergeSide(fields.survivor),
    losses: readFieldValues(fields.losses),
    group: readGroup(fields.group),
    addContacts: readMembers(fields.addContacts),
    removeContacts: readMembers(fields.removeContacts),
    unnamedMemberCount,
  };
};

/**
 * The fields of a person a create or a delete names, one change each: the new value (CREATE) or the value that goes
 * (DELETE); e-mails, numbers and addresses that carry a type keep it. The name is the widget's head, not a row.
 */
export const buildContactFieldChanges = (contact: ContactFields, isRemoval: boolean): ContactFieldChange[] => {
  const typedLists: Readonly<Record<string, ContactTypedValue[]>> = {
    emailAddresses: toTypedValues(contact.emailAddresses, contact.emailAddressTypes),
    phoneNumbers: toTypedValues(contact.phoneNumbers, contact.phoneNumberTypes),
    addresses: toTypedValues(contact.addresses, contact.addressTypes),
  };
  const values: { field: string; value: string }[] = [
    { field: "organization", value: contact.organization ?? "" },
    { field: "jobTitle", value: contact.jobTitle ?? "" },
    { field: "emailAddresses", value: contact.emailAddresses.join(", ") },
    { field: "phoneNumbers", value: contact.phoneNumbers.join(", ") },
    { field: "addresses", value: contact.addresses.join("; ") },
    { field: "birthday", value: contact.birthday ?? "" },
    { field: "websites", value: contact.websites.join(", ") },
    { field: "notes", value: contact.notes ?? "" },
    { field: "groups", value: contact.groups.join(", ") },
  ];
  return values
    .filter((entry) => entry.value !== "")
    .map((entry) => {
      const typedValues = typedLists[entry.field] ?? [];
      const typedList = typedValues.some((typedValue) => typedValue.type !== "") ? typedValues : null;
      return isRemoval
        ? { field: entry.field, before: entry.value, after: "", beforeValues: typedList, afterValues: null }
        : { field: entry.field, before: "", after: entry.value, beforeValues: null, afterValues: typedList };
    });
};
