import { describe, expect, it } from "vitest";
import {
  agentConnectionDriveScopeBlockerOf,
  agentConnectionDriveScopeChoiceOf,
  agentConnectionDriveSearchFilterArgsOf,
  agentConnectionDriveSizeBytesOf,
  agentConnectionFilesLevelOf,
  countActiveAgentConnectionDriveSearchFilters,
  EMPTY_AGENT_CONNECTION_DRIVE_SEARCH_FILTERS,
  isAgentConnectionDriveScopeAsked,
  isAgentConnectionDriveSearchLeavingSharedDrivesOut,
  isAgentConnectionDriveSearchRangeReversed,
  isAgentConnectionMyDriveShareable,
  myDriveRootShareableAgentSpaceIdsOf,
  planAgentConnectionDriveScope,
  supportedAgentConnectionDriveRuleKindsOf,
  supportedAgentConnectionDriveSearchFiltersOf,
} from "./agent-connection-drive-scope";
import { agentConnectionDriveRootActionsOf, agentConnectionDriveRootGroupsOf } from "./agent-connection-drives";
import { buildAgentConnectionsRequests } from "./agent-connections-api";

const PREFIX = "/api/admin/agent-connections";

describe("rule roots", () => {
  it("reads the supported rule kinds and filters of a drive answer, none when absent or unknown", () => {
    expect(supportedAgentConnectionDriveRuleKindsOf({})).toEqual([]);
    expect(
      supportedAgentConnectionDriveRuleKindsOf({
        supportedRootKinds: ["WHOLE_ACCOUNT", "PODCAST", "ALL_SHARED_DRIVES"],
      }),
    ).toEqual(["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT"]);
    expect(supportedAgentConnectionDriveSearchFiltersOf(null)).toEqual([]);
    expect(
      supportedAgentConnectionDriveSearchFiltersOf({
        supportedSearchFilters: ["types", "colour", "modifiedFrom"],
      }),
    ).toEqual(["modifiedFrom", "types"]);
  });

  it("lists the rules first, in their own group", () => {
    const groups = agentConnectionDriveRootGroupsOf([
      { rootKind: "FOLDER", status: "ACTIVE" },
      { rootKind: "ALL_SHARED_DRIVES", status: "ACTIVE" },
      { rootKind: "SHARED_DRIVE", status: "ACTIVE" },
    ]);
    expect(groups.map((group) => group.kind)).toEqual(["RULE", "SHARED_DRIVE", "FOLDER"]);
  });

  it("removes and attaches a rule again, never releases it to single spaces", () => {
    const viewer = { accountId: 7, mayManageSystemConnections: false };
    const connection = { ownership: "ACCOUNT_GRANTED", ownerAccountId: 7 };
    const active = agentConnectionDriveRootActionsOf(
      {
        id: 9,
        rootKind: "ALL_SHARED_DRIVES",
        itemId: null,
        status: "ACTIVE",
        releaseWay: "PERSON_ROOT",
      },
      connection,
      viewer,
    );
    expect(active.canRemove).toBe(true);
    expect(active.canReleaseToSpace || active.canRestrict || active.canFollowConnection).toBe(false);
    const ended = agentConnectionDriveRootActionsOf(
      {
        id: 9,
        rootKind: "ALL_SHARED_DRIVES",
        itemId: null,
        status: "REVOKED",
        releaseWay: "PERSON_ROOT",
      },
      connection,
      viewer,
    );
    expect(ended.canAttachAgain).toBe(true);
  });

  it("sends a rule root by its kind, never an empty item", () => {
    const requests = buildAgentConnectionsRequests(PREFIX);
    expect(
      requests.addDriveRoot({
        connectionId: 5,
        rootKind: "ALL_SHARED_DRIVES",
        releaseWay: "PERSON_ROOT",
      }),
    ).toEqual({
      url: `${PREFIX}/connections/5/driveRoots`,
      method: "POST",
      body: { rootKind: "ALL_SHARED_DRIVES", releaseWay: "PERSON_ROOT" },
    });
    expect(requests.removeDriveRoot({ connectionId: 5, rootKind: "WHOLE_ACCOUNT" })).toEqual({
      url: `${PREFIX}/connections/5/driveRoots/remove`,
      method: "POST",
      body: { rootKind: "WHOLE_ACCOUNT" },
    });
    expect(requests.removeDriveRoot({ connectionId: 5, itemId: "folder-1" })).toEqual({
      url: `${PREFIX}/connections/5/driveRoots/remove`,
      method: "POST",
      body: { itemId: "folder-1" },
    });
  });
});

