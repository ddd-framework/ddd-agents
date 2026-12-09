import { describe, expect, it } from "vitest";
import { agentConnectionLevelLabelKeyOf } from "../agent-connection-format";
import type { AgentConnectionPermissionProfile } from "../agent-connections-types";
import {
  agentConnectionPermissionGroupOf,
  agentConnectionPermissionsParametersOf,
  agentConnectionPlaceKeyOfAgentSpace,
  agentConnectionPlaceLevelRank,
  agentSpaceIdOfAgentConnectionPlaceKey,
  buildAgentConnectionPermissionsSearch,
  groupAgentConnectionPermissionProfiles,
  isAgentConnectionPermissionChangeRevertible,
  readAgentConnectionPermissionsLocation,
  agentConnectionHistoryDayBefore,
  agentConnectionHistoryDayOf,
  agentConnectionHistoryExportFileName,
  agentConnectionReadBoundaryKindOf,
  agentConnectionReadBoundaryValuesOf,
  isAgentConnectionCompareSelectionComplete,
  toggleAgentConnectionCompareSelection,
} from "./agent-connection-permissions-values";

const read = (search: string) => readAgentConnectionPermissionsLocation(new URLSearchParams(search));

describe("the address of the permission views", () => {
  it("reads the profile, the explainer of a cell, the comparison, the history and the ceilings", () => {
    expect(read("profile=12")).toEqual({ view: "profile", connectionId: 12, cell: null });
    expect(read("profile=12&capability=MAIL&place=space-5")).toEqual({ view: "profile", connectionId: 12, cell: { capability: "MAIL", placeKey: "space-5", neededLevel: null } });
    expect(read("profile=12&capability=MAIL&place=owner&needed=SEND_WITH_APPROVAL")).toEqual({ view: "profile", connectionId: 12, cell: { capability: "MAIL", placeKey: "owner", neededLevel: "SEND_WITH_APPROVAL" } });
    expect(read("compare=1,2,3")).toEqual({ view: "compare", connectionIds: [1, 2, 3] });
    expect(read("view=history")).toEqual({ view: "history", connectionId: null });
    expect(read("view=history&profile=12")).toEqual({ view: "history", connectionId: 12 });
    expect(read("view=ceilings")).toEqual({ view: "ceilings" });
  });

  it("reads the link of a direct message card that opens the cell's editor, and writes it back", () => {
    const location = read("profile=12&capability=MAIL&place=space-5&cell=edit");
    expect(location).toEqual({ view: "profile", connectionId: 12, cell: { capability: "MAIL", placeKey: "space-5", neededLevel: null, opensEditor: true } });
    expect(agentConnectionPermissionsParametersOf(location).cell).toBe("edit");
    expect(read("profile=12&capability=MAIL&place=space-5&cell=other")).toEqual({ view: "profile", connectionId: 12, cell: { capability: "MAIL", placeKey: "space-5", neededLevel: null } });
  });

  it("reads nothing from foreign or broken parameters", () => {
    expect(read("")).toBeNull();
    expect(read("profile=abc")).toBeNull();
    expect(read("status=CONNECTED&q=mail")).toBeNull();
  });

  it("writes every parameter so a host replaces the old view, and reads back what it built", () => {
    const location = { view: "profile", connectionId: 12, cell: { capability: "FILES", placeKey: "space-5", neededLevel: null } } as const;
    expect(agentConnectionPermissionsParametersOf(location)).toEqual({ profile: "12", compare: null, view: null, capability: "FILES", place: "space-5", needed: null, space: null, cell: null });
    expect(agentConnectionPermissionsParametersOf(null)).toEqual({ profile: null, compare: null, view: null, capability: null, place: null, needed: null, space: null, cell: null });
    for (const built of [location, { view: "compare", connectionIds: [3, 4] }, { view: "history", connectionId: 7 }, { view: "ceilings" }, { view: "presets" }, { view: "choice", agentSpaceId: 5 }, { view: "choice", agentSpaceId: null }] as const) {
      expect(read(buildAgentConnectionPermissionsSearch(built))).toEqual(built);
    }
  });

  it("turns a space into its place key and back", () => {
    expect(agentConnectionPlaceKeyOfAgentSpace(5)).toBe("space-5");
    expect(agentSpaceIdOfAgentConnectionPlaceKey("space-5")).toBe(5);
    expect(agentSpaceIdOfAgentConnectionPlaceKey("owner")).toBeNull();
  });

  it("ranks “follows the connection” with the highest level, as it may reach it", () => {
    expect(agentConnectionPlaceLevelRank("FOLLOWS_CONNECTION")).toBe(agentConnectionPlaceLevelRank("SEND_BY_RULE"));
    expect(agentConnectionPlaceLevelRank("OFF")).toBeLessThan(agentConnectionPlaceLevelRank("READ"));
  });
});

