/** The wire name the backend writes (`ConnectionStepOutcomeConversationWidget::WIDGET_TYPE`). */
export const CONNECTION_STEP_OUTCOME_WIDGET_TYPE = "ConnectionStepOutcome";

/** The fields of a `ConnectionStepOutcome` block. */
export interface ConnectionStepOutcomePayload {
  connectionId: number;
  connectionName: string;
  /** GOOGLE, MICROSOFT, IMAP, …: the "Google account" of the line; null when not stated. */
  provider: string | null;
  capability: string;
  /** SEND, DRAFT or CREATE. */
  operation: string;
  ownerAccountId: number | null;
  ownerLabel: string | null;
  /** Whom it reaches (at most ten). */
  targets: string[];
  attachmentCount: number;
}

const readPositiveInteger = (value: unknown): number | null => (typeof value === "number" && Number.isInteger(value) && value > 0 ? value : null);

const readText = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

/** The payload of a block, or null when it names no connection and operation. */
export const parseConnectionStepOutcomePayload = (payload: string | undefined): ConnectionStepOutcomePayload | null => {
  if (typeof payload !== "string") return null;
  let parsed: unknown;
  try {
    parsed = JSON.parse(payload);
  } catch {
    return null;
  }
  if (typeof parsed !== "object" || parsed === null || Array.isArray(parsed)) return null;
  const fields = parsed as Record<string, unknown>;
  const connectionId = readPositiveInteger(fields.connectionId);
  const operation = readText(fields.operation);
  if (connectionId === null || operation === null) return null;
  const targets = Array.isArray(fields.targets) ? fields.targets.filter((target): target is string => typeof target === "string" && target.trim() !== "").slice(0, 10) : [];
  return {
    connectionId,
    connectionName: readText(fields.connectionName) ?? `#${connectionId}`,
    provider: readText(fields.provider),
    capability: readText(fields.capability) ?? "MAIL",
    operation,
    ownerAccountId: readPositiveInteger(fields.ownerAccountId),
    ownerLabel: readText(fields.ownerLabel),
    targets,
    attachmentCount: typeof fields.attachmentCount === "number" && fields.attachmentCount > 0 ? Math.floor(fields.attachmentCount) : 0,
  };
};
