import { ConfirmContext, type ConfirmOptions } from "@mgamadeus/ddd-admin-ui/logic";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { useState, type ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import { createStaticAgentConnectionsApi, type StaticAgentConnectionsData } from "../agent-connections-api";
import { AgentConnectionsProvider } from "../agent-connections-context";
import type { AgentConnectionPermissionProfile } from "../agent-connections-types";
import type { AgentConnectionPermissionsLocation } from "./agent-connection-permissions-values";
import { AgentConnectionPermissionHistory } from "./AgentConnectionPermissionHistory";
import { AgentConnectionAccountScreen } from "../account/AgentConnectionAccountScreen";
import { AgentConnectionsScreen } from "../account/AgentConnectionsListScreen";
import { buildAgentConnectionsHrefs } from "../account/agent-connection-account-values";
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
  presetPurpose: "PERSONAL",
  isOwnerRequestAvailable: true,
  isOwnerRequestAllowed: true,
  places: {
    elements: [
      { placeKey: "owner", kind: "OWNER_ONLY", label: "Only me", mode: "ALWAYS", mayChange: true },
      { placeKey: "space-5", kind: "AGENT_SPACE", agentSpaceId: 5, label: "Sales", mode: "NOT_RELEASED", mayChange: true },
    ],
  },
  rows: {
    elements: [
      {
        capability: "MAIL",
        connectionLevel: "SEND_WITH_APPROVAL",
        ownLevel: "SEND_WITH_APPROVAL",
        ownLimitKind: "SAME",
        allowedLevels: { elements: ["OFF", "READ", "DRAFT", "SEND_WITH_APPROVAL", "SEND_BY_RULE"] },
        cells: {
          elements: [
            { placeKey: "owner", effectiveLevel: "SEND_WITH_APPROVAL", limitKind: "SAME", isFollowing: true, mayChange: true },
            { placeKey: "space-5", agentSpaceId: 5, effectiveLevel: "OFF", limitKind: "NOT_RELEASED", highestSelectableLevel: "SEND_WITH_APPROVAL", ownerRequestOperations: { elements: ["SEND"] }, mayChange: true },
          ],
        },
      },
    ],
  },
};

const renderWith = (
  data: StaticAgentConnectionsData,
  node: ReactNode,
  navigate: (location: AgentConnectionPermissionsLocation | null) => void = () => undefined,
  confirm?: (options: ConfirmOptions) => Promise<boolean>,
  addSpace?: (connectionId: number) => void,
) =>
  render(
    <TooltipProvider>
      <ConfirmContext.Provider value={confirm ?? (() => Promise.resolve(true))}>
        <AgentConnectionsProvider
          api={createStaticAgentConnectionsApi(data)}
          writesAllowed
          viewer={{ accountId: 7, mayManageSystemConnections: false }}
          sharedAgentSpaceId={5}
          texts={{ agentName: AGENT_NAME }}
          oauth={null}
          surface="test"
        >
          <PermissionsNavigationProvider navigation={{ location: null, navigate, addSpace }}>{node}</PermissionsNavigationProvider>
        </AgentConnectionsProvider>
      </ConfirmContext.Provider>
    </TooltipProvider>,
  );

const LIST_CONNECTIONS = [
  { connectionId: 12, name: "Work mail", provider: "GOOGLE", externalAddress: "anna@example.com", ownership: "ACCOUNT_GRANTED", ownerAccountId: 7, visibility: "OWNER_ONLY", status: "CONNECTED", levels: "MAIL=SEND_WITH_APPROVAL (send with approval)" },
] as const;

const renderAccount = (data: StaticAgentConnectionsData, search = "") =>
  render(
    <TooltipProvider>
      <ConfirmContext.Provider value={() => Promise.resolve(true)}>
        <AgentConnectionAccountScreen
          api={createStaticAgentConnectionsApi({ list: () => ({ connections: [...LIST_CONNECTIONS], connectableProviders: ["GOOGLE"], mayManageSystemConnections: false, shareableAgentSpaceIds: [5] }), ...data })}
          accountId={7}
          texts={{ agentName: AGENT_NAME }}
          connectionId={12}
          tab="rights"
          search={new URLSearchParams(search)}
          hrefs={buildAgentConnectionsHrefs("/agent/connections")}
          onNavigate={() => undefined}
        />
      </ConfirmContext.Provider>
    </TooltipProvider>,
  );

