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
  /**
   * The step runs on the connection owner's explicit request ("once through my own account", since the permissions
   * release): only that owner confirms it, everybody else sees a waiting line. Null for every other step.
   */
  onOwnerRequest: StepProposalOwnerRequest | null;
}

/** A step on the connection owner's explicit request (`StepProposalConversationWidget::$onOwnerRequest`). */
export interface StepProposalOwnerRequest {
  /** The connection's owner: the only account that confirms the step. */
  ownerAccountId: number;
  /** The owner as people know them; null when not stated. */
  ownerLabel: string | null;
  /** The place the request was made in (the space's name); null when not stated. */
  placeLabel: string | null;
}

/** The owner-request frame of a block, or null when the block carries none (or a broken one). */
export const parseStepProposalOwnerRequest = (value: unknown): StepProposalOwnerRequest | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const ownerAccountId = readPositiveInteger(fields.ownerAccountId);
  if (ownerAccountId === null) return null;
  return { ownerAccountId, ownerLabel: readTrimmedString(fields.ownerLabel), placeLabel: readTrimmedString(fields.placeLabel) };
};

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
    onOwnerRequest: parseStepProposalOwnerRequest(fields.onOwnerRequest),
  };
};
