import { staticQueryFailure } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import { type AgentConnectionsOAuthAdapter, serializePendingAgentConnect } from "./agent-connection-oauth";
import { createStaticAgentConnectionsApi, type StaticAgentConnectionsData } from "./agent-connections-api";
import type { AgentConnectionsResponse, AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionsPanel, type AgentConnectionsPanelProps } from "./AgentConnectionsPanel";
import { AgentConnectionsScreen } from "./AgentConnectionsScreen";

const withProviders = (node: ReactNode) => <TooltipProvider>{node}</TooltipProvider>;

const VIEWER_ACCOUNT_ID = 7;

const connected: AgentConnectionSummary = {
  connectionId: 1,
  name: "Mail & Calendar",
  provider: "GOOGLE",
  externalAddress: "person@example.com",
  ownership: "ACCOUNT_GRANTED",
  ownerAccountId: VIEWER_ACCOUNT_ID,
  visibility: "OWNER_ONLY",
  status: "CONNECTED",
  levels: "MAIL=SEND_BY_RULE (on its own); CALENDAR=READ (read); FILES=READ (read)",
  connectedAt: "2026-11-27 09:00:00",
  lastUsedAt: null,
};
const needsReauthorisation: AgentConnectionSummary = { ...connected, connectionId: 2, name: "Old account", externalAddress: "old@example.com", status: "EXPIRED", levels: "MAIL=READ (read)" };
const failing: AgentConnectionSummary = { ...connected, connectionId: 3, name: "Info mailbox", provider: "IMAP", externalAddress: "info@example.com", status: "ERROR", lastErrorText: "Login refused by the mail server", levels: "MAIL=DRAFT (draft)" };
const sharedByAColleague: AgentConnectionSummary = { ...connected, connectionId: 4, name: "Team drive", externalAddress: "team@example.com", ownerAccountId: 8, visibility: "AGENT_SPACE", levels: "FILES=READ (read)" };

const listOf = (connections: AgentConnectionSummary[], further: Partial<AgentConnectionsResponse> = {}): AgentConnectionsResponse => ({
  connections,
  connectableProviders: ["GOOGLE", "IMAP"],
  mayManageSystemConnections: false,
  shareableAgentSpaceIds: [5],
  ...further,
});

const apiOf = (connections: AgentConnectionSummary[], further: StaticAgentConnectionsData = {}) => createStaticAgentConnectionsApi({ list: () => listOf(connections), ...further });

const oauthAdapter = (further: Partial<AgentConnectionsOAuthAdapter> = {}): AgentConnectionsOAuthAdapter => ({
  returnParameters: null,
  clearReturnParameters: vi.fn(),
  readPending: () => null,
  writePending: vi.fn(),
  ...further,
});

const renderPanel = (props: Partial<AgentConnectionsPanelProps> & Pick<AgentConnectionsPanelProps, "api">) =>
  render(withProviders(<AgentConnectionsPanel accountId={VIEWER_ACCOUNT_ID} oauth={oauthAdapter()} texts={{ agentName: "Ada", sharedVisibilityLabel: "For the whole team" }} {...props} />));

const cardOf = (connectionId: number): HTMLElement => {
  const card = document.querySelector<HTMLElement>(`[data-connection-id="${connectionId}"]`);
  if (card === null) throw new Error(`no tile of connection ${connectionId}`);
  return card;
};

