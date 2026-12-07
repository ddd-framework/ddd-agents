// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationConnectionStatus } from "../../contract/conversation";
import { type AgentsEnvironment, type AgentsConnectionReconnectTarget, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { ConnectionStatusConversationWidget } from "./ConnectionStatusConversationWidget";
import { parseConnectionStatusPayload } from "./shared/connection-status-payload";

/**
 * The widget reads the named connections live, offers "Reconnect" and "Settings" to their owner as the status allows,
 * and after a reconnect it started reads again and, once connected, tells the agent (blocked-step form only). The
 * overview lists the connections with one Settings in its head.
 */
describe("ConnectionStatus widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const expiredMailbox: ConversationConnectionStatus = {
    connectionId: 12,
    name: "Anna (Google)",
    provider: "GOOGLE",
    externalAddress: "anna@example.com",
    status: "EXPIRED",
    visibility: "OWNER_ONLY",
    isDefault: true,
    isAgentOwned: false,
    mayManage: true,
    levels: [
      { capability: "MAIL", level: "DRAFT", ceiling: "SEND_WITH_APPROVAL" },
      { capability: "CALENDAR", level: "READ", ceiling: "WRITE_WITH_APPROVAL" },
    ],
    lowerLevelNote: null,
    lastErrorText: null,
    lastErrorAt: null,
    lastUsedAt: null,
  };

  const buildClient = (connections: ConversationConnectionStatus[]) =>
    createInMemoryAgentsConversationClient({
      conversations: [
        {
          conversation: {
            id: 7,
            agentSpaceKey: 3,
            runState: "IDLE",
            agentTurnOwedAt: null,
            title: "Mail",
            titleManuallyEdited: false,
            summary: null,
            created: null,
            updated: null,
            purposeName: null,
            initiatorType: null,
            scheduleId: null,
            entryPointKey: null,
            progressSteps: [],
          },
          messages: [],
          connections,
        },
      ],
    });

  const renderStatus = (client: ReturnType<typeof buildClient> | null, payload: Record<string, unknown>) => {
    const injectedSignals: string[] = [];
    const widget = (
      <ConversationWidgetContext.Provider
        value={{ ...defaultConversationWidgetCallbacks, conversationId: 7, injectSignal: (signalText: string) => void injectedSignals.push(signalText) }}
      >
        <ConnectionStatusConversationWidget payload={JSON.stringify(payload)} interactive messageId={10} />
      </ConversationWidgetContext.Provider>
    );
    render(client === null ? widget : <AgentsConversationClientProvider client={client}>{widget}</AgentsConversationClientProvider>);
    return { injectedSignals };
  };

  it("reconnects, reads again and tells the agent once it is connected", async () => {
    let mailboxStatus = "EXPIRED";
    const client = buildClient([expiredMailbox]);
    // the app's reconnect changes the server's state: the live read answers the new status
    client.getConversationConnections = async () => [{ ...expiredMailbox, status: mailboxStatus }];
    const reconnectTargets: AgentsConnectionReconnectTarget[] = [];
    setAgentsEnvironment({
      reconnectConnection: async (target) => {
        reconnectTargets.push(target);
        mailboxStatus = "CONNECTED";
        return true;
      },
      openConnectionSettings: () => {},
    });
    const { injectedSignals } = renderStatus(client, { connectionIds: [12], reason: "EXPIRED", capability: "MAIL" });
    await screen.findByTestId("connection-status-widget-connection-12-reconnect");
    expect(screen.getByTestId("connection-status-widget-connection-12-settings")).toBeTruthy();
    await act(async () => {
      fireEvent.click(screen.getByTestId("connection-status-widget-connection-12-reconnect"));
    });
    await waitFor(() => expect(screen.getByTestId("connection-status-widget-connection-12-reconnected")).toBeTruthy());
    expect(reconnectTargets).toEqual([{ connectionId: 12, provider: "GOOGLE", status: "EXPIRED" }]);
    expect(injectedSignals).toEqual(["User reconnected the connection 12 on the ConnectionStatus widget."]);
    expect(screen.queryByTestId("connection-status-widget-connection-12-reconnect")).toBeNull();
    expect(screen.queryByTestId("connection-status-widget-connection-12-settings")).toBeNull();
    expect(screen.queryByTestId("connection-status-widget-connection-12-state")).toBeNull();
    expect(screen.getByTestId("connection-status-widget-connection-12-reconnected").textContent).toMatch(/^Reconnected at \d{1,2}:\d{2}(\s?[AP]M)?\. The assistant continues\.$/);
  });

  it("heads a blocked connection with its name over the address and the status chip, then why", async () => {
    setAgentsEnvironment({ reconnectConnection: () => true, openConnectionSettings: () => {}, agentDisplayName: "Ada" });
    renderStatus(buildClient([expiredMailbox]), { connectionIds: [12], reason: "EXPIRED", capability: "MAIL" });
    await screen.findByTestId("connection-status-widget-connection-12-reconnect");
    expect(screen.queryByTestId("connection-status-widget-title")).toBeNull();
    expect(screen.getByTestId("connection-status-widget-connection-12-name").textContent).toBe("Anna (Google)");
    expect(screen.getByTestId("connection-status-widget-connection-12-address").textContent).toBe("anna@example.com");
    expect(screen.getByTestId("connection-status-widget-connection-12-status").textContent).toBe("Expired");
    expect(screen.getByTestId("connection-status-widget-connection-12-state").textContent).toContain("Until you reconnect, Ada cannot read or write");
    const buttonTestIds = Array.from(screen.getByTestId("connection-status-widget-connection-12").querySelectorAll("button")).map((button) =>
      button.getAttribute("data-testid"),
    );
    expect(buttonTestIds).toEqual(["connection-status-widget-connection-12-reconnect", "connection-status-widget-connection-12-settings"]);
  });

  it.each([
    ["PAUSED", false, true],
    ["ERROR", false, true],
    ["GRANT_REVOKED", true, false],
    ["REVOKED", true, false],
  ])("offers for %s the reconnect %s and the settings %s", async (connectionStatus, offersReconnect, offersSettings) => {
    setAgentsEnvironment({ reconnectConnection: () => true, openConnectionSettings: () => {} });
    renderStatus(buildClient([{ ...expiredMailbox, status: connectionStatus }]), { connectionIds: [12], reason: connectionStatus, capability: "MAIL" });
    await screen.findByTestId("connection-status-widget-connection-12-state");
    expect(screen.queryByTestId("connection-status-widget-connection-12-reconnect") !== null).toBe(offersReconnect);
    expect(screen.queryByTestId("connection-status-widget-connection-12-settings") !== null).toBe(offersSettings);
  });

  it("shows the overview with levels and no buttons for a connection the viewer does not manage", async () => {
    setAgentsEnvironment({ reconnectConnection: () => true, openConnectionSettings: () => {} });
    renderStatus(buildClient([{ ...expiredMailbox, mayManage: false, status: "CONNECTED" }]), { connectionIds: [12] });
    await screen.findByTestId("connection-status-widget-connection-12-levels-MAIL");
    expect(screen.getByTestId("connection-status-widget-title")).toBeTruthy();
    expect(screen.queryByTestId("connection-status-widget-connection-12-reconnect")).toBeNull();
    expect(screen.queryByTestId("connection-status-widget-connection-12-settings")).toBeNull();
    expect(screen.queryByTestId("connection-status-widget-settings")).toBeNull();
  });

  it("lists the overview rows with chips, visibility and a line per capability, one Settings and the footnote", async () => {
    const openedSettings: number[] = [];
    setAgentsEnvironment({ reconnectConnection: () => true, openConnectionSettings: (connectionId) => void openedSettings.push(connectionId) });
    const sharedCalendar: ConversationConnectionStatus = {
      ...expiredMailbox,
      connectionId: 15,
      name: "Team (Google)",
      externalAddress: "team@example.com",
      status: "CONNECTED",
      visibility: "AGENT_SPACE",
      isDefault: false,
      mayManage: false,
      levels: [{ capability: "CALENDAR", level: "READ", ceiling: "WRITE_WITH_APPROVAL" }],
      lowerLevelNote: "CALENDAR is WRITE_WITH_APPROVAL in the connection settings but READ here.",
    };
    renderStatus(buildClient([{ ...expiredMailbox, status: "CONNECTED" }, sharedCalendar]), { connectionIds: [12, 15] });
    await screen.findByTestId("connection-status-widget-connection-12-levels-MAIL");
    expect(screen.getByTestId("connection-status-widget-connection-12-default")).toBeTruthy();
    expect(screen.queryByTestId("connection-status-widget-connection-15-default")).toBeNull();
    expect(screen.getByTestId("connection-status-widget-connection-12-visibility").textContent).toBe("anna@example.com · only for you");
    expect(screen.getByTestId("connection-status-widget-connection-15-visibility").textContent).toBe("team@example.com · for the whole space");
    expect(screen.getByTestId("connection-status-widget-connection-12-levels-MAIL").textContent).toBe("Mail: Drafts");
    expect(screen.queryByTestId("connection-status-widget-connection-12-settings")).toBeNull();
    expect(screen.getByTestId("connection-status-widget-footnote-15").textContent).toBe("Team (Google) is read-only in this conversation.");
    expect(screen.queryByTestId("connection-status-widget-footnote-12")).toBeNull();
    fireEvent.click(screen.getByTestId("connection-status-widget-settings"));
    expect(openedSettings).toEqual([12]);
  });

  it("names a grant revoked at the provider and offers the reconnect", async () => {
    setAgentsEnvironment({ reconnectConnection: () => true, openConnectionSettings: () => {} });
    renderStatus(buildClient([{ ...expiredMailbox, status: "GRANT_REVOKED" }]), { connectionIds: [12], reason: "GRANT_REVOKED", capability: "MAIL" });
    await screen.findByTestId("connection-status-widget-connection-12-reconnect");
    expect(screen.getByTestId("connection-status-widget-connection-12-state").textContent).toContain("Google ended access, for example after a password change.");
    expect(screen.getByTestId("connection-status-widget-connection-12").getAttribute("data-status")).toBe("GRANT_REVOKED");
    expect(parseConnectionStatusPayload(JSON.stringify({ connectionIds: [12], reason: "GRANT_REVOKED" }))?.reason).toBe("GRANT_REVOKED");
  });

  it("says the state cannot be read without the client read", () => {
    setAgentsEnvironment({});
    renderStatus(null, { connectionIds: [12], reason: "PAUSED", capability: "CALENDAR" });
    expect(screen.getByTestId("connection-status-widget-unavailable")).toBeTruthy();
  });

  it("parses leniently and refuses a block without a connection", () => {
    expect(parseConnectionStatusPayload(JSON.stringify({ connectionIds: [] }))).toBeNull();
    expect(parseConnectionStatusPayload(JSON.stringify({ connectionIds: ["4", 4, 0], reason: "UNKNOWN", capability: "MAIL" }))).toEqual({
      connectionIds: [4],
      reason: null,
      capability: null,
    });
  });
});
