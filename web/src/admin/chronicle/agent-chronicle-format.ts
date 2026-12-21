import { m, type TranslateFn, uiDateTimeFormat } from "@mgamadeus/ddd-admin-ui/i18n";
import { wireElementsOf } from "../wire/admin-wire";
import { CHRONICLE_OVERALL_AREA, type ChronicleFactWire, type ChronicleInterval, type ChronicleNodeWire } from "./agent-chronicle-types";

/** Translation context of the interval names (`Day`, `Week` …). */
export const CHRONICLE_INTERVAL_CONTEXT = "chronicle-interval";

/** The intervals in the order of the switch, each with its name. */
export const CHRONICLE_INTERVALS: Readonly<Record<ChronicleInterval, string>> = {
  DAY: m("Day", { context: "chronicle-interval" }),
  WEEK: m("Week", { context: "chronicle-interval" }),
  MONTH: m("Month", { context: "chronicle-interval" }),
  YEAR: m("Year", { context: "chronicle-interval" }),
};

export const CHRONICLE_INTERVAL_VALUES = Object.keys(CHRONICLE_INTERVALS) as ChronicleInterval[];

/** The name of the overall area. */
export const CHRONICLE_OVERALL_LABEL = m("Overall", { context: "chronicle-area" });

/** The interval of the URL (`?interval=WEEK`); absent or unknown is the day. */
export const chronicleIntervalOf = (value: string | null | undefined): ChronicleInterval =>
  value !== null && value !== undefined && Object.hasOwn(CHRONICLE_INTERVALS, value) ? (value as ChronicleInterval) : "DAY";

/** An area's name for a person: `OVERALL` translated, a host's area from `describeArea`, else `SALES_LEADS` → `Sales leads`. */
export const chronicleAreaLabelOf = (area: string, t: TranslateFn, describeArea?: (area: string) => string | null): string => {
  if (area === CHRONICLE_OVERALL_AREA) return t(CHRONICLE_OVERALL_LABEL, { context: "chronicle-area" });
  const described = describeArea?.(area);
  if (described) return described;
  const words = area.toLowerCase().split("_").filter((word) => word !== "");
  return words.length === 0 ? area : words.join(" ").replace(/^./, (first) => first.toUpperCase());
};

/** `2026-11-24` (a calendar day, optionally followed by a time) → that day at 00:00 UTC; anything else is `null`. */
const calendarDayOf = (value: string | null | undefined): Date | null => {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value ?? "");
  return match ? new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]))) : null;
};

/** The ISO 8601 week number of a calendar day (weeks start on Monday; week 1 holds the first Thursday). */
export const isoWeekOf = (day: Date): number => {
  const thursday = new Date(day.getTime());
  thursday.setUTCDate(thursday.getUTCDate() + 4 - (thursday.getUTCDay() || 7));
  const yearStart = Date.UTC(thursday.getUTCFullYear(), 0, 1);
  return Math.ceil(((thursday.getTime() - yearStart) / 86_400_000 + 1) / 7);
};

export interface ChroniclePeriodLabel {
  /** The period itself: the date, `Week 47`, `November 2026`, `2026`. */
  primary: string;
  /** What it adds: the weekday of a day, the range of a week. */
  secondary: string | null;
}

/**
 * The period of an entry in the UI language: a day with its weekday, a week by its number with its range, a month by
 * its name, a year. The dates are calendar days of the chronicle's calendar, formatted as such (UTC, no shift).
 */
export const chroniclePeriodLabel = (node: Pick<ChronicleNodeWire, "periodType" | "periodFrom" | "periodTo">, t: TranslateFn): ChroniclePeriodLabel => {
  const from = calendarDayOf(node.periodFrom);
  if (!from) return { primary: node.periodFrom ?? "", secondary: null };
  const to = calendarDayOf(node.periodTo) ?? from;
  switch (node.periodType) {
    case "WEEK":
      return {
        primary: t("Week %week%", { context: "chronicle-period", replacements: { week: String(isoWeekOf(from)) } }),
        secondary: uiDateTimeFormat({ day: "2-digit", month: "2-digit", year: "numeric", timeZone: "UTC" }).formatRange(from, to),
      };
    case "MONTH":
      return { primary: uiDateTimeFormat({ month: "long", year: "numeric", timeZone: "UTC" }).format(from), secondary: null };
    case "YEAR":
      return { primary: String(from.getUTCFullYear()), secondary: null };
    default:
      return {
        primary: uiDateTimeFormat({ day: "2-digit", month: "2-digit", year: "numeric", timeZone: "UTC" }).format(from),
        secondary: uiDateTimeFormat({ weekday: "long", timeZone: "UTC" }).format(from),
      };
  }
};

/** The period as one line (`Monday, 24.11.2026`; `Week 47 · 17.–23.11.2026`). */
export const chroniclePeriodLine = (node: Pick<ChronicleNodeWire, "periodType" | "periodFrom" | "periodTo">, t: TranslateFn): string => {
  const { primary, secondary } = chroniclePeriodLabel(node, t);
  if (!secondary) return primary;
  return node.periodType === "DAY" ? `${secondary}, ${primary}` : `${primary} · ${secondary}`;
};

export interface ChronicleFactGroup {
  /** The area of an overall entry's facts (the part in front of the key); `null` for the facts of an area entry. */
  area: string | null;
  facts: ChronicleFactWire[];
}

/**
 * The facts grouped by the area in front of their key (an overall entry's `SALES.orders`), in the order the areas first
 * appear; a key whose first part is no known area stays ungrouped.
 */
export const chronicleFactGroups = (facts: readonly ChronicleFactWire[], knownAreas: readonly string[]): ChronicleFactGroup[] => {
  const groups: ChronicleFactGroup[] = [];
  for (const fact of facts) {
    const key = fact.key ?? "";
    const dot = key.indexOf(".");
    const head = dot > 0 ? key.slice(0, dot) : "";
    const area = knownAreas.includes(head) ? head : null;
    const group = groups.find((existing) => existing.area === area);
    if (group) group.facts.push(fact);
    else groups.push({ area, facts: [fact] });
  }
  return groups;
};

/** The facts of an entry in either wire form. */
export const chronicleFactsOf = (node: ChronicleNodeWire | null | undefined): ChronicleFactWire[] => wireElementsOf(node?.facts);
