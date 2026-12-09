import { parseWidgetJsonObject } from "../../renderer/widget-fence-json";
import { WIDGET_FENCE_LANG } from "../../renderer/widget-fence-syntax";
import {
  parseStepProposalBinding,
  parseStepProposalOwnerRequest,
  type StepProposalBinding,
  type StepProposalOwnerRequest,
} from "../_shared/step-proposal/step-proposal-payload";

/** The wire name the backend writes (`MailDraftPreviewConversationWidget::WIDGET_TYPE`). */
export const MAIL_DRAFT_PREVIEW_WIDGET_TYPE = "MailDraftPreview";

/** `DRAFT`: the send step waits for the owner's yes. `SENT`: the mail went out. */
/** DRAFT waits for the owner's yes, SENT went out, SAVED is a draft in the mailbox (nothing was sent). */
export type MailDraftPreviewStatus = "DRAFT" | "SENT" | "SAVED";

/** Where a file of the mail comes from (`AgentConnectionMailDraftAttachment::ORIGIN_*`). */
export type MailDraftAttachmentOrigin = "FILE" | "FORWARDED" | "SIGNATURE";

/** One file the mail carries: facts only (name, type, size, where it comes from), never its content. */
export interface MailDraftPreviewAttachment {
  fileName: string;
  mimeType: string | null;
  sizeBytes: number | null;
  origin: MailDraftAttachmentOrigin;
  /** Where the file comes from as the owner reads it ("Meine Ablage > huber", "forwarded mail from …"); data. */
  originLabel: string | null;
  /** The reference the file tools read it by. */
  fileReference: string | null;
}

/** The caps held again on read (the backend sends at most 10 files). */
export const MAIL_DRAFT_PREVIEW_MAXIMUM_ATTACHMENTS = 10;
export const MAIL_DRAFT_PREVIEW_MAXIMUM_QUOTED_CHARACTERS = 4000;

/** The fields of a `MailDraftPreview` block. */
export interface MailDraftPreviewPayload {
  status: MailDraftPreviewStatus;
  /** The connection the mail goes through; null when the block carries none. */
  connectionId: number | null;
  /** The connection's sending address or name; empty when the block carries none (kept for blocks without the chip). */
  from: string;
  /** The connection's name as the owner knows it: the chip in the head; null in a block written before the chip. */
  connectionName: string | null;
  /** The connection's sending address, shown in the chip. */
  connectionAddress: string | null;
  /** The connection's provider (GOOGLE, IMAP, …): the chip's mark. */
  provider: string | null;
  /** The subject of the thread a reply answers; null for a new mail. */
  inReplyToSubject: string | null;
  /** When the mail went out (ISO 8601 with offset); SENT only, null when the block carries none. */
  sentAt: string | null;
  /** The saved draft on the provider's own page (https only); SAVED only, null without one. */
  draftWebLink: string | null;
  /**
   * The stored step the preview is bound to (the step-confirmation port: Run and Discard) or the approval request it
   * waits on; null for a block without a binding (the one-button form).
   */
  binding: StepProposalBinding | null;
  /**
   * The mail goes out on the connection owner's explicit request (since the permissions release): only that owner
   * confirms it, everybody else reads a waiting line. Null for every other mail.
   */
  onOwnerRequest: StepProposalOwnerRequest | null;
  /** At least one recipient. */
  to: string[];
  cc: string[];
  bcc: string[];
  subject: string;
  /** The body as written: markdown (lists and tables render). */
  bodyText: string;
  /** The hash of the exact send step; empty when the block carries none. */
  contentHash: string;
  /** The send-as address when it is not the connection's own; null otherwise. */
  fromAddress: string | null;
  /** The files of the mail (a picture in the signature's text is left out by the backend). */
  attachments: MailDraftPreviewAttachment[];
  /** The signature appended once (its text form); null without one. */
  signatureText: string | null;
  /** The forwarded mail quoted below the text (its head and text); null when nothing is forwarded. */
  quotedText: string | null;
}

const readText = (value: unknown): string => (typeof value === "string" ? value : "");

const readOptionalText = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

/** An https address of the block, or null (another scheme or a broken address is no link). */
const readHttpsLink = (value: unknown): string | null => {
  const link = readOptionalText(value);
  if (link === null) return null;
  try {
    return new URL(link).protocol === "https:" ? link : null;
  } catch {
    return null;
  }
};

/** The non-empty addresses of a field; anything that is not a list of strings counts as none. */
const readAddresses = (value: unknown): string[] =>
  Array.isArray(value)
    ? value
        .filter((address): address is string => typeof address === "string")
        .map((address) => address.trim())
        .filter((address) => address !== "")
    : [];

const readConnectionId = (value: unknown): number | null => {
  const connectionId = typeof value === "number" ? value : Number(value);
  return Number.isInteger(connectionId) && connectionId > 0 ? connectionId : null;
};

