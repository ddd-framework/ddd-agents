import { describe, expect, it } from "vitest";
import {
  AGENT_CONNECTIONS_PAGE_SURFACE,
  agentConnectionDriveRootDomId,
  buildAgentConnectionDriveSearch,
  buildAgentConnectionLevelsSearch,
  isAgentConnectCancelledReason,
  parseAgentConnectLevelShortfalls,
  parsePendingAgentConnect,
  type PendingAgentConnect,
  pendingAgentConnectSurfaceOf,
  readAgentConnectionDriveSelection,
  readAgentConnectionLevelsRequest,
  readAgentConnectionReconnectRequest,
  buildAgentConnectionReconnectSearch,
  readAgentConnectReturnParameters,
  resolveAgentConnectReturn,
  serializePendingAgentConnect,
} from "./agent-connection-oauth";

const pending = (further: Partial<PendingAgentConnect> = {}): PendingAgentConnect => ({ startedConnectionId: 12, typedName: "Mail", reconnectOf: null, extendOf: null, surface: AGENT_CONNECTIONS_PAGE_SURFACE, ...further });

describe("pending connect", () => {
  it("survives the storage round trip with its surface", () => {
    const stored = serializePendingAgentConnect(pending({ surface: "agent-settings", reconnectOf: 5 }));
    expect(parsePendingAgentConnect(stored)).toEqual(pending({ surface: "agent-settings", reconnectOf: 5 }));
    expect(pendingAgentConnectSurfaceOf(stored)).toBe("agent-settings");
  });

  it("reads a record stored without a surface as the page's, and nothing readable as none", () => {
    expect(parsePendingAgentConnect('{"startedConnectionId":3,"typedName":"A","reconnectOf":null}')).toEqual(pending({ startedConnectionId: 3, typedName: "A" }));
    expect(parsePendingAgentConnect(null)).toBeNull();
    expect(parsePendingAgentConnect("")).toBeNull();
    expect(parsePendingAgentConnect("{not json")).toBeNull();
    expect(parsePendingAgentConnect('{"typedName":"A"}')).toBeNull();
    expect(pendingAgentConnectSurfaceOf(null)).toBe(AGENT_CONNECTIONS_PAGE_SURFACE);
  });
});

describe("resolveAgentConnectReturn", () => {
  it("tells a new connection, a merge, a renewal and an extension apart", () => {
    expect(resolveAgentConnectReturn({ connected: "12", connectError: null }, pending())).toEqual({ kind: "connected", connectionId: 12 });
    expect(resolveAgentConnectReturn({ connected: "4", connectError: null }, pending())).toEqual({ kind: "merged", connectionId: 4, typedName: "Mail" });
    expect(resolveAgentConnectReturn({ connected: "4", connectError: null }, pending({ reconnectOf: 4 }))).toEqual({ kind: "renewed", connectionId: 4 });
    expect(resolveAgentConnectReturn({ connected: "4", connectError: null }, pending({ startedConnectionId: 4, extendOf: 4, typedName: "" }))).toEqual({ kind: "extended", connectionId: 4 });
  });

  it("reads a return without a stored start as a new connection", () => {
    expect(resolveAgentConnectReturn({ connected: "12", connectError: null }, null)).toEqual({ kind: "connected", connectionId: 12 });
  });

  it("tells a refused extension from a failed connect, keeping the started row", () => {
    expect(resolveAgentConnectReturn({ connected: null, connectError: "The provider did not grant: drive" }, pending({ extendOf: 4 }))).toEqual({ kind: "extensionRefused", connectionId: 4, reason: "The provider did not grant: drive" });
    expect(resolveAgentConnectReturn({ connected: null, connectError: "access_denied" }, pending())).toEqual({ kind: "error", reason: "access_denied", startedConnectionId: 12 });
    expect(resolveAgentConnectReturn({ connected: null, connectError: "cancelled" }, null)).toEqual({ kind: "error", reason: "cancelled", startedConnectionId: null });
  });

  it("answers nothing for a connected value that is no id", () => {
    expect(resolveAgentConnectReturn({ connected: "abc", connectError: null }, pending())).toBeNull();
  });

  it("knows the reasons of a cancelled consent", () => {
    expect(isAgentConnectCancelledReason("access_denied")).toBe(true);
    expect(isAgentConnectCancelledReason("cancelled")).toBe(true);
    expect(isAgentConnectCancelledReason("invalid_grant")).toBe(false);
  });
});

