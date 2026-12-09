// `@mgamadeus/ddd-agents/connections/pure` — the connections without any package: the request builders of every
// connection route (`buildAgentConnectionsRequests`: path with query string, method, body), the wire types, the values
// and pure rules (levels, capabilities, status groups, who may manage a connection, filters) and the OAuth return
// helpers. It imports no package at all, type-only imports included: no React, no RTK, no `@mgamadeus/ddd-admin-ui`.
// For a host that sends the requests itself (its own client, a worker, server code, a test). `./admin/connections-api`
// and `./admin` export the same builders, values and helpers beside the RTK Query injection.
export {
  type AgentConnectionsRequest,
  type AgentConnectionsRequests,
  buildAgentConnectionsRequests,
} from "../admin/connections/agent-connections-requests";
export type * from "../admin/connections/agent-connections-types";
export * from "../admin/connections/agent-connection-values";
export * from "../admin/connections/agent-connection-oauth";
export * from "../admin/connections/agent-connection-team-share";
export * from "../admin/connections/permissions/agent-connection-permissions-values";