describe("AgentConnectionsPanel", () => {
  it("draws a tile per connection with account, visibility, status and the level per capability", () => {
    renderPanel({ api: apiOf([connected, needsReauthorisation, failing, sharedByAColleague]) });

    const card = within(cardOf(1));
    expect(card.getByText("Mail & Calendar")).toBeTruthy();
    expect(card.getByText("person@example.com · Google")).toBeTruthy();
    expect(card.getByText("Just for me")).toBeTruthy();
    expect(card.getAllByText("Connected").length).toBeGreaterThan(0);
    const chips = card.getAllByTestId("agent-connection-capability").map((chip) => chip.textContent);
    expect(chips).toEqual(["Mail·On its own", "Calendar·Read", "Files·Read"]);
    expect(card.getByText("never")).toBeTruthy();
    // the level's meaning names the host's agent
    expect(card.getAllByTestId("agent-connection-capability")[1]?.getAttribute("title")).toBe("Calendar · Read: Ada reads, searches and lists. Nothing changes.");
  });

  it("marks an expired connection with a way to reconnect and a failing one with its last error", () => {
    renderPanel({ api: apiOf([connected, needsReauthorisation, failing]) });

    const expired = within(cardOf(2));
    expect(expired.getByText("Access expired")).toBeTruthy();
    expect(expired.getByText("Ada can use this account again once you reconnect it.")).toBeTruthy();
    expect(expired.getByRole("button", { name: "Reconnect" })).toBeTruthy();

    const failed = within(cardOf(3));
    expect(failed.getByText("Last error")).toBeTruthy();
    // the provider's words are the tooltip of a translated summary (an older server sends no kind: the generic one)
    expect(failed.queryByText("Login refused by the mail server")).toBeNull();
    expect(failed.getByText("A call to the provider failed.").getAttribute("title")).toBe("Login refused by the mail server");
    // only an OAuth provider connects again from the browser
    expect(failed.queryByRole("button", { name: "Renew access" })).toBeNull();
  });

  it("shows a connection shared by somebody else with the host's name of the visibility and without controls", () => {
    renderPanel({ api: apiOf([connected, sharedByAColleague]) });

    const shared = within(cardOf(4));
    expect(shared.getByText("For the whole team")).toBeTruthy();
    expect(shared.queryByTestId("agent-connection-actions")).toBeNull();
    expect(shared.queryByRole("button", { name: "Rename Team drive" })).toBeNull();
    // the owner's own tile has both
    expect(within(cardOf(1)).getByTestId("agent-connection-actions")).toBeTruthy();
    expect(within(cardOf(1)).getByRole("button", { name: "Rename Mail & Calendar" })).toBeTruthy();
  });

  it("opens the rename field with the whole name selected, wide enough to read it, and Escape cancels", () => {
    renderPanel({ api: apiOf([connected]) });
    fireEvent.click(within(cardOf(1)).getByRole("button", { name: "Rename Mail & Calendar" }));
    const field = within(cardOf(1)).getByRole("textbox", { name: "Name" }) as HTMLInputElement;
    expect(field.value).toBe("Mail & Calendar");
    expect(document.activeElement).toBe(field);
    expect([field.selectionStart, field.selectionEnd]).toEqual([0, "Mail & Calendar".length]);
    // the field grows with the line and never shrinks below 10rem; Save / Cancel wrap below it on a narrow card
    expect(field.className).toContain("min-w-40");
    expect(field.className).toContain("flex-[1_1_12rem]");
    expect(field.closest("form")?.className).toContain("flex-wrap");
    fireEvent.keyDown(field, { key: "Escape" });
    expect(within(cardOf(1)).queryByRole("textbox", { name: "Name" })).toBeNull();
  });

  it("gives a holder of the system right the controls of the agent's own connections", () => {
    const agentOwned: AgentConnectionSummary = { ...connected, connectionId: 9, name: "Bot", provider: "SLACK", externalAddress: null, ownership: "AGENT_OWNED", ownerAccountId: null, visibility: "AGENT_SPACE", levels: "CHAT=READ (read)" };
    renderPanel({ api: createStaticAgentConnectionsApi({ list: () => listOf([agentOwned], { mayManageSystemConnections: true }) }) });
    expect(within(cardOf(9)).getByText("Slack · Ada’s own connection")).toBeTruthy();
    expect(within(cardOf(9)).getByTestId("agent-connection-actions")).toBeTruthy();
  });

  it("counts the connections per status in the quick filters and filters by one", () => {
    renderPanel({ api: apiOf([connected, needsReauthorisation, failing, sharedByAColleague]) });
    const filters = screen.getByRole("group", { name: "Status quick filters" });
    expect(within(filters).getByText("All (4)")).toBeTruthy();
    fireEvent.click(within(filters).getByText("Needs you"));
    expect(document.querySelectorAll("[data-connection-id]")).toHaveLength(2);
    expect(document.querySelector('[data-connection-id="1"]')).toBeNull();
  });

  it("narrows to the connections the viewer may change when the host asks for that scope", () => {
    renderPanel({ api: apiOf([connected, sharedByAColleague]), scope: "manageable" });
    expect(document.querySelectorAll("[data-connection-id]")).toHaveLength(1);
    expect(screen.getByText("All (1)")).toBeTruthy();
  });

  it("explains the empty list with the agent's name and offers the connect menu", () => {
    renderPanel({ api: apiOf([]) });
    expect(screen.getByText("No connections yet. Connect your Google account so Ada can read your mail, calendar, contacts and files for you.")).toBeTruthy();
    expect(screen.queryByRole("group", { name: "Status quick filters" })).toBeNull();
    expect(screen.getAllByTestId("agent-connection-add").every((button) => !(button as HTMLButtonElement).disabled)).toBe(true);
  });

  it("switches every changing control off without write access", () => {
    renderPanel({ api: apiOf([connected, needsReauthorisation]), writesAllowed: false });
    expect(screen.getAllByTestId("agent-connection-add").every((button) => (button as HTMLButtonElement).disabled)).toBe(true);
    expect((within(cardOf(1)).getByRole("button", { name: "Rename Mail & Calendar" }) as HTMLButtonElement).disabled).toBe(true);
    expect((within(cardOf(2)).getByRole("button", { name: "Reconnect" }) as HTMLButtonElement).disabled).toBe(true);
  });

  it("shows the server's message when the list cannot be loaded", () => {
    renderPanel({ api: createStaticAgentConnectionsApi({ list: () => staticQueryFailure({ status: 403, data: { error: "feature_not_available" } }) }) });
    expect(screen.getByText(/feature_not_available|The connections could not be loaded/)).toBeTruthy();
    expect(document.querySelectorAll("[data-connection-id]")).toHaveLength(0);
  });

  it("offers no table view in a narrow column", () => {
    const { unmount } = renderPanel({ api: apiOf([connected]) });
    const withToggle = document.querySelectorAll("button[aria-pressed], [role=radio]").length;
    unmount();
    renderPanel({ api: apiOf([connected]), tableView: false });
    expect(document.querySelectorAll("button[aria-pressed], [role=radio]").length).toBeLessThan(withToggle);
  });
});