describe("address readers", () => {
  it("reads the return parameters only when the address carries one", () => {
    expect(readAgentConnectReturnParameters(new URLSearchParams("connected=7&agentWindow=full"))).toEqual({ connected: "7", connectError: null });
    expect(readAgentConnectReturnParameters(new URLSearchParams("connectError=cancelled"))).toEqual({ connected: null, connectError: "cancelled" });
    expect(readAgentConnectReturnParameters(new URLSearchParams("agentWindow=full"))).toBeNull();
  });

  it("reads the levels the provider did not grant in full, dropping an unknown capability or level", () => {
    const parameters = readAgentConnectReturnParameters(new URLSearchParams("connected=7&levelShortfalls=MAIL%3ASEND_WITH_APPROVAL%3ADRAFT%2CFILES%3AWRITE_WITH_APPROVAL%3AOFF"));
    expect(parameters).toEqual({ connected: "7", connectError: null, levelShortfalls: "MAIL:SEND_WITH_APPROVAL:DRAFT,FILES:WRITE_WITH_APPROVAL:OFF" });
    expect(parseAgentConnectLevelShortfalls(parameters?.levelShortfalls)).toEqual([
      { capability: "MAIL", requestedLevel: "SEND_WITH_APPROVAL", grantedLevel: "DRAFT" },
      { capability: "FILES", requestedLevel: "WRITE_WITH_APPROVAL", grantedLevel: "OFF" },
    ]);
    expect(parseAgentConnectLevelShortfalls("MAIL:EVERYTHING:READ,DRIVE:READ:OFF")).toEqual([]);
    expect(parseAgentConnectLevelShortfalls(null)).toEqual([]);
  });

  it("builds and reads the levels link, dropping an unknown capability or level", () => {
    const search = buildAgentConnectionLevelsSearch({ connectionId: 9, preset: { capability: "FILES", level: "WRITE_WITH_APPROVAL" } });
    expect(search).toBe("levels=9&capability=FILES&level=WRITE_WITH_APPROVAL");
    expect(readAgentConnectionLevelsRequest(new URLSearchParams(search))).toEqual({ connectionId: 9, preset: { capability: "FILES", level: "WRITE_WITH_APPROVAL" } });
    expect(readAgentConnectionLevelsRequest(new URLSearchParams("levels=9&capability=FILES&level=EVERYTHING"))).toEqual({ connectionId: 9, preset: null });
    expect(buildAgentConnectionLevelsSearch({ connectionId: 9, preset: null })).toBe("levels=9");
    expect(readAgentConnectionLevelsRequest(new URLSearchParams("levels=nine"))).toBeNull();
    expect(readAgentConnectionLevelsRequest(new URLSearchParams(""))).toBeNull();
  });

  it("builds and reads the drive link and names the row of a root", () => {
    expect(buildAgentConnectionDriveSearch({ connectionId: 5, driveRootId: 31 })).toBe("connection=5&driveRoot=31");
    expect(buildAgentConnectionDriveSearch({ connectionId: 5, driveRootId: null })).toBe("connection=5");
    expect(readAgentConnectionDriveSelection(new URLSearchParams("connection=5&driveRoot=31"))).toEqual({ connectionId: 5, driveRootId: 31 });
    expect(readAgentConnectionDriveSelection(new URLSearchParams("connection=5&driveRoot=x"))).toEqual({ connectionId: 5, driveRootId: null });
    expect(readAgentConnectionDriveSelection(new URLSearchParams("driveRoot=31"))).toBeNull();
    expect(agentConnectionDriveRootDomId(5, 31)).toBe("connection-5-drive-root-31");
  });

  it("builds and reads the reconnect link; it names the connection for that and opens no drives", () => {
    const search = buildAgentConnectionReconnectSearch({ connectionId: 5 });
    expect(search).toBe("connection=5&reconnect=1");
    expect(readAgentConnectionReconnectRequest(new URLSearchParams(search))).toEqual({ connectionId: 5 });
    expect(readAgentConnectionDriveSelection(new URLSearchParams(search))).toBeNull();
    expect(readAgentConnectionReconnectRequest(new URLSearchParams("connection=5"))).toBeNull();
    expect(readAgentConnectionReconnectRequest(new URLSearchParams("connection=five&reconnect=1"))).toBeNull();
    expect(readAgentConnectionReconnectRequest(new URLSearchParams("reconnect=1"))).toBeNull();
  });
});
