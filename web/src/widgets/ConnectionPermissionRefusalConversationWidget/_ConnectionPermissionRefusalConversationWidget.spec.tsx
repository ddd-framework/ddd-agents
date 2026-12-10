// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { ConnectionPermissionRefusalConversationWidget } from "./ConnectionPermissionRefusalConversationWidget";
import { parseConnectionPermissionRefusalPayload } from "./connection-permission-refusal-payload";
import fixtures from "./connection-permission-refusal.preview-fixtures.json";

/**
 * The refusal shows the chain of the three limits and the connection for the agent; "Once through my own account"
 * only for the connection's owner (posting the owner's own message), "From <agent>'s account" for the person who
 * asked, "View the permission" through the app's navigation.
 */
describe("ConnectionPermissionRefusal widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const ownerPayload = JSON.stringify(fixtures.fixtures[0]!.payload);
  const colleaguePayload = JSON.stringify(fixtures.fixtures[1]!.payload);

  const renderRefusal = (payload: string, interactive = true) => {
    const sentMessages: string[] = [];
    render(
      <ConversationWidgetContext.Provider
        value={{
          ...defaultConversationWidgetCallbacks,
          conversationId: 7,
          sendMessageToChat: async (message: string) => {
            sentMessages.push(message);
            return true;
          },
        }}
      >
        <ConnectionPermissionRefusalConversationWidget payload={payload} interactive={interactive} messageId={10} />
      </ConversationWidgetContext.Provider>,
    );
    return { sentMessages };
  };

  it("shows the chain and, to the owner, the button that posts the owner's own request", async () => {
    setAgentsEnvironment({ viewerAccountId: 31, agentDisplayName: "Ava" });
    const { sentMessages } = renderRefusal(ownerPayload);
    expect(screen.getByTestId("connection-permission-refusal-widget-limit-RELEASE").getAttribute("data-stops")).toBe("true");
    expect(screen.getByTestId("connection-permission-refusal-widget-limit-CONNECTION_LEVEL").getAttribute("data-stops")).toBe("false");
    expect(screen.getByTestId("connection-permission-refusal-widget-agent-connection").textContent).toContain("Team-Postfach");
    expect(screen.getByTestId("connection-permission-refusal-widget-agent-account").textContent).toContain("Ava");
    await act(async () => {
      fireEvent.click(screen.getByTestId("connection-permission-refusal-widget-owner-request"));
    });
    expect(sentMessages).toEqual(["Yes, send it through my own account (connection 12), only this once."]);
    expect((screen.getByTestId("connection-permission-refusal-widget-owner-request") as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getByTestId("connection-permission-refusal-widget-sent")).toBeTruthy();
  });

  it("never shows the owner's button to anyone else", () => {
    setAgentsEnvironment({ viewerAccountId: 32 });
    renderRefusal(ownerPayload);
    expect(screen.queryByTestId("connection-permission-refusal-widget-owner-request")).toBeNull();
    expect(screen.queryByTestId("connection-permission-refusal-widget-agent-account")).toBeNull();
  });

  it("lets the colleague who asked send from the agent's account", async () => {
    setAgentsEnvironment({ viewerAccountId: 32 });
    const { sentMessages } = renderRefusal(colleaguePayload);
    expect(screen.queryByTestId("connection-permission-refusal-widget-owner-request")).toBeNull();
    await act(async () => {
      fireEvent.click(screen.getByTestId("connection-permission-refusal-widget-agent-account"));
    });
    expect(sentMessages).toEqual(['Send it from "Team-Postfach" (connection 40).']);
  });

  it("words a calendar entry neutrally: the owner's request and the agent's account never say send", async () => {
    const calendarOwnerPayload = JSON.stringify({ ...fixtures.fixtures[0]!.payload, capability: "CALENDAR", operation: "CREATE" });
    setAgentsEnvironment({ viewerAccountId: 31, agentDisplayName: "Ava" });
    const { sentMessages } = renderRefusal(calendarOwnerPayload);
    await act(async () => {
      fireEvent.click(screen.getByTestId("connection-permission-refusal-widget-owner-request"));
    });
    expect(sentMessages).toEqual(["Yes, do it through my own account (connection 12), only this once."]);
    cleanup();
    const calendarColleaguePayload = JSON.stringify({ ...fixtures.fixtures[1]!.payload, capability: "CALENDAR", operation: "CREATE" });
    setAgentsEnvironment({ viewerAccountId: 32 });
    const colleague = renderRefusal(calendarColleaguePayload);
    await act(async () => {
      fireEvent.click(screen.getByTestId("connection-permission-refusal-widget-agent-account"));
    });
    expect(colleague.sentMessages).toEqual(['Do it with "Team-Postfach" (connection 40).']);
    expect([...sentMessages, ...colleague.sentMessages].join(" ")).not.toMatch(/\bsen[dt]\b/i);
  });

  it("opens the permission through the app's navigation and shows no message buttons in a read-only transcript", () => {
    const openedLinks: string[] = [];
    setAgentsEnvironment({
      viewerAccountId: 31,
      onNavigate: (href) => {
        openedLinks.push(href);
        return true;
      },
    });
    renderRefusal(ownerPayload, false);
    expect((screen.getByTestId("connection-permission-refusal-widget-owner-request") as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(screen.getByTestId("connection-permission-refusal-widget-permission"));
    expect(openedLinks).toEqual(["https://admin.example.com/connections?profile=12&capability=MAIL&place=space-7"]);
  });

  it("shows the chat offer to the owner only", () => {
    const offerPayload = JSON.stringify({ ...fixtures.fixtures[0]!.payload, kind: "OWNER_REQUEST_OFFER" });
    setAgentsEnvironment({ viewerAccountId: 32 });
    renderRefusal(offerPayload);
    expect(screen.queryByTestId("connection-permission-refusal-widget")).toBeNull();
    cleanup();
    setAgentsEnvironment({ viewerAccountId: 31 });
    renderRefusal(offerPayload);
    expect(screen.getByTestId("connection-permission-refusal-widget-offer")).toBeTruthy();
  });

  it("parses the payload leniently", () => {
    expect(parseConnectionPermissionRefusalPayload("not json")).toBeNull();
    expect(parseConnectionPermissionRefusalPayload(JSON.stringify({ connectionId: 12 }))).toBeNull();
    const parsed = parseConnectionPermissionRefusalPayload(JSON.stringify({ connectionId: 12, capability: "MAIL", permissionLink: "javascript:x", limits: [{ kind: "X" }] }));
    expect(parsed?.permissionLink).toBeNull();
    expect(parsed?.limits).toEqual([]);
    expect(parsed?.offersOwnerRequest).toBe(false);
  });
});
