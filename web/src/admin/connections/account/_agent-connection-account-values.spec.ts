import { describe, expect, it } from "vitest";
import type { AgentConnectionCapability, AgentConnectionLevel, AgentConnectionSummary } from "../agent-connections-types";
import {
  agentConnectionAccountTabOf,
  agentConnectionAccountTabsOf,
  agentConnectionHrefOfPermissionsLocation,
  agentConnectionNotAllowedGroupsOf,
  agentConnectionOnlyAccountCapabilitiesOf,
  agentConnectionsHaveStandardChoice,
  agentConnectionsRedirectOf,
  agentConnectionStepsOf,
  buildAgentConnectionsHrefs,
  readAgentConnectionAccountNotice,
  suggestedAgentConnectionPurposeOf,
} from "./agent-connection-account-values";

const hrefs = buildAgentConnectionsHrefs("/agent/connections/");

describe("the addresses of the list and the account pages", () => {
  it("leaves the first tab out of the path and writes only the other list tabs", () => {
    expect(hrefs.account(12)).toBe("/agent/connections/12");
    expect(hrefs.account(12, "rights", { capability: "MAIL", place: "space-5", refusal: "" })).toBe("/agent/connections/12?capability=MAIL&place=space-5");
    expect(hrefs.account(12, "folders", { folder: "31" })).toBe("/agent/connections/12/folders?folder=31");
    expect(hrefs.list()).toBe("/agent/connections");
    expect(hrefs.list("accounts")).toBe("/agent/connections");
    expect(hrefs.list("standard")).toBe("/agent/connections?tab=standard");
    expect(agentConnectionAccountTabOf("signature")).toBe("signature");
    expect(agentConnectionAccountTabOf("levels")).toBe("rights");
    expect(agentConnectionAccountTabOf(undefined)).toBe("rights");
  });

  it("gives each account only its tabs", () => {
    expect(agentConnectionAccountTabsOf({ provider: "GOOGLE", ownership: "ACCOUNT_GRANTED", levels: "MAIL=READ (read); FILES=READ (read)" })).toEqual(["rights", "folders", "signature", "history"]);
    expect(agentConnectionAccountTabsOf({ provider: "SLACK", ownership: "AGENT_OWNED", levels: "CHAT=READ (read)" })).toEqual(["rights", "channels", "people", "history"]);
    expect(agentConnectionAccountTabsOf({ provider: "IMAP", ownership: "ACCOUNT_GRANTED", levels: "MAIL=READ (read)" })).toEqual(["rights", "signature", "history"]);
  });

  it("maps a permission view a reused part asks for onto the page that holds it now", () => {
    expect(agentConnectionHrefOfPermissionsLocation({ view: "profile", connectionId: 12, cell: { capability: "MAIL", placeKey: "space-5", neededLevel: "SEND_WITH_APPROVAL" } }, hrefs)).toBe(
      "/agent/connections/12?capability=MAIL&place=space-5&needed=SEND_WITH_APPROVAL",
    );
    expect(agentConnectionHrefOfPermissionsLocation({ view: "history", connectionId: null }, hrefs)).toBe("/agent/connections?tab=history");
    expect(agentConnectionHrefOfPermissionsLocation({ view: "choice", agentSpaceId: 5 }, hrefs)).toBe("/agent/connections?tab=standard");
    expect(agentConnectionHrefOfPermissionsLocation(null, hrefs)).toBe("/agent/connections");
  });
});

describe("the old links of the list", () => {
  const of = (query: string) => agentConnectionsRedirectOf(new URLSearchParams(query));

  it("sends every old view to its new place", () => {
    expect(of("profile=12&capability=MAIL&place=space-5&needed=SEND_WITH_APPROVAL&cell=edit")).toEqual({
      kind: "account",
      connectionId: 12,
      tab: "rights",
      query: { capability: "MAIL", place: "space-5", needed: "SEND_WITH_APPROVAL", cell: "edit" },
    });
    expect(of("levels=12&capability=FILES&level=WRITE_WITH_APPROVAL")).toEqual({ kind: "account", connectionId: 12, tab: "rights", query: { capability: "FILES", place: "owner", cell: "edit", needed: "WRITE_WITH_APPROVAL" } });
    expect(of("connection=12&reconnect=1")).toEqual({ kind: "account", connectionId: 12, tab: "rights", query: { reconnect: "1" } });
    expect(of("connection=12&driveRoot=31")).toEqual({ kind: "account", connectionId: 12, tab: "folders", query: { folder: "31" } });
    expect(of("slack=9&slackTab=accounts")).toEqual({ kind: "account", connectionId: 9, tab: "people", query: {} });
    expect(of("slack=9")).toEqual({ kind: "account", connectionId: 9, tab: "channels", query: {} });
    expect(of("view=history&profile=12")).toEqual({ kind: "account", connectionId: 12, tab: "history", query: {} });
    expect(of("view=history")).toEqual({ kind: "list", tab: "history" });
    expect(of("view=choice&agentSpaceId=5")).toEqual({ kind: "list", tab: "standard" });
    for (const old of ["view=ceilings", "view=presets", "compare=12,13"]) expect(of(old)).toEqual({ kind: "list", tab: "accounts" });
    expect(of("q=mail&status=connected")).toBeNull();
  });
});