describe("the way back from a provider", () => {
  const pendingOf = (surface: string, further: object = {}) => serializePendingAgentConnect({ startedConnectionId: 1, typedName: "Mail & Calendar", reconnectOf: null, extendOf: null, surface, ...further });

  it("shows the result on the surface that started the connect and cleans up", () => {
    const oauth = oauthAdapter({ returnParameters: { connected: "1", connectError: null }, readPending: () => pendingOf("page") });
    renderPanel({ api: apiOf([connected]), oauth });
    expect(screen.getByText("Google account connected")).toBeTruthy();
    expect(screen.getByText("Ada starts with read access. Raise the levels under “Change levels”.")).toBeTruthy();
    expect(oauth.writePending).toHaveBeenCalledWith(null);
    expect(oauth.clearReturnParameters).toHaveBeenCalledTimes(1);
    // a new drive connection asks at once what the agent may see; closed, the banner stays
    fireEvent.click(within(screen.getByTestId("agent-connection-drive-scope-dialog")).getByRole("button", { name: "Cancel" }));
    fireEvent.click(screen.getByRole("button", { name: "Hide" }));
    expect(screen.queryByText("Google account connected")).toBeNull();
  });

  it("leaves a return of another surface untouched, and that surface's panel takes it", () => {
    const oauth = oauthAdapter({ returnParameters: { connected: "1", connectError: null }, readPending: () => pendingOf("agent-settings") });
    const { unmount } = renderPanel({ api: apiOf([connected]), oauth });
    expect(screen.queryByText("Google account connected")).toBeNull();
    expect(oauth.clearReturnParameters).not.toHaveBeenCalled();
    expect(oauth.writePending).not.toHaveBeenCalled();
    unmount();

    renderPanel({ api: apiOf([connected]), oauth, surface: "agent-settings" });
    expect(screen.getByText("Google account connected")).toBeTruthy();
    expect(oauth.clearReturnParameters).toHaveBeenCalledTimes(1);
  });

  it("tells a cancelled consent, a renewed access and a merged consent apart", () => {
    const cancelled = oauthAdapter({ returnParameters: { connected: null, connectError: "access_denied" }, readPending: () => pendingOf("page", { startedConnectionId: 50 }) });
    const first = renderPanel({ api: apiOf([connected]), oauth: cancelled });
    expect(screen.getByText("Google could not be connected")).toBeTruthy();
    expect(screen.getByText("The consent at Google was cancelled.")).toBeTruthy();
    first.unmount();

    const renewed = oauthAdapter({ returnParameters: { connected: "2", connectError: null }, readPending: () => pendingOf("page", { startedConnectionId: 51, reconnectOf: 2 }) });
    const second = renderPanel({ api: apiOf([connected, needsReauthorisation]), oauth: renewed });
    expect(screen.getByText("Access renewed")).toBeTruthy();
    expect(screen.getByText("Ada can use “Old account” again.")).toBeTruthy();
    second.unmount();

    const merged = oauthAdapter({ returnParameters: { connected: "1", connectError: null }, readPending: () => pendingOf("page", { startedConnectionId: 52, typedName: "Second try" }) });
    renderPanel({ api: apiOf([connected]), oauth: merged });
    expect(screen.getByText("Already connected as “Mail & Calendar”")).toBeTruthy();
    expect(screen.getByRole("button", { name: "Rename to “Second try”" })).toBeTruthy();
  });

  it("offers no OAuth provider and no reconnect without an adapter", () => {
    renderPanel({ api: apiOf([needsReauthorisation]), oauth: null });
    expect(within(cardOf(2)).queryByRole("button", { name: "Reconnect" })).toBeNull();
  });
});

