import { type ReactNode, useMemo } from "react";
import type { AgentConnectionsOAuthAdapter } from "../agent-connection-oauth";
import { AGENT_CONNECTIONS_PAGE_SURFACE } from "../agent-connection-oauth";
import type { AgentConnectionsApi } from "../agent-connections-api";
import { type AgentConnectionsChatBindings, AgentConnectionsProvider, type AgentConnectionsTexts } from "../agent-connections-context";
import type { AgentConnectionsResponse } from "../agent-connections-types";
import type { AgentConnectionLogos } from "../connection-logos";

/** What the list and the account page get from the host alike. */
export interface AgentConnectionsHostProps {
  /** `createAgentConnectionsApi(…)` of the host. */
  api: AgentConnectionsApi;
  /** The signed-in account: its own accounts are the ones it may change. */
  accountId: number | string | null;
  /** False: every control that changes something is off. Default true. */
  writesAllowed?: boolean;
  /** The way to a provider and back; without it no OAuth connect, reconnect or consent. */
  oauth?: AgentConnectionsOAuthAdapter | null;
  texts?: AgentConnectionsTexts;
  logos?: AgentConnectionLogos;
  /** The links and the transcript of the Slack conversations. */
  chat?: AgentConnectionsChatBindings;
}

interface AgentConnectionsRootProps extends AgentConnectionsHostProps {
  children: (list: { response: AgentConnectionsResponse | undefined; isLoading: boolean; isSuccess: boolean; error: unknown }) => ReactNode;
}

/** Loads the accounts once and provides the context every part reads (api, viewer, texts, logos, OAuth). */
export const AgentConnectionsRoot = ({ api, accountId, writesAllowed = true, oauth = null, texts, logos, chat, children }: AgentConnectionsRootProps) => {
  const query = api.useAgentConnectionsQuery();
  const viewer = useMemo(() => ({ accountId, mayManageSystemConnections: query.data?.mayManageSystemConnections ?? false }), [accountId, query.data?.mayManageSystemConnections]);
  return (
    <AgentConnectionsProvider
      api={api}
      writesAllowed={writesAllowed}
      viewer={viewer}
      sharedAgentSpaceId={query.data?.shareableAgentSpaceIds?.[0] ?? null}
      texts={texts}
      logos={logos}
      oauth={oauth}
      surface={AGENT_CONNECTIONS_PAGE_SURFACE}
      chat={chat}
    >
      {children({ response: query.data, isLoading: query.isLoading, isSuccess: query.isSuccess, error: query.isError ? query.error : undefined })}
    </AgentConnectionsProvider>
  );
};
