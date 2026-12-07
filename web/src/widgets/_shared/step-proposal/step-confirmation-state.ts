import type { ConversationStepConfirmation, ConversationStepConfirmationStatus } from "../../../contract/conversation";
import type { AgentsStatusChipTone } from "../../../provider/components";
import type { AgentsTexts } from "../../../provider/environment";

/** A server date-time (`Y-m-d H:i:s`, UTC, or ISO with a zone) as milliseconds; null when unreadable. */
export const readServerMoment = (dateTime: string | null | undefined): number | null => {
  if (typeof dateTime !== "string" || dateTime.trim() === "") return null;
  const text = dateTime.trim().replace(" ", "T");
  const moment = Date.parse(/[zZ]|[+-]\d{2}:?\d{2}$/.test(text) ? text : `${text}Z`);
  return Number.isNaN(moment) ? null : moment;
};

/**
 * The state a step widget shows: the stored one, except that an OPEN step past its `expiresAt` reads as EXPIRED (the
 * server refuses its click; it marks the row only later). An unknown state stays null (the widget then shows no buttons).
 */
export const readShownStepStatus = (stepConfirmation: ConversationStepConfirmation, now: number): ConversationStepConfirmationStatus | null => {
  if (stepConfirmation.status !== "OPEN") return stepConfirmation.status;
  const expiresAt = readServerMoment(stepConfirmation.expiresAt);
  return expiresAt !== null && expiresAt <= now ? "EXPIRED" : "OPEN";
};

/**
 * The hash a click sends: the one of the step the widget SHOWS (as read from the server). The block's own hash is only
 * compared: a stored step that hashes otherwise is shown with the notice that it changed, and confirmed anew.
 */
export const hashToConfirm = (stepConfirmation: ConversationStepConfirmation | null): string | null =>
  stepConfirmation !== null && typeof stepConfirmation.contentHash === "string" && stepConfirmation.contentHash !== ""
    ? stepConfirmation.contentHash
    : null;

/** The tone of each state's chip; the chip's word carries the state, the colour only repeats it. */
export const STEP_STATUS_CHIP_TONES: Record<ConversationStepConfirmationStatus, AgentsStatusChipTone> = {
  OPEN: "warning",
  RUNNING: "info",
  EXECUTED: "success",
  FAILED: "danger",
  DISCARDED: "neutral",
  EXPIRED: "neutral",
  SUPERSEDED: "neutral",
};

/** The word of each state, translated (plain keys: the words are asked without a context here). */
export const translateStepStatusLabel = (status: ConversationStepConfirmationStatus, texts: AgentsTexts): string => {
  switch (status) {
    case "OPEN":
      return texts.translate("Waiting for you");
    case "RUNNING":
      return texts.translate("Running");
    case "EXECUTED":
      return texts.translate("Done");
    case "FAILED":
      return texts.translate("Failed");
    case "DISCARDED":
      return texts.translate("Discarded");
    case "EXPIRED":
      return texts.translate("Expired");
    case "SUPERSEDED":
      return texts.translate("Replaced");
  }
};
