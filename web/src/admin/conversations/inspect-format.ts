import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { defineStatusMap } from "@mgamadeus/ddd-admin-ui/list";
import { readTraceMoment } from "../../chat/trace/trace-format";
import { type AdminWireSet, wireElementsOf } from "../wire/admin-wire";
import type { AgentInspectLabel, AgentInspectMetric } from "./agent-inspect-types";

/** The translation context of the run states. */
export const AGENT_CONVERSATION_RUN_STATE_CONTEXT = "agent-run-state";

/** The run states of a conversation as status badges. */
export const AGENT_CONVERSATION_RUN_STATE = defineStatusMap(
  {
    IDLE: { label: m("Done", { context: "agent-run-state" }), tone: "neutral" },
    QUEUED: { label: m("Queued", { context: "agent-run-state" }), tone: "info" },
    RUNNING: { label: m("Running", { context: "agent-run-state" }), tone: "info" },
    AWAITING_DELEGATES: { label: m("Waits for sub-agents", { context: "agent-run-state" }), tone: "warning" },
    COMPLETED: { label: m("Completed", { context: "agent-run-state" }), tone: "success" },
    FAILED: { label: m("Failed", { context: "agent-run-state" }), tone: "danger" },
    CANCELLED: { label: m("Cancelled", { context: "agent-run-state" }), tone: "neutral" },
  },
  { context: AGENT_CONVERSATION_RUN_STATE_CONTEXT },
);

export type AgentRunStateValue = keyof typeof AGENT_CONVERSATION_RUN_STATE;

/** The run states in which a turn is live. */
export const AGENT_LIVE_RUN_STATES: readonly string[] = ["QUEUED", "RUNNING", "AWAITING_DELEGATES"];

/** Whether a run state is one the badge map knows. */
export const isKnownAgentRunState = (runState: string | null | undefined): runState is AgentRunStateValue =>
  typeof runState === "string" && Object.hasOwn(AGENT_CONVERSATION_RUN_STATE, runState);

/** A heartbeat older than this is no sign of life (the worker writes one every few seconds while a turn runs). */
export const AGENT_RUN_HEARTBEAT_FRESH_MS = 90_000;

/** Whether a conversation shows the live mark: a live run state whose heartbeat is fresh, or no heartbeat to judge by. */
export const isAgentRunLive = (runState: string | null | undefined, runHeartbeatAt: string | null | undefined, now: number): boolean => {
  if (!AGENT_LIVE_RUN_STATES.includes(runState ?? "")) return false;
  const heartbeatAt = readTraceMoment(runHeartbeatAt);
  return heartbeatAt === null || now - heartbeatAt <= AGENT_RUN_HEARTBEAT_FRESH_MS;
};

/** The translation context of the origins. */
export const AGENT_ORIGIN_CONTEXT = "agent-conversation-origin";

/** The origins the package knows, in words; an application's own initiator type is shown as it is stored. */
export const AGENT_ORIGIN_LABELS: Readonly<Record<string, string>> = {
  OWNER: m("Chat", { context: "agent-conversation-origin" }),
  SLACK: m("Slack", { context: "agent-conversation-origin" }),
  DELEGATION: m("Sub-agent", { context: "agent-conversation-origin" }),
  SCHEDULE: m("Schedule", { context: "agent-conversation-origin" }),
  ADMIN_TASK: m("Admin task", { context: "agent-conversation-origin" }),
  PHONE_CALL: m("Voice", { context: "agent-conversation-origin" }),
  EXTERNAL_AGENT: m("External agent", { context: "agent-conversation-origin" }),
};

/** The origin of a conversation: a sub-agent's, its initiator type, a Slack conversation, else the owner's chat. */
export const agentOriginOf = (conversation: {
  isSubAgentConversation?: boolean | null;
  initiatorType?: string | null;
  delegatedFromMessageId?: number | null;
  chatPlace?: { provider?: string | null } | null;
}): string => {
  if (conversation.isSubAgentConversation === true || (conversation.delegatedFromMessageId ?? null) !== null) return "DELEGATION";
  if (!conversation.initiatorType && conversation.chatPlace?.provider === "SLACK") return "SLACK";
  return conversation.initiatorType ? conversation.initiatorType : "OWNER";
};

