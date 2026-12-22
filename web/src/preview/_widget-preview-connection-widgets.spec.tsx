// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../provider/environment";
import { installWidgetPreviewAppHooks } from "./widget-preview-app-hooks";
import { WidgetPreview } from "./WidgetPreviewHost";
import { findWidgetPreviewFixture, findWidgetPreviewFixtures } from "./widget-preview-fixtures";
import { createWidgetPreviewReadiness } from "./widget-preview-readiness";

/**
 * The connection widgets have preview fixtures, and the two that need an app hook (`ContinueInPersonalSpace`,
 * `ExtendConnectionPermission`) render in the preview: the preview's stand-in logs the click instead of an app opening
 * a space or its settings. A hook the app set stays the app's.
 */
describe("the connection widgets in the preview", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({});
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  it.each([
    "CalendarAgenda",
    "CalendarEventProposal",
    "CalendarFreeSlots",
    "CalendarInvitations",
    "ContactCard",
    "ContactChangeProposal",
    "ContactsList",
    "ContinueInPersonalSpace",
    "ExtendConnectionPermission",
    "MailDraftPreview",
    "MailMessages",
    "MailThread",
  ])("%s has preview fixtures", (wireName) => {
    expect(findWidgetPreviewFixtures(wireName).length).toBeGreaterThan(0);
  });

  it("renders ContinueInPersonalSpace and logs the click as an app action", () => {
    const fixture = findWidgetPreviewFixture("ContinueInPersonalSpace", "default");
    expect(fixture).toBeDefined();
    if (!fixture) return;
    render(
      <WidgetPreview
        bootstrap={{ widgetName: "ContinueInPersonalSpace", fixtureName: "default", mode: "interactive" }}
        fixture={fixture}
        readiness={createWidgetPreviewReadiness("data")}
        hasHydrationError={() => false}
      />,
    );
    act(() => {
      fireEvent.click(screen.getByTestId("continue-in-personal-space-widget-button"));
    });
    expect(screen.getByTestId("widget-preview-composer-log").textContent).toContain(
      "app: start in personal space: Was steht heute in meinem Postfach?",
    );
  });

  it("serves a fixture's stored step: the drive trash shows its Run button and runs in memory", async () => {
    const fixture = findWidgetPreviewFixture("OwnerStepConfirmation", "drive-trash");
    expect(fixture?.stepConfirmation).toBeDefined();
    if (!fixture) return;
    render(
      <WidgetPreview
        bootstrap={{ widgetName: "OwnerStepConfirmation", fixtureName: "drive-trash", mode: "interactive" }}
        fixture={fixture}
        readiness={createWidgetPreviewReadiness("data")}
        hasHydrationError={() => false}
      />,
    );
    const runButton = await screen.findByTestId("owner-step-confirmation-widget-run");
    expect(runButton.textContent).toContain("Move to the trash");
    await act(async () => {
      fireEvent.click(runButton);
    });
    expect(await screen.findByTestId("owner-step-confirmation-widget-status")).toBeInTheDocument();
    expect(screen.queryByTestId("owner-step-confirmation-widget-run")).toBeNull();
  });

  it("serves the stored step of a bound proposal: the contact update shows Run and Discard", async () => {
    const fixture = findWidgetPreviewFixture("ContactChangeProposal", "update");
    if (!fixture) throw new Error("fixture missing");
    render(
      <WidgetPreview
        bootstrap={{ widgetName: "ContactChangeProposal", fixtureName: "update", mode: "interactive" }}
        fixture={fixture}
        readiness={createWidgetPreviewReadiness("data")}
        hasHydrationError={() => false}
      />,
    );
    expect(await screen.findByTestId("contact-change-proposal-widget-run")).toBeInTheDocument();
    expect(screen.getByTestId("contact-change-proposal-widget-discard")).toBeInTheDocument();
  });

  it("serves a fixture's connections: ConnectionStatus shows a revoked grant with its own state line", async () => {
    const fixture = findWidgetPreviewFixture("ConnectionStatus", "grant-revoked");
    if (!fixture) throw new Error("fixture missing");
    render(
      <WidgetPreview
        bootstrap={{ widgetName: "ConnectionStatus", fixtureName: "grant-revoked", mode: "interactive" }}
        fixture={fixture}
        readiness={createWidgetPreviewReadiness("data")}
        hasHydrationError={() => false}
      />,
    );
    const stateLine = await screen.findByTestId("connection-status-widget-connection-12-state");
    expect(stateLine.textContent).toContain("Google ended access");
  });

  it("keeps a hook the app set", () => {
    const openedTargets: unknown[] = [];
    const appOpenConnectionPermissions: NonNullable<AgentsEnvironment["openConnectionPermissions"]> = (target) => {
      openedTargets.push(target);
    };
    setAgentsEnvironment({ openConnectionPermissions: appOpenConnectionPermissions });
    installWidgetPreviewAppHooks(() => {});
    expect(getAgentsEnvironment().openConnectionPermissions).toBe(appOpenConnectionPermissions);
    expect(getAgentsEnvironment().startConversationInPersonalSpace).toBeDefined();
  });
});
