import type { AgentConnectionCapability, AgentConnectionLevel, AgentConnectionLevelShortfall, AgentConnectionSlackChatView } from "./agent-connections-types";
import { isAgentConnectionCapability, isAgentConnectionLevel } from "./agent-connection-values";

/**
 * The way to a provider's consent page and back, pure. A connect leaves the application: the start route answers the
 * consent URL (and sets the browser nonce cookie), the browser opens it, and the provider's callback redirects to ONE
 * route of the host (the server's settings page path) with `?connected=<id>` or `?connectError=<reason>`. What the way
 * back needs is stored first (`PendingAgentConnect`, this tab), with the surface that started the connect: the page of
 * the connections, or a panel in a dialog elsewhere. Whatever is mounted on the return route reads the parameters; a
 * panel takes them only when the pending connect is its own surface's, so the host can first reopen the dialog the
 * connect started in (`pendingAgentConnectSurfaceOf`) and the panel in it then shows the result.
 */

/** The surface of a panel that names none: the page of the connections, where the provider's return lands. */
export const AGENT_CONNECTIONS_PAGE_SURFACE = "page";

/** What a started OAuth connect remembers for the way back. */
export interface PendingAgentConnect {
  /** The row the start created (or, for an extension, the connection being extended). */
  startedConnectionId: number;
  /** The name the person typed; a consent merged into an existing connection does not use it. */
  typedName: string;
  /** The connection a "Reconnect" renews; the merge into it is the expected outcome. */
  reconnectOf: number | null;
  /** The connection whose levels an extension consent raises; `null` for a connect. */
  extendOf: number | null;
  /** The surface that started it (`AgentConnectionsProvider` `surface`; the screens use `AGENT_CONNECTIONS_PAGE_SURFACE`). */
  surface: string;
}

export const serializePendingAgentConnect = (pending: PendingAgentConnect): string => JSON.stringify(pending);

const isRecord = (value: unknown): value is Record<string, unknown> => typeof value === "object" && value !== null;

/** The stored pending connect; `null` for nothing stored or a value that cannot be read. */
export const parsePendingAgentConnect = (stored: string | null | undefined): PendingAgentConnect | null => {
  if (stored == null || stored === "") return null;
  let parsed: unknown;
  try {
    parsed = JSON.parse(stored);
  } catch {
    return null;
  }
  if (!isRecord(parsed) || typeof parsed.startedConnectionId !== "number") return null;
  return {
    startedConnectionId: parsed.startedConnectionId,
    typedName: typeof parsed.typedName === "string" ? parsed.typedName : "",
    reconnectOf: typeof parsed.reconnectOf === "number" ? parsed.reconnectOf : null,
    extendOf: typeof parsed.extendOf === "number" ? parsed.extendOf : null,
    surface: typeof parsed.surface === "string" && parsed.surface !== "" ? parsed.surface : AGENT_CONNECTIONS_PAGE_SURFACE,
  };
};

/** The surface a stored pending connect was started on; the page for none (a return without a stored start). */
export const pendingAgentConnectSurfaceOf = (stored: string | null | undefined): string => parsePendingAgentConnect(stored)?.surface ?? AGENT_CONNECTIONS_PAGE_SURFACE;

/** The return parameter with the levels the provider did not grant in full (`<capability>:<requested>:<granted>,…`). */
export const AGENT_CONNECT_LEVEL_SHORTFALLS_PARAMETER = "levelShortfalls";

/** What the callback appends to the return route; removed once read. */
export const AGENT_CONNECT_RETURN_PARAMETERS = ["connected", "connectError", AGENT_CONNECT_LEVEL_SHORTFALLS_PARAMETER] as const;

export interface AgentConnectReturnParameters {
  connected: string | null;
  connectError: string | null;
  /** The raw `levelShortfalls` (`parseAgentConnectLevelShortfalls`); absent when the address carries none. */
  levelShortfalls?: string | null;
}

/** The return parameters of an address, `null` when it carries none. */
export const readAgentConnectReturnParameters = (parameters: Pick<URLSearchParams, "get">): AgentConnectReturnParameters | null => {
  const connected = parameters.get("connected");
  const connectError = parameters.get("connectError");
  if (connected === null && connectError === null) return null;
  const levelShortfalls = parameters.get(AGENT_CONNECT_LEVEL_SHORTFALLS_PARAMETER);
  return levelShortfalls === null ? { connected, connectError } : { connected, connectError, levelShortfalls };
};

/**
 * The levels of a consent the provider did not grant in full, from the `levelShortfalls` return parameter; entries
 * with an unknown capability or level are left out, `[]` for none. The host screen names them in its own words.
 */
export const parseAgentConnectLevelShortfalls = (value: string | null | undefined): AgentConnectionLevelShortfall[] =>
  (value ?? "")
    .split(",")
    .flatMap((entry): AgentConnectionLevelShortfall[] => {
      const [capability = "", requestedLevel = "", grantedLevel = ""] = entry.trim().split(":");
      return isAgentConnectionCapability(capability) && isAgentConnectionLevel(requestedLevel) && isAgentConnectionLevel(grantedLevel)
        ? [{ capability, requestedLevel, grantedLevel }]
        : [];
    });

