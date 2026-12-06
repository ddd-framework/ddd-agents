import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { AgentConnectionSharingDialog } from "./AgentConnectionSharingDialog";
import { createStaticAgentConnectionsApi, type StaticAgentConnectionsData } from "./agent-connections-api";
import { AgentConnectionsProvider } from "./agent-connections-context";
import type { AgentConnectionDriveRootsResponse, AgentConnectionSummary } from "./agent-connections-types";

const ownConnection: AgentConnectionSummary = {
  connectionId: 1,
  name: "Mail & Calendar",
  provider: "GOOGLE",
  ownership: "ACCOUNT_GRANTED",
  ownerAccountId: 7,
  visibility: "OWNER_ONLY",
  status: "CONNECTED",
  levels: "MAIL=DRAFT (draft); CALENDAR=READ (read); CONTACTS=OFF (off); FILES=READ (read)",
};

const driveRoots = (): AgentConnectionDriveRootsResponse => ({
  driveRoots: {
    elements: [
      { id: 31, agentConnectionId: 1, itemId: "drive-a", itemName: "Marketing", rootKind: "SHARED_DRIVE", releaseWay: "PERSON_ROOT", status: "ACTIVE" },
      { id: 32, agentConnectionId: 1, itemId: "folder-b", itemName: "Projects", rootKind: "FOLDER", releaseWay: "PERSON_ROOT", status: "ACTIVE", restrictedToAgentSpaces: true },
    ],
  },
});

const renderDialog = (data: StaticAgentConnectionsData) =>
  render(
    <TooltipProvider>
      <AgentConnectionsProvider
        api={createStaticAgentConnectionsApi(data)}
        writesAllowed
        viewer={{ accountId: 7, mayManageSystemConnections: false }}
        sharedAgentSpaceId={5}
        oauth={null}
        surface="test"
      >
        <AgentConnectionSharingDialog connection={ownConnection} onClose={() => undefined} />
      </AgentConnectionsProvider>
    </TooltipProvider>,
  );

describe("AgentConnectionSharingDialog", () => {
  it("shares nothing until the person ticks what the space gets, then only that, and names the folders that go along", async () => {
    const updateSettings = vi.fn(() => undefined);
    renderDialog({ updateSettings, driveRoots });
    fireEvent.click(screen.getAllByRole("radio").find((radio) => radio.getAttribute("aria-checked") === "false") ?? screen.getAllByRole("radio")[1]!);

    const capabilities = screen.getByTestId("agent-connection-share-capabilities");
    const checkboxes = capabilities.querySelectorAll('[role="checkbox"]');
    expect([...checkboxes].map((checkbox) => checkbox.getAttribute("aria-checked"))).toEqual(["false", "false", "false"]);
    expect(capabilities.textContent).not.toContain("Contacts");
    expect((screen.getByRole("button", { name: "Save" }) as HTMLButtonElement).disabled).toBe(true);

    fireEvent.click(checkboxes[2]!);
    await waitFor(() => expect(screen.getByTestId("agent-connection-share-following-roots").textContent).toBe("Folders that go along: Marketing. Folders released to single spaces keep their own releases."));
    fireEvent.click(screen.getByRole("button", { name: "Save" }));
    await waitFor(() => expect(updateSettings).toHaveBeenCalledWith({ connectionId: 1, visibility: "AGENT_SPACE", targetAgentSpaceId: 5, sharedCapabilities: ["FILES"] }));
  });
});
