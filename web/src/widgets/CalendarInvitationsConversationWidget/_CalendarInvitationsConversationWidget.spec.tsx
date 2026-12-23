// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { CalendarInvitationsConversationWidget } from "./CalendarInvitationsConversationWidget";
import fixtures from "./calendar-invitations.preview-fixtures.json";

/**
 * The open invitations are rows with the owner's day and time, the place, who invites and a series' open dates; each
 * row offers Accept, Maybe and Decline, and a click posts the stored sentence as the owner's widget click; a refused
 * send keeps the row answerable; a replay offers nothing to click; foreign text stays plain text.
 */
describe("CalendarInvitations widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ useOwnerSettings: () => ({ dateLocale: "en-GB", timeZone: "Europe/Berlin" }) });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const renderInvitations = (payload: Record<string, unknown>, injectAnswer: boolean | undefined = true, interactive = true) => {
    const injectedSignals: string[] = [];
    render(
      <ConversationWidgetContext.Provider
        value={{
          ...defaultConversationWidgetCallbacks,
          conversationId: 7,
          injectSignal: async (signalText: string) => {
            injectedSignals.push(signalText);
            return injectAnswer as boolean;
          },
        }}
      >
        <CalendarInvitationsConversationWidget payload={JSON.stringify(payload)} interactive={interactive} messageId={10} />
      </ConversationWidgetContext.Provider>,
    );
    return { injectedSignals };
  };

  it("lists each invitation with its time, place, organizer and series, and posts the answer sentence of the clicked button", async () => {
    const { injectedSignals } = renderInvitations(fixtures.fixtures[0]!.payload);
    expect(screen.getByTestId("calendar-invitations-widget-invitation-0-title").textContent).toBe("Quarterly planning");
    expect(screen.getByTestId("calendar-invitations-widget-invitation-0-time").textContent).toBe("Thu 10 Dec · 10:00 – 11:30");
    expect(screen.getByTestId("calendar-invitations-widget-invitation-0-location").textContent).toBe("Room 4");
    expect(screen.getByTestId("calendar-invitations-widget-invitation-0-organizer").textContent).toBe("Invited by Sophie Martin");
    expect(screen.getByTestId("calendar-invitations-widget-invitation-1-organizer").textContent).toBe("Invited by max@example.org");
    expect(screen.getByTestId("calendar-invitations-widget-invitation-1-series").textContent).toBe("Series · 3 open dates");
    expect(screen.queryByTestId("calendar-invitations-widget-invitation-0-series")).toBeNull();
    expect(screen.getByTestId("calendar-invitations-widget-invitation-2-time").textContent).toBe("Fri 18 Dec");
    await act(async () => {
      fireEvent.click(screen.getByTestId("calendar-invitations-widget-invitation-1-tentative"));
    });
    expect(injectedSignals).toEqual(["User answered the invitation standup_20261214T080000Z with tentative on the CalendarInvitations widget."]);
    expect(screen.getByTestId("calendar-invitations-widget-invitation-1-answered").textContent).toBe("You answered maybe");
    expect(screen.queryByTestId("calendar-invitations-widget-invitation-1-accepted")).toBeNull();
    expect((screen.getByTestId("calendar-invitations-widget-invitation-0-accepted") as HTMLButtonElement).disabled).toBe(false);
    await act(async () => {
      fireEvent.click(screen.getByTestId("calendar-invitations-widget-invitation-0-declined"));
    });
    expect(injectedSignals[1]).toBe("User answered the invitation 7h2kq0 with declined on the CalendarInvitations widget.");
    expect(screen.getByTestId("calendar-invitations-widget-as-of")).toBeTruthy();
  });

  it("stays answerable when the chat refuses the send, and offers nothing in a replay", async () => {
    const { injectedSignals } = renderInvitations(fixtures.fixtures[0]!.payload, false);
    await act(async () => {
      fireEvent.click(screen.getByTestId("calendar-invitations-widget-invitation-2-accepted"));
    });
    expect(injectedSignals).toHaveLength(1);
    expect(screen.getByTestId("calendar-invitations-widget-problem")).toBeTruthy();
    expect((screen.getByTestId("calendar-invitations-widget-invitation-2-accepted") as HTMLButtonElement).disabled).toBe(false);
    cleanup();
    renderInvitations(fixtures.fixtures[0]!.payload, true, false);
    expect((screen.getByTestId("calendar-invitations-widget-invitation-0-accepted") as HTMLButtonElement).disabled).toBe(true);
  });

  it("shows a title written by others as plain text, never as markup", () => {
    const payload = structuredClone(fixtures.fixtures[0]!.payload) as Record<string, unknown> & { invitations: Array<Record<string, unknown>> };
    payload.invitations[0]!.title = "<b>Pay</b> %organizer% <U+202E>now";
    renderInvitations(payload);
    const title = screen.getByTestId("calendar-invitations-widget-invitation-0-title");
    expect(title.textContent).toBe("<b>Pay</b> %organizer% <U+202E>now");
    expect(title.querySelector("b")).toBeNull();
  });

  it("says when no invitation is open", () => {
    renderInvitations(fixtures.fixtures[1]!.payload);
    expect(screen.getByTestId("calendar-invitations-widget-empty")).toBeTruthy();
    expect(screen.getByTestId("calendar-invitations-widget-title").textContent).toBe("Open invitations");
  });

  it("asks the answer buttons in the context calendar-invitation (attend or not, never a call)", () => {
    setAgentsEnvironment({ ...getAgentsEnvironment(), texts: { translate: (key: string, replacements?: Record<string, string | number>, context?: string) => (context ? `${key}@${context}` : key) } });
    renderInvitations(fixtures.fixtures[0]!.payload);
    expect(screen.getByTestId("calendar-invitations-widget-invitation-0-accepted").textContent).toContain("Accept@calendar-invitation");
    expect(screen.getByTestId("calendar-invitations-widget-invitation-0-tentative").textContent).toContain("Maybe@calendar-invitation");
    expect(screen.getByTestId("calendar-invitations-widget-invitation-0-declined").textContent).toContain("Decline@calendar-invitation");
  });

});