/** What the OAuth callback sent the browser back with. */
export type AgentConnectReturn =
  /** `startedConnectionId`: the row the start created; connected but not shared when that row is connected. */
  | { kind: "error"; reason: string; startedConnectionId: number | null }
  | { kind: "connected"; connectionId: number }
  | { kind: "renewed"; connectionId: number }
  /** The consent was merged into an existing connection of the same account; the typed name was not used. */
  | { kind: "merged"; connectionId: number; typedName: string }
  /** More scopes for higher levels of an existing connection: granted (levels set) or partly refused at the provider. */
  | { kind: "extended"; connectionId: number }
  | { kind: "extensionRefused"; connectionId: number; reason: string };

/**
 * Tells the outcomes apart from the return parameters and the pending connect: an error of an extension, an error of
 * a connect, a renewed connection ("Reconnect"), an extension, a consent merged into another row than the started
 * one, a new connection. `null` for parameters that say nothing (a `connected` that is no id).
 */
export const resolveAgentConnectReturn = (parameters: AgentConnectReturnParameters, pending: PendingAgentConnect | null): AgentConnectReturn | null => {
  const { connected, connectError } = parameters;
  if (connectError !== null && pending?.extendOf != null) return { kind: "extensionRefused", connectionId: pending.extendOf, reason: connectError };
  if (connectError !== null) return { kind: "error", reason: connectError, startedConnectionId: pending?.startedConnectionId ?? null };
  if (connected === null || !/^\d+$/.test(connected)) return null;
  const connectionId = Number(connected);
  if (pending?.extendOf === connectionId) return { kind: "extended", connectionId };
  if (pending?.reconnectOf === connectionId) return { kind: "renewed", connectionId };
  if (pending !== null && pending.startedConnectionId !== connectionId) return { kind: "merged", connectionId, typedName: pending.typedName };
  return { kind: "connected", connectionId };
};

/** Whether the provider's reason says the person cancelled the consent. */
export const isAgentConnectCancelledReason = (reason: string): boolean => reason === "access_denied" || reason === "cancelled";

/**
 * How a panel leaves for a provider and finds its way back: the host's storage, address and navigation. One object
 * for every panel of a host is fine; each panel names its own `surface`.
 */
export interface AgentConnectionsOAuthAdapter {
  /**
   * What the provider's return left in the address (`readAgentConnectReturnParameters` of the host's search
   * parameters), `null` on every other address. Reactive: it changes when the address does.
   */
  returnParameters: AgentConnectReturnParameters | null;
  /** Removes the return parameters from the address and keeps the others. */
  clearReturnParameters: () => void;
  /** The stored pending connect of this tab (the host's storage and key), `null` = none. */
  readPending: () => string | null;
  /** Stores the pending connect; `null` removes it. */
  writePending: (value: string | null) => void;
  /** Leaves for the provider's consent page. Default: `window.location.assign`. */
  openAuthorizationUrl?: (authorizationUrl: string) => void;
}

/** The search parameters of the deep link into the levels drawer of one connection. */
export const AGENT_CONNECTION_LEVELS_LINK_PARAMETERS = ["levels", "capability", "level"] as const;

/** A request to open the levels drawer of a connection, with a suggested capability and level. */
export interface AgentConnectionLevelsRequest {
  connectionId: number;
  /** The capability and level to suggest; `null` opens the drawer as it is. */
  preset: { capability: AgentConnectionCapability; level: AgentConnectionLevel } | null;
}

/** The query string (without `?`) of a levels request: `levels=<id>&capability=…&level=…`. */
export const buildAgentConnectionLevelsSearch = ({ connectionId, preset }: AgentConnectionLevelsRequest): string => {
  const parameters = new URLSearchParams({ levels: String(connectionId) });
  if (preset !== null) {
    parameters.set("capability", preset.capability);
    parameters.set("level", preset.level);
  }
  return parameters.toString();
};

/** The levels request of an address, `null` without a valid `levels` id; an unknown capability or level drops the preset. */
export const readAgentConnectionLevelsRequest = (parameters: Pick<URLSearchParams, "get">): AgentConnectionLevelsRequest | null => {
  const levels = parameters.get("levels");
  if (levels === null || !/^\d+$/.test(levels)) return null;
  const capability = parameters.get("capability") ?? "";
  const level = parameters.get("level") ?? "";
  return { connectionId: Number(levels), preset: isAgentConnectionCapability(capability) && isAgentConnectionLevel(level) ? { capability, level } : null };
};

/** The search parameters of the deep link into the drive roots of one connection. */
export const AGENT_CONNECTION_DRIVE_LINK_PARAMETERS = ["connection", "driveRoot"] as const;

/** The connection whose drive roots are open, and the root to scroll to and mark. */
export interface AgentConnectionDriveSelection {
  connectionId: number;
  driveRootId: number | null;
}

