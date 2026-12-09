import { readBlockFields } from "../_shared/step-proposal/step-proposal-payload";

/** The wire name the backend writes (`MailSignatureProposalConversationWidget::WIDGET_TYPE`). */
export const MAIL_SIGNATURE_PROPOSAL_WIDGET_TYPE = "MailSignatureProposal";

/** The caps held again on read. */
export const MAIL_SIGNATURE_MAXIMUM_VARIANTS = 5;
export const MAIL_SIGNATURE_MAXIMUM_LINES = 12;

/** One closing block found in the sent mails. Every line is a line of a sent mail: plain text. */
export interface MailSignatureVariant {
  lines: string[];
  isProposed: boolean;
  mailsCarryingIt: number;
  firstUsedAt: string | null;
  lastUsedAt: string | null;
  /** `+ line` / `- line` against the proposed variant. */
  differences: string[];
  exampleSubjects: string[];
}

/** The fields of a `MailSignatureProposal` block. */
export interface MailSignatureProposalPayload {
  connectionId: number | null;
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  address: string;
  mailsRead: number;
  /** The proposed variant first. */
  variants: MailSignatureVariant[];
  notFound: string[];
  providerSignatureText: string | null;
  currentSignatureText: string | null;
  readAt: string | null;
}

const readText = (value: unknown): string => (typeof value === "string" ? value.trim() : "");

const readOptionalText = (value: unknown): string | null => {
  const text = readText(value);
  return text === "" ? null : text;
};

const readTextList = (value: unknown, maximum: number): string[] =>
  Array.isArray(value)
    ? value
        .filter((item): item is string => typeof item === "string")
        .map((item) => item.trim())
        .filter((item) => item !== "")
        .slice(0, maximum)
    : [];

const readCount = (value: unknown): number => (typeof value === "number" && Number.isInteger(value) && value >= 0 ? value : 0);

const readVariant = (value: unknown): MailSignatureVariant | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const lines = Array.isArray(fields.lines)
    ? fields.lines.filter((line): line is string => typeof line === "string").map((line) => line.trim()).slice(0, MAIL_SIGNATURE_MAXIMUM_LINES)
    : [];
  while (lines.length > 0 && lines[lines.length - 1] === "") lines.pop();
  while (lines.length > 0 && lines[0] === "") lines.shift();
  if (lines.length === 0) return null;
  return {
    lines,
    isProposed: fields.isProposed === true,
    mailsCarryingIt: readCount(fields.mailsCarryingIt),
    firstUsedAt: readOptionalText(fields.firstUsedAt),
    lastUsedAt: readOptionalText(fields.lastUsedAt),
    differences: readTextList(fields.differences, 2 * MAIL_SIGNATURE_MAXIMUM_LINES),
    exampleSubjects: readTextList(fields.exampleSubjects, 3),
  };
};

const readConnectionId = (value: unknown): number | null => (typeof value === "number" && Number.isInteger(value) && value > 0 ? value : null);

/** The payload of a block, or null when it carries no variant. The proposed variant is moved first. */
export const parseMailSignatureProposalPayload = (payload: string | undefined): MailSignatureProposalPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  const variants: MailSignatureVariant[] = [];
  for (const item of Array.isArray(fields.variants) ? fields.variants : []) {
    const variant = readVariant(item);
    if (variant !== null && variants.length < MAIL_SIGNATURE_MAXIMUM_VARIANTS) variants.push(variant);
  }
  if (variants.length === 0) return null;
  variants.sort((first, second) => Number(second.isProposed) - Number(first.isProposed));
  return {
    connectionId: readConnectionId(fields.connectionId),
    connection: readOptionalText(fields.connection),
    connectionAddress: readOptionalText(fields.connectionAddress),
    provider: readOptionalText(fields.provider),
    address: readText(fields.address),
    mailsRead: readCount(fields.mailsRead),
    variants,
    notFound: readTextList(fields.notFound, 10),
    providerSignatureText: readOptionalText(fields.providerSignatureText),
    currentSignatureText: readOptionalText(fields.currentSignatureText),
    readAt: readOptionalText(fields.readAt),
  };
};
