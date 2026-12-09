import { ConfirmContext, type ConfirmOptions } from "@mgamadeus/ddd-admin-ui/logic";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeAll, describe, expect, it, vi } from "vitest";
import { createStaticAgentConnectionsApi, type StaticAgentConnectionsData } from "./agent-connections-api";
import type { AgentConnectionDriveItemsArg, AgentConnectionDriveRootsResponse, AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionsPanel, type AgentConnectionsPanelProps } from "./AgentConnectionsPanel";

const VIEWER_ACCOUNT_ID = 7;

const own: AgentConnectionSummary = {
  connectionId: 1,
  name: "Team files",
  provider: "GOOGLE",
  externalAddress: "person@example.com",
  ownership: "ACCOUNT_GRANTED",
  ownerAccountId: VIEWER_ACCOUNT_ID,
  visibility: "AGENT_SPACE",
  status: "CONNECTED",
  levels: "FILES=READ (read)",
};
const ofAColleague: AgentConnectionSummary = { ...own, connectionId: 4, name: "Colleague files", ownerAccountId: 8 };
const ofTheAgent: AgentConnectionSummary = { ...own, connectionId: 2, name: "Own account", externalAddress: "agent@example.com", ownership: "AGENT_OWNED", ownerAccountId: null, levels: "FILES=WRITE_WITH_APPROVAL (asks first)" };

// the ended roots first on the wire: the drawer lists them below the ones in use
const driveAnswer = (further: Partial<AgentConnectionDriveRootsResponse> = {}): AgentConnectionDriveRootsResponse => ({
  driveRoots: {
    elements: [
      { id: 34, agentConnectionId: 1, itemId: "folder-d", itemName: "Old offers", rootKind: "UNKNOWN", releaseWay: "PERSON_ROOT", status: "REVOKED", revokedByAccountId: 8, revokedAt: "2026-11-20 10:00:00", restrictedToAgentSpaces: true },
      { id: 35, agentConnectionId: 1, itemId: "folder-e", itemName: "Gone", rootKind: "FOLDER", releaseWay: "PICKER", status: "LOST", revokedAt: "2026-11-21 10:00:00" },
      { id: 31, agentConnectionId: 1, itemId: "drive-a", itemName: "Marketing", rootKind: "SHARED_DRIVE", releaseWay: "PERSON_ROOT", status: "ACTIVE" },
      { id: 32, agentConnectionId: 1, itemId: "folder-b", itemName: "Projects", rootKind: "FOLDER", releaseWay: "PERSON_ROOT", status: "ACTIVE", restrictedToAgentSpaces: true },
      { id: 33, agentConnectionId: 1, itemId: "file-c", itemName: "Plan.pdf", rootKind: "FILE", releaseWay: "PERSON_ROOT", status: "ACTIVE", restrictedToAgentSpaces: true },
    ],
  },
  driveRootReleases: {
    elements: [
      { id: 61, agentConnectionDriveRootId: 32, agentConnectionId: 1, agentSpaceId: 5, grantedByAccountId: VIEWER_ACCOUNT_ID, revokedAt: null },
      { id: 62, agentConnectionDriveRootId: 32, agentConnectionId: 1, agentSpaceId: 9, grantedByAccountId: 8, revokedAt: null },
      { id: 63, agentConnectionDriveRootId: 32, agentConnectionId: 1, agentSpaceId: 6, grantedByAccountId: VIEWER_ACCOUNT_ID, revokedAt: "2026-11-22 10:00:00" },
    ],
  },
  releasableAgentSpaceIds: [5, 6],
  connectionAgentSpaceIds: [5],
  agentSpaceLabels: { elements: [
    { id: 5, label: "Marketing team" },
    { id: 6, label: "Sales team" },
  ] },
  accountLabels: [{ id: 8, label: "Jo Example" }],
  ...further,
});

interface RenderOptions extends Partial<AgentConnectionsPanelProps> {
  connections?: AgentConnectionSummary[];
  data?: StaticAgentConnectionsData;
  connectionId?: number;
}

const renderDrawer = ({ connections = [own], data = {}, connectionId = 1, ...props }: RenderOptions = {}) => {
  const confirm = vi.fn(async (_options: ConfirmOptions) => true);
  const api = createStaticAgentConnectionsApi({
    list: () => ({ connections, connectableProviders: ["GOOGLE"], mayManageSystemConnections: false, shareableAgentSpaceIds: [5] }),
    driveRoots: () => driveAnswer(),
    ...data,
  });
  render(
    <TooltipProvider>
      <ConfirmContext.Provider value={confirm}>
        <AgentConnectionsPanel api={api} accountId={VIEWER_ACCOUNT_ID} texts={{ agentName: "Ada" }} selectedDrive={{ connectionId, driveRootId: null }} onSelectedDriveChange={vi.fn()} {...props} />
      </ConfirmContext.Provider>
    </TooltipProvider>,
  );
  return { confirm, drawer: within(screen.getByTestId("agent-connection-drives-drawer")) };
};

const rowOf = (driveRootId: number): HTMLElement => {
  const row = document.querySelector<HTMLElement>(`[data-drive-root="${driveRootId}"]`);
  if (row === null) throw new Error(`no row of root ${driveRootId}`);
  return row;
};

