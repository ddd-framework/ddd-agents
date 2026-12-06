import { describe, expect, it } from "vitest";
import * as adminEntry from "./admin";
import * as connectionsApiEntry from "./admin-connections-api";

/** The UI-free connections entry hands out the same bindings as `./admin`, without a screen, icon or text. */
describe("./admin/connections-api", () => {
  it("exports the api, the values and the OAuth helpers of ./admin", () => {
    expect(connectionsApiEntry.createAgentConnectionsApi).toBe(adminEntry.createAgentConnectionsApi);
    expect(connectionsApiEntry.createStaticAgentConnectionsApi).toBe(adminEntry.createStaticAgentConnectionsApi);
    expect(connectionsApiEntry.AGENT_CONNECTION_LEVELS).toBe(adminEntry.AGENT_CONNECTION_LEVELS);
    expect(connectionsApiEntry.parseAgentConnectionLevels).toBe(adminEntry.parseAgentConnectionLevels);
    expect(connectionsApiEntry.canManageAgentConnection).toBe(adminEntry.canManageAgentConnection);
    expect(connectionsApiEntry.resolveAgentConnectReturn).toBe(adminEntry.resolveAgentConnectReturn);
  });

  it("carries no component, label or status map", () => {
    const names = Object.keys(connectionsApiEntry);
    expect(names).not.toContain("AgentConnectionsPanel");
    expect(names).not.toContain("AGENT_CONNECTION_LEVEL_LABEL");
    expect(names).not.toContain("AGENT_CONNECTION_STATUS");
  });
});
