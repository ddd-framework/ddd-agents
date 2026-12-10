// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import {
  type AgentsConnectionPermissionTarget,
  type AgentsEnvironment,
  getAgentsEnvironment,
  setAgentsEnvironment,
} from "../../provider/environment";
import { ExtendConnectionPermissionConversationWidget } from "./ExtendConnectionPermissionConversationWidget";
import { parseExtendConnectionPermissionPayload } from "./extend-connection-permission-payload";

/** The button opens the app's connection settings with the needed permission; without the hook nothing renders. */
describe("ExtendConnectionPermission widget", () => {
  let environmentBefore: AgentsEnvironment;
  let openedTargets: AgentsConnectionPermissionTarget[];

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    openedTargets = [];
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const payload = JSON.stringify({ reason: "Sending needs a higher level.", connectionId: 3, capability: "MAIL", level: "SEND_WITH_APPROVAL" });
  const ladderPayload = JSON.stringify({ connectionId: 3, capability: "MAIL", level: "SEND_WITH_APPROVAL", currentLevel: "DRAFT", connectionName: "Anna (Google)" });

  it("opens the connection's permissions with the capability and level", () => {
    setAgentsEnvironment({ openConnectionPermissions: (target) => openedTargets.push(target) });
    render(<ExtendConnectionPermissionConversationWidget payload={payload} interactive />);
    fireEvent.click(screen.getByTestId("extend-connection-permission-widget-button"));
    expect(openedTargets).toEqual([{ connectionId: 3, capability: "MAIL", level: "SEND_WITH_APPROVAL" }]);
  });

  it("renders nothing when the app cannot open the permissions", () => {
    setAgentsEnvironment({});
    render(<ExtendConnectionPermissionConversationWidget payload={payload} interactive />);
    expect(screen.queryByTestId("extend-connection-permission-widget")).toBeNull();
  });

  it("draws the ladder with the level now and the level needed, and opens the permissions", () => {
    setAgentsEnvironment({ openConnectionPermissions: (target) => openedTargets.push(target) });
    const ladderPayload = JSON.stringify({ connectionId: 3, capability: "MAIL", level: "SEND_WITH_APPROVAL", currentLevel: "DRAFT", connectionName: "Anna (Google)", isAllowedByApplication: true });
    render(<ExtendConnectionPermissionConversationWidget payload={ladderPayload} interactive />);
    expect(screen.getByTestId("extend-connection-permission-widget-ladder-DRAFT").getAttribute("data-state")).toBe("granted");
    expect(screen.getByTestId("extend-connection-permission-widget-ladder-DELETE_WITH_APPROVAL").getAttribute("data-state")).toBe("open");
    expect(screen.getByTestId("extend-connection-permission-widget-ladder-SEND_WITH_APPROVAL").getAttribute("data-state")).toBe("needed");
    fireEvent.click(screen.getByTestId("extend-connection-permission-widget-button"));
    expect(openedTargets).toEqual([{ connectionId: 3, capability: "MAIL", level: "SEND_WITH_APPROVAL" }]);
  });

  it("states a level the application does not offer, without a button and without the hook", () => {
    setAgentsEnvironment({});
    const notOfferedPayload = JSON.stringify({ connectionId: 3, capability: "MAIL", level: "SEND_BY_RULE", currentLevel: "SEND_WITH_APPROVAL", isAllowedByApplication: false });
    render(<ExtendConnectionPermissionConversationWidget payload={notOfferedPayload} interactive />);
    expect(screen.getByTestId("extend-connection-permission-widget-not-offered")).toBeTruthy();
    expect(screen.queryByTestId("extend-connection-permission-widget-button")).toBeNull();
  });

  it("names the agent as the one suggesting the step in the simple form, in the proposal colour", () => {
    setAgentsEnvironment({ openConnectionPermissions: () => undefined, agentDisplayName: "Ada" });
    render(<ExtendConnectionPermissionConversationWidget payload={payload} interactive />);
    const eyebrow = screen.getByTestId("extend-connection-permission-widget-eyebrow");
    expect(eyebrow.textContent).toBe("Ada suggests");
    expect(eyebrow.getAttribute("style")).toContain("var(--agents-proposal-eyebrow-color, var(--agents-fg-light))");
  });

  it("names the agent as the one suggesting the step in the ladder form", () => {
    setAgentsEnvironment({ agentDisplayName: "Ada" });
    render(<ExtendConnectionPermissionConversationWidget payload={ladderPayload} interactive />);
    expect(screen.getByTestId("extend-connection-permission-widget-eyebrow").textContent).toBe("Ada suggests");
  });

  it("falls back to a neutral line when the app names no agent", () => {
    setAgentsEnvironment({ openConnectionPermissions: () => undefined });
    render(<ExtendConnectionPermissionConversationWidget payload={payload} interactive />);
    expect(screen.getByTestId("extend-connection-permission-widget-eyebrow").textContent).toBe("Suggested by the agent");
    cleanup();
    render(<ExtendConnectionPermissionConversationWidget payload={ladderPayload} interactive />);
    expect(screen.getByTestId("extend-connection-permission-widget-eyebrow").textContent).toBe("Suggested by the agent");
  });

  it("hides the line in both forms when the app switches it off", () => {
    setAgentsEnvironment({ openConnectionPermissions: () => undefined, agentDisplayName: "Ada", showsProposalEyebrow: false });
    render(<ExtendConnectionPermissionConversationWidget payload={payload} interactive />);
    expect(screen.getByTestId("extend-connection-permission-widget-button")).toBeTruthy();
    expect(screen.queryByTestId("extend-connection-permission-widget-eyebrow")).toBeNull();
    cleanup();
    render(<ExtendConnectionPermissionConversationWidget payload={ladderPayload} interactive />);
    expect(screen.getByTestId("extend-connection-permission-widget-ladder")).toBeTruthy();
    expect(screen.queryByTestId("extend-connection-permission-widget-eyebrow")).toBeNull();
  });

  it("parses the payload leniently and refuses incomplete blocks", () => {
    expect(parseExtendConnectionPermissionPayload("{")).toBeNull();
    expect(parseExtendConnectionPermissionPayload(JSON.stringify({ connectionId: 0, capability: "MAIL", level: "READ" }))).toBeNull();
    expect(parseExtendConnectionPermissionPayload(JSON.stringify({ connectionId: 3, capability: "", level: "READ" }))).toBeNull();
    expect(parseExtendConnectionPermissionPayload(JSON.stringify({ connectionId: "7", capability: "FILES", level: "WRITE" }))).toEqual({
      target: { connectionId: 7, capability: "FILES", level: "WRITE" },
      reason: null,
      currentLevel: null,
      connectionName: null,
      isAllowedByApplication: null,
    });
  });
});
