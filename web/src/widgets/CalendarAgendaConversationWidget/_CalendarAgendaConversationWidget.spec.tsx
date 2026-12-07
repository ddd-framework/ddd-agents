// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { type CanvasState, canvasInstanceIdForMessage } from "../../renderer/canvas/canvas-state";
import { CalendarAgendaCanvasBody } from "./CalendarAgendaCanvasBody";
import { CalendarAgendaConversationWidget } from "./CalendarAgendaConversationWidget";
import { CALENDAR_AGENDA_CANVAS_ID } from "./shared/calendar-agenda-canvas";
import { findOverlappingCalendarEvents } from "./shared/calendar-agenda-overlaps";
import { parseCalendarAgendaPayload } from "./shared/calendar-agenda-payload";
import { formatCalendarTimeRange, readCalendarDayKey, readSafeWebLink } from "../_shared/calendar/calendar-times";
import fixtures from "./calendar-agenda.preview-fixtures.json";

/**
 * The agenda groups the events by day in the owner's time zone, names the calendar only across several, shows the
 * owner's answer, links only to https through the host's onNavigate (else a new tab), opens a long agenda in the week-column canvas (a narrow viewport
 * keeps the folded list) and says when nothing is in the range.
 */
describe("CalendarAgenda widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ useOwnerSettings: () => ({ dateLocale: "en-GB", timeZone: "Europe/Berlin" }) });
  });
  afterEach(() => {
    vi.useRealTimers();
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const renderAgenda = (payload: Record<string, unknown>) => render(<CalendarAgendaConversationWidget payload={JSON.stringify(payload)} interactive messageId={10} />);

  it("groups the events by the owner's day and shows each event's facts", () => {
    renderAgenda(fixtures.fixtures[0]!.payload);
    expect(screen.getByTestId("calendar-agenda-widget-day-2026-12-09")).toBeTruthy();
    expect(screen.getByTestId("calendar-agenda-widget-day-2026-12-10").querySelectorAll("li")).toHaveLength(2);
    expect(screen.getByTestId("calendar-agenda-widget-day-2026-12-11")).toBeTruthy();
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-1-time").textContent).toBe("10:00 – 11:00");
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-1-title").textContent).toBe("Weekly sync");
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-1-location").textContent).toContain("Room 2");
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-2-calendar").textContent).toBe("Team");
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-2-response").textContent).toBe("Not answered yet");
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-4").getAttribute("data-faded")).toBe("true");
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-3-time").textContent).toBe("All day");
    const conferenceLink = screen.getByTestId("calendar-agenda-widget-event-ev-1-conference") as HTMLAnchorElement;
    expect([conferenceLink.href, conferenceLink.target, conferenceLink.rel]).toEqual(["https://meet.google.com/abc-defg-hij", "_blank", "noopener noreferrer"]);
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-1-open")).toBeTruthy();
    expect(screen.queryByTestId("calendar-agenda-widget-empty")).toBeNull();
    expect(screen.getByTestId("calendar-agenda-widget-as-of")).toBeTruthy();
  });

  it("heads the agenda with the owner's words and the dates, filters by calendar chip, and names the days without events", () => {
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(new Date("2026-12-01T10:00:00+01:00"));
    renderAgenda(fixtures.fixtures[0]!.payload);
    expect(screen.getByTestId("calendar-agenda-widget-title").textContent).toBe("This week · Mon 7 Dec – Sun 13 Dec");
    expect(screen.getByTestId("calendar-agenda-widget-calendar-count").textContent).toBe("2 calendars");
    // Mon 7 and Tue 8 have no events: one run; Sat 12 – Sun 13 follow the offsite's day
    expect(screen.getByTestId("calendar-agenda-widget-no-events-2026-12-07")).toBeTruthy();
    expect(screen.getByTestId("calendar-agenda-widget-day-2026-12-07").textContent).toContain("Tue 8 Dec");
    expect(screen.queryByTestId("calendar-agenda-widget-day-2026-12-08")).toBeNull();
    expect(screen.queryByTestId("calendar-agenda-widget-today")).toBeNull();
    cleanup();
    // today stands alone, marked: Mon 7 is today, Tue 8 its own run
    vi.setSystemTime(new Date("2026-12-07T10:00:00+01:00"));
    renderAgenda(fixtures.fixtures[0]!.payload);
    expect(screen.getByTestId("calendar-agenda-widget-day-2026-12-07").textContent).not.toContain("Tue 8 Dec");
    expect(screen.getByTestId("calendar-agenda-widget-today")).toBeTruthy();
    expect(screen.getByTestId("calendar-agenda-widget-no-events-2026-12-08")).toBeTruthy();
    vi.useRealTimers();
    // the Team chip hides the Team calendar's events in the browser only
    const teamChip = screen.getByTestId("calendar-agenda-widget-calendar-filter-1");
    expect(teamChip.getAttribute("aria-pressed")).toBe("true");
    fireEvent.click(teamChip);
    expect(teamChip.getAttribute("aria-pressed")).toBe("false");
    expect(screen.queryByTestId("calendar-agenda-widget-event-ev-2")).toBeNull();
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-1")).toBeTruthy();
    fireEvent.click(teamChip);
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-2")).toBeTruthy();
    cleanup();
    const untitled = { ...fixtures.fixtures[0]!.payload, title: undefined };
    renderAgenda(untitled);
    expect(screen.getByTestId("calendar-agenda-widget-title").textContent).toBe("Events Mon 7 Dec – Sun 13 Dec");
  });

  it("puts a calendar left out in a note of its own", () => {
    renderAgenda(fixtures.fixtures[3]!.payload);
    expect(screen.getByTestId("calendar-agenda-widget-omitted-not-released").textContent).toContain("“Lieferungen”");
  });

  it("shows foreign text as plain text and never a link of another scheme", () => {
    const payload = structuredClone(fixtures.fixtures[0]!.payload) as Record<string, unknown> & { events: Array<Record<string, unknown>> };
    payload.events[0]!.title = "<img src=x onerror=alert(1)> **bold**";
    payload.events[0]!.webLink = "javascript:alert(1)";
    renderAgenda(payload);
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-2-title").textContent).toBe("<img src=x onerror=alert(1)> **bold**");
    expect(screen.getByTestId("calendar-agenda-widget-event-ev-2").querySelector("img")).toBeNull();
    expect(screen.queryByTestId("calendar-agenda-widget-event-ev-2-open")).toBeNull();
    expect(readSafeWebLink("data:text/html,x")).toBeNull();
    expect(readSafeWebLink("http://calendar.example/event")).toBeNull();
    expect(readSafeWebLink(" https://calendar.example/event ")).toBe("https://calendar.example/event");
  });

  it("hands its links to the host's onNavigate, else opens them in a new tab", () => {
    const onNavigate = vi.fn(() => true);
    setAgentsEnvironment({ useOwnerSettings: () => ({ dateLocale: "en-GB", timeZone: "Europe/Berlin" }), onNavigate });
    renderAgenda(fixtures.fixtures[0]!.payload as Record<string, unknown>);
    const conferenceLink = screen.getByTestId("calendar-agenda-widget-event-ev-1-conference");
    const openLink = screen.getByTestId("calendar-agenda-widget-event-ev-1-open");
    expect(conferenceLink.getAttribute("target")).toBe("_blank");
    expect(conferenceLink.getAttribute("rel")).toBe("noopener noreferrer");
    expect(fireEvent.click(conferenceLink)).toBe(false);
    expect(fireEvent.click(openLink)).toBe(false);
    expect(onNavigate).toHaveBeenCalledWith("https://meet.google.com/abc-defg-hij", expect.any(MouseEvent));
    expect(onNavigate).toHaveBeenCalledWith("https://www.google.com/calendar/event?eid=ZXYtMQ", expect.any(MouseEvent));
  });

  it("names no calendar for a single one and says when the range is empty", () => {
    renderAgenda(fixtures.fixtures[1]!.payload);
    expect(screen.getByTestId("calendar-agenda-widget-empty")).toBeTruthy();
    cleanup();
    const payload = structuredClone(fixtures.fixtures[0]!.payload) as Record<string, unknown> & { calendars: unknown[] };
    payload.calendars = payload.calendars.slice(0, 1);
    renderAgenda(payload);
    expect(screen.queryByTestId("calendar-agenda-widget-event-ev-1-calendar")).toBeNull();
  });

  const buildLongAgenda = () => {
    const events = Array.from({ length: 15 }, (_, index) => ({
      eventId: `ev-${index}`,
      calendarId: index === 14 ? "team@group.calendar.google.com" : "primary",
      title: `Event ${index}`,
      startsAt: `2026-12-${String(8 + Math.floor(index / 5)).padStart(2, "0")}T0${index % 5}:00:00+00:00`,
      endsAt: `2026-12-${String(8 + Math.floor(index / 5)).padStart(2, "0")}T0${index % 5}:30:00+00:00`,
      isAllDay: false,
      attendeeCount: 0,
      webLink: index === 0 ? "https://calendar.google.com/event?eid=ev0" : undefined,
    }));
    return { ...fixtures.fixtures[0]!.payload, events, hasMore: true };
  };

  it("opens more than 12 events in the agenda canvas through the canvas launcher", () => {
    renderAgenda(buildLongAgenda());
    expect(screen.queryByTestId("calendar-agenda-widget-event-ev-0")).toBeNull();
    const launcher = screen.getByTestId("calendar-agenda-widget");
    expect(launcher.textContent).toContain("This week · Mon 7 Dec – Sun 13 Dec");
    expect(launcher.textContent).toContain("15 events in 2 calendars");
    expect(screen.getByTestId("calendar-agenda-widget-open-canvas")).toBeTruthy();
  });

  it("keeps the folded list with 'Open in canvas' on a narrow viewport", () => {
    const widthBefore = window.innerWidth;
    window.innerWidth = 390;
    try {
      renderAgenda(buildLongAgenda());
      expect(screen.queryByTestId("calendar-agenda-widget-event-ev-12")).toBeNull();
      expect(screen.getByTestId("calendar-agenda-widget-has-more")).toBeTruthy();
      expect(screen.getByText("Open in canvas")).toBeTruthy();
      fireEvent.click(screen.getByTestId("calendar-agenda-widget-show-all"));
      expect(screen.getByTestId("calendar-agenda-widget-event-ev-14")).toBeTruthy();
    } finally {
      window.innerWidth = widthBefore;
    }
  });

  it("shows the agenda in week columns in the canvas, re-read from the anchor message", () => {
    const agenda = buildLongAgenda();
    const canvas: CanvasState = {
      canvasId: CALENDAR_AGENDA_CANVAS_ID,
      instanceId: canvasInstanceIdForMessage(CALENDAR_AGENDA_CANVAS_ID, 10),
      anchor: { kind: "message", messageId: 10 },
      origin: "widgetClick",
      mountGeneration: 1,
    };
    const anchorMessageMarkdown = `Fifteen events:\n\n\`\`\`widget\n${JSON.stringify({ type: "CalendarAgenda", ...agenda })}\n\`\`\`\n`;
    render(<CalendarAgendaCanvasBody canvas={canvas} anchorMessageMarkdown={anchorMessageMarkdown} />);
    const testId = "calendar-agenda-widget-canvas";
    expect(screen.getByTestId(`${testId}-title`).textContent).toBe("This week · Mon 7 Dec – Sun 13 Dec");
    expect(screen.getByTestId(`${testId}-week-2026-12-07`).querySelectorAll("li[data-testid^='calendar-agenda-widget-canvas-day-']")).toHaveLength(7);
    expect(screen.getByTestId(`${testId}-day-2026-12-08`).querySelectorAll("li[data-testid^='calendar-agenda-widget-canvas-event-']")).toHaveLength(5);
    expect(screen.getByTestId(`${testId}-day-2026-12-07`).getAttribute("data-empty")).toBe("true");
    expect(screen.getByTestId(`${testId}-event-ev-0`).textContent).toBe("01:00Event 0");
    expect(screen.getByTestId(`${testId}-event-ev-0-open`).getAttribute("href")).toBe("https://calendar.google.com/event?eid=ev0");
    expect(screen.getByTestId(`${testId}-event-ev-0-open`).getAttribute("rel")).toBe("noopener noreferrer");
    expect(screen.getByTestId(`${testId}-has-more`)).toBeTruthy();
    cleanup();
    const { container } = render(<CalendarAgendaCanvasBody canvas={canvas} anchorMessageMarkdown="No widget here." />);
    expect(container.innerHTML).toBe("");
  });

  it("marks the later of two overlapping events and names the calendar left out", () => {
    const boardFixture = fixtures.fixtures.find((fixture) => fixture.name === "overlap-and-partly-released");
    if (!boardFixture) throw new Error("fixture missing");
    renderAgenda(boardFixture.payload);
    expect(screen.getByTestId("calendar-agenda-widget-event-bk-2-overlap")).toBeInTheDocument();
    expect(screen.queryByTestId("calendar-agenda-widget-event-an-2-overlap")).toBeNull();
    expect(screen.queryByTestId("calendar-agenda-widget-event-an-3-overlap")).toBeNull();
    expect(screen.getByTestId("calendar-agenda-widget-omitted-not-released")).toHaveTextContent("The calendar “Lieferungen” is not released for this space and is missing here.");
    expect(screen.queryByTestId("calendar-agenda-widget-omitted-busy-only")).toBeNull();
  });

  it("finds overlaps from the times alone: back to back, all-day, cancelled and declined events never overlap", () => {
    const event = (eventId: string, startsAt: string, endsAt: string, extra: Record<string, unknown> = {}) => ({
      eventId,
      calendarId: "primary",
      title: eventId,
      startsAt,
      endsAt,
      isAllDay: false,
      location: null,
      attendeeCount: 0,
      selfResponseStatus: null,
      conferenceLink: null,
      webLink: null,
      status: null,
      ...extra,
    });
    const overlapping = findOverlappingCalendarEvents([
      event("long", "2026-12-08T08:00:00+00:00", "2026-12-08T12:00:00+00:00"),
      event("inside", "2026-12-08T09:00:00+00:00", "2026-12-08T09:30:00+00:00"),
      event("after-inside", "2026-12-08T10:00:00+00:00", "2026-12-08T10:30:00+00:00"),
      event("back-to-back", "2026-12-08T12:00:00+00:00", "2026-12-08T13:00:00+00:00"),
      event("cancelled", "2026-12-08T12:30:00+00:00", "2026-12-08T13:30:00+00:00", { status: "cancelled" }),
      event("declined", "2026-12-08T12:30:00+00:00", "2026-12-08T13:30:00+00:00", { selfResponseStatus: "declined" }),
      event("all-day", "2026-12-08", "2026-12-09", { isAllDay: true }),
    ]);
    expect([...overlapping].sort()).toEqual(["primary:after-inside", "primary:inside"]);
  });

  it("names the calendars with busy times only in their own sentence", () => {
    const parsed = parseCalendarAgendaPayload(
      JSON.stringify({
        events: [],
        omittedCalendars: [
          { name: "Holidays", reason: "NO_EVENT_ACCESS" },
          { name: "Board", reason: "NO_EVENT_ACCESS" },
          { name: "", reason: "NOT_RELEASED" },
          { name: "Other", reason: "SOMETHING" },
        ],
      }),
    );
    expect(parsed?.omittedCalendars).toEqual([
      { name: "Holidays", reason: "NO_EVENT_ACCESS" },
      { name: "Board", reason: "NO_EVENT_ACCESS" },
    ]);
    renderAgenda({ events: [], omittedCalendars: [{ name: "Holidays", reason: "NO_EVENT_ACCESS" }, { name: "Board", reason: "NO_EVENT_ACCESS" }] });
    expect(screen.getByTestId("calendar-agenda-widget-omitted-busy-only")).toHaveTextContent("“Holidays”, “Board”");
  });

  it("reads times in the owner's zone and all-day ends as exclusive", () => {
    const format = { locale: "en-GB", timeZone: "America/New_York" };
    expect(readCalendarDayKey("2026-12-10T03:00:00+00:00", format)).toBe("2026-12-09");
    expect(readCalendarDayKey("2026-12-11", format)).toBe("2026-12-11");
    expect(formatCalendarTimeRange("2026-12-11", "2026-12-12", true, format)).toBe("Fri 11 Dec");
    expect(formatCalendarTimeRange("2026-12-11", "2026-12-13", true, format)).toBe("Fri 11 Dec – Sat 12 Dec");
    expect(parseCalendarAgendaPayload("not json")).toBeNull();
  });
});