describe("a refusal link and the steps", () => {
  it("reads the notice from the refusal or from capability and place, never from a broken value", () => {
    expect(readAgentConnectionAccountNotice(new URLSearchParams("refusal=812"))).toEqual({ capability: null, placeKey: null, neededLevel: null, refusalChangeId: 812, opensPicker: false });
    expect(readAgentConnectionAccountNotice(new URLSearchParams("capability=MAIL&place=space-5&needed=SEND_WITH_APPROVAL&cell=edit"))).toEqual({
      capability: "MAIL",
      placeKey: "space-5",
      neededLevel: "SEND_WITH_APPROVAL",
      refusalChangeId: null,
      opensPicker: true,
    });
    expect(readAgentConnectionAccountNotice(new URLSearchParams("capability=mail;drop&place=nowhere"))).toBeNull();
  });

  it("takes the row's steps from the server and falls back per capability", () => {
    expect(agentConnectionStepsOf({ steps: ["OFF", "READ", "SEND_WITH_APPROVAL", "UNKNOWN"] }, "CALENDAR")).toEqual(["OFF", "READ", "SEND_WITH_APPROVAL"]);
    expect(agentConnectionStepsOf(null, "CHAT")).toEqual(["OFF", "READ", "SEND_WITH_APPROVAL", "SEND_BY_RULE"]);
  });

  it("suggests the stored purpose, else the agent's for its own account and the owner's for the rest", () => {
    expect(suggestedAgentConnectionPurposeOf({ purpose: "TEAM", ownership: "ACCOUNT_GRANTED" })).toBe("TEAM");
    expect(suggestedAgentConnectionPurposeOf({ purpose: null, ownership: "AGENT_OWNED" })).toBe("AGENT");
    expect(suggestedAgentConnectionPurposeOf({ purpose: null, ownership: "ACCOUNT_GRANTED" })).toBe("PERSONAL");
  });
});

describe("the Standard-Accounts table", () => {
  const set = <T,>(elements: T[]) => ({ elements });
  const jana = { agentConnectionId: 3, label: "Google · Jana" };
  const box = { agentConnectionId: 49, label: "Owner box", isOwnerRequestOnly: true };
  const rows = [
    { capability: "CONTACTS", allowedConnections: set([]), notAllowedConnections: set([jana]) },
    { capability: "MAIL", allowedConnections: set([]), notAllowedConnections: set([jana, box]) },
    { capability: "CALENDAR", allowedConnections: set([]), notAllowedConnections: set([jana]) },
    { capability: "CHAT", allowedConnections: set([{ agentConnectionId: 28, label: "Slack" }]), notAllowedConnections: set([box]) },
    { capability: "FILES", mainConnection: { agentConnectionId: 3 }, allowedConnections: set([{ agentConnectionId: 3 }]) },
  ];

  it("names an account that may not once per reason, with its capabilities in the table's order", () => {
    expect(agentConnectionNotAllowedGroupsOf(rows).map((group) => [group.entry.label, group.capabilities, group.isOwnerRequestOnly])).toEqual([
      ["Google · Jana", ["MAIL", "CALENDAR", "CONTACTS"], false],
      ["Owner box", ["MAIL", "CHAT"], true],
    ]);
  });

  it("finds the capabilities without a standard where this account is the only one that can", () => {
    expect(agentConnectionOnlyAccountCapabilitiesOf(rows, 28)).toEqual(["CHAT"]);
    expect(agentConnectionOnlyAccountCapabilitiesOf(rows, 3)).toEqual([]);
  });
});

describe("the list tab Standard-Accounts", () => {
  type Listed = Pick<AgentConnectionSummary, "status" | "levels" | "capabilityLevels">;
  const account = (status: string, levels: Record<string, AgentConnectionLevel>): Listed => ({
    status,
    capabilityLevels: { elements: Object.entries(levels).map(([capability, level]) => ({ capability: capability as AgentConnectionCapability, level })) },
  });

  it("is there while two connected accounts offer the same capability", () => {
    expect(agentConnectionsHaveStandardChoice([account("CONNECTED", { MAIL: "READ", CALENDAR: "READ" }), account("CONNECTED", { MAIL: "SEND_WITH_APPROVAL" })])).toBe(true);
  });

  it("is gone when every capability has one account", () => {
    expect(agentConnectionsHaveStandardChoice([account("CONNECTED", { MAIL: "READ" }), account("CONNECTED", { CHAT: "SEND_WITH_APPROVAL" })])).toBe(false);
  });

  it("does not count a capability at OFF", () => {
    expect(agentConnectionsHaveStandardChoice([account("CONNECTED", { MAIL: "READ" }), account("CONNECTED", { MAIL: "OFF", CHAT: "READ" })])).toBe(false);
  });

  it("does not count an account that is not connected", () => {
    expect(agentConnectionsHaveStandardChoice([account("CONNECTED", { MAIL: "READ" }), account("REVOKED", { MAIL: "READ" })])).toBe(false);
  });

  it("reads the levels text of an older server", () => {
    expect(agentConnectionsHaveStandardChoice([{ status: "CONNECTED", levels: "MAIL=READ (read)" }, { status: "CONNECTED", levels: "MAIL=DRAFT (draft); CHAT=READ (read)" }] satisfies Listed[])).toBe(true);
  });
});
