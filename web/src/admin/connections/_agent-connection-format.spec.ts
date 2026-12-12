import { describe, expect, it } from "vitest";
import {
  AGENT_CONNECTION_LAST_ERROR_SUMMARY,
  AGENT_CONNECTION_OPERATION_LABEL,
  AGENT_CONNECTION_OUTCOME_LABEL,
  AGENT_CONNECTION_STATUS,
  agentConnectionLastErrorSummaryOf,
  agentConnectionOperationLabelOf,
  agentConnectionOutcomeLabelOf,
  agentConnectionLevelRank,
  agentConnectionLevelsWithCeilingsOf,
  agentConnectionMainCapabilitiesIn,
  agentConnectionNameOf,
  agentConnectionPortOf,
  agentConnectionProviderName,
  agentConnectionsOfScope,
  agentConnectionStatusGroupOf,
  agentConnectionVisibilityOf,
  canManageAgentConnection,
  agentConnectionDayKindOf,
  countAgentConnectionsByStatusGroup,
  filterAgentConnections,
  hasAgentConnectionDriveAccess,
  isAgentConnectionConsentRequiredMessage,
  needsAgentConnectionReconnect,
  parseAgentConnectionLevels,
} from "./agent-connection-format";
import type { AgentConnectionSummary } from "./agent-connections-types";

const connection = (further: Partial<AgentConnectionSummary> & { connectionId: number }): AgentConnectionSummary => ({
  name: "Mail",
  provider: "GOOGLE",
  externalAddress: "person@example.com",
  ownership: "ACCOUNT_GRANTED",
  ownerAccountId: 7,
  visibility: "OWNER_ONLY",
  status: "CONNECTED",
  levels: "MAIL=READ (read)",
  ...further,
});

const OWNER = { accountId: 7, mayManageSystemConnections: false };
const SYSTEM_MANAGER = { accountId: 9, mayManageSystemConnections: true };

describe("parseAgentConnectionLevels", () => {
  it("reads capability and level of every part and ignores the labels", () => {
    expect(parseAgentConnectionLevels("MAIL=DRAFT (draft); CALENDAR=READ (read, free/busy);FILES=WRITE_WITH_APPROVAL")).toEqual([
      { capability: "MAIL", level: "DRAFT" },
      { capability: "CALENDAR", level: "READ" },
      { capability: "FILES", level: "WRITE_WITH_APPROVAL" },
    ]);
  });

  it("leaves out a part with an unknown capability or level, and answers empty for nothing", () => {
    expect(parseAgentConnectionLevels("MAIL=READ; TELEPATHY=READ; CHAT=SHOUT; nonsense")).toEqual([{ capability: "MAIL", level: "READ" }]);
    expect(parseAgentConnectionLevels(null)).toEqual([]);
    expect(parseAgentConnectionLevels("")).toEqual([]);
  });
});

describe("status groups", () => {
  it("puts every status that is not connected, paused or revoked under attention", () => {
    expect(agentConnectionStatusGroupOf("CONNECTED")).toBe("connected");
    expect(agentConnectionStatusGroupOf("PAUSED")).toBe("paused");
    expect(agentConnectionStatusGroupOf("REVOKED")).toBe("disconnected");
    expect(["EXPIRED", "ERROR", "IN_PROGRESS", "SOMETHING_NEW", null].map(agentConnectionStatusGroupOf)).toEqual(["attention", "attention", "attention", "attention", "attention"]);
  });

  it("counts the connections per group", () => {
    expect(countAgentConnectionsByStatusGroup([{ status: "CONNECTED" }, { status: "EXPIRED" }, { status: "ERROR" }, { status: "REVOKED" }])).toEqual({ connected: 1, attention: 2, paused: 0, disconnected: 1 });
  });
});

describe("canManageAgentConnection", () => {
  it("lets the owner change an own connection, whatever the type of the ids", () => {
    expect(canManageAgentConnection(connection({ connectionId: 1 }), OWNER)).toBe(true);
    expect(canManageAgentConnection(connection({ connectionId: 1, ownerAccountId: "7" }), OWNER)).toBe(true);
    expect(canManageAgentConnection(connection({ connectionId: 1 }), { accountId: 8, mayManageSystemConnections: false })).toBe(false);
    expect(canManageAgentConnection(connection({ connectionId: 1 }), { accountId: null, mayManageSystemConnections: false })).toBe(false);
  });

  it("gives a connection of the agent to the system right only, and an own connection never to it", () => {
    const systemConnection = connection({ connectionId: 2, ownership: "AGENT_OWNED", ownerAccountId: null });
    expect(canManageAgentConnection(systemConnection, SYSTEM_MANAGER)).toBe(true);
    expect(canManageAgentConnection(systemConnection, OWNER)).toBe(false);
    expect(canManageAgentConnection(connection({ connectionId: 1 }), SYSTEM_MANAGER)).toBe(false);
  });
});

