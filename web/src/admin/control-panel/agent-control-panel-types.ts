import type { AdminPeriodGranularity } from "../period/admin-period";
import type { AdminWireChangeHistory, AdminWireSet } from "../wire/admin-wire";

/** One point of a time series (`DateValue`): the bucket's day and its value. */
export interface AgentControlPanelDateValue {
  /** `YYYY-MM-DD`; with weekly buckets the week's Monday. */
  x: string;
  y?: number | null;
}

/** A time series (`DateValueSequence`): its metric name and its points, as an object set or a plain list. */
export type AgentControlPanelSequence = ({ name?: string } & { elements?: readonly AgentControlPanelDateValue[] | null }) | readonly AgentControlPanelDateValue[];

/** Tokens and cost per bucket (`AgentAIUsagePerBucket`), from the application's usage log. */
export interface AgentControlPanelAIUsagePerBucket {
  inputTokensPerBucket?: AgentControlPanelSequence | null;
  outputTokensPerBucket?: AgentControlPanelSequence | null;
  costInUSDPerBucket?: AgentControlPanelSequence | null;
  /** Of the input tokens, the ones read from the prompt cache; empty when the source holds none. */
  cachedInputTokensPerBucket?: AgentControlPanelSequence | null;
  /** The tokens written to the prompt cache; empty when the source holds none. */
  cacheWriteTokensPerBucket?: AgentControlPanelSequence | null;
  /** The first day the usage log holds a booking; before it the figures are empty because nothing was booked. */
  dataAvailableFrom?: string | null;
  /** True: the figures come from the application's usage log. */
  isFromUsageLog?: boolean;
}

/** The totals of one period behind the key figures (`AgentControlPanelPeriodTotals`); a figure that was not read is absent. */
export interface AgentControlPanelPeriodTotals {
  fromDay?: string;
  toDay?: string;
  conversationCount?: number | null;
  activeAccountCount?: number | null;
  weeklyActiveAccounts?: number | null;
  monthlyActiveAccounts?: number | null;
  costInUSD?: number | null;
  costPerConversationInUSD?: number | null;
  /** `USAGE_LOG` or `MESSAGE_ROWS`. */
  costSource?: string | null;
  turnCount?: number | null;
  erroredTurnCount?: number | null;
  errorRate?: number | null;
  scheduledRunCount?: number | null;
}

/** The cost per bucket by the way a conversation starts (`AgentCostPerBucketByOrigin`). */
export interface AgentControlPanelCostPerBucketByOrigin {
  chatCostInUSDPerBucket?: AgentControlPanelSequence | null;
  scheduledRunCostInUSDPerBucket?: AgentControlPanelSequence | null;
  voiceCostInUSDPerBucket?: AgentControlPanelSequence | null;
  /** True: the sums of the conversations' message rows (cost booked outside them is missing). */
  isFromMessageRows?: boolean;
}

/** One tool's response sizes over the range (`AgentToolResponseStat`). */
export interface AgentToolResponseStat {
  toolName: string;
  callCount?: number;
  sumResultChars?: number;
  avgResultChars?: number;
  maxResultChars?: number;
  /** Calls whose stored status is failed; null when it was not read. */
  failedCallCount?: number | null;
  /** The 95th percentile of the result length (nearest rank); null when it was not read. */
  p95ResultChars?: number | null;
}

/** One conversation of the top list (`AgentConversationStat`). */
export interface AgentConversationStat {
  conversationId: number;
  accountId?: number | null;
  agentSpaceId?: number | null;
  messageCount?: number;
  totalTokens?: number;
  totalCostInUSD?: number;
  created?: string | null;
  title?: string | null;
}

/** The statistics of one range (`AgentControlPanelStatistics`). */
export interface AgentControlPanelStatistics {
  rangeFrom?: string;
  rangeTo?: string;
  granularity?: AdminPeriodGranularity;
  aiUsagePerBucket?: AgentControlPanelAIUsagePerBucket | null;
  conversationsPerBucket?: AgentControlPanelSequence | null;
  activeAccountsPerBucket?: AgentControlPanelSequence | null;
  /** Distinct active accounts over the 7 days up to the last day of the range. */
  weeklyActiveAccounts?: number;
  /** Distinct active accounts over the 30 days up to the last day of the range. */
  monthlyActiveAccounts?: number;
  toolResponseStats?: AdminWireSet<AgentToolResponseStat> | null;
  topConversations?: AdminWireSet<AgentConversationStat> | null;
  /** False: the tool-size columns are missing on this database. */
  toolResponseDataAvailable?: boolean;
  satisfactionCaptureAvailable?: boolean;
  scheduledRunCount?: number | null;
  turnCount?: number | null;
  /** Failed message rows of the range (error rows, failed tool calls): a count of rows, not of turns. */
  failedMessageCount?: number | null;
  /** Turns of the range that ended in an error (failed, given up, expired), by the newest terminal record of each turn. */
  erroredTurnCount?: number | null;
  /** `erroredTurnCount` per `turnCount`, 0 to 1: the rate the quality view shows too; null without a turn. */
  errorRate?: number | null;
  costInUSDPerBucketByOrigin?: AgentControlPanelCostPerBucketByOrigin | null;
  /** The totals of the range, and of the range of equal length right before it. */
  totals?: AgentControlPanelPeriodTotals | null;
  previousTotals?: AgentControlPanelPeriodTotals | null;
  /** Where the cost figures come from: `USAGE_LOG` or `MESSAGE_ROWS`. */
  costSource?: string | null;
  /** The first day the cost source holds a cost. */
  costDataAvailableFrom?: string | null;
  /** Whose conversations every figure counts: the environment (null = every one) and whether evaluation runs count. */
  environment?: string | null;
  includesEvalRuns?: boolean;
}

