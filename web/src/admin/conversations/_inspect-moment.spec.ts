import { describeAgentInspectMomentRelative } from "./inspect-format";

const now = new Date(2026, 10, 29, 15, 0, 0).getTime();
const at = (day: number, hour: number, minute = 0, year = 2026, month = 10) => new Date(year, month, day, hour, minute).getTime();

describe("a moment relative to now", () => {
  it("says just now, minutes and hours on the same day, the clock time after six hours", () => {
    expect(describeAgentInspectMomentRelative(now - 20_000, now, "en", "just now")).toBe("just now");
    expect(describeAgentInspectMomentRelative(at(29, 14, 35), now, "en", "just now")).toBe("25 min. ago");
    expect(describeAgentInspectMomentRelative(at(29, 12, 0), now, "en", "just now")).toBe("3 hr. ago");
    expect(describeAgentInspectMomentRelative(at(29, 7, 5), now, "en-GB", "just now")).toBe("07:05");
  });

  it("says yesterday, a weekday within the week, a date beyond it", () => {
    expect(describeAgentInspectMomentRelative(at(28, 9, 0), now, "en", "just now")).toBe("yesterday");
    expect(describeAgentInspectMomentRelative(at(25, 9, 0), now, "en-GB", "just now")).toBe("Wed 09:00");
    expect(describeAgentInspectMomentRelative(at(10, 9, 0), now, "en-GB", "just now")).toBe("10/11");
    expect(describeAgentInspectMomentRelative(at(10, 9, 0, 2025), now, "en-GB", "just now")).toBe("10/11/25");
  });
});