const spacesOf = (driveRootId: number): HTMLElement => within(rowOf(driveRootId)).getByTestId("agent-connection-drive-root-spaces");

const isDisabled = (element: HTMLElement): boolean => (element as HTMLButtonElement).disabled;

describe("kinds and ended roots", () => {
  it("names what each root is at the provider and nothing for an unknown kind", () => {
    renderDrawer();
    expect(within(rowOf(31)).getByText("Shared drive")).toBeTruthy();
    expect(within(rowOf(32)).getByText("Folder")).toBeTruthy();
    expect(within(rowOf(33)).getByText("File")).toBeTruthy();
    const unknown = within(rowOf(34));
    expect(unknown.queryByText("Shared drive")).toBeNull();
    expect(unknown.queryByText("Folder")).toBeNull();
    expect(unknown.queryByText("File")).toBeNull();
  });

  it("groups the roots by kind, shared drives first, the ended ones last in their group", () => {
    renderDrawer();
    const groups = [...document.querySelectorAll<HTMLElement>("[data-drive-root-group]")];
    expect(groups.map((group) => group.dataset.driveRootGroup)).toEqual(["SHARED_DRIVE", "FOLDER", "FILE"]);
    expect(groups.map((group) => within(group).getByRole("heading").textContent)).toEqual(["Shared drives", "Folders", "Files"]);
    // a root of unknown kind is listed with the folders
    expect(groups.map((group) => [...group.querySelectorAll<HTMLElement>("[data-drive-root]")].map((row) => row.dataset.driveRoot))).toEqual([["31"], ["32", "34", "35"], ["33"]]);
  });

  it("names the whole My Drive with the account it belongs to and says that new folders come by themselves", () => {
    const driveRoots = () => driveAnswer({ driveRoots: { elements: [{ id: 40, agentConnectionId: 1, itemId: null, itemName: "My Drive", rootKind: "MY_DRIVE", releaseWay: "PERSON_ROOT", status: "ACTIVE" }] } });
    renderDrawer({ data: { driveRoots } });
    const row = document.querySelector<HTMLElement>('[data-drive-root="40"]');
    expect(row).not.toBeNull();
    expect(within(row as HTMLElement).getByText("My Drive · person@example.com")).toBeTruthy();
    expect(within(row as HTMLElement).getByText("All of My Drive, new folders automatically")).toBeTruthy();
    expect([...document.querySelectorAll<HTMLElement>("[data-drive-root-group]")].map((group) => group.dataset.driveRootGroup)).toEqual(["RULE"]);
  });

  it("shows no heading of a group without roots", () => {
    const driveRoots = () => driveAnswer({ driveRoots: { elements: [{ id: 32, agentConnectionId: 1, itemId: "folder-b", itemName: "Projects", rootKind: "FOLDER", releaseWay: "PERSON_ROOT", status: "ACTIVE" }] } });
    const { drawer } = renderDrawer({ data: { driveRoots } });
    expect(drawer.getAllByRole("heading").map((heading) => heading.textContent)).toEqual(["Folders"]);
  });

  it("lists the ended roots with status, who and the way back", () => {
    renderDrawer();
    const revoked = within(rowOf(34));
    expect(revoked.getByText("Revoked")).toBeTruthy();
    expect(revoked.getByText("Revoked by Jo Example")).toBeTruthy();
    expect(revoked.getByRole("button", { name: "Attach again" })).toBeTruthy();
    expect(revoked.queryByRole("button", { name: "Remove" })).toBeNull();
    expect(revoked.queryByTestId("agent-connection-drive-root-spaces")).toBeNull();
    const lost = within(rowOf(35));
    expect(lost.getByText("Lost at the provider")).toBeTruthy();
    expect(lost.getByText("The provider no longer has it; noticed at a check")).toBeTruthy();
    expect(lost.getByRole("button", { name: "Attach again" })).toBeTruthy();
  });

  it("attaches an ended root again by the way it came and says that a restricted one stays restricted", async () => {
    const addDriveRoot = vi.fn(() => driveAnswer());
    const { confirm } = renderDrawer({ data: { addDriveRoot } });
    fireEvent.click(within(rowOf(34)).getByRole("button", { name: "Attach again" }));
    await waitFor(() => expect(addDriveRoot).toHaveBeenCalledWith({ connectionId: 1, itemId: "folder-d", releaseWay: "PERSON_ROOT" }));
    expect(confirm.mock.calls[0]?.[0].title).toBe("Attach “Old offers” again?");
    expect(String(confirm.mock.calls[0]?.[0].description)).toContain("It stays restricted");
    fireEvent.click(within(rowOf(35)).getByRole("button", { name: "Attach again" }));
    await waitFor(() => expect(addDriveRoot).toHaveBeenCalledWith({ connectionId: 1, itemId: "folder-e", releaseWay: "PICKER" }));
    expect(String(confirm.mock.calls[1]?.[0].description)).not.toContain("It stays restricted");
  });

  it("says how a release to the agent comes back instead of offering to attach it", () => {
    const driveRoots = () =>
      driveAnswer({ driveRoots: { elements: [{ id: 36, agentConnectionId: 2, itemId: "folder-f", itemName: "Shared plans", rootKind: "FOLDER", releaseWay: "RELEASED_TO_AGENT", status: "REVOKED", grantedByAccountId: VIEWER_ACCOUNT_ID }] } });
    renderDrawer({ connections: [own, ofTheAgent], connectionId: 2, data: { driveRoots } });
    const row = within(rowOf(36));
    expect(row.queryByRole("button", { name: "Attach again" })).toBeNull();
    expect(row.getByText("To bring it back, release it to Ada again from the connection it came from.")).toBeTruthy();
  });

  it("has the provider checked for the roots of the connection", async () => {
    const checkDriveRoots = vi.fn(() => driveAnswer());
    const { confirm, drawer } = renderDrawer({ data: { checkDriveRoots } });
    fireEvent.click(drawer.getByTestId("agent-connection-drive-check"));
    await waitFor(() => expect(checkDriveRoots).toHaveBeenCalledWith({ connectionId: 1 }));
    expect(String(confirm.mock.calls[0]?.[0].description)).toContain("Lost at the provider");
  });
});