/** What the top conversations are ordered by. */
export type AgentTopConversationsOrder = "totalCostInUSD" | "totalTokens" | "messageCount";

export interface AgentControlPanelStatisticsArg {
  from?: string;
  to?: string;
  granularity?: AdminPeriodGranularity;
  excludeTestUsers?: boolean;
  topConversationsOrderBy?: AgentTopConversationsOrder;
}

/** `GET {prefix}/statistics`. */
export interface AgentControlPanelStatisticsResponse {
  statistics?: AgentControlPanelStatistics | null;
}

/** One stored tool response (`AgentToolResponseSample`). */
export interface AgentToolResponseSample {
  messageId: number;
  conversationId: number;
  created?: string | null;
  resultChars?: number;
  argumentsChars?: number;
}

export interface AgentToolResponseSamplesArg {
  toolName: string;
  from?: string;
  to?: string;
  limit?: number;
}

/** `GET {prefix}/statistics/toolResponseSamples`. */
export interface AgentToolResponseSamplesResponse {
  toolName?: string;
  samples?: AdminWireSet<AgentToolResponseSample> | null;
}

/** The names of the runtime settings, in display order (`AgentRuntimeSettingsValues::SETTING_PROPERTY_NAMES`). */
export const AGENT_RUNTIME_SETTING_NAMES = [
  "defaultModelName",
  "defaultReasoningEffort",
  "reasoningEffortCeiling",
  "compactionTriggerTokens",
  "storeRequestSnapshot",
  "decisionModelEnabled",
] as const;

export type AgentRuntimeSettingName = (typeof AGENT_RUNTIME_SETTING_NAMES)[number];

/** The values of the runtime settings (`AgentRuntimeSettingsValues`); null = the default applies. */
export interface AgentRuntimeSettingsValues {
  defaultModelName?: string | null;
  defaultReasoningEffort?: string | null;
  reasoningEffortCeiling?: string | null;
  compactionTriggerTokens?: number | null;
  storeRequestSnapshot?: boolean | null;
  decisionModelEnabled?: boolean | null;
}

/** One recorded change of one setting (`AgentRuntimeSettingChange`). */
export interface AgentRuntimeSettingChange {
  id?: number;
  environment?: string | null;
  settingName?: string | null;
  /** The value before as text; empty = the setting was not set. */
  oldValue?: string | null;
  /** The value after as text; empty = put back to the default. */
  newValue?: string | null;
  changedByAccountId?: number | null;
  changeHistory?: AdminWireChangeHistory | null;
  created?: string | null;
}

/** `GET` and `POST {prefix}/settings`. */
export interface AgentRuntimeSettingsResponse {
  /** The name conversations of this installation are stamped with. */
  environment?: string;
  /** The environment in the application's words (which installation and database); shown instead of the name where present. */
  environmentLabel?: string | null;
  settings?: AgentRuntimeSettingsValues | null;
  effectiveDefaults?: AgentRuntimeSettingsValues | null;
  selectableModelNames?: string[] | null;
  selectableReasoningEfforts?: string[] | null;
  minCompactionTriggerTokens?: number;
  maxCompactionTriggerTokens?: number;
  requestSnapshotRetentionDays?: number | null;
  isSettingsTableAvailable?: boolean;
  recentChanges?: AdminWireSet<AgentRuntimeSettingChange> | null;
}

/** One agent space of a period (`AgentControlPanelSpace`); without a space id: the conversations at account level. */
export interface AgentControlPanelSpace {
  agentSpaceId?: number | null;
  kind?: string | null;
  label?: string;
  /** True: the row of the conversations without a space. */
  isAccountLevel?: boolean;
  ownerAccountId?: number | null;
  /** How the application names the owner; absent when it names none. */
  ownerLabel?: string | null;
  timezone?: string | null;
  conversationCount?: number;
  newestConversationAt?: string | null;
}

export interface AgentControlPanelSpacesArg {
  from?: string;
  to?: string;
  limit?: number;
}

/** `GET {prefix}/spaces`. */
export interface AgentControlPanelSpacesResponse {
  rangeFrom?: string;
  rangeTo?: string;
  /** The spaces (`AgentControlPanelSpaces`, an object set; read through `wireElementsOf`). */
  spaces?: AdminWireSet<AgentControlPanelSpace> | null;
}

export type AgentBudgetMeterKind = "TOTAL" | "ACCOUNT" | "SCHEDULED_RUNS";

/** One budget meter (`AgentBudgetMeter`). */
export interface AgentBudgetMeter {
  kind?: AgentBudgetMeterKind | string;
  accountId?: number | null;
  label?: string | null;
  spentInUSD?: number | null;
  capInUSD?: number | null;
  /** The period the meter sums; `periodTo` absent = up to now. */
  periodFrom?: string | null;
  periodTo?: string | null;
}

/** The budget meters of the current period (`AgentBudgetMeters`, an object set: the meters are its `elements`). */
export interface AgentBudgetMeters {
  periodFrom?: string | null;
  periodTo?: string | null;
  /** The meters: the total first, then the runs of schedules, then the accounts by spend. */
  elements?: readonly AgentBudgetMeter[] | null;
  hasCaps?: boolean;
  /** True: the spend is the application's (its usage log), the same source as the cost of the statistics. */
  isSpendOfTheApplication?: boolean;
  /** `APPLICATION` or `MESSAGE_ROWS`. */
  spendSource?: string;
  spendDataAvailableFrom?: string | null;
}

/** `GET {prefix}/budgets`. */
export interface AgentBudgetsResponse {
  budgets?: AgentBudgetMeters | null;
}
