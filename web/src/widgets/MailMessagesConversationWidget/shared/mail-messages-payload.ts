import { readBlockFields } from "../../_shared/step-proposal/step-proposal-payload";
import {
  cutMailText,
  readMailAddresses,
  readMailPositiveInteger,
  readMailText,
  readMailWebLink,
  readOptionalMailText,
} from "../../_shared/mail/mail-values";

/** The wire name the backend writes (`MailMessagesConversationWidget::WIDGET_TYPE`). */
export const MAIL_MESSAGES_WIDGET_TYPE = "MailMessages";

/** The caps of the backend class, held again on read: an older or hand-made block never shows more. */
export const MAIL_MESSAGES_MAXIMUM_MESSAGES = 20;
export const MAIL_MESSAGES_MAXIMUM_RECIPIENTS = 5;
export const MAIL_MESSAGES_MAXIMUM_SNIPPET_CHARACTERS = 300;

/** One mail of the search. Every text is the sender's: plain text. */
export interface MailMessagesItem {
  messageId: string;
  threadId: string | null;
  /** The sender's address. */
  from: string;
  /** The sender's display name; null without one. */
  fromName: string | null;
  to: string[];
  subject: string;
  snippet: string;
  /** When the mail was sent (ISO 8601 with offset); null when unknown. */
  sentAt: string | null;
  isUnread: boolean;
  hasAttachments: boolean;
  /** Whether the receiving server authenticated the sender; false = the sender may be forged. */
  senderAuthenticated: boolean;
  /** The mail on the provider's page (https only); null without one. */
  webLink: string | null;
}

/** The fields of a `MailMessages` block. */
export interface MailMessagesPayload {
  connectionId: number | null;
  /** The connection's name as the owner knows it; null when the block names none. */
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  /** The headline in the owner's words the search was named with ("Unread mails · last 7 days"); null = "Mails". */
  title: string | null;
  /** The search in the provider's syntax; null for the newest mails. */
  query: string | null;
  messages: MailMessagesItem[];
  /** The mailbox holds more hits than shown. */
  hasMore: boolean;
  /** When the mailbox was read (ISO 8601 with offset). */
  readAt: string | null;
}

const readMailMessagesItem = (value: unknown): MailMessagesItem | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const messageId = readMailText(fields.messageId);
  if (messageId === "") return null;
  return {
    messageId,
    threadId: readOptionalMailText(fields.threadId),
    from: readMailText(fields.from),
    fromName: readOptionalMailText(fields.fromName),
    to: readMailAddresses(fields.to, MAIL_MESSAGES_MAXIMUM_RECIPIENTS),
    subject: readMailText(fields.subject),
    snippet: cutMailText(readMailText(fields.snippet).replace(/\s+/g, " "), MAIL_MESSAGES_MAXIMUM_SNIPPET_CHARACTERS),
    sentAt: readOptionalMailText(fields.sentAt),
    isUnread: fields.isUnread === true,
    hasAttachments: fields.hasAttachments === true,
    senderAuthenticated: fields.senderAuthenticated === true,
    webLink: readMailWebLink(fields.webLink),
  };
};

/**
 * The payload of a block, or null when it does not decode or carries no list of mails. Lenient on the rest: a mail
 * without an id is dropped, more than the caps are cut, a missing text reads as empty.
 */
export const parseMailMessagesPayload = (payload: string | undefined): MailMessagesPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null || !Array.isArray(fields.messages)) return null;
  const messages = fields.messages
    .map(readMailMessagesItem)
    .filter((item): item is MailMessagesItem => item !== null);
  return {
    connectionId: readMailPositiveInteger(fields.connectionId),
    connection: readOptionalMailText(fields.connection),
    connectionAddress: readOptionalMailText(fields.connectionAddress),
    provider: readOptionalMailText(fields.provider),
    title: readOptionalMailText(fields.title),
    query: readOptionalMailText(fields.query),
    messages: messages.slice(0, MAIL_MESSAGES_MAXIMUM_MESSAGES),
    hasMore: fields.hasMore === true || messages.length > MAIL_MESSAGES_MAXIMUM_MESSAGES,
    readAt: readOptionalMailText(fields.readAt),
  };
};

/** A thread id the pick sentence can carry (letters, digits and `._:-`, as the providers write it). */
const PICKABLE_THREAD_ID = /^[A-Za-z0-9._:-]+$/;

/** Whether a row's thread can be picked: it has a thread id the pick sentence can carry. */
export const isPickableThreadId = (threadId: string | null): threadId is string => threadId !== null && PICKABLE_THREAD_ID.test(threadId);

/**
 * The sentence the widget posts when the owner picks a thread (`MailMessagesConversationWidget::PICKED_SENTENCE`): a
 * stored contract (`mail-messages-widget-contract.json`), never reworded. The agent then reads that thread.
 */
export const buildMailMessagesPickSentence = (threadId: string): string => `User picked the mail thread ${threadId} on the MailMessages widget.`;
