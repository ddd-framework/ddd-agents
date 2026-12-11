import { ConfirmContext, type ConfirmOptions } from "@mgamadeus/ddd-admin-ui/logic";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeAll, describe, expect, it, vi } from "vitest";
import { createStaticAgentConnectionsApi, type StaticAgentConnectionsData } from "./agent-connections-api";
import type { AgentConnectionDriveRootsResponse, AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionAccountScreen } from "./account/AgentConnectionAccountScreen";
import { buildAgentConnectionsHrefs } from "./account/agent-connection-account-values";

const VIEWER_ACCOUNT_ID = 7;

beforeAll(() => {
  // the select's list scrolls its chosen option into view; jsdom has no layout
  Element.prototype.scrollIntoView ??= vi.fn();
  Element.prototype.hasPointerCapture ??= vi.fn(() => false);
  Element.prototype.releasePointerCapture ??= vi.fn();
});

const fresh: AgentConnectionSummary = {
  connectionId: 5,
  name: "Test mailbox",
  provider: "GOOGLE",
  externalAddress: "person@example.com",
  ownership: "ACCOUNT_GRANTED",
  ownerAccountId: VIEWER_ACCOUNT_ID,
  visibility: "AGENT_SPACE",
  status: "CONNECTED",
  levels: "MAIL=READ (read); FILES=READ (read)",
};

const sharedDrives = {
  elements: [
    { itemId: "root", name: "My Drive", kind: "FOLDER" },
    {
      itemId: "drive-a",
      name: "Accounting",
      kind: "FOLDER",
      driveId: "drive-a",
    },
    {
      itemId: "drive-m",
      name: "Marketing",
      kind: "FOLDER",
      driveId: "drive-m",
    },
  ],
};

const rootsAnswer = (further: Partial<AgentConnectionDriveRootsResponse> = {}): AgentConnectionDriveRootsResponse => ({
  driveRoots: { elements: [] },
  driveRootReleases: { elements: [] },
  releasableAgentSpaceIds: [6],
  connectionAgentSpaceIds: [6],
  ...further,
});

interface RenderOptions {
  connection?: AgentConnectionSummary;
  data?: StaticAgentConnectionsData;
  /** True (default): "Mehr zeigen" of the tab "Ordner" opens the dialog at once. */
  afterConnect?: boolean;
  writesAllowed?: boolean;
}

const renderAfterConnect = ({ connection = fresh, data = {}, afterConnect = true, writesAllowed = true }: RenderOptions = {}) => {
  const confirm = vi.fn(async (_options: ConfirmOptions) => true);
  const calls = {
    settings: vi.fn(),
    level: vi.fn(),
    add: vi.fn(),
    remove: vi.fn(),
  };
  const api = createStaticAgentConnectionsApi({
    list: () => ({
      connections: [connection],
      connectableProviders: ["GOOGLE"],
      mayManageSystemConnections: false,
      shareableAgentSpaceIds: [6],
    }),
    driveRoots: () => rootsAnswer(),
    driveItems: () => rootsAnswer({ driveItems: { elements: [] } }),
    updateSettings: (arg) => {
      calls.settings(arg);
      return { connection };
    },
    permissions: () => ({ profiles: { elements: [] } }),
    setPlaceLevel: (arg) => {
      calls.level(arg);
      return {};
    },
    addDriveRoot: (arg) => {
      calls.add(arg);
      return rootsAnswer();
    },
    removeDriveRoot: (arg) => {
      calls.remove(arg);
      return rootsAnswer();
    },
    ...data,
  });
  render(
    <TooltipProvider>
      <ConfirmContext.Provider value={confirm}>
        <AgentConnectionAccountScreen
          api={api}
          accountId={VIEWER_ACCOUNT_ID}
          writesAllowed={writesAllowed}
          texts={{ agentName: "Ada" }}
          connectionId={connection.connectionId}
          tab="folders"
          search={new URLSearchParams()}
          hrefs={buildAgentConnectionsHrefs("/agent/connections")}
          onNavigate={() => undefined}
        />
      </ConfirmContext.Provider>
    </TooltipProvider>,
  );
  const showMore = screen.queryByRole("button", { name: "Show more …" });
  if (afterConnect && showMore !== null) fireEvent.click(showMore);
  return { calls, confirm };
};

const dialog = () => within(screen.getByTestId("agent-connection-drive-scope-dialog"));
const choiceOf = (choice: string): HTMLElement => {
  const element = document.querySelector<HTMLElement>(`[data-scope-choice="${choice}"]`);
  if (element === null) throw new Error(`no choice ${choice}`);
  return element;
};
const radioOf = (choice: string): HTMLInputElement => within(choiceOf(choice)).getByRole("radio") as HTMLInputElement;

