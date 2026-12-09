/** The wire name the backend writes (`ConnectionReleaseApprovalConversationWidget::WIDGET_TYPE`). */
export const CONNECTION_RELEASE_APPROVAL_WIDGET_TYPE = "ConnectionReleaseApproval";

/** The fields of a `ConnectionReleaseApproval` block. */
export interface ConnectionReleaseApprovalPayload {
  connectionId: number;
  connectionName: string;
  connectionAddress: string | null;
  provider: string | null;
  capability: string;
  /** The space the release is for. */
  placeAgentSpaceId: number;
  placeLabel: string | null;
  /** Who works in the place ("all 7 admins, also in 9 Slack channels"); null when not stated. */
  audienceLabel: string | null;
  /** The release of the place now: OFF, a level, or FOLLOWS_CONNECTION. */
  levelBefore: string;
  /** The release the click applies. */
  levelAfter: string;
  /** Who approves a step there: OWNER or ASKER; null when not stated. */
  approverRule: string | null;
  approverLabel: string | null;
}

const readPositiveInteger = (value: unknown): number | null => (typeof value === "number" && Number.isInteger(value) && value > 0 ? value : null);

const readText = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

const readConstant = (value: unknown): string | null => {
  const text = readText(value);
  return text !== null && /^[A-Z_]{1,40}$/.test(text) ? text : null;
};

/** The payload of a block, or null when it names no connection, capability, space and level after. */
export const parseConnectionReleaseApprovalPayload = (payload: string | undefined): ConnectionReleaseApprovalPayload | null => {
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
  const capability = readConstant(fields.capability);
  const placeAgentSpaceId = readPositiveInteger(fields.placeAgentSpaceId);
  const levelAfter = readConstant(fields.levelAfter);
  if (connectionId === null || capability === null || placeAgentSpaceId === null || levelAfter === null) return null;
  return {
    connectionId,
    connectionName: readText(fields.connectionName) ?? `#${connectionId}`,
    connectionAddress: readText(fields.connectionAddress),
    provider: readText(fields.provider),
    capability,
    placeAgentSpaceId,
    placeLabel: readText(fields.placeLabel),
    audienceLabel: readText(fields.audienceLabel),
    levelBefore: readConstant(fields.levelBefore) ?? "OFF",
    levelAfter,
    approverRule: readConstant(fields.approverRule),
    approverLabel: readText(fields.approverLabel),
  };
};

/**
 * The owner's "Release": the stored sentence `ConnectionReleaseApprovalConversationWidget::APPROVED_SENTENCE` (pinned by
 * `connection-release-approval-widget-contract.json`); the platform applies exactly this release before the next turn.
 */
export const buildReleaseApprovedSentence = (approval: ConnectionReleaseApprovalPayload): string =>
  `User approved the release of ${approval.capability} at ${approval.levelAfter} for the space ${approval.placeAgentSpaceId} of connection ${approval.connectionId} on the ConnectionReleaseApproval widget.`;

/** The owner's "No": `ConnectionReleaseApprovalConversationWidget::DECLINED_SENTENCE`. */
export const buildReleaseDeclinedSentence = (approval: ConnectionReleaseApprovalPayload): string =>
  `User declined the release of connection ${approval.connectionId} on the ConnectionReleaseApproval widget.`;