describe("the reconnect link", () => {
  it("starts the reconnect of the linked connection once and lets the host drop the parameters", async () => {
    const startOAuth = vi.fn(() => ({ connectionId: 60, authorizationUrl: "https://accounts.example.com/consent" }));
    const openAuthorizationUrl = vi.fn();
    const onReconnectRequestHandled = vi.fn();
    const oauth = oauthAdapter({ openAuthorizationUrl });
    const { rerender } = renderPanel({ api: apiOf([connected, needsReauthorisation], { startOAuth }), oauth, reconnectRequest: { connectionId: 2 }, onReconnectRequestHandled });
    await vi.waitFor(() => expect(openAuthorizationUrl).toHaveBeenCalledWith("https://accounts.example.com/consent"));
    expect(startOAuth).toHaveBeenCalledTimes(1);
    expect(startOAuth.mock.calls[0]?.[0]).toMatchObject({ provider: "google" });
    expect(onReconnectRequestHandled).toHaveBeenCalledTimes(1);
    expect(oauth.writePending).toHaveBeenCalledWith(expect.stringContaining('"reconnectOf":2'));
    // the same request again (the host has not dropped it yet) starts nothing more
    rerender(withProviders(<AgentConnectionsPanel accountId={VIEWER_ACCOUNT_ID} api={apiOf([connected, needsReauthorisation], { startOAuth })} oauth={oauth} texts={{ agentName: "Ada" }} reconnectRequest={{ connectionId: 2 }} onReconnectRequestHandled={onReconnectRequestHandled} />));
    expect(startOAuth).toHaveBeenCalledTimes(1);
  });

  it("starts nothing for a connection that is not in the list or that the viewer may not change", () => {
    const startOAuth = vi.fn(() => ({ connectionId: 60, authorizationUrl: "https://accounts.example.com/consent" }));
    const onReconnectRequestHandled = vi.fn();
    renderPanel({ api: apiOf([connected, sharedByAColleague], { startOAuth }), reconnectRequest: { connectionId: 4 }, onReconnectRequestHandled });
    expect(onReconnectRequestHandled).toHaveBeenCalledTimes(1);
    expect(startOAuth).not.toHaveBeenCalled();
  });
});