describe("filterAgentConnections", () => {
  const connections = [
    connection({ connectionId: 1, name: "Mail & Calendar" }),
    connection({ connectionId: 2, name: "Team mailbox", provider: "IMAP", externalAddress: "info@example.com", ownerAccountId: 8, visibility: "AGENT_SPACE", status: "EXPIRED" }),
    connection({ connectionId: 3, name: "Bot", provider: "SLACK", externalAddress: null, ownership: "AGENT_OWNED", ownerAccountId: null, status: "PAUSED" }),
  ];

  it("keeps everything without a filter and narrows by scope to what the viewer may change", () => {
    expect(filterAgentConnections(connections, { scope: "all", statusGroup: "", searchTerm: "" }, OWNER).map((entry) => entry.connectionId)).toEqual([1, 2, 3]);
    expect(agentConnectionsOfScope(connections, "manageable", OWNER).map((entry) => entry.connectionId)).toEqual([1]);
    expect(agentConnectionsOfScope(connections, "manageable", SYSTEM_MANAGER).map((entry) => entry.connectionId)).toEqual([3]);
  });

  it("filters by status group and searches name, account and provider name without case", () => {
    expect(filterAgentConnections(connections, { scope: "all", statusGroup: "attention", searchTerm: "" }, OWNER).map((entry) => entry.connectionId)).toEqual([2]);
    expect(filterAgentConnections(connections, { scope: "all", statusGroup: "", searchTerm: "  INFO@ " }, OWNER).map((entry) => entry.connectionId)).toEqual([2]);
    expect(filterAgentConnections(connections, { scope: "all", statusGroup: "", searchTerm: "slack" }, OWNER).map((entry) => entry.connectionId)).toEqual([3]);
    expect(filterAgentConnections(connections, { scope: "all", statusGroup: "connected", searchTerm: "imap" }, OWNER)).toEqual([]);
  });
});

describe("small readers", () => {
  it("names a provider and falls back to it for a connection without a name", () => {
    expect(agentConnectionProviderName("IMAP")).toBe("IMAP/SMTP");
    expect(agentConnectionProviderName("OTHER")).toBe("OTHER");
    expect(agentConnectionNameOf({ name: "", provider: "GOOGLE" })).toBe("Google");
    expect(agentConnectionNameOf({ name: "Marketing drive", provider: "GOOGLE" })).toBe("Marketing drive");
  });

  it("reads the visibility, the level order, a port and the consent refusal", () => {
    expect(agentConnectionVisibilityOf({ visibility: "AGENT_SPACE" })).toBe("AGENT_SPACE");
    expect(agentConnectionVisibilityOf({ visibility: "ELSE" })).toBe("OWNER_ONLY");
    expect(agentConnectionVisibilityOf(null)).toBe("OWNER_ONLY");
    expect(agentConnectionLevelRank("READ")).toBeLessThan(agentConnectionLevelRank("SEND_BY_RULE"));
    expect(agentConnectionPortOf(" 993 ")).toBe(993);
    expect(agentConnectionPortOf("imap")).toBeUndefined();
    expect(agentConnectionPortOf("1234567")).toBeUndefined();
    expect(isAgentConnectionConsentRequiredMessage("consent_required: FILES at WRITE_WITH_APPROVAL")).toBe(true);
    expect(isAgentConnectionConsentRequiredMessage("Forbidden")).toBe(false);
  });

  it("sees drive access only with the capability FILES above OFF on a connection that is not disconnected", () => {
    expect(hasAgentConnectionDriveAccess(connection({ connectionId: 1, levels: "MAIL=READ; FILES=READ" }))).toBe(true);
    expect(hasAgentConnectionDriveAccess(connection({ connectionId: 1, levels: "MAIL=READ; FILES=OFF" }))).toBe(false);
    expect(hasAgentConnectionDriveAccess(connection({ connectionId: 1, levels: "MAIL=READ" }))).toBe(false);
    expect(hasAgentConnectionDriveAccess(connection({ connectionId: 1, levels: "FILES=READ", status: "REVOKED" }))).toBe(false);
    expect(hasAgentConnectionDriveAccess(null)).toBe(false);
  });
});