describe("the account's rights", () => {
  it("asks the three questions: whose, what per capability, for whom with one row per team and the owner's request", async () => {
    renderAccount({ permissions: () => ({ profiles: { elements: [profile] } }), permissionProfile: () => ({ profile }) });
    const whose = await screen.findByTestId("agent-connection-question-whose");
    expect(within(whose).getByText("Yours")).toBeTruthy();
    const mail = document.querySelector<HTMLElement>('[data-testid="agent-connection-capability-row"][data-capability="MAIL"]')!;
    expect(within(mail).getByTestId("agent-connection-step-picker").getAttribute("data-level")).toBe("SEND_WITH_APPROVAL");
    const whom = within(screen.getByTestId("agent-connection-question-whom"));
    expect(whom.getByText("In your own conversations")).toBeTruthy();
    const sales = within(document.querySelector<HTMLElement>('[data-testid="agent-connection-team-row"][data-place="space-5"]')!);
    expect(sales.getByText("Sales")).toBeTruthy();
    expect(sales.getByRole("switch").getAttribute("aria-checked")).toBe("false");
    expect(screen.getByTestId("agent-connection-owner-request")).toBeTruthy();
    expect(screen.getByTestId("agent-connection-box")).toBeTruthy();
  });

  it("tells a viewer who cannot change the account whose it is, with every control off", async () => {
    const colleagues = { ...profile, mayChange: false, isViewerOwner: false, ownerLabel: "Jana" };
    renderAccount({ permissions: () => ({ profiles: { elements: [colleagues] } }), permissionProfile: () => ({ profile: colleagues }) });
    const notice = await screen.findByTestId("agent-connection-view-only");
    expect(notice.textContent).toContain("This account belongs to Jana");
    const mail = document.querySelector<HTMLElement>('[data-testid="agent-connection-capability-row"][data-capability="MAIL"]')!;
    expect((within(mail).getByTestId("agent-connection-step-picker") as HTMLButtonElement).disabled).toBe(true);
  });

  it("shares the account with a team: every capability follows the account there", async () => {
    const setPlaceLevel = vi.fn(() => ({}));
    renderAccount({ permissions: () => ({ profiles: { elements: [profile] } }), permissionProfile: () => ({ profile }), setPlaceLevel });
    const sales = await waitFor(() => document.querySelector<HTMLElement>('[data-testid="agent-connection-team-row"][data-place="space-5"]')!);
    fireEvent.click(within(sales).getByRole("switch"));
    await waitFor(() => expect(setPlaceLevel).toHaveBeenCalledWith({ connectionId: 12, placeKey: "space-5", capability: "MAIL", level: "FOLLOWS_CONNECTION" }));
  });

  it("names what ends before a lowering and applies it only on “Lower”", async () => {
    const setPlaceLevel = vi.fn(() => ({}));
    const placeLevelPreview = vi.fn(() => ({ preview: { lines: { elements: [] }, lapsingApprovals: { elements: [{ summary: "Mail to Ben" }] }, stoppingSchedules: { elements: [] } } }));
    renderAccount({ permissions: () => ({ profiles: { elements: [profile] } }), permissionProfile: () => ({ profile }), setPlaceLevel, placeLevelPreview } as StaticAgentConnectionsData);
    const mail = await waitFor(() => document.querySelector<HTMLElement>('[data-testid="agent-connection-capability-row"][data-capability="MAIL"]')!);
    fireEvent.click(within(mail).getByTestId("agent-connection-step-picker"));
    const options = await screen.findByTestId("agent-connection-step-options");
    fireEvent.click(within(options.querySelector<HTMLElement>('[data-step="READ"]')!).getByRole("button"));
    const lowering = await screen.findByTestId("agent-connection-lowering");
    await waitFor(() => expect(lowering.textContent).toContain("Mail to Ben"));
    expect(setPlaceLevel).not.toHaveBeenCalled();
    fireEvent.click(within(lowering).getByRole("button", { name: "Lower" }));
    await waitFor(() => expect(setPlaceLevel).toHaveBeenCalledWith({ connectionId: 12, placeKey: "owner", capability: "MAIL", level: "READ" }));
  });

  it("opens the notice of a refusal link with the fix that shares the capability with the team", async () => {
    renderAccount(
      {
        permissions: () => ({ profiles: { elements: [profile] } }),
        permissionProfile: () => ({ profile }),
        explainPermission: () => ({ explanation: { neededLevel: "SEND_WITH_APPROVAL", stoppingLimitKind: "RELEASE", placeLabel: "the shared space every admin reads", isViewerAbleToChange: true, waysOut: { elements: [{ kind: "RELEASE" }, { kind: "OWNER_REQUEST" }] } } }),
        permissionChanges: () => ({ changes: { elements: [] } }),
        // the team's name comes from the client's list of teams, never from the server's description of the space
        connectionChoice: () => ({ agentSpaces: { elements: [{ referenceId: 5, label: "Sales" }] } }),
      } as StaticAgentConnectionsData,
      "capability=MAIL&place=space-5&needed=SEND_WITH_APPROVAL",
    );
    const notice = within(await screen.findByTestId("agent-connection-why-notice"));
    expect(notice.getByText("Mail is not shared with Sales.")).toBeTruthy();
    expect(notice.getByRole("button", { name: "Share Mail with Sales …" })).toBeTruthy();
    expect(notice.getByText("Just this once:")).toBeTruthy();
  });

  it("dates the notice of a refusal link by the change's history time (the wire has no `created`)", async () => {
    renderAccount(
      {
        permissions: () => ({ profiles: { elements: [profile] } }),
        permissionProfile: () => ({ profile }),
        explainPermission: () => ({ explanation: { neededLevel: "WRITE_WITH_APPROVAL", stoppingLimitKind: "CONNECTION_LEVEL", effectiveLevel: "READ", placeLabel: "Nur ich", isViewerAbleToChange: true, waysOut: { elements: [{ kind: "RAISE_LEVEL", level: "WRITE_WITH_APPROVAL" }] } } }),
        permissionChanges: () => ({ changes: { elements: [{ id: 79, kind: "REFUSED", capability: "MAIL", toValue: "READ", neededValue: "WRITE_WITH_APPROVAL", changeHistory: { createdTime: "2026-12-10 12:51:24" } }] } }),
      } as StaticAgentConnectionsData,
      "capability=MAIL&place=owner&refusal=79",
    );
    const notice = await screen.findByTestId("agent-connection-why-notice");
    await waitFor(() => expect(notice.querySelector("time")?.getAttribute("dateTime")).toBe("2026-12-10T12:51:24.000Z"));
  });

  it("asks question 1 of a new account first: three answers, the starting values, nothing else yet", async () => {
    const fresh = { ...profile, purpose: null, isPurposeConfirmed: false };
    const setPurpose = vi.fn(() => ({}));
    const purposePreview = vi.fn(() => ({ preview: { lines: { elements: [{ lineKey: "LEVEL:MAIL:", field: "LEVEL", capability: "MAIL", fromValue: "READ", toValue: "SEND_WITH_APPROVAL", isRaise: true }] } } }));
    renderAccount({ permissions: () => ({ profiles: { elements: [fresh] } }), permissionProfile: () => ({ profile: fresh }), purposePreview, setPurpose } as StaticAgentConnectionsData);
    const setup = await screen.findByTestId("agent-connection-purpose-setup");
    expect(setup.querySelectorAll("[data-purpose]")).toHaveLength(3);
    expect(screen.queryByTestId("agent-connection-question-what")).toBeNull();
    fireEvent.click(setup.querySelector('[data-purpose="PERSONAL"]') as HTMLElement);
    await waitFor(() => expect(setup.textContent).toContain("Mail: Send with approval"));
    fireEvent.click(within(setup).getByRole("button", { name: "Take it like this" }));
    await waitFor(() => expect(setPurpose).toHaveBeenCalledWith({ connectionId: 12, purpose: "PERSONAL", acceptedLineKeys: ["LEVEL:MAIL:"] }));
  });
});

