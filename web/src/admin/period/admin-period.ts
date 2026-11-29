import { addCalendarDays, localToday } from "@mgamadeus/ddd-admin-ui/logic/pure";

/** The presets of a period control: the last n days up to today, or a range of two typed days. */
export type AdminPeriodPresetId = "7d" | "14d" | "30d" | "90d" | "custom";

/** One preset with the days it covers (today included); the custom preset covers the two typed days. */
export interface AdminPeriodPreset {
  id: AdminPeriodPresetId;
  days: number | null;
}

export const ADMIN_PERIOD_PRESETS: readonly AdminPeriodPreset[] = [
  { id: "7d", days: 7 },
  { id: "14d", days: 14 },
  { id: "30d", days: 30 },
  { id: "90d", days: 90 },
  { id: "custom", days: null },
];

/** The longest range the admin reads accept (`AgentControlPanelRange::MAX_DAYS`). */
export const ADMIN_PERIOD_MAX_DAYS = 366;

/** What a screen keeps of its period (its URL keys `period`, `from`, `to`): each `""` when unset. */
export interface AdminPeriodState {
  preset: string;
  from: string;
  to: string;
}

/** A period as the requests take it: two inclusive calendar days and how many days they cover. */
export interface AdminPeriod {
  preset: AdminPeriodPresetId;
  /** The first day, `YYYY-MM-DD`. */
  from: string;
  /** The last day, `YYYY-MM-DD`. */
  to: string;
  dayCount: number;
}

const DAY_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

/** Whether `value` is a calendar day that exists (`2026-02-30` does not). */
export const isAdminPeriodDay = (value: string | null | undefined): value is string => {
  if (typeof value !== "string" || !DAY_PATTERN.test(value)) return false;
  const [year, month, day] = value.split("-").map(Number) as [number, number, number];
  const date = new Date(Date.UTC(year, month - 1, day));
  return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
};

const utcTimeOfDay = (day: string): number => {
  const [year, month, dayOfMonth] = day.split("-").map(Number) as [number, number, number];
  return Date.UTC(year, month - 1, dayOfMonth);
};

/** The days from `from` to `to`, both counted; 0 when `to` is before `from` or a day is invalid. */
export const countAdminPeriodDays = (from: string, to: string): number => {
  if (!isAdminPeriodDay(from) || !isAdminPeriodDay(to)) return 0;
  const days = Math.round((utcTimeOfDay(to) - utcTimeOfDay(from)) / 86_400_000) + 1;
  return days > 0 ? days : 0;
};

const isPresetId = (value: string): value is AdminPeriodPresetId => ADMIN_PERIOD_PRESETS.some((preset) => preset.id === value);

/**
 * The period of a screen's state on `today`: a preset of days ends today; the custom preset takes the two typed days
 * when both exist, are in order and cover at most `ADMIN_PERIOD_MAX_DAYS` days, else the default preset applies. An
 * unknown or empty preset is the default preset.
 */
export const resolveAdminPeriod = (state: Partial<AdminPeriodState>, defaultPreset: Exclude<AdminPeriodPresetId, "custom"> = "30d", today: string = localToday()): AdminPeriod => {
  const requested = state.preset !== undefined && isPresetId(state.preset) ? state.preset : defaultPreset;
  if (requested === "custom") {
    const dayCount = countAdminPeriodDays(state.from ?? "", state.to ?? "");
    if (dayCount > 0 && dayCount <= ADMIN_PERIOD_MAX_DAYS && isAdminPeriodDay(state.from) && isAdminPeriodDay(state.to)) {
      return { preset: "custom", from: state.from, to: state.to, dayCount };
    }
  }
  const preset = requested === "custom" ? defaultPreset : requested;
  const days = ADMIN_PERIOD_PRESETS.find((candidate) => candidate.id === preset)?.days ?? 30;
  return { preset, from: addCalendarDays(today, -(days - 1)), to: today, dayCount: days };
};

/** The period of the same length that ends the day before `period` starts. */
export const precedingAdminPeriod = (period: Pick<AdminPeriod, "from" | "dayCount">): { from: string; to: string } => {
  const to = addCalendarDays(period.from, -1);
  return { from: addCalendarDays(to, -(period.dayCount - 1)), to };
};

/** The bucket of a time series: one point per day, or per ISO week keyed by its Monday. */
export type AdminPeriodGranularity = "DAY" | "WEEK";

/** The Monday of the ISO week `day` lies in. */
export const mondayOfAdminPeriodDay = (day: string): string => {
  if (!isAdminPeriodDay(day)) return "";
  const weekday = new Date(utcTimeOfDay(day)).getUTCDay();
  return addCalendarDays(day, -((weekday + 6) % 7));
};

/**
 * Every bucket key of a period in order: each day, or the Monday of each ISO week the period touches (the first
 * Monday may lie before `from`). Empty for an invalid period.
 */
export const adminPeriodBucketKeys = (from: string, to: string, granularity: AdminPeriodGranularity): string[] => {
  if (countAdminPeriodDays(from, to) === 0) return [];
  const step = granularity === "WEEK" ? 7 : 1;
  const keys: string[] = [];
  for (let key = granularity === "WEEK" ? mondayOfAdminPeriodDay(from) : from; key !== "" && key <= to; key = addCalendarDays(key, step)) {
    keys.push(key);
    if (keys.length > ADMIN_PERIOD_MAX_DAYS + 7) break;
  }
  return keys;
};

/** The bucket key of a point's day under a granularity: the day itself, or its week's Monday. */
export const adminPeriodBucketKeyOf = (day: string, granularity: AdminPeriodGranularity): string => {
  const dayPart = day.slice(0, 10);
  return granularity === "WEEK" ? mondayOfAdminPeriodDay(dayPart) : dayPart;
};
