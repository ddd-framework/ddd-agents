// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { CalendarFreeSlotsConversationWidget } from "./CalendarFreeSlotsConversationWidget";
import fixtures from "./calendar-free-slots.preview-fixtures.json";

/**
 * The free slots are pills with the owner's day and time, the recommended one outlined; a pick posts the stored
 * sentence as the owner's widget click, fills the picked pill and fades the others; a refused send keeps the slots usable; a replay or an empty range offers nothing to pick.
 */
describe("CalendarFreeSlots widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ useOwnerSettings: () => ({ dateLocale: "en-GB", timeZone: "Europe/Berlin" }) });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const renderFreeSlots = (payload: Record<string, unknown>, injectAnswer: boolean | undefined = true, interactive = true) => {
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
        <CalendarFreeSlotsConversationWidget payload={JSON.stringify(payload)} interactive={interactive} messageId={10} />
      </ConversationWidgetContext.Provider>,
    );
    return { injectedSignals };
  };

  it("shows the slots with their day, the recommended one outlined, and posts the pick sentence of the picked slot", async () => {
    const payload = structuredClone(fixtures.fixtures[0]!.payload) as Record<string, unknown> & { slots: Array<Record<string, unknown>> };
    payload.slots[0]!.isRecommended = true;
    const { injectedSignals } = renderFreeSlots(payload);
    expect(screen.getByTestId("calendar-free-slots-widget-slot-1").textContent).toBe("Tue 8 Dec · 12:00 – 13:00");
    expect(screen.getByTestId("calendar-free-slots-widget-slot-0").getAttribute("data-recommended")).toBe("true");
    expect(screen.getByTestId("calendar-free-slots-widget-slot-1").getAttribute("data-recommended")).toBeNull();
    expect(screen.getByTestId("calendar-free-slots-widget-calendars").textContent).toBe("Calendars checked: Anna, sophie@example.com");
    await act(async () => {
      fireEvent.click(screen.getByTestId("calendar-free-slots-widget-slot-1-button"));
    });
    expect(injectedSignals).toEqual(["User picked the free slot 2026-12-08T12:00:00+01:00 on the CalendarFreeSlots widget."]);
    expect(screen.getByTestId("calendar-free-slots-widget-picked").textContent).toBe("You picked Tue 8 Dec · 12:00 – 13:00.");
    expect((screen.getByTestId("calendar-free-slots-widget-slot-0-button") as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getByTestId("calendar-free-slots-widget-slot-0").getAttribute("data-faded")).toBe("true");
    expect(screen.getByTestId("calendar-free-slots-widget-slot-1").getAttribute("data-picked")).toBe("true");
    expect(screen.getByTestId("calendar-free-slots-widget-as-of")).toBeTruthy();
  });

  it("stays usable when the chat refuses the send, and offers nothing in a replay", async () => {
    const { injectedSignals } = renderFreeSlots(fixtures.fixtures[0]!.payload, false);
    await act(async () => {
      fireEvent.click(screen.getByTestId("calendar-free-slots-widget-slot-2-button"));
    });
    expect(injectedSignals).toHaveLength(1);
    expect(screen.getByTestId("calendar-free-slots-widget-problem")).toBeTruthy();
    expect((screen.getByTestId("calendar-free-slots-widget-slot-2-button") as HTMLButtonElement).disabled).toBe(false);
    cleanup();
    renderFreeSlots(fixtures.fixtures[0]!.payload, true, false);
    expect((screen.getByTestId("calendar-free-slots-widget-slot-0-button") as HTMLButtonElement).disabled).toBe(true);
  });

  it("draws the day timeline: the owner's busy times apart from the colleague's, the slots outlined, the pick filled", async () => {
    renderFreeSlots(fixtures.fixtures[0]!.payload);
    const timelineTestId = "calendar-free-slots-widget-timeline";
    expect(screen.getByTestId(`${timelineTestId}-day-2026-12-09`)).toBeTruthy();
    const ownBusy = screen.getByTestId(`${timelineTestId}-day-2026-12-08-busy-0`);
    expect([ownBusy.style.left, ownBusy.style.width, ownBusy.getAttribute("data-own")]).toEqual(["10%", "30%", "true"]);
    expect(screen.getByTestId(`${timelineTestId}-day-2026-12-08-busy-1`).getAttribute("data-own")).toBe("false");
    expect(screen.getByTestId(`${timelineTestId}-day-2026-12-09-busy-0`).style.width).toBe("100%");
    const slotSegment = screen.getByTestId(`${timelineTestId}-slot-3`);
    expect([slotSegment.style.left, slotSegment.style.width]).toEqual(["85%", "10%"]);
    expect(screen.getByTestId(`${timelineTestId}-legend`).textContent).toBe("You are busysophie@example.com is busyFree for everyone");
    await act(async () => {
      fireEvent.click(screen.getByTestId("calendar-free-slots-widget-slot-1-button"));
    });
    expect(screen.getByTestId(`${timelineTestId}-slot-1`).getAttribute("data-picked")).toBe("true");
    expect(screen.getByTestId(`${timelineTestId}-slot-0`).getAttribute("data-picked")).toBe("false");
  });

  it("names a calendar whose free/busy could not be read", () => {
    renderFreeSlots(fixtures.fixtures[2]!.payload);
    expect(screen.getByTestId("calendar-free-slots-widget-unreadable").textContent).toBe(
      "Not readable here: sophie@example.com. The free times consider only the other calendars.",
    );
    expect(screen.getByTestId("calendar-free-slots-widget-timeline-legend").textContent).toBe("BusyFree");
  });

  it("says when no slot of the length is free", () => {
    renderFreeSlots(fixtures.fixtures[1]!.payload);
    expect(screen.getByTestId("calendar-free-slots-widget-empty")).toBeTruthy();
    expect(screen.getByTestId("calendar-free-slots-widget-title").textContent).toBe("Free times of 120 minutes");
  });
});