describe("drives and folders", () => {
  const driveRoots = () => ({
    driveRoots: {
      elements: [
        { id: 31, agentConnectionId: 1, itemId: "folder-a", itemName: "Projects", releaseWay: "PERSON_ROOT", status: "ACTIVE" },
        { id: 32, agentConnectionId: 1, itemId: "drive-b", itemName: "Marketing", releaseWay: "PERSON_ROOT", status: "ACTIVE" },
      ],
    },
  });

  it("offers the section only on a connection with drive access", () => {
    renderPanel({ api: apiOf([connected, needsReauthorisation]) });
    expect(within(cardOf(1)).getByTestId("agent-connection-drives")).toBeTruthy();
    expect(within(cardOf(2)).queryByTestId("agent-connection-drives")).toBeNull();
  });

  it("leaves the section out for a host without the drive routes", () => {
    renderPanel({ api: apiOf([connected]), driveRoots: false });
    expect(screen.queryByTestId("agent-connection-drives")).toBeNull();
  });

  it("opens the roots of the connection from its tile and tells the host", () => {
    const onSelectedDriveChange = vi.fn();
    renderPanel({ api: apiOf([connected], { driveRoots }), onSelectedDriveChange });
    fireEvent.click(within(cardOf(1)).getByTestId("agent-connection-drives"));
    expect(onSelectedDriveChange).toHaveBeenCalledWith({ connectionId: 1, driveRootId: null });
    const drawer = within(screen.getByTestId("agent-connection-drives-drawer"));
    expect(drawer.getByText("Projects")).toBeTruthy();
    expect(drawer.getByText("Marketing")).toBeTruthy();
    expect(drawer.getAllByText("Picked on this connection")).toHaveLength(2);
    expect(drawer.getAllByRole("button", { name: "Remove" })).toHaveLength(2);
    expect(drawer.getByTestId("agent-connection-drive-add")).toBeTruthy();
  });

  it("opens the host's selection and marks the linked root under its stable id", () => {
    renderPanel({ api: apiOf([connected], { driveRoots }), selectedDrive: { connectionId: 1, driveRootId: 32 }, onSelectedDriveChange: vi.fn() });
    const row = document.getElementById("connection-1-drive-root-32");
    expect(row?.textContent).toContain("Marketing");
    expect(row?.hasAttribute("data-highlighted")).toBe(true);
    expect(document.getElementById("connection-1-drive-root-31")?.hasAttribute("data-highlighted")).toBe(false);
  });

  it("shows the roots of somebody else's connection without controls", () => {
    renderPanel({ api: apiOf([sharedByAColleague], { driveRoots }), selectedDrive: { connectionId: 4, driveRootId: null }, onSelectedDriveChange: vi.fn() });
    const drawer = within(screen.getByTestId("agent-connection-drives-drawer"));
    expect(drawer.getByText("Projects")).toBeTruthy();
    expect(drawer.queryByRole("button", { name: "Remove" })).toBeNull();
    expect(drawer.queryByTestId("agent-connection-drive-add")).toBeNull();
    expect(drawer.getByText("Only whoever manages this connection changes its folders.")).toBeTruthy();
  });

  it("lists the folders of the drive to pick from and marks what is a root already", () => {
    const driveItems = () => ({
      ...driveRoots(),
      driveItems: { elements: [{ itemId: "folder-a", name: "Projects", kind: "FOLDER" }, { itemId: "folder-c", name: "Finance", kind: "FOLDER" }, { itemId: "file-d", name: "Notes.txt", kind: "FILE" }] },
    });
    renderPanel({ api: apiOf([connected], { driveRoots, driveItems }), selectedDrive: { connectionId: 1, driveRootId: null }, onSelectedDriveChange: vi.fn() });
    fireEvent.click(screen.getByTestId("agent-connection-drive-add"));
    const picker = within(screen.getByTestId("agent-connection-drive-picker"));
    expect(picker.getByText("Finance")).toBeTruthy();
    // a single file is not offered as a root
    expect(picker.queryByText("Notes.txt")).toBeNull();
    // "Projects" is a root already: its status instead of "Add"; no release target in the list, so no "Release"
    expect(picker.getAllByRole("button", { name: "Add" })).toHaveLength(1);
    expect(picker.queryByRole("button", { name: "Release" })).toBeNull();
  });
});

describe("AgentConnectionsScreen", () => {
  it("wraps the same panel in the page header with the connect menu as its primary action", () => {
    render(withProviders(<AgentConnectionsScreen api={apiOf([connected])} accountId={VIEWER_ACCOUNT_ID} oauth={oauthAdapter()} texts={{ agentName: "Ada" }} />));
    expect(screen.getByRole("heading", { name: "Connections" })).toBeTruthy();
    expect(screen.getByText("Your accounts Ada works with for you. Per capability you decide whether it only reads, asks first or acts on its own.")).toBeTruthy();
    expect(within(cardOf(1)).getByText("Mail & Calendar")).toBeTruthy();
    expect(screen.getAllByTestId("agent-connection-add")).toHaveLength(1);
  });
});
