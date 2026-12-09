import { readBlockFields } from "../../_shared/step-proposal/step-proposal-payload";
import {
  cutMailText,
  readMailAddresses,
  readMailPositiveInteger,
  readMailRawText,
  readMailText,
  readMailWebLink,
  readOptionalMailText,
} from "../../_shared/mail/mail-values";

/** The wire name the backend writes (`MailThreadConversationWidget::WIDGET_TYPE`). */
export const MAIL_THREAD_WIDGET_TYPE = "MailThread";

/** The caps of the backend class, held again on read. */
export const MAIL_THREAD_MAXIMUM_MESSAGES = 15;
export const MAIL_THREAD_MAXIMUM_BODY_CHARACTERS = 4000;
export const MAIL_THREAD_MAXIMUM_ATTACHMENTS = 20;
export const MAIL_THREAD_MAXIMUM_RECIPIENTS = 50;

/** One attachment of a mail: its name, type and size (never its content). */
export interface MailThreadAttachment {
  fileName: string;
  mimeType: string | null;
  sizeBytes: number | null;
  /** The file reference (`mail/<connection>-<message>-<part>`) the file tools read it by; null in an older block. */
  fileReference: string | null;
  /** A picture in the mail's text (a logo, a photo placed in the body), not a file the sender attached. */
  isInline: boolean;
  /** A mail attached to the mail (`message/rfc822`, named `<subject>.eml`). */
  isMessage: boolean;
}

/** One mail of the thread. Every text is the sender's: plain text. */
export interface MailThreadItem {
  messageId: string;
  from: string;
  fromName: string | null;
  to: string[];
  cc: string[];
  sentAt: string | null;
  /** The body as plain text, cut at the cap. */
  bodyText: string;
  /** The body was longer than shown. */
  isTruncated: boolean;
  attachments: MailThreadAttachment[];
  senderAuthenticated: boolean;
}

/** The fields of a `MailThread` block. */
export interface MailThreadPayload {
  connectionId: number | null;
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  threadId: string;
  subject: string;
  /** The mails, oldest first: the newest is the last. */
  messages: MailThreadItem[];
  /** Older mails of the thread left out of the block. */
  omittedMessageCount: number;
  webLink: string | null;
  readAt: string | null;
}

const readMailThreadAttachment = (value: unknown): MailThreadAttachment | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const fileName = readMailText(fields.fileName);
  if (fileName === "") return null;
  const sizeBytes = typeof fields.sizeBytes === "number" && Number.isFinite(fields.sizeBytes) && fields.sizeBytes >= 0 ? fields.sizeBytes : null;
  return {
    fileName,
    mimeType: readOptionalMailText(fields.mimeType),
    sizeBytes,
    fileReference: readOptionalMailText(fields.fileReference),
    isInline: fields.isInline === true,
    isMessage: fields.isMessage === true,
  };
};

const readMailThreadItem = (value: unknown): MailThreadItem | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const messageId = readMailText(fields.messageId);
  if (messageId === "") return null;
  const bodyText = readMailRawText(fields.bodyText);
  return {
    messageId,
    from: readMailText(fields.from),
    fromName: readOptionalMailText(fields.fromName),
    to: readMailAddresses(fields.to, MAIL_THREAD_MAXIMUM_RECIPIENTS),
    cc: readMailAddresses(fields.cc, MAIL_THREAD_MAXIMUM_RECIPIENTS),
    sentAt: readOptionalMailText(fields.sentAt),
    bodyText: cutMailText(bodyText, MAIL_THREAD_MAXIMUM_BODY_CHARACTERS),
    isTruncated: fields.isTruncated === true || bodyText.length > MAIL_THREAD_MAXIMUM_BODY_CHARACTERS,
    attachments: (Array.isArray(fields.attachments) ? fields.attachments : [])
      .map(readMailThreadAttachment)
      .filter((attachment): attachment is MailThreadAttachment => attachment !== null)
      .slice(0, MAIL_THREAD_MAXIMUM_ATTACHMENTS),
    senderAuthenticated: fields.senderAuthenticated === true,
  };
};

/**
 * The payload of a block, or null when it does not decode or carries no mail. Lenient on the rest: a mail without an
 * id is dropped, more than the caps are cut (the newest kept), a missing text reads as empty.
 */
export const parseMailThreadPayload = (payload: string | undefined): MailThreadPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null || !Array.isArray(fields.messages)) return null;
  const messages = fields.messages.map(readMailThreadItem).filter((item): item is MailThreadItem => item !== null);
  if (messages.length === 0) return null;
  const keptMessages = messages.slice(-MAIL_THREAD_MAXIMUM_MESSAGES);
  return {
    connectionId: readMailPositiveInteger(fields.connectionId),
    connection: readOptionalMailText(fields.connection),
    connectionAddress: readOptionalMailText(fields.connectionAddress),
    provider: readOptionalMailText(fields.provider),
    threadId: readMailText(fields.threadId),
    subject: readMailText(fields.subject),
    messages: keptMessages,
    omittedMessageCount: (readMailPositiveInteger(fields.omittedMessageCount) ?? 0) + (messages.length - keptMessages.length),
    webLink: readMailWebLink(fields.webLink),
    readAt: readOptionalMailText(fields.readAt),
  };
};
