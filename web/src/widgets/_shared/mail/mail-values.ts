/*
 * The values both mail snapshot widgets (`MailMessages`, `MailThread`) read and show the same way: the plain fields of a
 * block, the sender's initials, the moment of a mail, the size of an attachment and the provider's link. No styling.
 */

/** A string field, trimmed; empty when the field is no string. */
export const readMailText = (value: unknown): string => (typeof value === "string" ? value.trim() : "");

/** A string field kept as written (a body); empty when the field is no string. */
export const readMailRawText = (value: unknown): string => (typeof value === "string" ? value : "");

/** A non-empty string field, trimmed, or null. */
export const readOptionalMailText = (value: unknown): string | null => {
  const text = readMailText(value);
  return text === "" ? null : text;
};

/** The non-empty strings of a list field; anything that is no list of strings counts as none. */
export const readMailAddresses = (value: unknown, maximum: number): string[] =>
  Array.isArray(value)
    ? value
        .filter((address): address is string => typeof address === "string")
        .map((address) => address.trim())
        .filter((address) => address !== "")
        .slice(0, maximum)
    : [];

/** A positive integer field (an id, a count), or null. */
export const readMailPositiveInteger = (value: unknown): number | null => {
  const number = typeof value === "number" ? value : typeof value === "string" && value.trim() !== "" ? Number(value) : Number.NaN;
  return Number.isInteger(number) && number > 0 ? number : null;
};

/** A text cut to at most `maximum` characters, the cut marked with an ellipsis. */
export const cutMailText = (text: string, maximum: number): string =>
  text.length <= maximum ? text : `${text.slice(0, Math.max(0, maximum - 1)).trimEnd()}…`;

/**
 * The provider's own page of a mail or thread, when the block carries an https address; anything else (another scheme,
 * a broken address) is no link.
 */
export const readMailWebLink = (value: unknown): string | null => {
  const link = readMailText(value);
  if (link === "") return null;
  try {
    return new URL(link).protocol === "https:" ? link : null;
  } catch {
    return null;
  }
};

/** The initials of a sender: the first letters of the first and last word of the name, else of the address. */
export const readMailInitials = (name: string | null, address: string): string => {
  const words = (name ?? address.split("@")[0] ?? "")
    .split(/[\s._-]+/)
    .map((word) => word.replace(/[^\p{L}\p{N}]/gu, ""))
    .filter((word) => word !== "");
  if (words.length === 0) return "?";
  const first = words[0]!.charAt(0);
  const last = words.length > 1 ? words[words.length - 1]!.charAt(0) : "";
  return `${first}${last}`.toLocaleUpperCase();
};

/** The calendar day of a moment in a time zone, as `YYYY-MM-DD` (to compare two moments' days). */
const readDayKey = (moment: number, timeZone: string | undefined): string => {
  try {
    return new Intl.DateTimeFormat("en-CA", { year: "numeric", month: "2-digit", day: "2-digit", timeZone }).format(moment);
  } catch {
    return new Intl.DateTimeFormat("en-CA", { year: "numeric", month: "2-digit", day: "2-digit" }).format(moment);
  }
};

/** Formats a moment, falling back to the browser's zone when the given one is unknown. */
const formatMoment = (moment: number, locale: string | undefined, options: Intl.DateTimeFormatOptions, timeZone: string | undefined): string => {
  try {
    return new Intl.DateTimeFormat(locale, { ...options, timeZone }).format(moment);
  } catch {
    return new Intl.DateTimeFormat(locale, options).format(moment);
  }
};

/**
 * The moment of a mail as a mail list shows it: the time for today, weekday and date this year, the full date before.
 */
export const formatMailMoment = (moment: number, now: number, locale: string | undefined, timeZone: string | undefined): string => {
  if (readDayKey(moment, timeZone) === readDayKey(now, timeZone)) {
    return formatMoment(moment, locale, { timeStyle: "short" }, timeZone);
  }
  if (readDayKey(moment, timeZone).slice(0, 4) === readDayKey(now, timeZone).slice(0, 4)) {
    return formatMoment(moment, locale, { weekday: "short", day: "numeric", month: "short" }, timeZone);
  }
  return formatMoment(moment, locale, { dateStyle: "medium" }, timeZone);
};

/** The moment of one mail in a thread: the date and the time. */
export const formatMailDateTime = (moment: number, locale: string | undefined, timeZone: string | undefined): string =>
  formatMoment(moment, locale, { dateStyle: "medium", timeStyle: "short" }, timeZone);

/** The size of an attachment in the owner's locale (kB below one megabyte, MB above). */
export const formatMailAttachmentSize = (sizeBytes: number, locale: string | undefined): string => {
  const isMegabytes = sizeBytes >= 1_000_000;
  try {
    return new Intl.NumberFormat(locale, {
      style: "unit",
      unit: isMegabytes ? "megabyte" : "kilobyte",
      unitDisplay: "short",
      maximumFractionDigits: isMegabytes ? 1 : 0,
    }).format(isMegabytes ? sizeBytes / 1_000_000 : Math.max(1, Math.round(sizeBytes / 1000)));
  } catch {
    return `${Math.max(1, Math.round(sizeBytes / 1000))} kB`;
  }
};
