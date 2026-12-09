// `@mgamadeus/ddd-agents/admin/connections-api` — the connections without their screens: the api of the admin
// connection routes (`createAgentConnectionsApi`, `AdminAgentConnectionsTrait`), the wire types, the values and pure
// rules (levels, capabilities, status groups, who may manage a connection, filters) and the OAuth return helpers. For a
// host that builds its own connection UI, a worker or a test: no React component, no icon, no text — it loads only
// `@mgamadeus/ddd-admin-ui/logic/pure` (the api's endpoint injection). `./admin` exports the same names beside the screens;
// `./connections/pure` the builders, types, values and helpers without any package.
export {
  AGENT_CONNECTIONS_TAG,
  type AgentConnectionsApi,
  agentConnectionsEndpointDefinitions,
  buildAgentConnectionsRequests,
  createAgentConnectionsApi,
  type CreateAgentConnectionsApiOptions,
  createStaticAgentConnectionsApi,
  type StaticAgentConnectionsData,
} from "../admin/connections/agent-connections-api";
export type * from "../admin/connections/agent-connections-types";
export * from "../admin/connections/agent-connection-values";
export * from "../admin/connections/agent-connection-team-share";
export * from "../admin/connections/agent-connection-oauth";
export * from "../admin/connections/permissions/agent-connection-permissions-values";