describe("the purpose", () => {
  it("takes over only the raises left ticked, and applies the lowerings anyway", async () => {
    const setPurpose = vi.fn(() => ({}));
    const purposePreview = vi.fn(() => ({
      preview: {
        agentConnectionId: 12,
        fromPurpose: null,
        toPurpose: "TEAM",
        lines: {
          elements: [
            { lineKey: "LEVEL:MAIL:", field: "LEVEL", capability: "MAIL", fromValue: "READ", toValue: "SEND_WITH_APPROVAL", isRaise: true, isOptional: true },
            { lineKey: "PLACE:FILES:5", field: "PLACE", capability: "FILES", agentSpaceId: 5, placeLabel: "Sales", fromValue: "OFF", toValue: "FOLLOWS_CONNECTION", isRaise: true, isOptional: true },
            { lineKey: "LEVEL:CALENDAR:", field: "LEVEL", capability: "CALENDAR", fromValue: "SEND_BY_RULE", toValue: "DRAFT", isRaise: false, isOptional: false },
          ],
        },
      },
    }));
    renderWith({ permissions: () => ({ profiles: { elements: [profile] } }), purposePreview, setPurpose }, <AgentConnectionPurposeDialog profile={{ ...profile, purpose: null, isPurposeConfirmed: false }} onClose={() => undefined} />);

    const dialog = await screen.findByTestId("agent-connection-purpose-dialog");
    fireEvent.click(dialog.querySelector('[data-purpose="TEAM"]') as HTMLElement);
    fireEvent.click(screen.getByRole("button", { name: "Continue" }));
    await waitFor(() => expect(dialog.querySelector('[data-line-key="PLACE:FILES:5"]')).toBeTruthy());
    expect(purposePreview).toHaveBeenCalledWith(expect.objectContaining({ connectionId: 12, purpose: "TEAM" }));

    fireEvent.click(within(dialog.querySelector('[data-line-key="PLACE:FILES:5"]') as HTMLElement).getByRole("checkbox"));
    const submit = screen.getAllByRole("button").find((button) => button.getAttribute("type") === "submit") as HTMLButtonElement;
    fireEvent.click(submit);
    await waitFor(() => expect(setPurpose).toHaveBeenCalledTimes(1));
    expect(setPurpose).toHaveBeenCalledWith(expect.objectContaining({ connectionId: 12, purpose: "TEAM", acceptedLineKeys: ["LEVEL:MAIL:"] }));
  });
});

