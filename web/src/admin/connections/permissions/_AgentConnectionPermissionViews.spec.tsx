import { ConfirmContext } from "@mgamadeus/ddd-admin-ui/logic";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { createStaticAgentConnectionsApi, type StaticAgentConnectionsData } from "../agent-connections-api";
import { AgentConnectionsProvider } from "../agent-connections-context";
import type { AgentConnectionPermissionProfile } from "../agent-connections-types";
import { AgentConnectionsPanel } from "../AgentConnectionsPanel";
import type { AgentConnectionPermissionsLocation } from "./agent-connection-permissions-values";
import { AgentConnectionPermissionCellEditor } from "./AgentConnectionPermissionCellEditor";
import { AgentConnectionPermissionChoice } from "./AgentConnectionPermissionChoice";
import { AgentConnectionPermissionHistory } from "./AgentConnectionPermissionHistory";
import { AgentConnectionPermissionPresets } from "./AgentConnectionPermissionPresets";
import { AgentConnectionPurposeDialog } from "./AgentConnectionPurposeDialog";
import { PermissionsNavigationProvider } from "./permissions-navigation";

const AGENT_NAME = "Ava";

const profile: AgentConnectionPermissionProfile = {
  agentConnectionId: 12,
  label: "Work mail",
  provider: "GOOGLE",
  externalAddress: "anna@example.com",
  status: "CONNECTED",
  ownership: "ACCOUNT_GRANTED",
  purpose: "PERSONAL",
  isPurposeConfirmed: true,
  isViewerOwner: true,
  mayChange: true,
  ownerAccountId: 7,
  ownerLabel: "Anna",
  approverRule: "OWNER",
  places: { elements: [{ placeKey: "owner", kind: "OWNER_ONLY", label: "Only me", mode: "ALWAYS", mayChange: true }] },
  rows: {
    elements: [
      {
        capability: "MAIL",
        connectionLevel: "READ",
        ownLevel: "READ",
        ownLimitKind: "SAME",
        allowedLevels: { elements: ["OFF", "READ"] },
        cells: {
          elements: [
            {
              placeKey: "owner",
              effectiveLevel: "READ",
              limitKind: "SAME",
              isFollowing: true,
              mayChange: true,
              readBoundary: { capability: "MAIL", kind: "LABEL", values: { elements: [{ value: "Label_7", label: "Label_7" }] }, isAll: false, mayChange: true },
            },
          ],
        },
      },
    ],
  },
};

const renderWith = (data: StaticAgentConnectionsData, node: ReactNode, navigate: (location: AgentConnectionPermissionsLocation | null) => void = () => undefined) =>
  render(
    <TooltipProvider>
      <ConfirmContext.Provider value={() => Promise.resolve(true)}>
        <AgentConnectionsProvider
          api={createStaticAgentConnectionsApi(data)}
          writesAllowed
          viewer={{ accountId: 7, mayManageSystemConnections: false }}
          sharedAgentSpaceId={5}
          texts={{ agentName: AGENT_NAME }}
          oauth={null}
          surface="test"
        >
          <PermissionsNavigationProvider navigation={{ location: null, navigate }}>{node}</PermissionsNavigationProvider>
        </AgentConnectionsProvider>
      </ConfirmContext.Provider>
    </TooltipProvider>,
  );

afterEach(() => {
  vi.restoreAllMocks();
});

describe("the presets page", () => {
  it("shows every purpose with its levels, named as each capability names them, read-only", async () => {
    renderWith(
      {
        permissions: () => ({ profiles: { elements: [profile] } }),
        presets: () => ({
          presets: {
            elements: [
              { purpose: "PERSONAL", levels: { elements: [{ capability: "MAIL", level: "SEND_WITH_APPROVAL" }, { capability: "CALENDAR", level: "SEND_WITH_APPROVAL" }] }, places: "NONE", approverRule: "OWNER", becomesMain: "NEVER", ownerRequestAllowed: true },
              { purpose: "AGENT", levels: { elements: [{ capability: "MAIL", level: "SEND_BY_RULE" }] }, places: "SHAREABLE_SPACES", releaseFollowsConnection: true, approverRule: "ASKER", becomesMain: "ALWAYS" },
            ],
          },
        }),
      },
      <AgentConnectionPermissionPresets />,
    );
    const view = await screen.findByTestId("agent-connection-permission-presets");
    await waitFor(() => expect(view.querySelectorAll("li[data-purpose]")).toHaveLength(2));
    // one card per purpose, the agent's own account first (the standard way for spaces and channels)
    expect([...view.querySelectorAll("li[data-purpose]")].map((card) => card.getAttribute("data-purpose"))).toEqual(["AGENT", "PERSONAL"]);
    const personalCard = view.querySelector('li[data-purpose="PERSONAL"]') as HTMLElement;
    const agentCard = view.querySelector('li[data-purpose="AGENT"]') as HTMLElement;
    expect((personalCard.querySelector('[data-preset-value="CALENDAR"]') as HTMLElement).textContent).toContain("Invite with approval");
    expect((personalCard.querySelector('[data-preset-value="MAIL"]') as HTMLElement).textContent).toContain("Send with approval");
    expect((agentCard.querySelector('[data-preset-value="places"]') as HTMLElement).textContent).toContain("Every shareable space");
    expect(agentCard.textContent).toContain("the standard way for spaces and channels");
    // what a preset is, below the cards
    expect([...view.querySelectorAll("[data-preset-fact]")].map((fact) => fact.getAttribute("data-preset-fact"))).toEqual(["applies", "cannot", "kept"]);
    expect(view.textContent).toContain(AGENT_NAME);
    expect(within(view).queryByRole("button", { name: "Save" })).toBeNull();
  });
});

