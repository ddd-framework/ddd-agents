import { readBlockFields } from "../../_shared/step-proposal/step-proposal-payload";

/** The wire name the backend writes (`ConnectionStatusConversationWidget::WIDGET_TYPE`). */
export const CONNECTION_STATUS_WIDGET_TYPE = "ConnectionStatus";

/** The most connections one widget names (`ConnectionStatusConversationWidget::MAX_CONNECTIONS`). */
export const CONNECTION_STATUS_MAX_CONNECTIONS = 20;

/** Why the gate wrote the widget (`ConnectionStatusConversationWidget::REASONS`). */
export const CONNECTION_STATUS_REASONS = ["EXPIRED", "GRANT_REVOKED", "PAUSED", "ERROR", "REVOKED"] as const;

export type ConnectionStatusReason = (typeof CONNECTION_STATUS_REASONS)[number];

/** The fields of a `ConnectionStatus` block. */
export interface ConnectionStatusPayload {
  /** The connections the widget shows, in order. */
  connectionIds: number[];
  /** Why a step was blocked; null = the overview of the connections usable here. */
  reason: ConnectionStatusReason | null;
  /** The capability of the blocked step; null in the overview. */
  capability: string | null;
}

/** The payload of a block, or null when it names no connection id above 0. */
export const parseConnectionStatusPayload = (payload: string | undefined): ConnectionStatusPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  const connectionIds: number[] = [];
  for (const value of Array.isArray(fields.connectionIds) ? fields.connectionIds : []) {
    const connectionId = typeof value === "number" ? value : Number(value);
    if (Number.isInteger(connectionId) && connectionId > 0 && !connectionIds.includes(connectionId)) connectionIds.push(connectionId);
  }
  if (connectionIds.length === 0) return null;
  const reason = (CONNECTION_STATUS_REASONS as readonly unknown[]).includes(fields.reason) ? (fields.reason as ConnectionStatusReason) : null;
  return {
    connectionIds: connectionIds.slice(0, CONNECTION_STATUS_MAX_CONNECTIONS),
    reason,
    capability: reason !== null && typeof fields.capability === "string" && fields.capability.trim() !== "" ? fields.capability.trim() : null,
  };
};

/**
 * The sentence the widget posts once a reconnect it started completed
 * (`ConnectionStatusConversationWidget::RECONNECTED_SENTENCE`): a stored contract
 * (`connection-status-widget-contract.json`), never reworded.
 */
export const buildConnectionReconnectedSentence = (connectionId: number): string =>
  `User reconnected the connection ${connectionId} on the ConnectionStatus widget.`;
