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
import { AgentConnectionPermissionProfileView } from "./AgentConnectionPermissionProfileView";
import { AgentConnectionsPanel } from "../AgentConnectionsPanel";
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

describe("the permission profile", () => {
  it("shows what the connection is for, the places, the three limits and the matrix with the owner's per-request path", async () => {
    renderWith({ permissions: () => ({ profiles: { elements: [profile] } }), permissionProfile: () => ({ profile }) }, <AgentConnectionPermissionProfileView connectionId={12} cell={null} />);

    const view = await screen.findByTestId("agent-connection-permission-profile");
    expect(screen.getByTestId("permission-profile-sentence").textContent).toBe("Mail: Send with approval. Only for you.");
    expect(screen.getByTestId("permission-rule-strip").querySelectorAll("li")).toHaveLength(4);
    const matrix = screen.getByTestId("permission-matrix");
    expect(within(matrix).getAllByRole("columnheader").map((header) => header.textContent)).toEqual(expect.arrayContaining([expect.stringContaining("Only me"), expect.stringContaining("Sales")]));
    expect(within(matrix).getByTestId("cell-owner-request").textContent).toContain("on your request");
    expect(screen.getByTestId("agent-connection-owner-request")).toBeTruthy();
    // the host's agent name, never a fixed one
    expect(view.textContent).toContain(AGENT_NAME);
  });

  it("opens the explainer of the linked cell: the three limits, the one that stops, and the ways out", async () => {
    const explainPermission = vi.fn(() => ({
      explanation: {
        agentConnectionId: 12,
        connectionLabel: "Work mail",
        capability: "MAIL",
        placeKey: "space-5",
        placeLabel: "Sales",
        neededLevel: "SEND_WITH_APPROVAL",
        effectiveLevel: "OFF",
        stoppingLimitKind: "RELEASE",
        limits: {
          elements: [
            { kind: "CONNECTION_LEVEL", level: "SEND_WITH_APPROVAL", isEnough: true },
            { kind: "RELEASE", level: "OFF", isEnough: false, reasonKind: "NOT_RELEASED" },
            { kind: "APPLICATION_CEILING", level: "SEND_BY_RULE", isEnough: true },
          ],
        },
        isViewerAbleToChange: true,
        changeableByLabel: "Anna",
        waysOut: { elements: [{ kind: "RELEASE_HERE", level: "SEND_WITH_APPROVAL" }, { kind: "OWNER_REQUEST" }] },
      },
    }));
    renderWith(
      { permissions: () => ({ profiles: { elements: [profile] } }), permissionProfile: () => ({ profile }), explainPermission },
      <AgentConnectionPermissionProfileView connectionId={12} cell={{ capability: "MAIL", placeKey: "space-5", neededLevel: "SEND_WITH_APPROVAL" }} />,
    );

    const explainer = await screen.findByTestId("agent-connection-permission-explainer");
    expect(explainPermission).toHaveBeenCalledWith(expect.objectContaining({ connectionId: 12, capability: "MAIL", placeKey: "space-5", neededLevel: "SEND_WITH_APPROVAL" }));
    expect([...explainer.querySelectorAll("[data-limit-kind]")].map((limit) => limit.getAttribute("data-limit-kind"))).toEqual(["CONNECTION_LEVEL", "RELEASE", "APPLICATION_CEILING"]);
    expect([...explainer.querySelectorAll("[data-stops]")].map((limit) => limit.getAttribute("data-limit-kind"))).toEqual(["RELEASE"]);
    expect([...explainer.querySelectorAll("[data-way-out]")].map((wayOut) => wayOut.getAttribute("data-way-out"))).toEqual(["RELEASE_HERE", "OWNER_REQUEST"]);
  });

  it("adds a space from “Where the agent may use it” through the panel's sharing dialog, only where the person may change it", async () => {
    const addSpace = vi.fn();
    renderWith({ permissions: () => ({ profiles: { elements: [profile] } }), permissionProfile: () => ({ profile }) }, <AgentConnectionPermissionProfileView connectionId={12} cell={null} />, undefined, undefined, addSpace);

    fireEvent.click(await screen.findByTestId("permission-profile-add-space"));
    expect(addSpace).toHaveBeenCalledWith(12);
  });

  it("offers no “Add space” where the panel has no sharing dialog", async () => {
    renderWith({ permissions: () => ({ profiles: { elements: [profile] } }), permissionProfile: () => ({ profile }) }, <AgentConnectionPermissionProfileView connectionId={12} cell={null} />);

    await screen.findByTestId("agent-connection-permission-profile");
    expect(screen.queryByTestId("permission-profile-add-space")).toBeNull();
  });

  it("opens the cell's editor from the link of a direct message card (“View in the admin”), and drops the link's cell", async () => {
    const navigate = vi.fn();
    renderWith(
      { permissions: () => ({ profiles: { elements: [profile] } }), permissionProfile: () => ({ profile }) },
      <AgentConnectionPermissionProfileView connectionId={12} cell={{ capability: "MAIL", placeKey: "space-5", neededLevel: null, opensEditor: true }} />,
      navigate,
    );

    expect(await screen.findByTestId("agent-connection-cell-editor")).toBeTruthy();
    expect(navigate).toHaveBeenCalledWith({ view: "profile", connectionId: 12, cell: null });
  });

  it("opens the linked editor once under a navigation that is a new object on every render, and never the explainer", async () => {
    let renders = 0;
    const LiveProfile = () => {
      const [cell, setCell] = useState<AgentConnectionPermissionsLocation["cell"] | null>({ capability: "MAIL", placeKey: "space-5", neededLevel: null, opensEditor: true });
      renders++;
      return (
        <PermissionsNavigationProvider navigation={{ location: null, navigate: (location) => setCell(location?.cell ?? null) }}>
          <AgentConnectionPermissionProfileView connectionId={12} cell={cell} />
        </PermissionsNavigationProvider>
      );
    };
    renderWith({ permissions: () => ({ profiles: { elements: [profile] } }), permissionProfile: () => ({ profile }) }, <LiveProfile />);

    expect(await screen.findByTestId("agent-connection-cell-editor")).toBeTruthy();
    const rendersAfterOpening = renders;
    await new Promise((resolve) => setTimeout(resolve, 50));
    expect(renders).toBe(rendersAfterOpening);
    expect(screen.queryByText("Why may Ava not do this here?")).toBeNull();
  });

  it("keeps the explainer for a person who may not change the linked cell", async () => {
    const navigate = vi.fn();
    const readOnlyProfile: AgentConnectionPermissionProfile = { ...profile, mayChange: false };
    renderWith(
      { permissions: () => ({ profiles: { elements: [readOnlyProfile] } }), permissionProfile: () => ({ profile: readOnlyProfile }) },
      <AgentConnectionPermissionProfileView connectionId={12} cell={{ capability: "MAIL", placeKey: "space-5", neededLevel: null, opensEditor: true }} />,
      navigate,
    );

    await screen.findByTestId("agent-connection-permission-profile");
    expect(screen.queryByTestId("agent-connection-cell-editor")).toBeNull();
    expect(navigate).not.toHaveBeenCalled();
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

describe("the list with the permissions", () => {
  it("groups the tiles by purpose, shows each one's purpose and opens its profile in place of the list", async () => {
    const onPermissionsLocationChange = vi.fn();
    const unsorted: AgentConnectionPermissionProfile = { ...profile, agentConnectionId: 13, label: "Old mail", purpose: null, isPurposeConfirmed: false };
    render(
      <TooltipProvider>
        <AgentConnectionsPanel
          accountId={7}
          texts={{ agentName: AGENT_NAME }}
          onPermissionsLocationChange={onPermissionsLocationChange}
          api={createStaticAgentConnectionsApi({
            list: () => ({
              connections: [
                { connectionId: 12, name: "Work mail", provider: "GOOGLE", ownership: "ACCOUNT_GRANTED", ownerAccountId: 7, visibility: "OWNER_ONLY", status: "CONNECTED", levels: "MAIL=SEND_WITH_APPROVAL (send with approval)" },
                { connectionId: 13, name: "Old mail", provider: "GOOGLE", ownership: "ACCOUNT_GRANTED", ownerAccountId: 7, visibility: "OWNER_ONLY", status: "CONNECTED", levels: "MAIL=READ (read)" },
              ],
            }),
            permissions: () => ({ profiles: { elements: [profile, unsorted] } }),
            permissionProfile: () => ({ profile }),
          })}
        />
      </TooltipProvider>,
    );

    const grouped = await screen.findByTestId("agent-connections-grouped");
    expect([...grouped.querySelectorAll("[data-permission-group]")].map((heading) => heading.getAttribute("data-permission-group"))).toEqual(["UNSORTED", "PERSONAL"]);
    expect(screen.getAllByTestId("agent-connection-card-permissions")).toHaveLength(2);
    fireEvent.click(within(document.querySelector('[data-connection-id="12"]') as HTMLElement).getByTestId("agent-connection-open-profile"));
    expect(onPermissionsLocationChange).toHaveBeenCalledWith({ view: "profile", connectionId: 12, cell: null });
    expect(await screen.findByTestId("agent-connection-permission-profile")).toBeTruthy();
    expect(screen.queryByTestId("agent-connections-grouped")).toBeNull();
  });
});
