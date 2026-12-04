import type { AdminWireChangeHistory, AdminWireSet } from "../wire/admin-wire";

/** `AIConversationScheduleStatus`. */
export type AgentScheduleStatus = "PENDING_APPROVAL" | "ACTIVE" | "PAUSED" | "EXPIRED" | "DONE" | "CANCELLED" | "ARCHIVED";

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

/** One permission of a draft: what the runs may do without asking (`ScheduleOrderDraftPermission`). */
/**
 * One permission of an order as the server delivers it (`ScheduleOrderDraftPermission`, rendered from the stored row,
 * never from model text). The server sends its bounds (recipients, folder, channels) only inside `description`.
 */
export interface AgentScheduleOrderPermission {
  /** The stored row. */
  mandateId?: number | null;
  /**
   * Its action class: one of the package's schedule-only classes (`CONNECTION_MAIL_SEND`, `CONNECTION_FILE_WRITE`,
   * `CONNECTION_CHAT_POST`, `SCHEDULED_ORDER`) or one the application names.
   */
  actionClass?: string | null;
  /** What it allows with its bounds, the server's English words (plain text, no template; data, never markup). */
  description?: string | null;
  /** The connection it is bound to. */
  agentConnectionId?: number | null;
  /** It reaches recipients outside the team: shown as a warning. */
  containsExternalRecipients?: boolean;
}

/** The package's action classes of an order's rows (`AgentMandate::SCHEDULE_ONLY_ACTION_CLASSES`). */
export const AGENT_SCHEDULE_ORDER_ACTION_CLASSES = ["SCHEDULED_ORDER", "CONNECTION_FILE_WRITE", "CONNECTION_MAIL_SEND", "CONNECTION_CHAT_POST"] as const;

/** What a host shows for one permission (already translated); each absent or empty part keeps the package's. */
export interface AgentScheduleOrderPermissionWords {
  /** The permission's name in place of the package's name of its action class. */
  label: string;
  /** The line of its limits in place of the server's `description`. */
  detail?: string;
  /** The line of its connection in place of the package's "Connection #N". */
  connection?: string;
}

/**
 * What the owner approves (`ScheduleOrderDraft`, read from the stored rows): the schedule's hashed fields, the waiting
 * draft with its hash and permissions, and the order in force. The approval sends `draftHash` back.
 */
export interface AgentScheduleOrderDraft {
  scheduleId?: number | null;
  /** `PENDING_APPROVAL`, `ACTIVE`, `PAUSED`, … */
  scheduleStatus?: AgentScheduleStatus | string | null;
  title?: string | null;
  task?: string | null;
  doneCriteria?: string | null;
  /** The cron expression of a recurring task. */
  cron?: string | null;
  /** The moment of a one-time task (UTC). */
  oneTimeAt?: string | null;
  /** A one-time task that starts as soon as it is approved. */
  startsOnApproval?: boolean;
  /** The IANA time zone the task fires in. */
  timezone?: string | null;
  /** How its runs work (a run purpose; none = the package's `Schedule.Run`). */
  runPurpose?: string | null;
  /** Where a run reports: `CHAT` or `EMAIL`. */
  reportChannel?: string | null;
  /** The account that owns the schedule, the only one who approves. */
  ownerAccountId?: number | null;
  /** The proposed order row; null = no draft waits. */
  draftOrderMandateId?: number | null;
  /** The hash an approval sends back; null = no draft waits. */
  draftHash?: string | null;
  permissions?: AgentScheduleOrderPermission[] | null;
  /** The order in force; null = none. */
  activeOrderMandateId?: number | null;
  /** When the order in force was approved (UTC). */
  activeOrderApprovedAt?: string | null;
  /** A draft waits and the schedule may be approved now. */
  isApprovable?: boolean;
}

/** `GET {prefix}/{scheduleId}/draft`. */
export interface AgentScheduleOrderDraftResponse {
  draft?: AgentScheduleOrderDraft | null;
}

/** `POST {prefix}/{scheduleId}/approve`: the hash of exactly the draft the screen showed. */
export interface AgentScheduleApproveArg {
  scheduleId: number;
  draftHash: string;
}

/** Why an approval was refused: the draft changed since it was shown, no draft waits, or the schedule's state. */
export type AgentScheduleApprovalRefusalReason = "DRAFT_CHANGED" | "NO_DRAFT" | "STATUS";

/** `POST {prefix}/{scheduleId}/approve`: approved, or refused with the draft as it stands now. */
export interface AgentScheduleApproveResponse {
  approved?: boolean;
  refusalReason?: AgentScheduleApprovalRefusalReason | string | null;
  /** The refusal in plain words (the server's English). */
  refusalText?: string | null;
  /** The order in force after the approval. */
  orderMandateId?: number | null;
  /** The draft as it stands now. */
  draft?: AgentScheduleOrderDraft | null;
}