describe("What may the agent see?", () => {
  it("opens with the active rule, the whole account first, else certain areas", () => {
    expect(agentConnectionDriveScopeChoiceOf([])).toBe("AREAS");
    expect(agentConnectionDriveScopeChoiceOf([{ rootKind: "ALL_SHARED_DRIVES", status: "REVOKED" }])).toBe("AREAS");
    expect(agentConnectionDriveScopeChoiceOf([{ rootKind: "ALL_SHARED_DRIVES", status: "ACTIVE" }])).toBe("ALL_SHARED_DRIVES");
    expect(
      agentConnectionDriveScopeChoiceOf([
        { rootKind: "ALL_SHARED_DRIVES", status: "ACTIVE" },
        { rootKind: "WHOLE_ACCOUNT", status: "ACTIVE" },
      ]),
    ).toBe("WHOLE_ACCOUNT");
  });

  it("offers a rule only where supported, and everything only to a connection its owner alone sees", () => {
    const facts = {
      supportedRuleKinds: ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT"] as const,
      visibility: "OWNER_ONLY" as const,
      isAgentOwned: false,
    };
    expect(
      agentConnectionDriveScopeBlockerOf("AREAS", {
        ...facts,
        supportedRuleKinds: [],
      }),
    ).toBeNull();
    expect(
      agentConnectionDriveScopeBlockerOf("ALL_SHARED_DRIVES", {
        ...facts,
        supportedRuleKinds: [],
      }),
    ).toBe("comingSoon");
    expect(agentConnectionDriveScopeBlockerOf("WHOLE_ACCOUNT", facts)).toBeNull();
    expect(
      agentConnectionDriveScopeBlockerOf("WHOLE_ACCOUNT", {
        ...facts,
        visibility: "AGENT_SPACE",
      }),
    ).toBe("onlyMe");
    expect(
      agentConnectionDriveScopeBlockerOf("WHOLE_ACCOUNT", {
        ...facts,
        isAgentOwned: true,
      }),
    ).toBe("onlyMe");
  });

  it("offers My Drive as one rule: to a connection its owner alone sees, or where the application allows the share", () => {
    const facts = {
      supportedRuleKinds: ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT", "MY_DRIVE"] as const,
      visibility: "OWNER_ONLY" as const,
      isAgentOwned: false,
    };
    expect(supportedAgentConnectionDriveRuleKindsOf({ supportedRootKinds: ["MY_DRIVE", "ALL_SHARED_DRIVES"] })).toEqual(["ALL_SHARED_DRIVES", "MY_DRIVE"]);
    expect(agentConnectionDriveScopeBlockerOf("MY_DRIVE", { ...facts, supportedRuleKinds: ["ALL_SHARED_DRIVES"] })).toBe("comingSoon");
    expect(agentConnectionDriveScopeBlockerOf("MY_DRIVE", facts)).toBeNull();
    expect(agentConnectionDriveScopeBlockerOf("MY_DRIVE", { ...facts, visibility: "AGENT_SPACE" })).toBe("onlyMe");
    expect(agentConnectionDriveScopeBlockerOf("MY_DRIVE", { ...facts, isAgentOwned: true })).toBe("onlyMe");
    expect(agentConnectionDriveScopeBlockerOf("MY_DRIVE", { ...facts, visibility: "AGENT_SPACE", isMyDriveShareable: true })).toBeNull();
    expect(agentConnectionDriveScopeBlockerOf("WHOLE_ACCOUNT", { ...facts, visibility: "AGENT_SPACE", isMyDriveShareable: true })).toBe("onlyMe");

    expect(myDriveRootShareableAgentSpaceIdsOf({})).toEqual([]);
    const shareableAgentSpaceIds = myDriveRootShareableAgentSpaceIdsOf({ myDriveRootShareableAgentSpaceIds: [13] });
    expect(isAgentConnectionMyDriveShareable({ shareableAgentSpaceIds, sharedAgentSpaceId: 13, isAgentOwned: false })).toBe(true);
    expect(isAgentConnectionMyDriveShareable({ shareableAgentSpaceIds, sharedAgentSpaceId: 14, isAgentOwned: false })).toBe(false);
    expect(isAgentConnectionMyDriveShareable({ shareableAgentSpaceIds: [], sharedAgentSpaceId: 13, isAgentOwned: false })).toBe(false);
    expect(isAgentConnectionMyDriveShareable({ shareableAgentSpaceIds, sharedAgentSpaceId: null, isAgentOwned: true, connectionAgentSpaceIds: [13] })).toBe(true);
    // the server needs EVERY space the whole connection is shared with, not any listed one
    expect(isAgentConnectionMyDriveShareable({ shareableAgentSpaceIds, sharedAgentSpaceId: null, isAgentOwned: true, connectionAgentSpaceIds: [13, 14] })).toBe(false);
    expect(isAgentConnectionMyDriveShareable({ shareableAgentSpaceIds, sharedAgentSpaceId: null, isAgentOwned: true })).toBe(false);
    expect(isAgentConnectionMyDriveShareable({ shareableAgentSpaceIds, sharedAgentSpaceId: 13, isAgentOwned: false, connectionAgentSpaceIds: [13, 14] })).toBe(false);
    expect(isAgentConnectionMyDriveShareable({ shareableAgentSpaceIds: [13, 14], sharedAgentSpaceId: 13, isAgentOwned: false, connectionAgentSpaceIds: [14] })).toBe(true);

    expect(agentConnectionDriveScopeChoiceOf([{ rootKind: "MY_DRIVE", status: "ACTIVE" }])).toBe("MY_DRIVE");
    expect(agentConnectionDriveRootGroupsOf([{ rootKind: "MY_DRIVE", status: "ACTIVE" }]).map((group) => group.kind)).toEqual(["RULE"]);
    const base = { visibility: "OWNER_ONLY" as const, savedVisibility: "OWNER_ONLY" as const, filesLevel: "READ" as const, savedFilesLevel: "READ" as const };
    expect(planAgentConnectionDriveScope({ ...base, choice: "MY_DRIVE", roots: [{ rootKind: "WHOLE_ACCOUNT", status: "ACTIVE" }] })).toMatchObject({
      removeRuleKinds: ["WHOLE_ACCOUNT"],
      ruleKind: "MY_DRIVE",
      pickAreas: false,
    });
    expect(planAgentConnectionDriveScope({ ...base, choice: "AREAS", roots: [{ rootKind: "MY_DRIVE", status: "ACTIVE" }] }).removeRuleKinds).toEqual(["MY_DRIVE"]);
  });

  it("plans removals, visibility, level, rule and the picker", () => {
    const base = {
      visibility: "OWNER_ONLY" as const,
      savedVisibility: "OWNER_ONLY" as const,
      filesLevel: "READ" as const,
      savedFilesLevel: "READ" as const,
      roots: [],
    };
    expect(planAgentConnectionDriveScope({ ...base, choice: "AREAS" })).toEqual({
      removeRuleKinds: [],
      visibility: null,
      filesLevel: null,
      ruleKind: null,
      pickAreas: true,
    });
    expect(
      planAgentConnectionDriveScope({
        ...base,
        choice: "LATER",
        filesLevel: "WRITE_WITH_APPROVAL",
        visibility: "AGENT_SPACE",
      }),
    ).toEqual({
      removeRuleKinds: [],
      visibility: "AGENT_SPACE",
      filesLevel: "WRITE_WITH_APPROVAL",
      ruleKind: null,
      pickAreas: false,
    });
    const withAllSharedDrives = [{ rootKind: "ALL_SHARED_DRIVES", status: "ACTIVE" }];
    expect(
      planAgentConnectionDriveScope({
        ...base,
        choice: "ALL_SHARED_DRIVES",
        roots: withAllSharedDrives,
      }).ruleKind,
    ).toBeNull();
    expect(
      planAgentConnectionDriveScope({
        ...base,
        choice: "WHOLE_ACCOUNT",
        roots: withAllSharedDrives,
      }),
    ).toMatchObject({
      removeRuleKinds: ["ALL_SHARED_DRIVES"],
      ruleKind: "WHOLE_ACCOUNT",
      pickAreas: false,
    });
    expect(
      planAgentConnectionDriveScope({
        ...base,
        choice: "AREAS",
        roots: withAllSharedDrives,
      }).removeRuleKinds,
    ).toEqual(["ALL_SHARED_DRIVES"]);
    expect(
      planAgentConnectionDriveScope({
        ...base,
        choice: "LATER",
        roots: withAllSharedDrives,
      }).removeRuleKinds,
    ).toEqual([]);
    expect(
      planAgentConnectionDriveScope({
        ...base,
        choice: "AREAS",
        filesLevel: "OFF",
      }).pickAreas,
    ).toBe(false);
  });

  it("asks after a connect of a connection that lists Files, and reads its level", () => {
    expect(
      isAgentConnectionDriveScopeAsked({
        status: "CONNECTED",
        levels: "MAIL=READ (read); FILES=READ (read)",
      }),
    ).toBe(true);
    expect(
      isAgentConnectionDriveScopeAsked({
        status: "CONNECTED",
        levels: "MAIL=READ (read)",
      }),
    ).toBe(false);
    expect(
      isAgentConnectionDriveScopeAsked({
        status: "REVOKED",
        levels: "FILES=READ (read)",
      }),
    ).toBe(false);
    expect(
      agentConnectionFilesLevelOf({
        levels: "FILES=WRITE_WITH_APPROVAL (asks first)",
      }),
    ).toBe("WRITE_WITH_APPROVAL");
    expect(agentConnectionFilesLevelOf({ levels: "MAIL=READ (read)" })).toBe("OFF");
  });
});

