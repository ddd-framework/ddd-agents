import type { AgentsIconName } from "../../../provider/components";
import { textKey } from "../../../provider/text-key";

/*
 * The values the contact widgets share (`ContactCard`, `ContactsList`, `ContactChangeProposal`): the sources
 * (`AgentConnectionContact::SOURCES`), the names of the fields a change names, the initials of a person and the
 * birthday as the owner reads it. A person's own data (names, addresses, notes) is never translated.
 */

/** The sources of a person, exactly `AgentConnectionContact::SOURCES`. */
export const CONTACT_SOURCES = ["CONTACTS", "OTHER_CONTACTS", "DIRECTORY"] as const;

export type ContactSource = (typeof CONTACT_SOURCES)[number];

/** Whether a string is a known source. */
export const isContactSource = (value: unknown): value is ContactSource =>
  typeof value === "string" && (CONTACT_SOURCES as readonly string[]).includes(value);

/** The name of each source (the chip beside a person). */
export const CONTACT_SOURCE_NAME: Readonly<Record<ContactSource, string>> = {
  CONTACTS: textKey("My contacts"),
  OTHER_CONTACTS: textKey("Other contacts"),
  DIRECTORY: textKey("Directory"),
};

/** The line under a read-only person (a person of the directory or of Other contacts cannot be changed here). */
export const CONTACT_SOURCE_READ_ONLY_LINE: Readonly<Partial<Record<ContactSource, string>>> = {
  OTHER_CONTACTS: textKey("Saved from mail: read only."),
  DIRECTORY: textKey("From the organization's directory: read only."),
};

/** The name of each field a contact change names (`ContactChangeProposalConversationWidget::UPDATE_FIELDS`, merges). */
export const CONTACT_FIELD_NAME: Readonly<Record<string, string>> = {
  name: textKey("Name"),
  emailAddresses: textKey("E-mail"),
  phoneNumbers: textKey("Phone"),
  organization: textKey("Organization"),
  jobTitle: textKey("Job title"),
  addresses: textKey("Address"),
  birthday: textKey("Birthday"),
  websites: textKey("Website"),
  notes: textKey("Notes"),
  groups: textKey("Labels"),
  photo: textKey("Photo"),
};

/** The icon of a field's row. */
export const CONTACT_FIELD_ICON: Readonly<Record<string, AgentsIconName>> = {
  emailAddresses: "mail",
  phoneNumbers: "phone",
  addresses: "location",
  birthday: "calendar",
  websites: "link",
  groups: "tag",
  notes: "text",
};

/**
 * The name of each standard value type (Google People `type`, compared without case). Any other type is the owner's own
 * label and is shown as written.
 */
export const CONTACT_VALUE_TYPE_NAME: Readonly<Record<string, string>> = {
  work: textKey("Work"),
  home: textKey("Home"),
  other: textKey("Other"),
  mobile: textKey("Mobile"),
  main: textKey("Main"),
  workmobile: textKey("Work mobile"),
  homefax: textKey("Home fax"),
  workfax: textKey("Work fax"),
  otherfax: textKey("Other fax"),
  pager: textKey("Pager"),
  workpager: textKey("Work pager"),
  googlevoice: textKey("Google Voice"),
};

/** The text key of a standard value type, or null for the owner's own label (shown as written) or no type. */
export const findContactValueTypeKey = (type: string): string | null => CONTACT_VALUE_TYPE_NAME[type.trim().toLowerCase()] ?? null;

/** Up to two initials of a name (first letters of the first and the last word); "?" for a name without letters. */
export const buildContactInitials = (name: string): string => {
  const words = name
    .trim()
    .split(/\s+/u)
    .map((word) => word.replace(/[^\p{L}\p{N}]/gu, ""))
    .filter((word) => word !== "");
  if (words.length === 0) return "?";
  const firstLetter = Array.from(words[0]!)[0] ?? "";
  const lastLetter = words.length > 1 ? (Array.from(words[words.length - 1]!)[0] ?? "") : "";
  return (firstLetter + lastLetter).toLocaleUpperCase();
};

/**
 * A birthday (`Y-m-d`, or `--m-d` without a year) as the owner reads it: day and month, with the year when known. The
 * date is formatted in UTC (a date has no time zone). An unreadable value is shown as it is.
 */
export const formatContactBirthday = (birthday: string, locale: string | undefined): string => {
  const fullDate = /^(\d{4})-(\d{2})-(\d{2})$/u.exec(birthday);
  const yearlessDate = /^--(\d{2})-(\d{2})$/u.exec(birthday);
  try {
    if (fullDate) {
      const moment = Date.UTC(Number(fullDate[1]), Number(fullDate[2]) - 1, Number(fullDate[3]));
      return new Intl.DateTimeFormat(locale, { dateStyle: "long", timeZone: "UTC" }).format(moment);
    }
    if (yearlessDate) {
      // a leap year, so that 29 February stays a valid day
      const moment = Date.UTC(2000, Number(yearlessDate[1]) - 1, Number(yearlessDate[2]));
      return new Intl.DateTimeFormat(locale, { day: "numeric", month: "long", timeZone: "UTC" }).format(moment);
    }
  } catch {
    return birthday;
  }
  return birthday;
};

/** A link to the provider's page of a person: only an https address (anything else is not offered). */
export const readSafeWebLink = (webLink: string | null | undefined): string | null =>
  typeof webLink === "string" && /^https:\/\/[^\s]+$/iu.test(webLink.trim()) ? webLink.trim() : null;
