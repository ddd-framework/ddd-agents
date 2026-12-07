import { describe, expect, it } from "vitest";
import { parseCalendarFreeSlotsPayload } from "./calendar-free-slots-payload";
import { buildCalendarFreeSlotsTimeline } from "./calendar-free-slots-timeline";

/** The timeline places busy times and slots by the owner's clock inside the day window, day by day. */
describe("the free slots timeline", () => {
  const format = { locale: "en-GB", timeZone: "Europe/Berlin" };
  const buildTimeline = (fields: Record<string, unknown>) => {
    const freeSlots = parseCalendarFreeSlotsPayload(JSON.stringify({ dayStartTime: "08:00", dayEndTime: "18:00", ...fields }));
    if (freeSlots === null) throw new Error("the block does not decode");
    return buildCalendarFreeSlotsTimeline(freeSlots, format);
  };

  it("draws every weekday of the range and a weekend day only when something lies on it", () => {
    const timeline = buildTimeline({ fromTime: "2026-12-11T23:00:00+00:00", toTime: "2026-12-15T23:00:00+00:00" });
    expect(timeline.days.map((day) => day.dayKey)).toEqual(["2026-12-14", "2026-12-15"]);
    const withSaturday = buildTimeline({
      fromTime: "2026-12-11T23:00:00+00:00",
      toTime: "2026-12-13T23:00:00+00:00",
      slots: [{ startsAt: "2026-12-12T10:00:00+01:00", endsAt: "2026-12-12T11:00:00+01:00" }],
    });
    expect(withSaturday.days.map((day) => day.dayKey)).toEqual(["2026-12-12"]);
  });

  it("clips a busy time to the window and splits one over midnight across its days", () => {
    const timeline = buildTimeline({
      fromTime: "2026-12-07T23:00:00+00:00",
      toTime: "2026-12-09T23:00:00+00:00",
      busyPeriods: [
        { startsAt: "2026-12-08T07:00:00+01:00", endsAt: "2026-12-08T09:00:00+01:00" },
        { startsAt: "2026-12-08T17:00:00+01:00", endsAt: "2026-12-09T09:00:00+01:00", isOwn: false },
      ],
    });
    expect(timeline.days[0]!.busy).toEqual([
      { startPercent: 0, widthPercent: 10, isOwn: true },
      { startPercent: 90, widthPercent: 10, isOwn: false },
    ]);
    expect(timeline.days[1]!.busy).toEqual([{ startPercent: 0, widthPercent: 10, isOwn: false }]);
    expect(timeline.ticks.map((tick) => tick.hour)).toEqual([8, 10, 12, 14, 16, 18]);
  });

  it("falls back to the default window and to the days of the slots without a range", () => {
    const timeline = buildTimeline({
      dayStartTime: "nonsense",
      slots: [{ startsAt: "2026-12-10T13:00:00+01:00", endsAt: "2026-12-10T14:00:00+01:00" }],
    });
    expect([timeline.windowStartMinutes, timeline.windowEndMinutes]).toEqual([480, 1080]);
    expect(timeline.days).toEqual([{ dayKey: "2026-12-10", busy: [], slots: [{ startPercent: 50, widthPercent: 10, slotIndex: 0 }] }]);
  });
});