describe("the history", () => {
  it("reverts an entry through its route after the confirmation, and offers no revert for a refused step", async () => {
    const revertPermissionChange = vi.fn(() => ({}));
    const confirm = vi.fn(() => Promise.resolve(true));
    renderWith(
      {
        permissions: () => ({ profiles: { elements: [profile] } }),
        permissionChanges: () => ({
          changes: {
            elements: [
              { id: 81, agentConnectionId: 12, kind: "LEVEL", capability: "MAIL", fromValue: "DRAFT", toValue: "SEND_WITH_APPROVAL", trigger: "ADMIN", changedByAccountId: 7, created: "2030-12-08 09:15:00" },
              { id: 82, agentConnectionId: 12, kind: "REFUSED", capability: "MAIL", agentSpaceId: 5, toValue: "OFF", neededValue: "SEND_WITH_APPROVAL", limitKind: "NOT_RELEASED", actingAccountId: 9, trigger: "AGENT", created: "2030-12-08 10:00:00" },
            ],
          },
          names: {
            elements: [
              { kind: "CONNECTION", referenceId: 12, label: "Work mail" },
              { kind: "ACCOUNT", referenceId: 7, label: "Anna" },
              { kind: "ACCOUNT", referenceId: 9, label: "Ben" },
              { kind: "AGENT_SPACE", referenceId: 5, label: "Sales" },
            ],
          },
        }),
        revertPermissionChange,
      },
      <AgentConnectionPermissionHistory connectionId={12} />,
      undefined,
      confirm,
    );

    await screen.findByTestId("agent-connection-permission-history");
    await waitFor(() => expect(screen.getAllByTestId("permission-change-revert")).toHaveLength(1));
    expect(document.querySelector('[data-change-id="82"]')?.textContent).toContain("Ben");
    fireEvent.click(screen.getByTestId("permission-change-revert"));
    await waitFor(() => expect(revertPermissionChange).toHaveBeenCalledWith({ permissionChangeId: 81 }));
    expect(confirm).toHaveBeenCalledTimes(1);
  });

  it("opens the explainer of a refused step with “Why?”", async () => {
    const navigate = vi.fn();
    renderWith(
      {
        permissions: () => ({ profiles: { elements: [profile] } }),
        permissionChanges: () => ({ changes: { elements: [{ id: 82, agentConnectionId: 12, kind: "REFUSED", capability: "MAIL", agentSpaceId: 5, toValue: "OFF", neededValue: "SEND_WITH_APPROVAL", limitKind: "NOT_RELEASED" }] } }),
      },
      <AgentConnectionPermissionHistory connectionId={null} />,
      navigate,
    );
    fireEvent.click(await screen.findByRole("button", { name: "Why?" }));
    expect(navigate).toHaveBeenCalledWith({ view: "profile", connectionId: 12, cell: { capability: "MAIL", placeKey: "space-5", neededLevel: "SEND_WITH_APPROVAL" } });
  });
});

