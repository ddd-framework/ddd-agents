import type { AdminWireChangeHistory, AdminWireSet } from "../wire/admin-wire";

/** `AIConversationScheduleStatus`. */
export type AgentScheduleStatus = "ACTIVE" | "PAUSED" | "EXPIRED" | "DONE" | "CANCELLED" | "ARCHIVED";

/** A schedule as stored (`AIConversationSchedule`), the fields the panel reads. */
export interface AgentSchedule {
  id: number;
  accountId?: number | null;
  agentSpaceId?: number | null;
  title?: string | null;
  task?: string | null;
  doneCriteria?: string | null;
  /** The cron expression of a recurring schedule, in the schedule's time zone. */
  schedule?: string | null;
  /** The moment of a one-time task (UTC). */
  oneTimeAt?: string | null;
  status?: AgentScheduleStatus | string;
  nextRunAt?: string | null;
  lastFiredAt?: string | null;
  iterationsUsed?: number | null;
  maxIterations?: number | null;
  ttlAt?: string | null;
  failureStreak?: number | null;
  lastFailedAt?: string | null;
  stateReason?: string | null;
  changeHistory?: AdminWireChangeHistory | null;
}

/** Where a schedule lives (`AgentSchedulePlace`): `ACCOUNT`, `SPACE`, or a kind the application names. */
export interface AgentSchedulePlace {
  agentSpaceId?: number | null;
  kind?: string;
  recordId?: number | null;
  name?: string | null;
}

/** The newest run of a schedule (`AIConversationScheduleNewestRun`). */
export interface AgentScheduleNewestRun {
  scheduleId?: number;
  conversationId: number;
  runState?: string | null;
  outcomeExcerpt?: string | null;
}

/** One schedule of the list (`AgentScheduleListItem`). */
export interface AgentScheduleListItem {
  schedule: AgentSchedule;
  place?: AgentSchedulePlace | null;
  /** The account the schedule belongs to. */
  ownerAccountId?: number | null;
  /** How the application names that account; set in the list of every account's schedules only. */
  ownerAccountLabel?: string | null;
  /** The label for its owner: the title, else the start of the task. */
  label?: string;
  isOneTime?: boolean;
  /** The IANA time zone the schedule fires in. */
  timezone?: string;
  canBePaused?: boolean;
  canBeResumed?: boolean;
  canRunNow?: boolean;
  canBeEdited?: boolean;
  newestRun?: AgentScheduleNewestRun | null;
}

/** Whose schedules a list holds: the signed-in account's, or every account's (an operator's view the server allows or refuses). */
export type AgentSchedulesScope = "own" | "all";

export interface AgentSchedulesArg {
  placeKind?: string;
  recordId?: number;
  /** Omitted = `own`. */
  scope?: AgentSchedulesScope;
}

/** `GET {prefix}/list`. */
export interface AgentSchedulesResponse {
  /** The schedules (`AgentScheduleListItems`, an object set; read through `wireElementsOf`). */
  items?: AdminWireSet<AgentScheduleListItem> | null;
  /** The scope the server answered. */
  scope?: AgentSchedulesScope | string;
}

/** One run of a schedule (`AIConversationScheduleRunSummary`). */
export interface AgentScheduleRun {
  conversationId: number;
  created?: string | null;
  runState?: string;
  title?: string | null;
  outcome?: string | null;
  costInUSD?: number;
}

export interface AgentScheduleRunsArg {
  scheduleId: number;
  limit?: number;
  beforeConversationId?: number;
}

/** `GET {prefix}/{scheduleId}/runs`. */
export interface AgentScheduleRunsResponse {
  /** The runs (`AIConversationScheduleRunSummaries`, an object set; read through `wireElementsOf`). */
  runs?: AdminWireSet<AgentScheduleRun> | null;
}

export interface AgentScheduleIdArg {
  scheduleId: number;
}

/** `POST {prefix}/{scheduleId}/update`: only what is sent is changed. */
export interface AgentScheduleUpdateArg {
  scheduleId: number;
  title?: string;
  task?: string;
  cronSchedule?: string;
  /** The new moment of a one-time task that has not run, in the schedule's time zone (`YYYY-MM-DD HH:MM`). */
  runAtLocalTime?: string;
}

/** The answer of every action on a schedule. */
export interface AgentScheduleActionResponse {
  item?: AgentScheduleListItem | null;
  /** What a delete did: `HARD_DELETE`, `ARCHIVE` or `KEEP_HISTORY`. */
  actionTaken?: string | null;
  /** The conversation of the run a "run now" started. */
  runConversationId?: number | null;
}