describe("search filters", () => {
  const filters = {
    ...EMPTY_AGENT_CONNECTION_DRIVE_SEARCH_FILTERS,
    modifiedFrom: "2026-11-01",
    modifiedTo: "2026-11-2",
    types: ["SHARED_DRIVE", "FOLDER"] as const,
    minSizeMegabytes: "1,5",
    maxSizeMegabytes: "lots",
    inFolderId: "folder-1",
  };

  it("sends only the filters the server applies, with a value, sizes in bytes and the kinds in their order", () => {
    expect(agentConnectionDriveSearchFilterArgsOf(filters, [])).toEqual({});
    expect(agentConnectionDriveSearchFilterArgsOf(filters, ["modifiedFrom", "modifiedTo", "types", "minSizeBytes", "maxSizeBytes"])).toEqual({
      modifiedFrom: "2026-11-01",
      types: ["FOLDER", "SHARED_DRIVE"],
      minSizeBytes: 1572864,
    });
    expect(agentConnectionDriveSearchFilterArgsOf(filters, ["inFolderId"])).toEqual({ inFolderId: "folder-1" });
    expect(countActiveAgentConnectionDriveSearchFilters(filters, ["modifiedFrom", "types", "inFolderId"])).toBe(3);
    expect(countActiveAgentConnectionDriveSearchFilters(filters, [])).toBe(0);
  });

  it("knows when the search leaves the shared drives out", () => {
    expect(isAgentConnectionDriveSearchLeavingSharedDrivesOut({})).toBe(false);
    expect(isAgentConnectionDriveSearchLeavingSharedDrivesOut({ types: ["FOLDER"] })).toBe(false);
    expect(isAgentConnectionDriveSearchLeavingSharedDrivesOut({ createdTo: "2026-11-02" })).toBe(true);
    expect(isAgentConnectionDriveSearchLeavingSharedDrivesOut({ inFolderId: "folder-1" })).toBe(true);
  });

  it("reads sizes and names a reversed range", () => {
    expect(agentConnectionDriveSizeBytesOf(" 2 ")).toBe(2097152);
    expect(agentConnectionDriveSizeBytesOf("-1")).toBeNull();
    expect(isAgentConnectionDriveSearchRangeReversed("2026-11-03", "2026-11-01", "day")).toBe(true);
    expect(isAgentConnectionDriveSearchRangeReversed("2026-11-01", "", "day")).toBe(false);
    expect(isAgentConnectionDriveSearchRangeReversed("10", "2", "size")).toBe(true);
  });

  it("puts the filters into the search address", () => {
    const requests = buildAgentConnectionsRequests(PREFIX);
    expect(
      requests.searchDriveItems({
        connectionId: 12,
        query: "off",
        modifiedFrom: "2026-11-01",
        types: ["FOLDER", "SHARED_DRIVE"],
        minSizeBytes: 0,
        inFolderId: "",
      }),
    ).toEqual({
      url: `${PREFIX}/connections/12/driveItems/search?query=off&modifiedFrom=2026-11-01&types=FOLDER%2CSHARED_DRIVE&minSizeBytes=0`,
    });
  });
});