/** The labels of a response by id. */
export const agentInspectLabelsById = (labels: AdminWireSet<AgentInspectLabel> | null | undefined): Map<number, AgentInspectLabel> => {
  const labelById = new Map<number, AgentInspectLabel>();
  for (const label of wireElementsOf(labels)) {
    if (typeof label.id === "number") labelById.set(label.id, label);
  }
  return labelById;
};

/** The change of a metric against the period before; null when either figure is missing. */
export const agentInspectMetricChange = (metric: AgentInspectMetric | null | undefined): number | null => {
  const value = metric?.value ?? null;
  const previousValue = metric?.previousValue ?? null;
  return value === null || previousValue === null ? null : value - previousValue;
};

/** The change of a metric as a fraction of the figure before (`0.18` = +18 %); null without a figure before or a zero one. */
export const agentInspectMetricRelativeChange = (metric: AgentInspectMetric | null | undefined): number | null => {
  const change = agentInspectMetricChange(metric);
  const previousValue = metric?.previousValue ?? null;
  return change === null || previousValue === null || previousValue === 0 ? null : change / previousValue;
};

/** The default cost format: US dollars with three decimals below one dollar. */
export const formatAgentInspectCost = (costInUsd: number, locale?: string): string =>
  new Intl.NumberFormat(locale, {
    style: "currency",
    currency: "USD",
    minimumFractionDigits: Math.abs(costInUsd) < 1 ? 3 : 2,
    maximumFractionDigits: Math.abs(costInUsd) < 1 ? 3 : 2,
  }).format(costInUsd);

/** A count in short form (`812`, `1.2K`, `2.1M`). */
export const formatAgentInspectCount = (value: number, locale?: string): string =>
  Math.abs(value) < 1000
    ? new Intl.NumberFormat(locale, { maximumFractionDigits: 0 }).format(value)
    : new Intl.NumberFormat(locale, { notation: "compact", maximumFractionDigits: 1 }).format(value);

/** The local calendar day of a moment as a number that grows by one per day (for "today" and "yesterday"). */
const localDayNumberOf = (moment: number): number => {
  const date = new Date(moment);
  return Math.floor(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()) / 86_400_000);
};

/**
 * A past moment relative to `now`, as a list shows it: `justNow` under a minute, "4 min. ago" under an hour, "1 hr.
 * ago" up to six hours on the same day, the clock time for an earlier hour of the same day, "yesterday", the weekday and
 * the time within a week, else the date (with the year only when it is another year). `justNow` is the caller's
 * translated text; every other word comes from `Intl` in the locale.
 */
export const describeAgentInspectMomentRelative = (moment: number, now: number, locale: string | undefined, justNow: string): string => {
  const elapsedMs = Math.max(0, now - moment);
  if (elapsedMs < 60_000) return justNow;
  const relative = new Intl.RelativeTimeFormat(locale, { numeric: "auto", style: "short" });
  if (elapsedMs < 3_600_000) return relative.format(-Math.floor(elapsedMs / 60_000), "minute");
  const dayDistance = localDayNumberOf(now) - localDayNumberOf(moment);
  const clockTime = new Intl.DateTimeFormat(locale, { hour: "2-digit", minute: "2-digit" }).format(moment);
  if (dayDistance <= 0) return elapsedMs < 6 * 3_600_000 ? relative.format(-Math.floor(elapsedMs / 3_600_000), "hour") : clockTime;
  if (dayDistance === 1) return relative.format(-1, "day");
  if (dayDistance < 7) return `${new Intl.DateTimeFormat(locale, { weekday: "short" }).format(moment)} ${clockTime}`;
  const isSameYear = new Date(moment).getFullYear() === new Date(now).getFullYear();
  return new Intl.DateTimeFormat(locale, isSameYear ? { day: "2-digit", month: "2-digit" } : { day: "2-digit", month: "2-digit", year: "2-digit" }).format(moment);
};

/** A duration in seconds in short form (`11 s`, `2:05 min`). */
export const formatAgentInspectSeconds = (seconds: number, locale?: string): string => {
  if (seconds < 60) return `${new Intl.NumberFormat(locale, { maximumFractionDigits: seconds < 10 ? 1 : 0 }).format(seconds)} s`;
  const wholeSeconds = Math.round(seconds);
  return `${Math.floor(wholeSeconds / 60)}:${String(wholeSeconds % 60).padStart(2, "0")} min`;
};