describe("released to", () => {
  it("shows the three states of an active root", () => {
    renderDrawer();
    const following = spacesOf(31);
    expect(following.dataset.spaceState).toBe("connection");
    expect(within(following).getByText("Follows the connection’s sharing")).toBeTruthy();
    expect(following.textContent).toContain("Marketing team");
    expect(within(following).getByRole("button", { name: "Release to a space" })).toBeTruthy();
    expect(within(following).getByRole("button", { name: "Only for the owner" })).toBeTruthy();
    expect(within(following).queryByRole("button", { name: "Follow the connection again" })).toBeNull();

    const released = spacesOf(32);
    expect(released.dataset.spaceState).toBe("spaces");
    expect([...released.querySelectorAll<HTMLElement>("[data-drive-root-release]")].map((chip) => chip.dataset.driveRootRelease)).toEqual(["61", "62"]);
    expect(within(released).getByText("Marketing team")).toBeTruthy();
    expect(within(released).getByText("Space #9")).toBeTruthy();
    // space 9 is released to, yet it has neither the connection nor a release for its roots: not in effect yet
    expect(released.querySelector<HTMLElement>('[data-drive-root-release="62"]')?.dataset.releaseState).toBe("not-in-effect");
    expect(released.querySelector<HTMLElement>('[data-drive-root-release="61"]')?.dataset.releaseState).toBe("connection");
    expect(within(released).getByText("Space #9 does not use “Projects” yet: the space has neither the connection nor its released folders.")).toBeTruthy();
    expect(within(released).getAllByTestId("agent-connection-drive-release-not-in-effect")).toHaveLength(1);
    expect(within(released).getByRole("button", { name: "Follow the connection again" })).toBeTruthy();
    expect(within(released).queryByRole("button", { name: "Only for the owner" })).toBeNull();

    const ownerOnly = spacesOf(33);
    expect(ownerOnly.dataset.spaceState).toBe("none");
    expect(within(ownerOnly).getByText("No space — only the owner uses it")).toBeTruthy();
    expect(within(ownerOnly).getByRole("button", { name: "Release to a space" })).toBeTruthy();
  });

  it("names the owner alone when the connection is shared with no space", () => {
    renderDrawer({ data: { driveRoots: () => driveAnswer({ connectionAgentSpaceIds: [] }) } });
    expect(spacesOf(31).textContent).toContain("only you");
  });

  it("releases a root to a space after naming what the first release changes", async () => {
    const releaseDriveRootToAgentSpace = vi.fn(() => driveAnswer());
    renderDrawer({ data: { releaseDriveRootToAgentSpace } });
    fireEvent.click(within(spacesOf(31)).getByRole("button", { name: "Release to a space" }));
    expect(screen.getByText("From now on only the spaces you release it to use “Marketing”; the connection’s other spaces lose it.")).toBeTruthy();
    fireEvent.click(screen.getByRole("button", { name: "Release" }));
    await waitFor(() => expect(releaseDriveRootToAgentSpace).toHaveBeenCalledWith({ driveRootId: 31, agentSpaceId: 5, filesLevel: null }));
  });

  it("puts a release that is not in effect yet into effect, files only", async () => {
    const releaseDriveRootToAgentSpace = vi.fn(() => driveAnswer());
    renderDrawer({ data: { releaseDriveRootToAgentSpace } });
    fireEvent.click(within(spacesOf(32)).getByRole("button", { name: "Put it in effect, files only" }));
    await waitFor(() => expect(releaseDriveRootToAgentSpace).toHaveBeenCalledWith({ driveRootId: 32, agentSpaceId: 9 }));
  });

  it("marks a space that uses the connection for its released folders only", () => {
    renderDrawer({ data: { driveRoots: () => driveAnswer({ driveRootsOnlyAgentSpaceIds: [9] }) } });
    const released = spacesOf(32);
    expect(released.querySelector<HTMLElement>('[data-drive-root-release="62"]')?.dataset.releaseState).toBe("files-only");
    expect(within(released).getByText("· files only")).toBeTruthy();
    expect(within(released).queryByTestId("agent-connection-drive-release-not-in-effect")).toBeNull();
  });

  it("shows whether a files-only share follows the connection or is fixed", () => {
    const answer = driveAnswer({ driveRootsOnlyAgentSpaceIds: [9, 5] });
    const releases = answer.driveRootReleases.elements;
    releases[0] = { ...releases[0], teamFilesLevel: "READ", effectiveTeamFilesLevel: "READ" };
    releases[1] = { ...releases[1], teamFilesLevel: null, effectiveTeamFilesLevel: "WRITE_WITH_APPROVAL" };
    renderDrawer({ data: { driveRoots: () => answer } });
    const released = spacesOf(32);
    expect(released.querySelector('[data-drive-root-release="62"] [data-team-files-level="as-connection"]')?.textContent).toBe("· as the connection");
    expect(released.querySelector('[data-drive-root-release="61"] [data-team-files-level="READ"]')?.textContent).toContain("Read only");
  });

  it("names a fixed team share level the dialog does not offer by its level name", () => {
    const answer = driveAnswer({ driveRootsOnlyAgentSpaceIds: [9, 5] });
    const releases = answer.driveRootReleases.elements;
    releases[0] = { ...releases[0], teamFilesLevel: "DRAFT", effectiveTeamFilesLevel: "DRAFT" };
    renderDrawer({ data: { driveRoots: () => answer } });
    const fixedLevel = spacesOf(32).querySelector('[data-drive-root-release="61"] [data-team-files-level="DRAFT"]')?.textContent ?? "";
    expect(fixedLevel).toContain("Drafts");
    expect(fixedLevel).not.toContain("Read only");
  });

  it("offers a team share as the connection and sends no level for it", async () => {
    const releaseDriveRootToAgentSpace = vi.fn(() => driveAnswer());
    renderDrawer({ data: { driveRoots: () => driveAnswer({ releasableAgentSpaceIds: [6], connectionFilesLevel: "READ" }), releaseDriveRootToAgentSpace } });
    fireEvent.click(within(spacesOf(31)).getByRole("button", { name: "Release to a space" }));
    expect(screen.getByTestId("agent-connection-drive-release-files-level").textContent).toContain("As the connection");
    fireEvent.click(screen.getByRole("button", { name: "Release" }));
    await waitFor(() => expect(releaseDriveRootToAgentSpace).toHaveBeenCalledWith({ driveRootId: 31, agentSpaceId: 6, filesLevel: null }));
  });

  it("releases a root to a space the connection is not shared with at the chosen files level", async () => {
    const releaseDriveRootToAgentSpace = vi.fn(() => driveAnswer());
    renderDrawer({ data: { driveRoots: () => driveAnswer({ releasableAgentSpaceIds: [6] }), releaseDriveRootToAgentSpace } });
    fireEvent.click(within(spacesOf(31)).getByRole("button", { name: "Release to a space" }));
    expect(screen.getByText("The connection is not shared with this space: it gets “Marketing” and the other folders released to it, files only at the level below — no mail, calendar or contacts.")).toBeTruthy();
    expect(screen.getByTestId("agent-connection-drive-release-files-level").textContent).toContain("Read only");
    fireEvent.click(screen.getByRole("button", { name: "Release" }));
    await waitFor(() => expect(releaseDriveRootToAgentSpace).toHaveBeenCalledWith({ driveRootId: 31, agentSpaceId: 6, filesLevel: "READ" }));
  });

  it("offers a restricted root only the spaces it is not released to yet", () => {
    renderDrawer({ data: { driveRoots: () => driveAnswer({ releasableAgentSpaceIds: [5] }) } });
    expect(isDisabled(within(spacesOf(32)).getByRole("button", { name: "Release to a space" }))).toBe(true);
    expect(isDisabled(within(spacesOf(33)).getByRole("button", { name: "Release to a space" }))).toBe(false);
  });

  it("takes a release back, restricts a root and lets it follow the connection again, each confirmed with its effect", async () => {
    const revokeDriveRootRelease = vi.fn(() => driveAnswer());
    const restrictDriveRoot = vi.fn(() => driveAnswer());
    const followConnectionWithDriveRoot = vi.fn(() => driveAnswer());
    const { confirm } = renderDrawer({ data: { revokeDriveRootRelease, restrictDriveRoot, followConnectionWithDriveRoot } });

    fireEvent.click(within(spacesOf(32)).getByRole("button", { name: "Take “Projects” back from Marketing team" }));
    await waitFor(() => expect(revokeDriveRootRelease).toHaveBeenCalledWith({ driveRootReleaseId: 61 }));
    expect(String(confirm.mock.calls[0]?.[0].description)).toContain("Marketing team stops using “Projects” at once.");

    fireEvent.click(within(spacesOf(31)).getByRole("button", { name: "Only for the owner" }));
    await waitFor(() => expect(restrictDriveRoot).toHaveBeenCalledWith({ driveRootId: 31 }));
    expect(String(confirm.mock.calls[1]?.[0].description)).toContain("No space uses “Marketing” any more");

    fireEvent.click(within(spacesOf(33)).getByRole("button", { name: "Follow the connection again" }));
    await waitFor(() => expect(followConnectionWithDriveRoot).toHaveBeenCalledWith({ driveRootId: 33 }));
    expect(String(confirm.mock.calls[2]?.[0].description)).toContain("Every space the connection is shared with uses “Plan.pdf” again");
  });

  it("lets only the releasing person take a release back without the system right", () => {
    renderDrawer();
    const released = within(spacesOf(32));
    expect(released.getByRole("button", { name: "Take “Projects” back from Marketing team" })).toBeTruthy();
    expect(released.queryByRole("button", { name: "Take “Projects” back from Space #9" })).toBeNull();
  });
});