describe("What may the agent see? after a connect", () => {
  it("opens by itself for a new drive connection with certain areas chosen and the three sections named", () => {
    renderAfterConnect();
    expect(dialog().getByRole("heading", { name: "What may Ada see?" })).toBeTruthy();
    expect(radioOf("AREAS").checked).toBe(true);
    expect(
      within(screen.getByTestId("agent-connection-drive-scope-sections"))
        .getAllByText(/My Drive|Shared drives|Shared with me/)
        .map((chip) => chip.textContent),
    ).toEqual(["My Drive", "Shared drives", "Shared with me"]);
    expect(dialog().getByRole("button", { name: "Continue to the folders" })).toBeTruthy();
  });

  it("does not open for a connection without Files", () => {
    renderAfterConnect({
      connection: { ...fresh, levels: "MAIL=READ (read)" },
    });
    expect(screen.queryByTestId("agent-connection-drive-scope-dialog")).toBeNull();
  });

  it("shows the rules off as coming soon while the server supports none", () => {
    renderAfterConnect();
    for (const choice of ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT"]) {
      expect(radioOf(choice).disabled).toBe(true);
      expect(choiceOf(choice).dataset.blocker).toBe("comingSoon");
      expect(within(choiceOf(choice)).getByText("Comes soon for this connection.")).toBeTruthy();
    }
    expect(radioOf("LATER").disabled).toBe(false);
  });

  it("adds all shared drives as a rule, without an item", async () => {
    const { calls } = renderAfterConnect({
      data: {
        driveRoots: () =>
          rootsAnswer({
            supportedRootKinds: ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT"],
          }),
      },
    });
    fireEvent.click(radioOf("ALL_SHARED_DRIVES"));
    fireEvent.click(dialog().getByRole("button", { name: "Save" }));
    await waitFor(() =>
      expect(calls.add).toHaveBeenCalledWith({
        connectionId: 5,
        rootKind: "ALL_SHARED_DRIVES",
        releaseWay: "PERSON_ROOT",
      }),
    );
    expect(calls.settings).not.toHaveBeenCalled();
    await waitFor(() => expect(screen.queryByTestId("agent-connection-drive-scope-dialog")).toBeNull());
  });

  it("offers My Drive only while the connection is its owner's alone by default, with a warning", async () => {
    const shared = renderAfterConnect({
      data: { driveRoots: () => rootsAnswer({ supportedRootKinds: ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT", "MY_DRIVE"] }) },
    });
    expect(radioOf("MY_DRIVE").disabled).toBe(true);
    expect(choiceOf("MY_DRIVE").dataset.blocker).toBe("onlyMe");
    cleanup();
    const { calls } = renderAfterConnect({
      connection: { ...fresh, visibility: "OWNER_ONLY" },
      data: { driveRoots: () => rootsAnswer({ supportedRootKinds: ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT", "MY_DRIVE"], connectionAgentSpaceIds: [] }) },
    });
    await waitFor(() => expect(radioOf("MY_DRIVE").disabled).toBe(false));
    fireEvent.click(radioOf("MY_DRIVE"));
    expect(dialog().getByText("Ada may then open every file of My Drive")).toBeTruthy();
    fireEvent.click(dialog().getByRole("button", { name: "Save" }));
    await waitFor(() => expect(calls.add).toHaveBeenCalledWith({ connectionId: 5, rootKind: "MY_DRIVE", releaseWay: "PERSON_ROOT" }));
    expect(calls.settings).not.toHaveBeenCalled();
    expect(shared.calls.settings).not.toHaveBeenCalled();
  });
  it("offers My Drive to a shared connection where the application allows the share", async () => {
    const { calls } = renderAfterConnect({
      data: {
        driveRoots: () => rootsAnswer({ supportedRootKinds: ["MY_DRIVE"], myDriveRootShareableAgentSpaceIds: [6] }),
      },
    });
    await waitFor(() => expect(radioOf("MY_DRIVE").disabled).toBe(false));
    expect(choiceOf("MY_DRIVE").dataset.blocker).toBeUndefined();
    fireEvent.click(radioOf("MY_DRIVE"));
    expect(dialog().getByText("Private documents too, also for everyone the connection is shared with.")).toBeTruthy();
    fireEvent.click(dialog().getByRole("button", { name: "Save" }));
    await waitFor(() => expect(calls.add).toHaveBeenCalledWith({ connectionId: 5, rootKind: "MY_DRIVE", releaseWay: "PERSON_ROOT" }));
    expect(calls.settings).not.toHaveBeenCalled();
  });

  it("offers everything only while the connection is its owner's alone, with a warning", async () => {
    renderAfterConnect({ data: { driveRoots: () => rootsAnswer({ supportedRootKinds: ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT"] }) } });
    expect(radioOf("WHOLE_ACCOUNT").disabled).toBe(true);
    expect(choiceOf("WHOLE_ACCOUNT").dataset.blocker).toBe("onlyMe");
    cleanup();
    const { calls } = renderAfterConnect({
      connection: { ...fresh, visibility: "OWNER_ONLY" },
      data: { driveRoots: () => rootsAnswer({ supportedRootKinds: ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT"], connectionAgentSpaceIds: [] }) },
    });
    await waitFor(() => expect(radioOf("WHOLE_ACCOUNT").disabled).toBe(false));
    fireEvent.click(radioOf("WHOLE_ACCOUNT"));
    expect(dialog().getByText("Ada may then open every file of this account")).toBeTruthy();
    fireEvent.click(dialog().getByRole("button", { name: "Save" }));
    await waitFor(() => expect(calls.add).toHaveBeenCalledWith({ connectionId: 5, rootKind: "WHOLE_ACCOUNT", releaseWay: "PERSON_ROOT" }));
    expect(calls.settings).not.toHaveBeenCalled();
  });
  it("offers no Files level above what the application allows", async () => {
    renderAfterConnect({
      data: { detail: () => ({ connection: { connectionId: 5 }, allowedLevels: { elements: [{ capability: "FILES", level: "READ" }] } }) },
    });
    fireEvent.click(dialog().getByRole("combobox", { name: "Level of Files" }));
    const aboveTheLimit = await screen.findByRole("option", { name: "Change with approval" });
    await waitFor(() => expect(aboveTheLimit.getAttribute("aria-disabled")).toBe("true"));
    expect(screen.getByRole("option", { name: "Read" }).getAttribute("aria-disabled")).not.toBe("true");
  });

  it("saves the level of Files and opens the picker for certain areas", async () => {
    const { calls } = renderAfterConnect();
    fireEvent.click(dialog().getByRole("combobox", { name: "Level of Files" }));
    fireEvent.click(await screen.findByRole("option", { name: "Change with approval" }));
    fireEvent.click(dialog().getByRole("button", { name: "Continue to the folders" }));
    await waitFor(() =>
      expect(calls.level).toHaveBeenCalledWith({
        connectionId: 5,
        placeKey: "owner",
        capability: "FILES",
        level: "WRITE_WITH_APPROVAL",
      }),
    );
    await waitFor(() => expect(screen.getByTestId("agent-connection-drive-picker")).toBeTruthy());
    expect(calls.add).not.toHaveBeenCalled();
  });

  it("later changes nothing", async () => {
    const { calls } = renderAfterConnect();
    fireEvent.click(radioOf("LATER"));
    fireEvent.click(dialog().getByRole("button", { name: "Done" }));
    await waitFor(() => expect(screen.queryByTestId("agent-connection-drive-scope-dialog")).toBeNull());
    expect(calls.settings).not.toHaveBeenCalled();
    expect(calls.level).not.toHaveBeenCalled();
    expect(calls.add).not.toHaveBeenCalled();
    expect(screen.queryByTestId("agent-connection-drive-picker")).toBeNull();
  });

  it("is read only without write access", () => {
    renderAfterConnect({ writesAllowed: false });
    expect(screen.queryByRole("button", { name: "Show more …" })).toBeNull();
    expect((screen.getByRole("button", { name: "Add folder" }) as HTMLButtonElement).disabled).toBe(true);
  });
});

describe("What may the agent see? from Drives and folders", () => {
  const withRule = (status: string) =>
    rootsAnswer({
      supportedRootKinds: ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT"],
      driveRoots: {
        elements: [
          {
            id: 40,
            agentConnectionId: 5,
            itemId: null,
            itemName: "All shared drives",
            rootKind: "ALL_SHARED_DRIVES",
            releaseWay: "PERSON_ROOT",
            status,
          },
        ],
      },
      driveRootRuleResolutions:
        status === "ACTIVE"
          ? [
              {
                agentConnectionDriveRootId: 40,
                rootKind: "ALL_SHARED_DRIVES",
                resolvedDriveCount: 2,
                resolvedItems: { elements: sharedDrives.elements.slice(1) },
              },
            ]
          : [],
    });

  it("opens from the drawer and starts from the active rule", async () => {
    renderAfterConnect({
      afterConnect: false,
      data: { driveRoots: () => withRule("ACTIVE") },
    });
    fireEvent.click(await screen.findByRole("button", { name: "Show more …" }));
    expect(radioOf("ALL_SHARED_DRIVES").checked).toBe(true);
    expect(within(choiceOf("ALL_SHARED_DRIVES")).getByText("Active · now 2 shared drives")).toBeTruthy();
  });

  it("ends the rule when certain areas are chosen instead", async () => {
    const { calls } = renderAfterConnect({
      afterConnect: false,
      data: { driveRoots: () => withRule("ACTIVE") },
    });
    fireEvent.click(await screen.findByRole("button", { name: "Show more …" }));
    fireEvent.click(radioOf("AREAS"));
    expect(screen.getByTestId("agent-connection-drive-scope-ends").textContent).toBe("Saving ends: All shared drives");
    fireEvent.click(dialog().getByRole("button", { name: "Continue to the folders" }));
    await waitFor(() =>
      expect(calls.remove).toHaveBeenCalledWith({
        connectionId: 5,
        rootKind: "ALL_SHARED_DRIVES",
      }),
    );
  });

  it("lists the rule as a folder row and removes it by its kind from the folder's drawer", async () => {
    const { calls, confirm } = renderAfterConnect({
      afterConnect: false,
      data: { driveRoots: () => withRule("ACTIVE") },
    });
    const row = await waitFor(() => {
      const element = document.querySelector<HTMLElement>('tr[data-drive-root-id="40"]');
      if (element === null) throw new Error("no rule row");
      return element;
    });
    expect(within(row).getByText("All shared drives")).toBeTruthy();
    fireEvent.click(row);
    fireEvent.click(within(screen.getByTestId("agent-connection-folder-drawer")).getByRole("button", { name: "Remove folder" }));
    await waitFor(() => expect(confirm).toHaveBeenCalled());
    await waitFor(() => expect(calls.remove).toHaveBeenCalledWith({ connectionId: 5, itemId: undefined, rootKind: "ALL_SHARED_DRIVES" }));
  });
  it("leaves an ended rule out of the folders", async () => {
    renderAfterConnect({ afterConnect: false, data: { driveRoots: () => withRule("REVOKED") } });
    await screen.findByTestId("agent-connection-folders-tab");
    expect(document.querySelector('tr[data-drive-root-id="40"]')).toBeNull();
  });
});

describe("search filters of the picker", () => {
  const openPicker = async () => {
    fireEvent.click(await screen.findByRole("button", { name: "Add folder" }));
    fireEvent.click(screen.getByTestId("agent-connection-drive-search-filters-toggle"));
    return within(screen.getByTestId("agent-connection-drive-search-filters"));
  };

  it("shows every filter but the size (folders have none) off as coming soon while the server applies none, and searches by name only", async () => {
    const searched = vi.fn();
    renderAfterConnect({
      afterConnect: false,
      data: {
        searchDriveItems: (arg) => {
          searched(arg);
          return rootsAnswer({ driveItems: { elements: [] } });
        },
      },
    });
    const panel = await openPicker();
    expect([...document.querySelectorAll<HTMLElement>("[data-search-filter]")].map((field) => [field.dataset.searchFilter, field.dataset.supported])).toEqual([
      ["modified", undefined],
      ["created", undefined],
      ["types", undefined],
      ["location", undefined],
    ]);
    expect(panel.getAllByText("comes soon")).toHaveLength(4);
    expect(screen.queryByTestId("agent-connection-drive-search-no-shared-drives")).toBeNull();
    fireEvent.change(
      screen.getByRole("searchbox", {
        name: "Search folders and shared drives by name",
      }),
      { target: { value: "mark" } },
    );
    await waitFor(() => expect(searched).toHaveBeenCalled());
    expect(searched.mock.calls.at(-1)?.[0]).toEqual({
      connectionId: 5,
      query: "mark",
      pageToken: null,
    });
  });

  it("sends the supported filters with the search", async () => {
    const searched = vi.fn();
    renderAfterConnect({
      afterConnect: false,
      data: {
        driveRoots: () => rootsAnswer({ supportedSearchFilters: ["modifiedFrom", "types"] }),
        searchDriveItems: (arg) => {
          searched(arg);
          return rootsAnswer({ driveItems: { elements: [] } });
        },
      },
    });
    const panel = await openPicker();
    const changed = document.querySelector<HTMLElement>('[data-search-filter="modified"]');
    if (changed === null) throw new Error("no filter of the change date");
    fireEvent.change(within(changed).getByLabelText("From"), {
      target: { value: "2026-11-01" },
    });
    fireEvent.click(panel.getByRole("button", { name: "Shared drive" }));
    expect(screen.getByTestId("agent-connection-drive-search-filters-toggle").textContent).toContain("2");
    // a day range leaves the shared drives out: the picker says so quietly
    expect(screen.getByTestId("agent-connection-drive-search-no-shared-drives")).toBeTruthy();
    fireEvent.change(
      screen.getByRole("searchbox", {
        name: "Search folders and shared drives by name",
      }),
      { target: { value: "mark" } },
    );
    await waitFor(() =>
      expect(searched.mock.calls.at(-1)?.[0]).toEqual({
        connectionId: 5,
        query: "mark",
        pageToken: null,
        modifiedFrom: "2026-11-01",
        types: ["SHARED_DRIVE"],
      }),
    );
  });
});
