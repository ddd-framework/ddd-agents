import { describe, expect, it } from "vitest";
import { adminPeriodBucketKeyOf, adminPeriodBucketKeys, countAdminPeriodDays, isAdminPeriodDay, mondayOfAdminPeriodDay, precedingAdminPeriod, resolveAdminPeriod } from "./admin-period";

describe("admin period", () => {
  it("accepts only real calendar days", () => {
    expect(isAdminPeriodDay("2026-11-28")).toBe(true);
    expect(isAdminPeriodDay("2026-02-30")).toBe(false);
    expect(isAdminPeriodDay("28.11.2026")).toBe(false);
    expect(isAdminPeriodDay("")).toBe(false);
    expect(isAdminPeriodDay(null)).toBe(false);
  });

  it("counts the days of a period with both ends, and none for a period out of order", () => {
    expect(countAdminPeriodDays("2026-11-28", "2026-11-28")).toBe(1);
    expect(countAdminPeriodDays("2026-10-30", "2026-11-28")).toBe(30);
    expect(countAdminPeriodDays("2026-11-28", "2026-11-27")).toBe(0);
    expect(countAdminPeriodDays("", "2026-11-27")).toBe(0);
  });

  it("ends a preset today and falls back to the default for an unknown preset", () => {
    expect(resolveAdminPeriod({ preset: "7d" }, "30d", "2026-11-28")).toEqual({ preset: "7d", from: "2026-11-22", to: "2026-11-28", dayCount: 7 });
    expect(resolveAdminPeriod({}, "30d", "2026-11-28")).toEqual({ preset: "30d", from: "2026-10-30", to: "2026-11-28", dayCount: 30 });
    expect(resolveAdminPeriod({ preset: "lastYear" }, "14d", "2026-11-28")).toEqual({ preset: "14d", from: "2026-11-15", to: "2026-11-28", dayCount: 14 });
  });

  it("takes the typed days of a custom period, and the default when they are missing, out of order or too long", () => {
    expect(resolveAdminPeriod({ preset: "custom", from: "2026-11-01", to: "2026-11-10" }, "30d", "2026-11-28")).toEqual({ preset: "custom", from: "2026-11-01", to: "2026-11-10", dayCount: 10 });
    expect(resolveAdminPeriod({ preset: "custom", from: "2026-11-10", to: "2026-11-01" }, "7d", "2026-11-28").preset).toBe("7d");
    expect(resolveAdminPeriod({ preset: "custom", from: "2026-11-10" }, "7d", "2026-11-28").preset).toBe("7d");
    expect(resolveAdminPeriod({ preset: "custom", from: "2024-01-01", to: "2026-11-01" }, "7d", "2026-11-28").preset).toBe("7d");
  });

  it("names the period of the same length before a period", () => {
    expect(precedingAdminPeriod({ from: "2026-11-22", dayCount: 7 })).toEqual({ from: "2026-11-15", to: "2026-11-21" });
    expect(precedingAdminPeriod({ from: "2026-03-01", dayCount: 1 })).toEqual({ from: "2026-02-28", to: "2026-02-28" });
  });

  it("finds the Monday of a day's ISO week", () => {
    expect(mondayOfAdminPeriodDay("2026-11-28")).toBe("2026-11-23"); // a Saturday
    expect(mondayOfAdminPeriodDay("2026-11-23")).toBe("2026-11-23");
    expect(mondayOfAdminPeriodDay("2026-11-29")).toBe("2026-11-23"); // a Sunday closes its week
    expect(mondayOfAdminPeriodDay("2027-01-01")).toBe("2026-12-28"); // across a year
    expect(mondayOfAdminPeriodDay("nope")).toBe("");
  });

  it("lists every day of a period as a bucket", () => {
    expect(adminPeriodBucketKeys("2026-11-26", "2026-11-28", "DAY")).toEqual(["2026-11-26", "2026-11-27", "2026-11-28"]);
    expect(adminPeriodBucketKeys("2026-02-27", "2026-03-01", "DAY")).toEqual(["2026-02-27", "2026-02-28", "2026-03-01"]);
    expect(adminPeriodBucketKeys("2026-11-28", "2026-11-26", "DAY")).toEqual([]);
  });

  it("lists the Monday of every week a period touches, the first of them before its start", () => {
    expect(adminPeriodBucketKeys("2026-11-12", "2026-11-28", "WEEK")).toEqual(["2026-11-09", "2026-11-16", "2026-11-23"]);
    expect(adminPeriodBucketKeys("2026-11-23", "2026-11-23", "WEEK")).toEqual(["2026-11-23"]);
  });

  it("maps a point to its bucket: its day, or its week's Monday, also from a date with a time", () => {
    expect(adminPeriodBucketKeyOf("2026-11-28", "DAY")).toBe("2026-11-28");
    expect(adminPeriodBucketKeyOf("2026-11-28 13:45:00", "DAY")).toBe("2026-11-28");
    expect(adminPeriodBucketKeyOf("2026-11-28", "WEEK")).toBe("2026-11-23");
  });
});
