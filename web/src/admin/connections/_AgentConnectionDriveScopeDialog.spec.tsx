import { ConfirmContext, type ConfirmOptions } from "@mgamadeus/ddd-admin-ui/logic";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { beforeAll, describe, expect, it, vi } from "vitest";
import { type AgentConnectionsOAuthAdapter, serializePendingAgentConnect } from "./agent-connection-oauth";
import { createStaticAgentConnectionsApi, type StaticAgentConnectionsData } from "./agent-connections-api";
import type { AgentConnectionDriveRootsResponse, AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionsPanel } from "./AgentConnectionsPanel";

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
  provider: "FAKE",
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
  /** Without it the dialog is opened from "Drives and folders". */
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
    setLevel: (arg) => {
      calls.level(arg);
      return { connection };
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
  const oauth: AgentConnectionsOAuthAdapter = {
    returnParameters: afterConnect ? { connected: String(connection.connectionId), connectError: null } : null,
    clearReturnParameters: vi.fn(),
    readPending: () =>
      afterConnect
        ? serializePendingAgentConnect({
            startedConnectionId: connection.connectionId,
            typedName: "",
            reconnectOf: null,
            extendOf: null,
            surface: "page",
          })
        : null,
    writePending: vi.fn(),
  };
  render(
    <TooltipProvider>
      <ConfirmContext.Provider value={confirm}>
        <AgentConnectionsPanel
          api={api}
          accountId={VIEWER_ACCOUNT_ID}
          oauth={oauth}
          writesAllowed={writesAllowed}
          texts={{ agentName: "Ada" }}
          // after a connect the panel keeps the open drive itself; else the host holds it open on this connection
          selectedDrive={afterConnect ? undefined : { connectionId: connection.connectionId, driveRootId: null }}
          onSelectedDriveChange={afterConnect ? undefined : vi.fn()}
          isItemSearchAvailable
          isSharedDrivesSectionAvailable
        />
      </ConfirmContext.Provider>
    </TooltipProvider>,
  );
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

  it("offers My Drive only while the connection is visible to its owner alone by default, with a warning, and then keeps it so", async () => {
    const { calls } = renderAfterConnect({
      data: {
        driveRoots: () => rootsAnswer({ supportedRootKinds: ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT", "MY_DRIVE"] }),
      },
    });
    expect(radioOf("MY_DRIVE").disabled).toBe(true);
    expect(choiceOf("MY_DRIVE").dataset.blocker).toBe("onlyMe");
    fireEvent.click(dialog().getByRole("radio", { name: "Just for me" }));
    await waitFor(() => expect(radioOf("MY_DRIVE").disabled).toBe(false));
    fireEvent.click(radioOf("MY_DRIVE"));
    expect(dialog().getByText("Ada may then open every file of My Drive")).toBeTruthy();
    expect(dialog().getByRole("radio", { name: "For the shared space" }).getAttribute("aria-disabled")).toBe("true");
    fireEvent.click(dialog().getByRole("button", { name: "Save" }));
    await waitFor(() => expect(calls.add).toHaveBeenCalledWith({ connectionId: 5, rootKind: "MY_DRIVE", releaseWay: "PERSON_ROOT" }));
    expect(calls.settings).toHaveBeenCalledWith({ connectionId: 5, visibility: "OWNER_ONLY", targetAgentSpaceId: null, sharedCapabilities: null });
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
    expect(dialog().getByRole("radio", { name: "For the shared space" }).getAttribute("aria-disabled")).not.toBe("true");
    fireEvent.click(dialog().getByRole("button", { name: "Save" }));
    await waitFor(() => expect(calls.add).toHaveBeenCalledWith({ connectionId: 5, rootKind: "MY_DRIVE", releaseWay: "PERSON_ROOT" }));
    expect(calls.settings).not.toHaveBeenCalled();
  });

  it("offers everything only while the connection is visible to its owner alone, with a warning, and then keeps it so", async () => {
    const { calls } = renderAfterConnect({
      data: {
        driveRoots: () =>
          rootsAnswer({
            supportedRootKinds: ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT"],
          }),
      },
    });
    expect(radioOf("WHOLE_ACCOUNT").disabled).toBe(true);
    expect(choiceOf("WHOLE_ACCOUNT").dataset.blocker).toBe("onlyMe");
    fireEvent.click(dialog().getByRole("radio", { name: "Just for me" }));
    await waitFor(() => expect(radioOf("WHOLE_ACCOUNT").disabled).toBe(false));
    fireEvent.click(radioOf("WHOLE_ACCOUNT"));
    expect(dialog().getByText("Ada may then open every file of this account")).toBeTruthy();
    // sharing is off while everything is chosen
    expect(dialog().getByRole("radio", { name: "For the shared space" }).getAttribute("aria-disabled")).toBe("true");
    fireEvent.click(dialog().getByRole("button", { name: "Save" }));
    await waitFor(() =>
      expect(calls.add).toHaveBeenCalledWith({
        connectionId: 5,
        rootKind: "WHOLE_ACCOUNT",
        releaseWay: "PERSON_ROOT",
      }),
    );
    expect(calls.settings).toHaveBeenCalledWith({
      connectionId: 5,
      visibility: "OWNER_ONLY",
      targetAgentSpaceId: null,
      sharedCapabilities: null,
    });
    // the visibility is saved before the rule
    expect(calls.settings.mock.invocationCallOrder[0]).toBeLessThan(calls.add.mock.invocationCallOrder[0] ?? 0);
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
    expect(radioOf("LATER").disabled).toBe(true);
    expect(
      (
        dialog().getByRole("button", {
          name: "Continue to the folders",
        }) as HTMLButtonElement
      ).disabled,
    ).toBe(true);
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
    fireEvent.click(await screen.findByTestId("agent-connection-drive-scope-open"));
    expect(radioOf("ALL_SHARED_DRIVES").checked).toBe(true);
    expect(within(choiceOf("ALL_SHARED_DRIVES")).getByText("Active · now 2 shared drives")).toBeTruthy();
  });

  it("ends the rule when certain areas are chosen instead", async () => {
    const { calls } = renderAfterConnect({
      afterConnect: false,
      data: { driveRoots: () => withRule("ACTIVE") },
    });
    fireEvent.click(await screen.findByTestId("agent-connection-drive-scope-open"));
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

  it("lists the rule first with what it covers, and removes it by its kind", async () => {
    const { calls, confirm } = renderAfterConnect({
      afterConnect: false,
      data: { driveRoots: () => withRule("ACTIVE") },
    });
    const group = await waitFor(() => {
      const element = document.querySelector<HTMLElement>('[data-drive-root-group="RULE"]');
      if (element === null) throw new Error("no rule group");
      return element;
    });
    expect(within(group).getByRole("heading").textContent).toBe("Automatic");
    const row = within(group);
    expect(row.getByText("All shared drives")).toBeTruthy();
    expect(row.getByText("Automatic · now 2 shared drives")).toBeTruthy();
    expect(row.queryByTestId("agent-connection-drive-root-spaces")).toBeNull();
    fireEvent.click(row.getByRole("button", { name: "Show the drives" }));
    expect([...group.querySelectorAll<HTMLElement>("[data-rule-item]")].map((item) => item.dataset.ruleItem)).toEqual(["drive-a", "drive-m"]);
    fireEvent.click(row.getByRole("button", { name: "Remove" }));
    await waitFor(() => expect(confirm).toHaveBeenCalled());
    await waitFor(() =>
      expect(calls.remove).toHaveBeenCalledWith({
        connectionId: 5,
        rootKind: "ALL_SHARED_DRIVES",
      }),
    );
  });

  it("attaches an ended rule again by its kind", async () => {
    const { calls } = renderAfterConnect({
      afterConnect: false,
      data: { driveRoots: () => withRule("REVOKED") },
    });
    fireEvent.click(await screen.findByRole("button", { name: "Attach again" }));
    await waitFor(() =>
      expect(calls.add).toHaveBeenCalledWith({
        connectionId: 5,
        rootKind: "ALL_SHARED_DRIVES",
        releaseWay: "PERSON_ROOT",
      }),
    );
  });
});

describe("search filters of the picker", () => {
  const openPicker = async () => {
    fireEvent.click(await screen.findByTestId("agent-connection-drive-add"));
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
