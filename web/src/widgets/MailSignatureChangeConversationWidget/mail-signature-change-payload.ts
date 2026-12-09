import { parseStepProposalBinding, readBlockFields, type StepProposalBinding } from "../_shared/step-proposal/step-proposal-payload";

/** The wire name the backend writes (`MailSignatureChangeConversationWidget::WIDGET_TYPE`). */
export const MAIL_SIGNATURE_CHANGE_WIDGET_TYPE = "MailSignatureChange";

export const MAIL_SIGNATURE_CHANGE_KINDS = ["SET", "REVERT"] as const;

export type MailSignatureChangeKind = (typeof MAIL_SIGNATURE_CHANGE_KINDS)[number];

/** The fields of a `MailSignatureChange` block. */
export interface MailSignatureChangePayload {
  binding: StepProposalBinding;
  changeKind: MailSignatureChangeKind;
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  /** The send-as address. */
  address: string;
  /** GMAIL (in Gmail and here) or MANAGED (only here). */
  source: "GMAIL" | "MANAGED";
  beforeText: string | null;
  afterText: string;
  /** The package's own layout or a sanitised version; shown only in a sandboxed frame. */
  afterHtml: string | null;
  layout: string | null;
  logoFileReference: string | null;
}

const readText = (value: unknown): string => (typeof value === "string" ? value.trim() : "");

const readOptionalText = (value: unknown): string | null => {
  const text = readText(value);
  return text === "" ? null : text;
};

/** The payload of a block, or null when it is bound to nothing, names an unknown kind or carries no signature. */
export const parseMailSignatureChangePayload = (payload: string | undefined): MailSignatureChangePayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  const binding = parseStepProposalBinding(fields);
  if (binding === null || !(MAIL_SIGNATURE_CHANGE_KINDS as readonly (string | null)[]).includes(binding.changeKind)) return null;
  const afterText = readText(fields.afterText).slice(0, 2000);
  if (afterText === "") return null;
  const afterHtml = typeof fields.afterHtml === "string" && fields.afterHtml.trim() !== "" && fields.afterHtml.length <= 20000 ? fields.afterHtml : null;
  return {
    binding,
    changeKind: binding.changeKind as MailSignatureChangeKind,
    connection: readOptionalText(fields.connection),
    connectionAddress: readOptionalText(fields.connectionAddress),
    provider: readOptionalText(fields.provider),
    address: readText(fields.address),
    source: fields.source === "GMAIL" ? "GMAIL" : "MANAGED",
    beforeText: readOptionalText(fields.beforeText)?.slice(0, 2000) ?? null,
    afterText,
    afterHtml,
    layout: readOptionalText(fields.layout),
    logoFileReference: readOptionalText(fields.logoFileReference),
  };
};