describe("gating", () => {
  it("switches every changing control off without write access", () => {
    const { drawer } = renderDrawer({ writesAllowed: false });
    expect(isDisabled(within(rowOf(34)).getByRole("button", { name: "Attach again" }))).toBe(true);
    expect(isDisabled(drawer.getByTestId("agent-connection-drive-check"))).toBe(true);
    expect(isDisabled(within(spacesOf(31)).getByRole("button", { name: "Release to a space" }))).toBe(true);
    expect(isDisabled(within(spacesOf(31)).getByRole("button", { name: "Only for the owner" }))).toBe(true);
    expect(isDisabled(within(spacesOf(33)).getByRole("button", { name: "Follow the connection again" }))).toBe(true);
    expect(isDisabled(within(spacesOf(32)).getByRole("button", { name: "Take “Projects” back from Marketing team" }))).toBe(true);
  });

  it("shows somebody else's connection with its spaces and without the manager's controls", () => {
    const { drawer } = renderDrawer({ connections: [ofAColleague], connectionId: 4 });
    expect(within(rowOf(34)).queryByRole("button", { name: "Attach again" })).toBeNull();
    expect(drawer.queryByTestId("agent-connection-drive-check")).toBeNull();
    const following = spacesOf(31);
    expect(within(following).getByText("Follows the connection’s sharing")).toBeTruthy();
    expect(within(following).queryByRole("button", { name: "Release to a space" })).toBeNull();
    expect(within(following).queryByRole("button", { name: "Only for the owner" })).toBeNull();
    expect(within(spacesOf(33)).queryByRole("button", { name: "Follow the connection again" })).toBeNull();
    // a release is taken back by the person who made it, whoever owns the connection
    expect(within(spacesOf(32)).getByRole("button", { name: "Take “Projects” back from Marketing team" })).toBeTruthy();
  });
});