/** The query string (without `?`) of a drive selection: `connection=<id>[&driveRoot=<id>]`. */
export const buildAgentConnectionDriveSearch = ({ connectionId, driveRootId }: AgentConnectionDriveSelection): string => {
  const parameters = new URLSearchParams({ connection: String(connectionId) });
  if (driveRootId !== null) parameters.set("driveRoot", String(driveRootId));
  return parameters.toString();
};

/**
 * The drive selection of an address, `null` without a valid `connection` id. An address that asks to reconnect
 * (`reconnect=1`, {@link readAgentConnectionReconnectRequest}) names the connection for that and opens no drives.
 */
export const readAgentConnectionDriveSelection = (parameters: Pick<URLSearchParams, "get">): AgentConnectionDriveSelection | null => {
  if (parameters.get("reconnect") === "1") return null;
  const connection = parameters.get("connection");
  if (connection === null || !/^\d+$/.test(connection)) return null;
  const driveRoot = parameters.get("driveRoot");
  return { connectionId: Number(connection), driveRootId: driveRoot !== null && /^\d+$/.test(driveRoot) ? Number(driveRoot) : null };
};

/**
 * The search parameters of the deep link that renews a connection: `connection=<id>&reconnect=1`. A screen that finds
 * the connection expired links here ("Reconnect"); the panel scrolls to the connection and starts its reconnect once.
 */
export const AGENT_CONNECTION_RECONNECT_LINK_PARAMETERS = ["connection", "reconnect"] as const;

/** A request to reconnect one connection (the deep link `connection=<id>&reconnect=1`). */
export interface AgentConnectionReconnectRequest {
  connectionId: number;
}

/** The query string (without `?`) of a reconnect request: `connection=<id>&reconnect=1`. */
export const buildAgentConnectionReconnectSearch = ({ connectionId }: AgentConnectionReconnectRequest): string =>
  new URLSearchParams({ connection: String(connectionId), reconnect: "1" }).toString();

/** The reconnect request of an address, `null` unless `reconnect=1` names a valid `connection` id. */
export const readAgentConnectionReconnectRequest = (parameters: Pick<URLSearchParams, "get">): AgentConnectionReconnectRequest | null => {
  if (parameters.get("reconnect") !== "1") return null;
  const connection = parameters.get("connection");
  return connection !== null && /^\d+$/.test(connection) ? { connectionId: Number(connection) } : null;
};

/** The DOM id of a root's row in the drive roots of a connection (the target of the deep link). */
export const agentConnectionDriveRootDomId = (connectionId: number, driveRootId: number | string): string => `connection-${connectionId}-drive-root-${driveRootId}`;

/**
 * The search parameters of the deep link into the agent's Slack connection: `slack=<id>` opens it in place of the list,
 * `slackTab` names its tab, `slackChannel=<channel id>` the conversations of one channel, `slackConversation=<id>` one
 * conversation (`agentConnectionThreadId`; it wins over a channel).
 */
export const AGENT_CONNECTION_SLACK_LINK_PARAMETERS = ["slack", "slackTab", "slackChannel", "slackConversation"] as const;

/** Where the agent's Slack connection is open: the connection, its tab, a channel's or one conversation. */
export interface AgentConnectionSlackLocation {
  connectionId: number;
  /** The tab as written (the host checks it with `isAgentConnectionSlackTab`); `null` = the view's own. */
  tab: string | null;
  chatView: AgentConnectionSlackChatView | null;
}

/** The query string (without `?`) of a Slack location: `slack=<id>[&slackTab=…][&slackChannel=…|&slackConversation=…]`. */
export const buildAgentConnectionSlackSearch = ({ connectionId, tab, chatView }: AgentConnectionSlackLocation): string => {
  const parameters = new URLSearchParams({ slack: String(connectionId) });
  if (tab !== null && tab !== "") parameters.set("slackTab", tab);
  if (chatView?.kind === "channel") parameters.set("slackChannel", chatView.channelId);
  if (chatView?.kind === "conversation") parameters.set("slackConversation", String(chatView.conversationId));
  return parameters.toString();
};

/** The Slack location of an address, `null` without a valid `slack` id; a channel id must look like a Slack id. */
export const readAgentConnectionSlackLocation = (parameters: Pick<URLSearchParams, "get">): AgentConnectionSlackLocation | null => {
  const slack = parameters.get("slack");
  if (slack === null || !/^\d+$/.test(slack)) return null;
  const conversation = parameters.get("slackConversation");
  const channel = parameters.get("slackChannel");
  const chatView: AgentConnectionSlackChatView | null =
    conversation !== null && /^\d+$/.test(conversation)
      ? { kind: "conversation", conversationId: Number(conversation) }
      : channel !== null && /^[A-Za-z0-9]{1,64}$/.test(channel)
        ? { kind: "channel", channelId: channel }
        : null;
  return { connectionId: Number(slack), tab: parameters.get("slackTab"), chatView };
};
