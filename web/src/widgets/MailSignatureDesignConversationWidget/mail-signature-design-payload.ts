import { readBlockFields } from "../_shared/step-proposal/step-proposal-payload";

/** The wire name the backend writes (`MailSignatureDesignConversationWidget::WIDGET_TYPE`). */
export const MAIL_SIGNATURE_DESIGN_WIDGET_TYPE = "MailSignatureDesign";

/** The caps held again on read. */
export const MAIL_SIGNATURE_MAXIMUM_DESIGNS = 6;
export const MAIL_SIGNATURE_MAXIMUM_HTML_CHARACTERS = 20000;

/** The package's fixed mail-safe layouts. */
export type MailSignatureLayout = "PLAIN" | "LOGO_LEFT" | "COLOR_BAR";

/** One variant of the design. */
export interface MailSignatureDesign {
  /** A, B, C … */
  label: string;
  layout: MailSignatureLayout;
  /** The package's own layout (every value escaped by the backend); shown only in a sandboxed frame. */
  html: string | null;
  text: string;
  accentColor: string | null;
  contrastOnLight: number | null;
  contrastOnDark: number | null;
  readsWithoutPictures: boolean;
  notes: string[];
}

/** The fields of a `MailSignatureDesign` block. */
export interface MailSignatureDesignPayload {
  connectionId: number | null;
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  address: string;
  designs: MailSignatureDesign[];
  readAt: string | null;
}

const readText = (value: unknown): string => (typeof value === "string" ? value.trim() : "");

const readOptionalText = (value: unknown): string | null => {
  const text = readText(value);
  return text === "" ? null : text;
};

const readRatio = (value: unknown): number | null => (typeof value === "number" && Number.isFinite(value) && value >= 1 ? value : null);

const readLayout = (value: unknown): MailSignatureLayout => (value === "LOGO_LEFT" || value === "COLOR_BAR" ? value : "PLAIN");

const readDesign = (value: unknown, designIndex: number): MailSignatureDesign | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const text = typeof fields.text === "string" ? fields.text.trim() : "";
  if (text === "") return null;
  const html = typeof fields.html === "string" && fields.html.trim() !== "" && fields.html.length <= MAIL_SIGNATURE_MAXIMUM_HTML_CHARACTERS ? fields.html : null;
  const accentColor = readOptionalText(fields.accentColor);
  return {
    label: readOptionalText(fields.label)?.slice(0, 2) ?? String.fromCharCode(65 + designIndex),
    layout: readLayout(fields.layout),
    html,
    text,
    accentColor: accentColor !== null && /^#[0-9a-f]{6}$/i.test(accentColor) ? accentColor : null,
    contrastOnLight: readRatio(fields.contrastOnLight),
    contrastOnDark: readRatio(fields.contrastOnDark),
    readsWithoutPictures: fields.readsWithoutPictures !== false,
    notes: Array.isArray(fields.notes) ? fields.notes.filter((note): note is string => typeof note === "string" && note.trim() !== "").slice(0, 5) : [],
  };
};

/** The payload of a block, or null when it carries no design. */
export const parseMailSignatureDesignPayload = (payload: string | undefined): MailSignatureDesignPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  const designs: MailSignatureDesign[] = [];
  for (const item of Array.isArray(fields.designs) ? fields.designs : []) {
    const design = readDesign(item, designs.length);
    if (design !== null && designs.length < MAIL_SIGNATURE_MAXIMUM_DESIGNS) designs.push(design);
  }
  if (designs.length === 0) return null;
  return {
    connectionId: typeof fields.connectionId === "number" && Number.isInteger(fields.connectionId) && fields.connectionId > 0 ? fields.connectionId : null,
    connection: readOptionalText(fields.connection),
    connectionAddress: readOptionalText(fields.connectionAddress),
    provider: readOptionalText(fields.provider),
    address: readText(fields.address),
    designs,
    readAt: readOptionalText(fields.readAt),
  };
};
