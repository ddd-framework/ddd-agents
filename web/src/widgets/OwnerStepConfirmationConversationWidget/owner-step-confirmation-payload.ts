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

// The shown state and the hash a click sends are shared with every proposal widget (`_shared/step-proposal`).
export { hashToConfirm, readShownStepStatus } from "../_shared/step-proposal/step-confirmation-state";
