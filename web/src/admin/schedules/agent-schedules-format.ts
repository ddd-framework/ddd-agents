import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { defineStatusMap } from "@mgamadeus/ddd-admin-ui/logic";
import { Archive, Ban, CircleCheck, CirclePause, CirclePlay, CircleX, Hourglass, Loader, TimerOff, Users } from "lucide-react";
import type { AgentScheduleApproveResponse, AgentScheduleListItem, AgentScheduleStatus, AgentScheduleUpdateArg } from "./agent-schedules-types";

/** Where a schedule stands (`AIConversationScheduleStatus`). */
export const AGENT_SCHEDULE_STATUS = defineStatusMap<AgentScheduleStatus>(
  {
    PENDING_APPROVAL: { label: m("Waiting for approval", { context: "agent-schedule-status" }), tone: "warning", icon: Hourglass, description: m("Never fires before its owner approves its order", { context: "agent-schedule-status" }) },
    ACTIVE: { label: m("Active", { context: "agent-schedule-status" }), tone: "success", icon: CirclePlay, description: m("Fires on its occurrences", { context: "agent-schedule-status" }) },
    PAUSED: { label: m("Paused", { context: "agent-schedule-status" }), tone: "warning", icon: CirclePause, description: m("Stopped for now, keeps its state", { context: "agent-schedule-status" }) },
    EXPIRED: { label: m("Expired", { context: "agent-schedule-status" }), tone: "neutral", icon: TimerOff, description: m("Ran past its end or its run limit", { context: "agent-schedule-status" }) },
    DONE: { label: m("Done", { context: "agent-schedule-status" }), tone: "info", icon: CircleCheck, description: m("Its done criteria were fulfilled", { context: "agent-schedule-status" }) },
    CANCELLED: { label: m("Cancelled", { context: "agent-schedule-status" }), tone: "neutral", icon: Ban, description: m("Cancelled, its runs stay readable", { context: "agent-schedule-status" }) },
    ARCHIVED: { label: m("Archived", { context: "agent-schedule-status" }), tone: "neutral", icon: Archive, description: m("Deleted after it had run", { context: "agent-schedule-status" }) },
  },
  { context: "agent-schedule-status" },
);

/** The run state of a run's conversation (`AIConversationRunState`). */
export const AGENT_RUN_STATE = defineStatusMap<string>(
  {
    IDLE: { label: m("Finished", { context: "agent-run-state" }), tone: "success", icon: CircleCheck },
    QUEUED: { label: m("Queued", { context: "agent-run-state" }), tone: "info", icon: Hourglass },
    RUNNING: { label: m("Running", { context: "agent-run-state" }), tone: "info", icon: Loader },
    AWAITING_DELEGATES: { label: m("Waiting for sub-agents", { context: "agent-run-state" }), tone: "warning", icon: Users },
    COMPLETED: { label: m("Completed", { context: "agent-run-state" }), tone: "success", icon: CircleCheck },
    FAILED: { label: m("Failed", { context: "agent-run-state" }), tone: "danger", icon: CircleX },
    CANCELLED: { label: m("Cancelled", { context: "agent-run-state" }), tone: "neutral", icon: Ban },
  },
  { context: "agent-run-state" },
);

/** What the edit dialog holds, as its fields hold it. */
export interface AgentScheduleEditValues {
  title: string;
  task: string;
  /** The cron expression of a recurring schedule. */
  cronSchedule: string;
  /** The moment of a one-time task as a `datetime-local` field holds it (`YYYY-MM-DDTHH:MM`), in the schedule's time zone. */
  runAtLocalTime: string;
}

/** A UTC moment of the backend (`Y-m-d H:i:s`) as the wall time of `timeZone`, in the form of a `datetime-local` field; `""` when unreadable. */
export const scheduleLocalDateTimeOf = (utcDateTime: string | null | undefined, timeZone: string): string => {
  if (typeof utcDateTime !== "string" || utcDateTime.trim() === "") return "";
  const date = new Date(`${utcDateTime.trim().replace(" ", "T").slice(0, 19)}Z`);
  if (Number.isNaN(date.getTime())) return "";
  try {
    const parts = new Intl.DateTimeFormat("en-CA", { timeZone, year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hourCycle: "h23" }).formatToParts(date);
    const partOf = (type: string) => parts.find((part) => part.type === type)?.value ?? "";
    return `${partOf("year")}-${partOf("month")}-${partOf("day")}T${partOf("hour")}:${partOf("minute")}`;
  } catch {
    // an unknown time zone name: the field starts empty and the moment is typed anew
    return "";
  }
};