describe("connection board data (0.25.0)", () => {
  it("asks for a reconnect on an expired and on a revoked grant, never on a disconnect", () => {
    expect(needsAgentConnectionReconnect("EXPIRED")).toBe(true);
    expect(needsAgentConnectionReconnect("GRANT_REVOKED")).toBe(true);
    expect(needsAgentConnectionReconnect("REVOKED")).toBe(false);
    expect(needsAgentConnectionReconnect("CONNECTED")).toBe(false);
    expect(needsAgentConnectionReconnect(null)).toBe(false);
  });

  it("puts a revoked grant among the connections that need the viewer and labels it apart from expired", () => {
    expect(agentConnectionStatusGroupOf("GRANT_REVOKED")).toBe("attention");
    expect(agentConnectionStatusGroupOf("EXPIRED")).toBe("attention");
    expect(AGENT_CONNECTION_STATUS.GRANT_REVOKED?.label).toBe("Access revoked");
    expect(AGENT_CONNECTION_STATUS.GRANT_REVOKED?.label).not.toBe(AGENT_CONNECTION_STATUS.EXPIRED?.label);
  });

  it("reads the levels as data with their caps, and falls back to the text of an older server", () => {
    const withData = connection({
      connectionId: 1,
      levels: "MAIL=DRAFT (draft)",
      capabilityLevels: { elements: [{ capability: "MAIL", level: "DRAFT", ceiling: "SEND_WITH_APPROVAL" }, { capability: "NOPE", level: "READ", ceiling: "READ" }] },
    });
    expect(agentConnectionLevelsWithCeilingsOf(withData)).toEqual([{ capability: "MAIL", level: "DRAFT", ceiling: "SEND_WITH_APPROVAL" }]);
    expect(agentConnectionLevelsWithCeilingsOf(connection({ connectionId: 2, levels: "MAIL=READ (read); FILES=DRAFT (draft)" }))).toEqual([
      { capability: "MAIL", level: "READ", ceiling: "READ" },
      { capability: "FILES", level: "DRAFT", ceiling: "DRAFT" },
    ]);
    expect(agentConnectionLevelsWithCeilingsOf(null)).toEqual([]);
  });

  it("names the capabilities a connection is the main one for in a space", () => {
    const marked = connection({
      connectionId: 3,
      mainInAgentSpaces: { elements: [{ agentSpaceId: 13, capability: "FILES" }, { agentSpaceId: 14, capability: "MAIL" }, { agentSpaceId: 13, capability: "MAIL" }] },
    });
    expect(agentConnectionMainCapabilitiesIn(marked, 13)).toEqual(["FILES", "MAIL"]);
    expect(agentConnectionMainCapabilitiesIn(marked, 99)).toEqual([]);
    expect(agentConnectionMainCapabilitiesIn(connection({ connectionId: 4 }), 13)).toEqual([]);
  });
});

describe("the labels of the connection log and of the last error", () => {
  // the server's constants: AgentConnectionAction::OPERATION_* / OUTCOME_*, AgentConnection::LAST_ERROR_KIND_*
  const SERVER_OPERATIONS = ["LIST", "SEARCH", "READ", "DRAFT", "SEND", "CREATE", "UPDATE", "DELETE", "MERGE", "LINK", "UNLINK", "CONNECT", "DISCONNECT", "INBOUND", "VISIBILITY", "SETTINGS", "APPROVAL"];
  const SERVER_OUTCOMES = ["DONE", "REFUSED_BY_GUARD", "REFUSED_BY_LIMIT", "AWAITING_APPROVAL", "FAILED"];
  const SERVER_LAST_ERROR_KINDS = ["GRANT_REVOKED", "EXPIRED", "MERGED", "AUTHORIZATION", "MISSING_SCOPE", "RATE_LIMITED", "ITEM_NOT_FOUND", "PROVIDER_ERROR"];

  it("gives every value of the server a label of its own, never the raw value", () => {
    expect(Object.keys(AGENT_CONNECTION_OPERATION_LABEL).sort()).toEqual([...SERVER_OPERATIONS].sort());
    expect(Object.keys(AGENT_CONNECTION_OUTCOME_LABEL).sort()).toEqual([...SERVER_OUTCOMES].sort());
    expect(Object.keys(AGENT_CONNECTION_LAST_ERROR_SUMMARY).sort()).toEqual([...SERVER_LAST_ERROR_KINDS].sort());
    for (const operation of SERVER_OPERATIONS) expect(agentConnectionOperationLabelOf(operation)).not.toBe(operation);
    for (const outcome of SERVER_OUTCOMES) expect(agentConnectionOutcomeLabelOf(outcome)).not.toBe(outcome);
    expect(new Set(SERVER_OPERATIONS.map(agentConnectionOperationLabelOf)).size).toBe(SERVER_OPERATIONS.length);
  });

  it("falls back to a generic label for a value this web does not know", () => {
    expect(agentConnectionOperationLabelOf("TELEPORT")).toBe("Other action");
    expect(agentConnectionOperationLabelOf(null)).toBe("Other action");
    expect(agentConnectionOutcomeLabelOf("SOMETHING_NEW")).toBe("Other outcome");
    expect(agentConnectionLastErrorSummaryOf("ITEM_NOT_FOUND")).toBe("The provider did not find an item it was asked for.");
    expect(agentConnectionLastErrorSummaryOf(undefined)).toBe("A call to the provider failed.");
    expect(agentConnectionLastErrorSummaryOf("SOMETHING_NEW")).toBe("A call to the provider failed.");
  });
});

describe("the day of a time in a list", () => {
  it("says today and yesterday by the calendar day, then the day with or without the year", () => {
    const now = new Date(2026, 11, 12, 0, 30);
    expect(agentConnectionDayKindOf(new Date(2026, 11, 12, 0, 5), now)).toBe("today");
    expect(agentConnectionDayKindOf(new Date(2026, 11, 11, 23, 50), now)).toBe("yesterday");
    expect(agentConnectionDayKindOf(new Date(2026, 11, 9, 16, 20), now)).toBe("thisYear");
    expect(agentConnectionDayKindOf(new Date(2025, 11, 31, 9, 0), now)).toBe("otherYear");
  });
});
