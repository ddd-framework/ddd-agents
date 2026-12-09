import { staticMutationHook, staticQueryHook } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { type AgentConnectionsApi, createStaticAgentConnectionsApi } from "../agent-connections-api";
import { AgentConnectionsProvider } from "../agent-connections-context";
import type { AgentConnectionSummary } from "../agent-connections-types";
import { AgentConnectionMailSignatureDrawer } from "./AgentConnectionMailSignatureDrawer";
import { type AgentConnectionMailSignaturesResponse, buildAgentConnectionMailSignaturesRequests } from "./agent-connection-mail-signatures";

const connection: AgentConnectionSummary = {
  connectionId: 6,
  name: "Max · Mail",
  provider: "GOOGLE",
  ownership: "ACCOUNT_GRANTED",
  ownerAccountId: 7,
  visibility: "OWNER_ONLY",
  status: "CONNECTED",
  externalAddress: "max@example.org",
  levels: "MAIL=SEND (send)",
};

const answer = (): AgentConnectionMailSignaturesResponse => ({
  connectionId: 6,
  provider: "GOOGLE",
  mailSignatures: [
    {
      address: "max@example.org",
      isPrimary: true,
      source: "MANAGED",
      isAutoAppendEnabled: true,
      currentVersionId: 12,
      versions: {
        elements: [
          { id: 11, versionNumber: 1, text: "Max B.", origin: "READ_FROM_PROVIDER" },
          { id: 12, versionNumber: 2, html: "<b>Max Beispiel</b>", text: "Max Beispiel\nRadbonus", origin: "DERIVED_FROM_SENT_MAILS", evidence: { mailsRead: 3, mailsCarryingIt: 2 } },
        ],
      },
      canSetAtProvider: false,
      needsProviderSignaturePermission: true,
      hasProviderSignatures: true,
    },
  ],
});

const renderDrawer = (api: AgentConnectionsApi, onGrantSignaturePermission?: () => void) =>
  render(
    <TooltipProvider>
      <AgentConnectionsProvider api={api} writesAllowed viewer={{ accountId: 7, mayManageSystemConnections: false }} sharedAgentSpaceId={null} oauth={null} surface="test">
        <AgentConnectionMailSignatureDrawer connection={connection} onClose={() => undefined} onGrantSignaturePermission={onGrantSignaturePermission} />
      </AgentConnectionsProvider>
    </TooltipProvider>,
  );

describe("AgentConnectionMailSignatureDrawer", () => {
  it("shows the current signature light, dark and as text with its facts, the permission hint and the versions", async () => {
    const grant = vi.fn();
    const updateSettings = vi.fn(() => answer());
    renderDrawer(
      {
        ...createStaticAgentConnectionsApi({}),
        useAgentConnectionMailSignaturesQuery: staticQueryHook(() => answer()),
        useUpdateAgentConnectionMailSignatureSettingsMutation: staticMutationHook(updateSettings),
      },
      grant,
    );
    const previews = await screen.findByTestId("agent-connection-mail-signature-previews");
    expect(previews.querySelectorAll("iframe")).toHaveLength(2);
    expect(previews.querySelector("iframe")?.getAttribute("sandbox")).toBe("");
    expect(screen.getByTestId("agent-connection-mail-signature-text").textContent).toBe("-- \nMax Beispiel\nRadbonus");
    expect(screen.getByTestId("agent-connection-mail-signature-facts").textContent).toContain("2 of 3 mails");
    fireEvent.click(screen.getByRole("button", { name: "Grant permission" }));
    expect(grant).toHaveBeenCalled();
    expect(screen.getByTestId("agent-connection-mail-signature-versions").querySelectorAll("li")).toHaveLength(2);
    fireEvent.click(screen.getByRole("switch"));
    await waitFor(() => expect(updateSettings).toHaveBeenCalledWith({ connectionId: 6, address: "max@example.org", isAutoAppendEnabled: false }));
  });

  it("offers the agent's draft only when the host binds it, and closes after handing over", async () => {
    const draft = vi.fn();
    const close = vi.fn();
    const api = { ...createStaticAgentConnectionsApi({}), useAgentConnectionMailSignaturesQuery: staticQueryHook(() => answer()) };
    const { unmount } = renderDrawer(api);
    await screen.findByTestId("agent-connection-mail-signature-previews");
    expect(screen.queryByRole("button", { name: "Let the agent design it" })).toBeNull();
    unmount();
    render(
      <TooltipProvider>
        <AgentConnectionsProvider api={api} writesAllowed viewer={{ accountId: 7, mayManageSystemConnections: false }} sharedAgentSpaceId={null} oauth={null} surface="test">
          <AgentConnectionMailSignatureDrawer connection={connection} onClose={close} onAskAgentToDesign={draft} />
        </AgentConnectionsProvider>
      </TooltipProvider>,
    );
    fireEvent.click(await screen.findByRole("button", { name: "Let the agent design it" }));
    expect(draft).toHaveBeenCalledWith(6, "max@example.org");
    expect(close).toHaveBeenCalled();
  });

  it("compares an older version with the current one", async () => {
    renderDrawer({ ...createStaticAgentConnectionsApi({}), useAgentConnectionMailSignaturesQuery: staticQueryHook(() => answer()) });
    fireEvent.click(await screen.findByRole("button", { name: "Compare" }));
    expect(screen.getByTestId("agent-connection-mail-signature-compare").textContent).toContain("Max B.");
  });

  it("builds the routes under the connection", () => {
    const requests = buildAgentConnectionMailSignaturesRequests("/api/admin/agent-connections/");
    expect(requests.mailSignatures({ connectionId: 6, syncWithProvider: false }).url).toBe("/api/admin/agent-connections/connections/6/mailSignatures?syncWithProvider=false");
    expect(requests.revertMailSignature({ connectionId: 6, address: "a@b", versionNumber: 1 })).toEqual({
      url: "/api/admin/agent-connections/connections/6/mailSignatures/revert",
      method: "POST",
      body: { address: "a@b", versionNumber: 1 },
    });
  });
});