describe("picker", () => {
  const treeItems = () => ({
    ...driveAnswer(),
    driveItems: {
      elements: [
        { itemId: "drive-x", driveId: "drive-x", name: "Sales drive", kind: "FOLDER", canShare: false, canManageMembers: false },
        { itemId: "folder-y", driveId: "drive-x", name: "Contracts", kind: "FOLDER", canShare: false },
        { itemId: "file-z", name: "Notes.txt", kind: "FILE", canShare: true },
      ],
    },
  });
  const searchResults = () => ({
    ...driveAnswer(),
    driveItems: {
      elements: [
        { itemId: "drive-o", driveId: "drive-o", name: "Offers 2027", kind: "FOLDER", canShare: false, canManageMembers: false },
        { itemId: "folder-p", driveId: "drive-o", name: "Office plans", kind: "FOLDER", canShare: true },
      ],
      nextPageToken: "t2",
    },
  });

  const openPicker = (options: RenderOptions = {}) => {
    const rendered = renderDrawer({ ...options, data: { driveItems: treeItems, ...options.data } });
    fireEvent.click(screen.getByTestId("agent-connection-drive-add"));
    return { ...rendered, picker: within(screen.getByTestId("agent-connection-drive-picker")) };
  };

  const itemOf = (itemId: string): HTMLElement => {
    const row = document.querySelector<HTMLElement>(`[data-drive-item="${itemId}"]`);
    if (row === null) throw new Error(`no row of item ${itemId}`);
    return row;
  };

  it("marks the kind of an item: a shared drive is its own drive", () => {
    openPicker();
    expect(itemOf("drive-x").dataset.driveItemKind).toBe("SHARED_DRIVE");
    expect(within(itemOf("drive-x")).getByText("Shared drive")).toBeTruthy();
    expect(itemOf("folder-y").dataset.driveItemKind).toBe("FOLDER");
  });

  it("offers no file as a root: a level lists its folders and shared drives only", () => {
    const { picker } = openPicker();
    expect(document.querySelector('[data-drive-item="file-z"]')).toBeNull();
    expect(picker.queryByText("Notes.txt")).toBeNull();
    expect(picker.getAllByRole("button", { name: "Add" })).toHaveLength(2);
  });

  it("says that a level of files only has no folders and still pages on", () => {
    const filesOnly = vi.fn(() => ({ ...driveAnswer(), driveItems: { elements: [{ itemId: "file-z", name: "Notes.txt", kind: "FILE" }], nextPageToken: "t2" } }));
    const { picker } = openPicker({ data: { driveItems: filesOnly } });
    expect(picker.getByTestId("agent-connection-drive-picker-empty").textContent).toBe("No folders here.");
    fireEvent.click(picker.getByRole("button", { name: "Next page" }));
    expect(filesOnly).toHaveBeenLastCalledWith({ connectionId: 1, section: "MY_DRIVE", folderId: null, pageToken: "t2" });
  });

  describe("sections", () => {
    const sectionItems = vi.fn((arg: AgentConnectionDriveItemsArg) => {
      const elements =
        arg.folderId === "drive-x"
          ? [{ itemId: "folder-y", driveId: "drive-x", name: "Contracts", kind: "FOLDER" }]
          : arg.section === "SHARED_DRIVES"
            ? [
                { itemId: "drive-x", driveId: "drive-x", name: "Sales drive", kind: "FOLDER", canManageMembers: true },
                { itemId: "drive-w", driveId: "drive-w", name: "Marketing drive", kind: "FOLDER", canManageMembers: false },
              ]
            : arg.section === "SHARED_WITH_ME"
              ? []
              : [{ itemId: "folder-m", name: "Mine", kind: "FOLDER" }];
      return { ...driveAnswer(), driveItems: { elements } };
    });
    const sectionNames = (picker: ReturnType<typeof within>): (string | null)[] => picker.getAllByRole("radio").map((option) => option.textContent);
    const pathOf = (picker: ReturnType<typeof within>): (string | null)[] => within(picker.getByRole("navigation", { name: "Folder path" })).getAllByRole("button").map((step) => step.textContent);

    it("starts in the account's own drive and offers the shared drives only with the host's flag", () => {
      sectionItems.mockClear();
      const { picker } = openPicker({ data: { driveItems: sectionItems } });
      expect(sectionNames(picker)).toEqual(["My Drive", "Shared with me"]);
      expect(sectionItems).toHaveBeenLastCalledWith({ connectionId: 1, section: "MY_DRIVE", folderId: null, pageToken: null });
      expect(pathOf(picker)).toEqual(["My Drive"]);
      expect(picker.getByText("Mine")).toBeTruthy();
    });

    it("lists the shared drives, each to add as a whole or to open, and leads back by the trail", async () => {
      sectionItems.mockClear();
      const addDriveRoot = vi.fn(() => driveAnswer());
      const { picker } = openPicker({ isSharedDrivesSectionAvailable: true, data: { driveItems: sectionItems, addDriveRoot } });
      expect(sectionNames(picker)).toEqual(["My Drive", "Shared drives", "Shared with me"]);

      fireEvent.click(picker.getByRole("radio", { name: "Shared drives" }));
      expect(sectionItems).toHaveBeenLastCalledWith({ connectionId: 1, section: "SHARED_DRIVES", folderId: null, pageToken: null });
      expect(pathOf(picker)).toEqual(["Shared drives"]);
      const sharedDrive = within(itemOf("drive-x"));
      expect(itemOf("drive-x").dataset.driveItemKind).toBe("SHARED_DRIVE");
      // every row of the section is a shared drive: the word is not repeated per row
      expect(sharedDrive.queryByText("Shared drive")).toBeNull();
      expect(sharedDrive.getByRole("button", { name: "Open “Sales drive”" })).toBeTruthy();

      fireEvent.click(sharedDrive.getByRole("button", { name: "Add" }));
      await waitFor(() => expect(addDriveRoot).toHaveBeenCalledWith({ connectionId: 1, itemId: "drive-x", releaseWay: "PERSON_ROOT" }));

      fireEvent.click(sharedDrive.getByRole("button", { name: "Open “Sales drive”" }));
      expect(sectionItems).toHaveBeenLastCalledWith({ connectionId: 1, section: null, folderId: "drive-x", pageToken: null });
      expect(pathOf(picker)).toEqual(["Shared drives", "Sales drive"]);
      expect(picker.getByText("Contracts")).toBeTruthy();

      fireEvent.click(picker.getByRole("button", { name: "Shared drives" }));
      expect(sectionItems).toHaveBeenLastCalledWith({ connectionId: 1, section: "SHARED_DRIVES", folderId: null, pageToken: null });
      expect(pathOf(picker)).toEqual(["Shared drives"]);
    });

    it("starts another section at its top and says in its own words that it is empty", () => {
      sectionItems.mockClear();
      const { picker } = openPicker({ isSharedDrivesSectionAvailable: true, data: { driveItems: sectionItems } });
      fireEvent.click(picker.getByRole("radio", { name: "Shared drives" }));
      fireEvent.click(within(itemOf("drive-x")).getByRole("button", { name: "Sales drive" }));
      expect(pathOf(picker)).toEqual(["Shared drives", "Sales drive"]);

      fireEvent.click(picker.getByRole("radio", { name: "Shared with me" }));
      expect(sectionItems).toHaveBeenLastCalledWith({ connectionId: 1, section: "SHARED_WITH_ME", folderId: null, pageToken: null });
      expect(pathOf(picker)).toEqual(["Shared with me"]);
      expect(picker.getByTestId("agent-connection-drive-picker-empty").textContent).toBe("Nothing was shared with this account as a folder.");
    });

    it("names an account without shared drives and hides the switch while a search runs", async () => {
      const noSharedDrives = vi.fn(() => ({ ...driveAnswer(), driveItems: { elements: [] } }));
      const { picker } = openPicker({ isSharedDrivesSectionAvailable: true, isItemSearchAvailable: true, data: { driveItems: noSharedDrives, searchDriveItems: searchResults } });
      fireEvent.click(picker.getByRole("radio", { name: "Shared drives" }));
      expect(picker.getByTestId("agent-connection-drive-picker-empty").textContent).toBe("This account is in no shared drive.");

      fireEvent.change(picker.getByLabelText("Search folders and shared drives by name"), { target: { value: "off" } });
      await picker.findByText("Offers 2027");
      expect(picker.queryByTestId("agent-connection-drive-sections")).toBeNull();
      // the results name the kind: they come from every section
      expect(within(itemOf("drive-o")).getByText("Shared drive")).toBeTruthy();
    });
  });

  it("offers no search until the host says the route is there", () => {
    const { picker } = openPicker();
    expect(picker.queryByTestId("agent-connection-drive-search")).toBeNull();
  });

  it("searches by name from two characters on, page by page, and adds a result like a row of the tree", async () => {
    const searchDriveItems = vi.fn(searchResults);
    const addDriveRoot = vi.fn(() => driveAnswer());
    const { picker } = openPicker({ isItemSearchAvailable: true, data: { searchDriveItems, addDriveRoot } });
    expect(picker.getByText("The provider matches the beginnings of words in names: “off” finds “Offers 2027”, “fers” does not.")).toBeTruthy();
    const field = picker.getByLabelText("Search folders and shared drives by name");

    fireEvent.change(field, { target: { value: "o" } });
    expect(picker.getByText("Type at least 2 characters to search.")).toBeTruthy();
    expect(searchDriveItems).not.toHaveBeenCalled();

    fireEvent.change(field, { target: { value: "off" } });
    expect(await picker.findByText("Offers 2027")).toBeTruthy();
    expect(searchDriveItems).toHaveBeenCalledWith({ connectionId: 1, query: "off", pageToken: null });
    expect(picker.getByTestId("agent-connection-drive-search-results").textContent).toContain("“off”");
    expect(within(itemOf("drive-o")).getByText("Shared drive")).toBeTruthy();
    expect(picker.queryByText("Sales drive")).toBeNull();

    fireEvent.click(within(itemOf("folder-p")).getByRole("button", { name: "Add" }));
    await waitFor(() => expect(addDriveRoot).toHaveBeenCalledWith({ connectionId: 1, itemId: "folder-p", releaseWay: "PERSON_ROOT" }));

    fireEvent.click(picker.getByRole("button", { name: "Next page" }));
    expect(searchDriveItems).toHaveBeenLastCalledWith({ connectionId: 1, query: "off", pageToken: "t2" });

    // a folder of the results opens in the tree: the search ends
    fireEvent.click(within(itemOf("folder-p")).getByRole("button", { name: "Office plans" }));
    expect(await picker.findByText("Sales drive")).toBeTruthy();
    expect(picker.queryByTestId("agent-connection-drive-search-results")).toBeNull();
  });

  it("leaves the release of a shared drive to the provider in the tree and refuses it for a search result without the manager role", async () => {
    const { picker } = openPicker({ connections: [own, ofTheAgent], isItemSearchAvailable: true, data: { searchDriveItems: searchResults } });
    expect(isDisabled(within(itemOf("drive-x")).getByRole("button", { name: "Release" }))).toBe(false);
    expect(isDisabled(within(itemOf("folder-y")).getByRole("button", { name: "Release" }))).toBe(true);

    fireEvent.change(picker.getByLabelText("Search folders and shared drives by name"), { target: { value: "off" } });
    await picker.findByText("Offers 2027");
    const refused = within(itemOf("drive-o")).getByRole("button", { name: "Release" });
    expect(isDisabled(refused)).toBe(true);
    expect(refused.getAttribute("title")).toBe("Releasing it needs the manager role of the shared drive.");
    expect(isDisabled(within(itemOf("folder-p")).getByRole("button", { name: "Release" }))).toBe(false);
  });
});

