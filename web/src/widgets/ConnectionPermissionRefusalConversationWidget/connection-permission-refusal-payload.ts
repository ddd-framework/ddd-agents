import { textKey } from "../../provider/text-key";

/** The wire name the backend writes (`ConnectionPermissionRefusalConversationWidget::WIDGET_TYPE`). */
export const CONNECTION_PERMISSION_REFUSAL_WIDGET_TYPE = "ConnectionPermissionRefusal";

/** The kinds of limit in the gate's order (`AgentConnectionPermissionLimit::KIND_*`). */
export type ConnectionPermissionLimitKind = "CONNECTION_LEVEL" | "RELEASE" | "APPLICATION_CEILING";

/** One limit of the chain: its level here and whether it is enough or stops the step. */
export interface ConnectionPermissionLimit {
  kind: ConnectionPermissionLimitKind;
  /** A level (OFF, READ, …, SEND_BY_RULE) or FOLLOWS_CONNECTION for a release "as the connection". */
  level: string;
  isEnough: boolean;
}

/** The connection "for the agent" that may do the step here. */
export interface ConnectionPermissionAgentConnection {
  connectionId: number;
  name: string;
  address: string | null;
}

/** The fields of a `ConnectionPermissionRefusal` block. */
export interface ConnectionPermissionRefusalPayload {
  /** REFUSAL (the chain and the ways out) or OWNER_REQUEST_OFFER (only the owner's offer). */
  kind: "REFUSAL" | "OWNER_REQUEST_OFFER";
  connectionId: number;
  connectionName: string;
  provider: string | null;
  capability: string;
  /** The refused step's operation (SEND, CREATE, DRAFT, …); null when not stated. Only SEND is worded "send it". */
  operation: string | null;
  /** The place as people know it (the space's name); null when not stated. */
  placeLabel: string | null;
  /** The three limits in the gate's order. */
  limits: ConnectionPermissionLimit[];
  /** The connection's owner (a personal connection); null for a system connection. */
  ownerAccountId: number | null;
  ownerLabel: string | null;
  /** The account whose step was refused. */
  askerAccountId: number | null;
  /** The owner may ask for this one step through their own account (shown to the owner only). */
  offersOwnerRequest: boolean;
  agentConnection: ConnectionPermissionAgentConnection | null;
  /** The deep link into the connection's profile at the row that stops; null without one. */
  permissionLink: string | null;
}

const LIMIT_KINDS: readonly ConnectionPermissionLimitKind[] = ["CONNECTION_LEVEL", "RELEASE", "APPLICATION_CEILING"];

const readPositiveInteger = (value: unknown): number | null => (typeof value === "number" && Number.isInteger(value) && value > 0 ? value : null);

const readText = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

const readLink = (value: unknown): string | null => {
  const link = readText(value);
  return link !== null && (link.startsWith("https://") || (link.startsWith("/") && !link.startsWith("//"))) ? link : null;
};

const readLimits = (value: unknown): ConnectionPermissionLimit[] => {
  if (!Array.isArray(value)) return [];
  const limits: ConnectionPermissionLimit[] = [];
  for (const entry of value) {
    if (typeof entry !== "object" || entry === null) continue;
    const fields = entry as Record<string, unknown>;
    const kind = LIMIT_KINDS.find((limitKind) => limitKind === fields.kind);
    if (kind === undefined) continue;
    limits.push({ kind, level: readText(fields.level) ?? "OFF", isEnough: fields.isEnough !== false });
  }
  return limits;
};

const readAgentConnection = (value: unknown): ConnectionPermissionAgentConnection | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const connectionId = readPositiveInteger(fields.connectionId);
  const name = readText(fields.name);
  return connectionId !== null && name !== null ? { connectionId, name, address: readText(fields.address) } : null;
};

/** The payload of a block, or null when it names no connection and capability (nothing to explain). */
export const parseConnectionPermissionRefusalPayload = (payload: string | undefined): ConnectionPermissionRefusalPayload | null => {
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
  const capability = readText(fields.capability);
  if (connectionId === null || capability === null) return null;
  return {
    kind: fields.kind === "OWNER_REQUEST_OFFER" ? "OWNER_REQUEST_OFFER" : "REFUSAL",
    connectionId,
    connectionName: readText(fields.connectionName) ?? `#${connectionId}`,
    provider: readText(fields.provider),
    capability,
    operation: readText(fields.operation),
    placeLabel: readText(fields.placeLabel),
    limits: readLimits(fields.limits),
    ownerAccountId: readPositiveInteger(fields.ownerAccountId),
    ownerLabel: readText(fields.ownerLabel),
    askerAccountId: readPositiveInteger(fields.askerAccountId),
    offersOwnerRequest: fields.offersOwnerRequest === true,
    agentConnection: readAgentConnection(fields.agentConnection),
    permissionLink: readLink(fields.permissionLink),
  };
};

/**
 * The owner's own message of "Once through my own account": the request the backend reads as the owner's own words
 * (it names the connection by its id). A text key: the owner reads and sends it in their language.
 */
export const OWNER_REQUEST_MESSAGE_KEY = textKey("Yes, send it through my own account (connection %connectionId%), only this once.");

/** The same for a step that sends nothing (a calendar entry, a contact, a file, a draft): worded neutrally. */
export const OWNER_REQUEST_STEP_MESSAGE_KEY = textKey("Yes, do it through my own account (connection %connectionId%), only this once.");

/** The asker's message of "From <agent>'s account": names the connection "for the agent" by its name and id. */
export const AGENT_CONNECTION_MESSAGE_KEY = textKey('Send it from "%connectionName%" (connection %connectionId%).');

/** The same for a step that sends nothing: worded neutrally. */
export const AGENT_CONNECTION_STEP_MESSAGE_KEY = textKey('Do it with "%connectionName%" (connection %connectionId%).');

/** Whether the refused step sends something (a mail, a chat post): only then do the messages say "send it". */
export const isSendStep = (refusal: Pick<ConnectionPermissionRefusalPayload, "operation">): boolean => refusal.operation === "SEND";