describe("the groups of the list", () => {
  const profile = (agentConnectionId: number, patch: Partial<AgentConnectionPermissionProfile>): AgentConnectionPermissionProfile => ({ agentConnectionId, mayChange: true, ...patch });

  it("puts a connection without a purpose first, a foreign one last, the rest by purpose", () => {
    const profiles = [profile(1, { purpose: "PERSONAL" }), profile(2, { purpose: "AGENT" }), profile(3, { purpose: null }), profile(4, { purpose: "TEAM", mayChange: false }), profile(5, { purpose: "TEAM" })];
    expect(groupAgentConnectionPermissionProfiles(profiles).map((entry) => [entry.group, entry.profiles.map((item) => item.agentConnectionId)])).toEqual([
      ["UNSORTED", [3]],
      ["AGENT", [2]],
      ["PERSONAL", [1]],
      ["TEAM", [5]],
      ["SHARED_WITH_VIEWER", [4]],
    ]);
    expect(agentConnectionPermissionGroupOf(profile(6, { purpose: "AGENT", mayChange: false }))).toBe("SHARED_WITH_VIEWER");
  });

  it("offers a revert only for a change of one connection that sets something back", () => {
    expect(isAgentConnectionPermissionChangeRevertible({ kind: "LEVEL", agentConnectionId: 3 })).toBe(true);
    expect(isAgentConnectionPermissionChangeRevertible({ kind: "REFUSED", agentConnectionId: 3 })).toBe(false);
    expect(isAgentConnectionPermissionChangeRevertible({ kind: "LEVEL", agentConnectionId: 3, revertedAt: "2030-12-01 10:00:00" })).toBe(false);
    // a ceiling of the application belongs to no connection: changed only in the configuration
    expect(isAgentConnectionPermissionChangeRevertible({ kind: "LEVEL", agentConnectionId: null })).toBe(false);
  });
});

describe("the views since the permissions release", () => {
  it("names a level as its capability does, every other level as before", () => {
    expect(agentConnectionLevelLabelKeyOf("SEND_WITH_APPROVAL", "CALENDAR")).toBe("Invite with approval");
    expect(agentConnectionLevelLabelKeyOf("SEND_WITH_APPROVAL", "FILES")).toBe("Share with approval");
    expect(agentConnectionLevelLabelKeyOf("SEND_WITH_APPROVAL", "CHAT")).toBe("Post with approval");
    expect(agentConnectionLevelLabelKeyOf("SEND_WITH_APPROVAL", "MAIL")).toBe("Send with approval");
    expect(agentConnectionLevelLabelKeyOf("READ", "CALENDAR")).toBe("Read");
    expect(agentConnectionLevelLabelKeyOf("SEND_WITH_APPROVAL")).toBe("Send with approval");
  });

  it("maps every capability with a read boundary to its kind and reads its values", () => {
    expect(["MAIL", "CALENDAR", "CONTACTS", "FILES", "CHAT", "MESSAGING"].map(agentConnectionReadBoundaryKindOf)).toEqual(["LABEL", "CALENDAR", "CONTACT_LABEL", "FOLDER", "CHANNEL", null]);
    expect(agentConnectionReadBoundaryValuesOf({ values: { elements: [{ value: "INBOX" }, { value: "" }, { label: "x" }] } })).toEqual(["INBOX"]);
    expect(agentConnectionReadBoundaryValuesOf(null)).toEqual([]);
  });

  it("keeps the comparison's pick between 2 and 4 connections", () => {
    let selection: number[] = [];
    for (const connectionId of [1, 2, 3, 4, 5]) selection = toggleAgentConnectionCompareSelection(selection, connectionId);
    expect(selection).toEqual([1, 2, 3, 4]);
    expect(isAgentConnectionCompareSelectionComplete(selection)).toBe(true);
    selection = toggleAgentConnectionCompareSelection(selection, 2);
    expect(selection).toEqual([1, 3, 4]);
    expect(isAgentConnectionCompareSelectionComplete([1])).toBe(false);
  });

  it("builds the history's days and the export's file name", () => {
    expect(agentConnectionHistoryDayBefore(new Date(2031, 0, 15), 30)).toBe("2030-12-16");
    expect(agentConnectionHistoryDayOf("2030-12-01")).toBe("2030-12-01");
    expect(agentConnectionHistoryDayOf("1.12.2026")).toBeNull();
    expect(agentConnectionHistoryExportFileName("2030-11-09", null)).toBe("permission-history-2030-11-09-all.csv");
  });
});
