/**
 * The binding fields every proposal block carries (`StepProposalConversationWidget`): the stored step and the hash it
 * was written for (attended), or the approval request that carries the step (unattended), the kind of change and when
 * the preview's data was read. A proposal widget parses its own preview fields beside these.
 */
export interface StepProposalBinding {
  /** The stored step the buttons run or discard; null for a step that waits for an approval. */
  stepConfirmationId: number | null;
  /** The hash of the stored step the block was written for. */
  contentHash: string | null;
  /** The approval request that carries the step (an unattended run); null when the owner confirms it here. */
  approvalRequestId: number | null;
  /** The kind of change (e.g. CREATE, UPDATE, CANCEL); null when the block names none. */
  changeKind: string | null;
  /** When the preview's data was read (ISO 8601 with offset); null when not stated. */
  readAt: string | null;
}

const readPositiveInteger = (value: unknown): number | null => {
  const number = typeof value === "number" ? value : typeof value === "string" && value.trim() !== "" ? Number(value) : Number.NaN;
  return Number.isInteger(number) && number > 0 ? number : null;
};

const readTrimmedString = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

/** The fields of a block as an object, or null when it does not decode to one. */
export const readBlockFields = (payload: string | undefined): Record<string, unknown> | null => {
  if (typeof payload !== "string") return null;
  try {
    const parsed: unknown = JSON.parse(payload);
    return typeof parsed === "object" && parsed !== null && !Array.isArray(parsed) ? (parsed as Record<string, unknown>) : null;
  } catch {
    return null;
  }
};

/**
 * The binding of a proposal block, or null when it is bound to nothing (no step with its hash, no approval request): a
 * proposal is written only bound, so an unbound one is a broken block.
 */
export const parseStepProposalBinding = (fields: Record<string, unknown>): StepProposalBinding | null => {
  const stepConfirmationId = readPositiveInteger(fields.stepConfirmationId);
  const contentHash = readTrimmedString(fields.contentHash);
  const approvalRequestId = readPositiveInteger(fields.approvalRequestId);
  const isBoundToStep = stepConfirmationId !== null && contentHash !== null;
  if (!isBoundToStep && approvalRequestId === null) return null;
  return {
    stepConfirmationId: isBoundToStep ? stepConfirmationId : null,
    contentHash: isBoundToStep ? contentHash : null,
    approvalRequestId: isBoundToStep ? null : approvalRequestId,
    changeKind: readTrimmedString(fields.changeKind),
    readAt: readTrimmedString(fields.readAt),
  };
};