const readAttachmentOrigin = (value: unknown): MailDraftAttachmentOrigin =>
  value === "FORWARDED" || value === "SIGNATURE" ? value : "FILE";

/** One file of the block, or null without a name. */
const readMailDraftPreviewAttachment = (value: unknown): MailDraftPreviewAttachment | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const fileName = readText(fields.fileName).trim();
  if (fileName === "") return null;
  const sizeBytes = typeof fields.sizeBytes === "number" && Number.isFinite(fields.sizeBytes) && fields.sizeBytes >= 0 ? fields.sizeBytes : null;
  return {
    fileName,
    mimeType: readOptionalText(fields.mimeType),
    sizeBytes,
    origin: readAttachmentOrigin(fields.origin),
    originLabel: readOptionalText(fields.originLabel),
    fileReference: readOptionalText(fields.fileReference),
  };
};

const readMailDraftPreviewAttachments = (value: unknown): MailDraftPreviewAttachment[] => {
  if (!Array.isArray(value)) return [];
  const attachments: MailDraftPreviewAttachment[] = [];
  for (const item of value) {
    const attachment = readMailDraftPreviewAttachment(item);
    if (attachment !== null && attachments.length < MAIL_DRAFT_PREVIEW_MAXIMUM_ATTACHMENTS) attachments.push(attachment);
  }
  return attachments;
};

/** A multi-line text of the block (its line breaks kept, its ends trimmed), or null when empty. */
const readOptionalBlockText = (value: unknown, maximum: number): string | null => {
  if (typeof value !== "string") return null;
  const text = value.trim();
  return text === "" ? null : text.slice(0, maximum);
};

/** The fields of a decoded block, or null when it names no recipient. */
const readMailDraftPreviewFields = (fields: Record<string, unknown>): MailDraftPreviewPayload | null => {
  const to = readAddresses(fields.to);
  if (to.length === 0) return null;
  return {
    status: fields.status === "SENT" || fields.status === "SAVED" ? fields.status : "DRAFT",
    connectionId: readConnectionId(fields.connectionId),
    from: readText(fields.from).trim(),
    connectionName: readOptionalText(fields.connectionName),
    connectionAddress: readOptionalText(fields.connectionAddress),
    provider: readOptionalText(fields.provider),
    inReplyToSubject: readOptionalText(fields.inReplyToSubject),
    sentAt: readOptionalText(fields.sentAt),
    draftWebLink: readHttpsLink(fields.draftWebLink),
    to,
    cc: readAddresses(fields.cc),
    bcc: readAddresses(fields.bcc),
    subject: readText(fields.subject),
    bodyText: readText(fields.bodyText),
    contentHash: readText(fields.contentHash),
    binding: parseStepProposalBinding(fields),
    onOwnerRequest: parseStepProposalOwnerRequest(fields.onOwnerRequest),
    fromAddress: readOptionalText(fields.fromAddress),
    attachments: readMailDraftPreviewAttachments(fields.attachments),
    signatureText: readOptionalBlockText(fields.signatureText, 2000),
    quotedText: readOptionalBlockText(fields.quotedText, MAIL_DRAFT_PREVIEW_MAXIMUM_QUOTED_CHARACTERS),
  };
};

/**
 * The payload of a block, or null when it does not decode or names no recipient. Lenient on the rest: an unknown
 * status reads as `DRAFT`, a missing text as empty, non-string addresses are dropped.
 */
export const parseMailDraftPreviewPayload = (payload: string | undefined): MailDraftPreviewPayload | null => {
  if (typeof payload !== "string") return null;
  let parsed: unknown;
  try {
    parsed = JSON.parse(payload);
  } catch {
    return null;
  }
  if (typeof parsed !== "object" || parsed === null || Array.isArray(parsed)) return null;
  return readMailDraftPreviewFields(parsed as Record<string, unknown>);
};

/** Every ```widget fence of a stored message text; group 1 is the block JSON. */
const WIDGET_FENCE_GLOBAL = new RegExp(`\`\`\`[ \\t]*${WIDGET_FENCE_LANG}[ \\t]*\\n([\\s\\S]*?)\\n[ \\t]*\`\`\``, "g");

/**
 * Whether a stored message text carries the `SENT` preview of the step with this `contentHash` — the row the mail
 * tool writes once that exact mail went out. False for an empty hash.
 */
export const isSentMailDraftPreviewOf = (messageText: string | null | undefined, contentHash: string): boolean => {
  if (typeof messageText !== "string" || contentHash === "" || !messageText.includes(MAIL_DRAFT_PREVIEW_WIDGET_TYPE)) {
    return false;
  }
  for (const fenceMatch of messageText.matchAll(WIDGET_FENCE_GLOBAL)) {
    const fields = parseWidgetJsonObject(fenceMatch[1]);
    if (
      fields !== undefined &&
      fields.type === MAIL_DRAFT_PREVIEW_WIDGET_TYPE &&
      fields.status === "SENT" &&
      fields.contentHash === contentHash
    ) {
      return true;
    }
  }
  return false;
};
