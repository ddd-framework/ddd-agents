import type { ConversationStepConfirmation, ConversationStepConfirmationStatus } from "../../contract/conversation";

/** The wire name the backend writes (`OwnerStepConfirmationConversationWidget::WIDGET_TYPE`). */
export const OWNER_STEP_CONFIRMATION_WIDGET_TYPE = "OwnerStepConfirmation";

/** The fields of an `OwnerStepConfirmation` block: the stored step and the hash it was written for. */
export interface OwnerStepConfirmationPayload {
  stepConfirmationId: number;
  contentHash: string;
}

/** The payload of a block, or null when it does not decode or names no step id above 0 or no hash. */
export const parseOwnerStepConfirmationPayload = (payload: string | undefined): OwnerStepConfirmationPayload | null => {
  if (typeof payload !== "string") return null;
  let parsed: unknown;
  try {
    parsed = JSON.parse(payload);
  } catch {
    return null;
  }
  if (typeof parsed !== "object" || parsed === null || Array.isArray(parsed)) return null;
  const fields = parsed as Record<string, unknown>;
  const stepConfirmationId = typeof fields.stepConfirmationId === "number" ? fields.stepConfirmationId : Number(fields.stepConfirmationId);
  const contentHash = typeof fields.contentHash === "string" ? fields.contentHash.trim() : "";
  if (!Number.isInteger(stepConfirmationId) || stepConfirmationId <= 0 || contentHash === "") return null;
  return { stepConfirmationId, contentHash };
};

/** A server date-time (`Y-m-d H:i:s`, UTC, or ISO with a zone) as milliseconds; null when unreadable. */
const readServerMoment = (dateTime: string | null): number | null => {
  if (dateTime === null || dateTime.trim() === "") return null;
  const text = dateTime.trim().replace(" ", "T");
  const moment = Date.parse(/[zZ]|[+-]\d{2}:?\d{2}$/.test(text) ? text : `${text}Z`);
  return Number.isNaN(moment) ? null : moment;
};

/**
 * The state the widget shows: the stored one, except that an OPEN step past its `expiresAt` reads as EXPIRED (the
 * server refuses its click; it marks the row only later). An unknown state reads as OPEN only when nothing says
 * otherwise: null stays null (the widget then shows no buttons).
 */
export const readShownStepStatus = (stepConfirmation: ConversationStepConfirmation, now: number): ConversationStepConfirmationStatus | null => {
  if (stepConfirmation.status !== "OPEN") return stepConfirmation.status;
  const expiresAt = readServerMoment(stepConfirmation.expiresAt);
  return expiresAt !== null && expiresAt <= now ? "EXPIRED" : "OPEN";
};

/**
 * The hash a click sends: the one of the step the widget SHOWS (as read from the server). The widget's own hash is
 * only compared: a stored step that hashes otherwise is shown with the notice that it changed, and confirmed anew.
 */
export const hashToConfirm = (stepConfirmation: ConversationStepConfirmation | null): string | null =>
  stepConfirmation !== null && typeof stepConfirmation.contentHash === "string" && stepConfirmation.contentHash !== ""
    ? stepConfirmation.contentHash
    : null;