describe("the list of accounts", () => {
  it("shows the accounts as tiles leading to their pages, never one still signing in, the disconnected ones closed", async () => {
    render(
      <TooltipProvider>
        <AgentConnectionsScreen
          accountId={7}
          texts={{ agentName: AGENT_NAME }}
          hrefs={buildAgentConnectionsHrefs("/agent/connections")}
          onNavigate={() => undefined}
          api={createStaticAgentConnectionsApi({
            list: () => ({
              connections: [
                { connectionId: 12, name: "Work mail", provider: "GOOGLE", ownership: "ACCOUNT_GRANTED", ownerAccountId: 7, visibility: "OWNER_ONLY", status: "CONNECTED", levels: "MAIL=SEND_WITH_APPROVAL (send with approval)" },
                { connectionId: 14, name: "Half way", provider: "GOOGLE", ownership: "ACCOUNT_GRANTED", ownerAccountId: 7, visibility: "OWNER_ONLY", status: "IN_PROGRESS", levels: "" },
                { connectionId: 15, name: "Gone", provider: "GOOGLE", ownership: "ACCOUNT_GRANTED", ownerAccountId: 7, visibility: "OWNER_ONLY", status: "REVOKED", levels: "MAIL=READ (read)" },
              ],
            }),
            permissions: () => ({ profiles: { elements: [profile] } }),
          })}
        />
      </TooltipProvider>,
    );
    const tiles = within(await screen.findByTestId("agent-connections-tiles"));
    expect(tiles.getByText("Work mail").closest("a")?.getAttribute("href")).toBe("/agent/connections/12");
    expect(screen.queryByText("Half way")).toBeNull();
    expect(within(screen.getByTestId("agent-connections-closed")).getByText("Gone")).toBeTruthy();
  });

  it("confirms the purposes of accounts from before in one step, without a level change", async () => {
    const confirmPurposes = vi.fn(() => ({ connections: [], connectableProviders: [], mayManageSystemConnections: false, shareableAgentSpaceIds: [] }));
    const old = { ...profile, isPurposeConfirmed: false };
    render(
      <TooltipProvider>
        <AgentConnectionsScreen
          accountId={7}
          texts={{ agentName: AGENT_NAME }}
          hrefs={buildAgentConnectionsHrefs("/agent/connections")}
          onNavigate={() => undefined}
          api={createStaticAgentConnectionsApi({ list: () => ({ connections: [...LIST_CONNECTIONS] }), permissions: () => ({ profiles: { elements: [old] } }), confirmPurposes })}
        />
      </TooltipProvider>,
    );
    const notice = within(await screen.findByTestId("agent-connection-purpose-confirm"));
    fireEvent.click(notice.getByRole("button", { name: "Confirm" }));
    await waitFor(() => expect(confirmPurposes).toHaveBeenCalledWith({ confirmations: [{ connectionId: 12, purpose: "PERSONAL" }] }));
  });
});