describe("level of a place", () => {
  beforeAll(() => {
    // the select's list scrolls its chosen option into view; jsdom has no layout
    Element.prototype.scrollIntoView ??= vi.fn();
    Element.prototype.hasPointerCapture ??= vi.fn(() => false);
    Element.prototype.releasePointerCapture ??= vi.fn();
  });

  const withLevels = (connectionFilesLevel: string) => () =>
    driveAnswer({
      connectionFilesLevel,
      placeFilesLevelsAvailable: true,
      driveRoots: {
        elements: [
          { id: 31, agentConnectionId: 1, itemId: "drive-a", itemName: "Marketing", rootKind: "SHARED_DRIVE", releaseWay: "PERSON_ROOT", status: "ACTIVE", filesLevel: "READ", effectiveFilesLevel: "READ" },
          { id: 32, agentConnectionId: 1, itemId: "folder-b", itemName: "Projects", rootKind: "FOLDER", releaseWay: "PERSON_ROOT", status: "ACTIVE", filesLevel: null, effectiveFilesLevel: connectionFilesLevel },
          { id: 35, agentConnectionId: 1, itemId: "folder-e", itemName: "Gone", rootKind: "FOLDER", releaseWay: "PICKER", status: "LOST", revokedAt: "2026-11-21 10:00:00" },
        ],
      },
    });

  const placeLevelOf = (driveRootId: number): HTMLElement => within(rowOf(driveRootId)).getByTestId("agent-connection-drive-place-level");

  it("shows the level and the effective level of every active place, none for an ended one", () => {
    renderDrawer({ data: { driveRoots: withLevels("DELETE_WITH_APPROVAL") } });
    expect(placeLevelOf(31).dataset.filesLevel).toBe("READ");
    expect(placeLevelOf(32).dataset.filesLevel).toBe("INHERIT");
    expect(within(placeLevelOf(32)).getByTestId("agent-connection-drive-place-effective-level").textContent).toContain("Ada works here at: Delete with approval");
    expect(within(rowOf(35)).queryByTestId("agent-connection-drive-place-level")).toBeNull();
  });

  it("tells a place as the connection from a place without consent by whether a delete asks", () => {
    const driveRoots = () =>
      driveAnswer({
        connectionFilesLevel: "SEND_BY_RULE",
        placeFilesLevelsAvailable: true,
        driveRoots: {
          elements: [
            { id: 31, agentConnectionId: 1, itemId: "drive-a", itemName: "Marketing", rootKind: "SHARED_DRIVE", releaseWay: "PERSON_ROOT", status: "ACTIVE", filesLevel: "READ", effectiveFilesLevel: "READ", writesNeedConsent: null, deletesNeedConsent: null },
            { id: 32, agentConnectionId: 1, itemId: "folder-b", itemName: "Projects", rootKind: "FOLDER", releaseWay: "PERSON_ROOT", status: "ACTIVE", filesLevel: null, effectiveFilesLevel: "SEND_BY_RULE", writesNeedConsent: false, deletesNeedConsent: true },
            { id: 33, agentConnectionId: 1, itemId: "folder-c", itemName: "Drafts", rootKind: "FOLDER", releaseWay: "PERSON_ROOT", status: "ACTIVE", filesLevel: "SEND_BY_RULE", effectiveFilesLevel: "SEND_BY_RULE", writesNeedConsent: false, deletesNeedConsent: false },
            { id: 34, agentConnectionId: 1, itemId: "folder-d", itemName: "Review", rootKind: "FOLDER", releaseWay: "PERSON_ROOT", status: "ACTIVE", filesLevel: "WRITE_WITH_APPROVAL", effectiveFilesLevel: "SEND_WITH_APPROVAL", writesNeedConsent: true, deletesNeedConsent: true },
          ],
        },
      });
    renderDrawer({ data: { driveRoots } });
    const consentOf = (driveRootId: number): string | null => within(placeLevelOf(driveRootId)).queryByTestId("agent-connection-drive-place-consent")?.textContent ?? null;
    expect(consentOf(31)).toBeNull();
    expect(consentOf(32)).toContain("Ada writes without asking, asks before deleting");
    expect(consentOf(33)).toContain("Ada writes and deletes without asking");
    expect(consentOf(34)).toContain("Ada asks before every write and delete");
  });

  it("shows no consent line for a server that does not send the facts", () => {
    renderDrawer({ data: { driveRoots: withLevels("SEND_BY_RULE") } });
    expect(within(placeLevelOf(32)).queryByTestId("agent-connection-drive-place-consent")).toBeNull();
  });

  it("offers as the connection and the levels up to the connection's, and stores the choice", async () => {
    const setDriveRootFilesLevel = vi.fn(() => withLevels("WRITE_WITH_APPROVAL")());
    renderDrawer({ data: { driveRoots: withLevels("WRITE_WITH_APPROVAL"), setDriveRootFilesLevel } });
    fireEvent.click(within(placeLevelOf(32)).getByRole("combobox", { name: "Files here" }));
    const options = (await screen.findAllByRole("option")).map((option) => option.textContent);
    expect(options).toEqual(["As the connection", "Read only", "Write with consent"]);
    fireEvent.click(screen.getByRole("option", { name: "Write with consent" }));
    await waitFor(() => expect(setDriveRootFilesLevel).toHaveBeenCalledWith({ driveRootId: 32, filesLevel: "WRITE_WITH_APPROVAL" }));
  });

  it("sends null for as the connection", async () => {
    const setDriveRootFilesLevel = vi.fn(() => withLevels("SEND_BY_RULE")());
    renderDrawer({ data: { driveRoots: withLevels("SEND_BY_RULE"), setDriveRootFilesLevel } });
    fireEvent.click(within(placeLevelOf(31)).getByRole("combobox", { name: "Files here" }));
    expect((await screen.findAllByRole("option")).map((option) => option.textContent)).toEqual(["As the connection", "Read only", "Write with consent", "Write without consent"]);
    fireEvent.click(screen.getByRole("option", { name: "As the connection" }));
    await waitFor(() => expect(setDriveRootFilesLevel).toHaveBeenCalledWith({ driveRootId: 31, filesLevel: null }));
  });

  it("shows the level without a control to whoever does not manage the connection or without write access", () => {
    renderDrawer({ connections: [ofAColleague], connectionId: 4, data: { driveRoots: withLevels("SEND_BY_RULE") } });
    expect(within(placeLevelOf(31)).queryByRole("combobox")).toBeNull();
    expect(within(placeLevelOf(31)).getByText("Read only")).toBeTruthy();
  });

  it("switches the control off without write access", () => {
    renderDrawer({ writesAllowed: false, data: { driveRoots: withLevels("SEND_BY_RULE") } });
    expect(isDisabled(within(placeLevelOf(31)).getByRole("combobox", { name: "Files here" }))).toBe(true);
  });

  it("shows nothing before the database has the place levels", () => {
    renderDrawer({ data: { driveRoots: () => driveAnswer({ connectionFilesLevel: "SEND_BY_RULE", placeFilesLevelsAvailable: false }) } });
    expect(document.querySelector('[data-testid="agent-connection-drive-place-level"]')).toBeNull();
  });
});