describe("which connection the agent takes", () => {
  it("names the main connection, the others and the personal one only on its owner's request, and leads into the cell", async () => {
    const navigate = vi.fn();
    const connectionChoice = vi.fn(() => ({
      choice: {
        agentSpaceId: 5,
        agentSpaceLabel: "Sales",
        rows: {
          elements: [
            {
              capability: "MAIL",
              mainConnection: { agentConnectionId: 30, label: "Ava's mailbox", provider: "GOOGLE", effectiveLevel: "SEND_BY_RULE", isMain: true, mayChange: true },
              allowedConnections: { elements: [] },
              notAllowedConnections: { elements: [{ agentConnectionId: 12, label: "Work mail", provider: "GOOGLE", effectiveLevel: "OFF", limitKind: "NOT_RELEASED", isOwnerRequestOnly: true, mayChange: true }] },
            },
          ],
        },
      },
      agentSpaces: { elements: [{ kind: "AGENT_SPACE", referenceId: 5, label: "Sales" }] },
    }));
    renderWith({ permissions: () => ({ profiles: { elements: [profile] } }), connectionChoice }, <AgentConnectionPermissionChoice agentSpaceId={null} />, navigate);

    const view = await screen.findByTestId("agent-connection-permission-choice");
    expect(view.textContent).toContain(`Which connection does ${AGENT_NAME} take?`);
    await waitFor(() => expect(within(view).getByTestId("choice-main").textContent).toContain("Ava's mailbox"));
    expect(within(view).getByTestId("choice-not-allowed").textContent).toContain("Work mail");
    expect(within(view).getByTestId("choice-owner-request-only")).toBeTruthy();
    expect(connectionChoice).toHaveBeenCalledWith({ agentSpaceId: null });
    fireEvent.click(within(within(view).getByTestId("choice-main")).getByTestId("choice-open-cell"));
    expect(navigate).toHaveBeenCalledWith({ view: "profile", connectionId: 30, cell: { capability: "MAIL", placeKey: "space-5", neededLevel: null } });
  });
});

describe("the history's filters and export", () => {
  it("asks for the last 30 days first and exports the same filters as a CSV file", async () => {
    const permissionChanges = vi.fn(() => ({ changes: { elements: [] }, names: { elements: [{ kind: "ACCOUNT", referenceId: 7, label: "Anna" }] } }));
    const exportPermissionChanges = vi.fn(() => "\u{FEFF}\"id\"\r\n");
    const createObjectURL = vi.fn(() => "blob:history");
    Object.defineProperty(URL, "createObjectURL", { value: createObjectURL, configurable: true });
    Object.defineProperty(URL, "revokeObjectURL", { value: vi.fn(), configurable: true });
    vi.spyOn(HTMLAnchorElement.prototype, "click").mockImplementation(() => undefined);
    renderWith({ permissions: () => ({ profiles: { elements: [profile] } }), permissionChanges, exportPermissionChanges }, <AgentConnectionPermissionHistory connectionId={12} today={() => new Date(2030, 11, 9)} />);

    await screen.findByTestId("agent-connection-permission-history");
    await waitFor(() => expect(permissionChanges).toHaveBeenCalledWith(expect.objectContaining({ connectionId: 12, since: "2030-11-09", until: null, accountId: null })));
    fireEvent.click(screen.getByTestId("permission-history-export"));
    await waitFor(() => expect(exportPermissionChanges).toHaveBeenCalledWith(expect.objectContaining({ connectionId: 12, since: "2030-11-09" })));
    await waitFor(() => expect(createObjectURL).toHaveBeenCalledTimes(1));
  });
});

