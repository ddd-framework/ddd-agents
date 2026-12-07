import { readBlockFields } from "../../_shared/step-proposal/step-proposal-payload";
import { type ContactSource, isContactSource } from "./contact-values";

/** The wire name the backend writes (`ContactCardConversationWidget::WIDGET_TYPE`). */
export const CONTACT_CARD_WIDGET_TYPE = "ContactCard";

/** The most values of one list the widget shows (`ContactCardConversationWidget::MAX_VALUES_PER_FIELD`). */
export const CONTACT_CARD_MAX_VALUES = 10;

/** The longest notes text the widget shows (`ContactCardConversationWidget::MAX_NOTES_CHARACTERS`). */
export const CONTACT_CARD_MAX_NOTES_CHARACTERS = 1000;

/** One person as the contact widgets carry it (`ContactCardConversationWidget::buildContactFields()`). */
export interface ContactFields {
  /** The provider's resource name; null for a new contact. */
  contactId: string | null;
  name: string;
  emailAddresses: string[];
  /** The type of each e-mail by index (`work`, `home`, an own label); '' = none. */
  emailAddressTypes: string[];
  phoneNumbers: string[];
  /** The type of each number by index (`mobile`, `work` …); '' = none. */
  phoneNumberTypes: string[];
  organization: string | null;
  jobTitle: string | null;
  /** Postal addresses, one line each. */
  addresses: string[];
  /** The type of each address by index; '' = none. */
  addressTypes: string[];
  /** `Y-m-d`, or `--m-d` without a year. */
  birthday: string | null;
  /** Websites as text (never loaded, never a link). */
  websites: string[];
  notes: string | null;
  /** Label names. */
  groups: string[];
  source: ContactSource;
  /** The person's page at the provider; null when there is none. */
  webLink: string | null;
  hasPhoto: boolean;
}

/** The fields of a `ContactCard` block. */
export interface ContactCardPayload {
  connectionId: number | null;
  /** The connection's name; null for a block without one. */
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  contact: ContactFields;
  /** When the person was read (ISO 8601 with offset). */
  readAt: string | null;
}

export const readText = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

/** The non-empty strings of a list, at most `maximumCount`. */
export const readTextList = (value: unknown, maximumCount: number): string[] => {
  if (!Array.isArray(value)) return [];
  const texts: string[] = [];
  for (const entry of value) {
    const text = readText(entry);
    if (text !== null && texts.length < maximumCount) texts.push(text);
  }
  return texts;
};

/** One value of a typed list with its type ('' = none). */
export interface ContactTypedValue {
  value: string;
  type: string;
}

/**
 * A typed list and its types (`…Types`, by index), kept aligned: the non-empty values, at most `maximumCount`, each
 * with the type at its own index ('' when there is none or it is no text).
 */
export const readTypedTextList = (values: unknown, types: unknown, maximumCount: number): ContactTypedValue[] => {
  if (!Array.isArray(values)) return [];
  const typeList = Array.isArray(types) ? types : [];
  const typedValues: ContactTypedValue[] = [];
  values.forEach((entry, index) => {
    const value = readText(entry);
    if (value === null || typedValues.length >= maximumCount) return;
    typedValues.push({ value, type: readText(typeList[index]) ?? "" });
  });
  return typedValues;
};

/** The values of a contact's typed list with their types. */
export const toTypedValues = (values: readonly string[], types: readonly string[]): ContactTypedValue[] =>
  values.map((value, index) => ({ value, type: types[index] ?? "" }));

const readPositiveInteger = (value: unknown): number | null => {
  const number = typeof value === "number" ? value : typeof value === "string" && value.trim() !== "" ? Number(value) : Number.NaN;
  return Number.isInteger(number) && number > 0 ? number : null;
};

/**
 * One person of a block, or null without a name (a person is never shown nameless). Lists and notes are cut to the
 * widget's limits; an unknown source reads as My contacts.
 */
export const parseContactFields = (value: unknown): ContactFields | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const name = readText(fields.name);
  if (name === null) return null;
  const notes = readText(fields.notes);
  const emailAddresses = readTypedTextList(fields.emailAddresses, fields.emailAddressTypes, CONTACT_CARD_MAX_VALUES);
  const phoneNumbers = readTypedTextList(fields.phoneNumbers, fields.phoneNumberTypes, CONTACT_CARD_MAX_VALUES);
  const addresses = readTypedTextList(fields.addresses, fields.addressTypes, CONTACT_CARD_MAX_VALUES);
  return {
    contactId: readText(fields.contactId),
    name,
    emailAddresses: emailAddresses.map((typedValue) => typedValue.value),
    emailAddressTypes: emailAddresses.map((typedValue) => typedValue.type),
    phoneNumbers: phoneNumbers.map((typedValue) => typedValue.value),
    phoneNumberTypes: phoneNumbers.map((typedValue) => typedValue.type),
    organization: readText(fields.organization),
    jobTitle: readText(fields.jobTitle),
    addresses: addresses.map((typedValue) => typedValue.value),
    addressTypes: addresses.map((typedValue) => typedValue.type),
    birthday: readText(fields.birthday),
    websites: readTextList(fields.websites, CONTACT_CARD_MAX_VALUES),
    notes: notes !== null ? notes.slice(0, CONTACT_CARD_MAX_NOTES_CHARACTERS) : null,
    groups: readTextList(fields.groups, 20),
    source: isContactSource(fields.source) ? fields.source : "CONTACTS",
    webLink: readText(fields.webLink),
    hasPhoto: fields.hasPhoto === true,
  };
};

/** The payload of a `ContactCard` block, or null when it carries no person with a name. */
export const parseContactCardPayload = (payload: string | undefined): ContactCardPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  const contact = parseContactFields(fields.contact);
  if (contact === null) return null;
  return {
    connectionId: readPositiveInteger(fields.connectionId),
    connection: readText(fields.connection),
    connectionAddress: readText(fields.connectionAddress),
    provider: readText(fields.provider),
    contact,
    readAt: readText(fields.readAt),
  };
};
