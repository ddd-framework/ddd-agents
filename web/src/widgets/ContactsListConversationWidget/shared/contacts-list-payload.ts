import { readBlockFields } from "../../_shared/step-proposal/step-proposal-payload";
import { type ContactFields, parseContactFields, readText, readTextList } from "../../ContactCardConversationWidget/shared/contact-card-payload";
import { type ContactSource, isContactSource } from "../../ContactCardConversationWidget/shared/contact-values";

/** The wire name the backend writes (`ContactsListConversationWidget::WIDGET_TYPE`). */
export const CONTACTS_LIST_WIDGET_TYPE = "ContactsList";

/** The most people one list shows (`ContactsListConversationWidget::MAX_CONTACTS`). */
export const CONTACTS_LIST_MAX_CONTACTS = 25;

/** The most names one row's "same e-mail as" hint names (`ContactsListConversationWidget::MAX_SAME_EMAIL_NAMES`). */
export const CONTACTS_LIST_MAX_SAME_EMAIL_NAMES = 3;

/** One row of the list. */
export interface ContactsListRowFields {
  contactId: string;
  name: string;
  primaryEmail: string | null;
  /** The first e-mail's type (`work`, `home`, an own label); '' = none. */
  primaryEmailType: string;
  primaryPhone: string | null;
  /** The first number's type (`mobile`, `work` …); '' = none. */
  primaryPhoneType: string;
  organization: string | null;
  source: ContactSource;
  /** The row's connection, in a list over several connections; null otherwise. */
  connection: string | null;
  /**
   * What the read returned beyond the row, as a card body for the inline expand (labels never: their names would need
   * a read); null when the row shows everything.
   */
  details: ContactFields | null;
  /** The names of the other listed rows that share an e-mail with this one (a hint: they stay separate people). */
  sameEmailAs: string[];
}

/** The fields of a `ContactsList` block. */
export interface ContactsListPayload {
  connectionId: number | null;
  /** The connection's name; null for a list over several connections (each row names its own). */
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  /** The search the list answers; null for the members of a label. */
  query: string | null;
  /** The label whose members the list shows; null for a search. */
  groupId: string | null;
  groupName: string | null;
  contacts: ContactsListRowFields[];
  /** More people matched than the list shows. */
  hasMore: boolean;
  readAt: string | null;
}

const readRow = (value: unknown): ContactsListRowFields | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const contactId = readText(fields.contactId);
  const name = readText(fields.name);
  if (contactId === null || name === null) return null;
  const source = isContactSource(fields.source) ? fields.source : "CONTACTS";
  const organization = readText(fields.organization);
  const detailFields = typeof fields.details === "object" && fields.details !== null && !Array.isArray(fields.details) ? fields.details : null;
  // the details are a card body of the row's person: its name, source and organization come from the row
  const details = detailFields !== null ? parseContactFields({ ...detailFields, name, source, organization, contactId, groups: [] }) : null;
  return {
    contactId,
    name,
    primaryEmail: readText(fields.primaryEmail),
    primaryEmailType: readText(fields.primaryEmailType) ?? "",
    primaryPhone: readText(fields.primaryPhone),
    primaryPhoneType: readText(fields.primaryPhoneType) ?? "",
    organization,
    source,
    connection: readText(fields.connection),
    details,
    sameEmailAs: readTextList(fields.sameEmailAs, CONTACTS_LIST_MAX_SAME_EMAIL_NAMES),
  };
};

/**
 * The payload of a `ContactsList` block, or null when it is no list (no `contacts` array). Rows without an id or a name
 * are left out, the same person twice is shown once, at most 25 rows (more counts as `hasMore`).
 */
export const parseContactsListPayload = (payload: string | undefined): ContactsListPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null || !Array.isArray(fields.contacts)) return null;
  const contacts: ContactsListRowFields[] = [];
  const seenRowKeys = new Set<string>();
  let isCut = false;
  for (const value of fields.contacts) {
    const row = readRow(value);
    if (row === null) continue;
    const rowKey = `${row.connection ?? ""}|${row.contactId}`;
    if (seenRowKeys.has(rowKey)) continue;
    if (contacts.length >= CONTACTS_LIST_MAX_CONTACTS) {
      isCut = true;
      break;
    }
    seenRowKeys.add(rowKey);
    contacts.push(row);
  }
  const connectionId = typeof fields.connectionId === "number" && Number.isInteger(fields.connectionId) && fields.connectionId > 0 ? fields.connectionId : null;
  return {
    connectionId,
    connection: readText(fields.connection),
    connectionAddress: readText(fields.connectionAddress),
    provider: readText(fields.provider),
    query: typeof fields.query === "string" ? fields.query.trim() : null,
    groupId: readText(fields.groupId),
    groupName: readText(fields.groupName),
    contacts,
    hasMore: fields.hasMore === true || isCut,
    readAt: readText(fields.readAt),
  };
};

/**
 * The part of a row's test id: the person's id; the same person again (a search over two connections of one account)
 * gets its position after it.
 */
export const buildContactsListRowTestKey = (rows: readonly ContactsListRowFields[], index: number): string => {
  const contactId = rows[index]?.contactId ?? String(index);
  return rows.slice(0, index).some((row) => row.contactId === contactId) ? `${contactId}-${index}` : contactId;
};