/** The fields of the edit dialog for a schedule as listed. */
export const agentScheduleEditValuesOf = (item: AgentScheduleListItem): AgentScheduleEditValues => ({
  title: item.schedule.title ?? "",
  task: item.schedule.task ?? "",
  cronSchedule: item.schedule.schedule ?? "",
  runAtLocalTime: item.isOneTime === true ? scheduleLocalDateTimeOf(item.schedule.oneTimeAt, item.timezone ?? "UTC") : "",
});

/**
 * The update of a schedule: only the fields that differ from what the dialog started with (the route changes only what
 * is sent). The one-time moment goes as `YYYY-MM-DD HH:MM`; null when nothing changed.
 */
export const buildAgentScheduleUpdate = (scheduleId: number, initial: AgentScheduleEditValues, edited: AgentScheduleEditValues, isOneTime: boolean): AgentScheduleUpdateArg | null => {
  const update: AgentScheduleUpdateArg = { scheduleId };
  if (edited.title.trim() !== initial.title.trim()) update.title = edited.title.trim();
  if (edited.task.trim() !== initial.task.trim()) update.task = edited.task.trim();
  if (!isOneTime && edited.cronSchedule.trim() !== initial.cronSchedule.trim()) update.cronSchedule = edited.cronSchedule.trim();
  if (isOneTime && edited.runAtLocalTime !== initial.runAtLocalTime && edited.runAtLocalTime !== "") update.runAtLocalTime = edited.runAtLocalTime.replace("T", " ").slice(0, 16);
  return Object.keys(update).length > 1 ? update : null;
};

/** The longest title the update route takes. */
export const AGENT_SCHEDULE_TITLE_MAX_LENGTH = 60;

/** A UTC moment of the backend (`Y-m-d H:i:s`) as date and time in `timeZone` for `locale`; `""` when unreadable. */
export const formatScheduleMoment = (utcDateTime: string | null | undefined, timeZone: string, locale: string): string => {
  if (typeof utcDateTime !== "string" || utcDateTime.trim() === "") return "";
  const date = new Date(`${utcDateTime.trim().replace(" ", "T").slice(0, 19)}Z`);
  if (Number.isNaN(date.getTime())) return "";
  try {
    return new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short", timeZone }).format(date);
  } catch {
    // an unknown time zone or locale: the moment in UTC, as stored
    return `${utcDateTime.trim().slice(0, 16)} UTC`;
  }
};

/**
 * What an approval answered: in force, refused because the draft changed since it was shown, or refused otherwise
 * (`refusalReason` the server's code, `NO_DRAFT` or `STATUS`; `refusalText` its English words, data for a log).
 */
export type AgentScheduleApprovalOutcome =
  | { kind: "approved" }
  | { kind: "draftChanged" }
  | { kind: "refused"; refusalReason: string | null; refusalText: string | null };

export const readAgentScheduleApprovalOutcome = (answer: AgentScheduleApproveResponse): AgentScheduleApprovalOutcome => {
  if (answer.approved === true) return { kind: "approved" };
  if (answer.refusalReason === "DRAFT_CHANGED") return { kind: "draftChanged" };
  return {
    kind: "refused",
    refusalReason: typeof answer.refusalReason === "string" && answer.refusalReason !== "" ? answer.refusalReason : null,
    refusalText: typeof answer.refusalText === "string" && answer.refusalText !== "" ? answer.refusalText : null,
  };
};

/**
 * Whether the draft the screen shows (its pinned hash) is no longer the stored one: only while a NEWER draft waits.
 * After the approval no draft waits (the order is in force), which is no change to show.
 */
export const isShownScheduleDraftStale = (shownDraftHash: string | null | undefined, storedDraftHash: string | null | undefined): boolean =>
  typeof shownDraftHash === "string" &&
  shownDraftHash !== "" &&
  typeof storedDraftHash === "string" &&
  storedDraftHash !== "" &&
  shownDraftHash !== storedDraftHash;