describe("narrowing the reading in the cell editor", () => {
  it("shows the boundary as a chip, picks from the provider's labels, adds a free entry and saves the values", async () => {
    const readBoundaryChoices = vi.fn(() => ({
      choices: { capability: "MAIL", kind: "LABEL", choices: { elements: [{ value: "INBOX", label: "INBOX" }, { value: "Label_7", label: "Partner" }] }, isListAvailable: true, allowsFreeEntry: true },
    }));
    const setReadBoundary = vi.fn(() => ({ profile }));
    renderWith(
      { permissions: () => ({ profiles: { elements: [profile] } }), permissionProfile: () => ({ profile }), readBoundaryChoices, setReadBoundary },
      <AgentConnectionPermissionCellEditor profile={profile} edit={{ capability: "MAIL", placeKey: "owner", suggestedLevel: null }} onClose={() => undefined} onExplain={() => undefined} onChangeApprover={() => undefined} />,
    );

    const boundary = await screen.findByTestId("cell-read-boundary");
    expect(within(boundary).getByTestId("cell-read-boundary-chip").textContent).toContain("Label: Label_7");
    fireEvent.click(within(boundary).getByTestId("cell-read-boundary-change"));
    const picker = await within(boundary).findByTestId("cell-read-boundary-picker");
    await waitFor(() => expect(within(picker).getByLabelText("Partner")).toBeTruthy());
    expect(readBoundaryChoices).toHaveBeenCalledWith({ connectionId: 12, capability: "MAIL" });
    fireEvent.click(within(picker).getByLabelText("INBOX"));
    fireEvent.change(within(picker).getByTestId("cell-read-boundary-free-entry"), { target: { value: " Label_9 " } });
    fireEvent.click(within(picker).getByRole("button", { name: "Add" }));
    fireEvent.click(within(picker).getByTestId("cell-read-boundary-save"));
    await waitFor(() => expect(setReadBoundary).toHaveBeenCalledWith({ connectionId: 12, placeKey: "owner", capability: "MAIL", values: ["Label_7", "INBOX", "Label_9"] }));
  });
});

describe("the comparison's pick in the list", () => {
  it("opens the comparison only with 2 to 4 picked connections, in the order picked", async () => {
    const onPermissionsLocationChange = vi.fn();
    const second: AgentConnectionPermissionProfile = { ...profile, agentConnectionId: 13, label: "Team mail" };
    render(
      <TooltipProvider>
        <AgentConnectionsPanel
          accountId={7}
          texts={{ agentName: AGENT_NAME }}
          onPermissionsLocationChange={onPermissionsLocationChange}
          api={createStaticAgentConnectionsApi({
            list: () => ({
              connections: [
                { connectionId: 12, name: "Work mail", provider: "GOOGLE", ownership: "ACCOUNT_GRANTED", ownerAccountId: 7, visibility: "OWNER_ONLY", status: "CONNECTED", levels: "MAIL=READ (read)" },
                { connectionId: 13, name: "Team mail", provider: "GOOGLE", ownership: "ACCOUNT_GRANTED", ownerAccountId: 7, visibility: "OWNER_ONLY", status: "CONNECTED", levels: "MAIL=READ (read)" },
              ],
            }),
            permissions: () => ({ profiles: { elements: [profile, second] } }),
          })}
        />
      </TooltipProvider>,
    );

    await screen.findByTestId("agent-connections-grouped");
    const compare = await screen.findByTestId("agent-connections-compare");
    expect((compare as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(within(document.querySelector('[data-connection-id="13"]') as HTMLElement).getByTestId("agent-connection-compare-pick"));
    expect((compare as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(within(document.querySelector('[data-connection-id="12"]') as HTMLElement).getByTestId("agent-connection-compare-pick"));
    await waitFor(() => expect((screen.getByTestId("agent-connections-compare") as HTMLButtonElement).disabled).toBe(false));
    fireEvent.click(screen.getByTestId("agent-connections-compare"));
    expect(onPermissionsLocationChange).toHaveBeenCalledWith({ view: "compare", connectionIds: [13, 12] });
  });
});

describe("the purpose question closed without a choice", () => {
  it("tells the panel, which gives a new connection the purpose “personal”", async () => {
    const onDismiss = vi.fn();
    const onClose = vi.fn();
    const fresh: AgentConnectionPermissionProfile = { ...profile, purpose: null, isPurposeConfirmed: false };
    renderWith({ permissions: () => ({ profiles: { elements: [fresh] } }) }, <AgentConnectionPurposeDialog profile={fresh} mode="choose" onClose={onClose} onDismiss={onDismiss} />);
    const dialog = await screen.findByTestId("agent-connection-purpose-dialog");
    fireEvent.keyDown(dialog, { key: "Escape" });
    await waitFor(() => expect(onDismiss).toHaveBeenCalledWith(fresh));
    expect(onClose).toHaveBeenCalledTimes(1);
  });
});
