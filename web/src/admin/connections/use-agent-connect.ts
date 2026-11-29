import { useCallback, useState } from "react";
import { type PendingAgentConnect, serializePendingAgentConnect } from "./agent-connection-oauth";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionCapability, AgentConnectionCapabilityLevel, AgentConnectionVisibility } from "./agent-connections-types";

export interface StartAgentConnectArgs {
  /** The provider in upper case (`GOOGLE`). */
  provider: string;
  displayName: string;
  /** The capabilities to ask the provider for; empty = all the adapter offers. */
  capabilities: readonly AgentConnectionCapability[];
  /** `AGENT_SPACE`: the server releases the connection when the consent completes. */
  visibility: AgentConnectionVisibility;
  /** The space to share with; `null` = the server's only shareable space. */
  targetAgentSpaceId?: number | null;
  /** The connection a "Reconnect" renews (the consent is then merged into it by the server). */
  reconnectOf?: number | null;
}

/**
 * Starts a provider's consent (`POST oauth/{provider}/start`): the answer sets the HttpOnly nonce cookie on this
 * origin and holds the consent URL, which this browser then opens (`AgentConnectionsOAuthAdapter.openAuthorizationUrl`,
 * default `window.location.assign`). What the way back needs is stored first (`PendingAgentConnect`, with the panel's
 * surface). `isPending` stays true while the browser leaves.
 */
export const useAgentConnect = () => {
  const { api, oauth, surface } = useAgentConnectionsContext();
  const [startOAuth, startState] = api.useStartAgentConnectionOAuthMutation();
  const [isLeaving, setIsLeaving] = useState(false);

  const leave = useCallback(
    (pending: Omit<PendingAgentConnect, "surface">, authorizationUrl: string) => {
      oauth?.writePending(serializePendingAgentConnect({ ...pending, surface }));
      setIsLeaving(true);
      if (oauth?.openAuthorizationUrl) oauth.openAuthorizationUrl(authorizationUrl);
      else window.location.assign(authorizationUrl);
    },
    [oauth, surface],
  );

  const start = useCallback(
    async ({ provider, displayName, capabilities, visibility, targetAgentSpaceId = null, reconnectOf = null }: StartAgentConnectArgs) => {
      const response = await startOAuth({
        provider: provider.toLowerCase(),
        displayName: displayName.trim() || null,
        ...(capabilities.length > 0 ? { capabilities: [...capabilities] } : {}),
        visibility,
        ...(visibility === "AGENT_SPACE" && targetAgentSpaceId !== null ? { targetAgentSpaceId } : {}),
      }).unwrap();
      leave({ startedConnectionId: response.connectionId, typedName: displayName.trim(), reconnectOf, extendOf: null }, response.authorizationUrl);
    },
    [startOAuth, leave],
  );

  /**
   * Asks the provider for the scopes of higher levels of an existing connection (incremental consent): the callback
   * sets `requestedLevels` once their scopes are granted and returns with `?connected=<connectionId>`, or with
   * `?connectError=` when a permission was unticked.
   */
  const extend = useCallback(
    async (provider: string, connectionId: number, requestedLevels: readonly AgentConnectionCapabilityLevel[]) => {
      const response = await startOAuth({
        provider: provider.toLowerCase(),
        connectionId,
        requestedLevels: requestedLevels.map((entry) => ({ capability: entry.capability, level: entry.level })),
      }).unwrap();
      leave({ startedConnectionId: response.connectionId, typedName: "", reconnectOf: null, extendOf: connectionId }, response.authorizationUrl);
    },
    [startOAuth, leave],
  );

  return { start, extend, isPending: startState.isLoading || isLeaving };
};
