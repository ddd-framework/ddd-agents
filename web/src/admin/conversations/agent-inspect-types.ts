import type {
  ConversationFileChange,
  ConversationToolCallOutcome,
  ConversationTraceChatThread,
  ConversationTraceDecision,
  ConversationTraceNotableIssue,
  ConversationTraceLevel,
  ConversationTraceMessage,
  ConversationTraceStep,
  ConversationTraceSubAgent,
  ConversationTraceWindowMode,
  ConversationTurnTrace,
} from "../../contract/conversation-trace";
import type { WireTraceTaskPlanItem } from "../../client/http/agents-http-trace-wire";
import type { WireSet, WireStepConfirmationResponse } from "../../client/http/agents-http-wire";
import type { AdminWireSet } from "../wire/admin-wire";

/**
 * The shapes of the conversation inspection routes (`AdminAgentConversationsInspectTrait`,
 * `AdminAgentConversationsDriveTrait`). The answers of the list, the metrics, the header and the delegation and sandbox
 * reads keep the server's field names, every field optional; the trace is mapped onto the conversation contract's
 * trace with the admin facts beside it (`mapAgentInspectTrace`).
 */

// ── Vocabulary ───────────────────────────────────────────────────────────────────────────────────────────────────

/** The segments of the list (`AgentInspectFilters::SEGMENT_*`). */
export const AGENT_INSPECT_SEGMENTS = ["ALL", "RUNNING", "AWAITING_OWNER", "WITH_PROBLEMS", "SCHEDULED", "SUB_AGENTS"] as const;
export type AgentInspectSegment = (typeof AGENT_INSPECT_SEGMENTS)[number];

/** The orders of the list (`AgentInspectFilters::SORT_*`); `LAST_ACTIVITY` is the server's default. */
export const AGENT_INSPECT_SORT_ORDERS = ["LAST_ACTIVITY", "CREATED", "COST"] as const;
export type AgentInspectSortOrder = (typeof AGENT_INSPECT_SORT_ORDERS)[number];

/** The run states a conversation is listed by. */
export const AGENT_INSPECT_RUN_STATES = ["IDLE", "QUEUED", "RUNNING", "AWAITING_DELEGATES", "COMPLETED", "FAILED", "CANCELLED"] as const;
export type AgentInspectRunState = (typeof AGENT_INSPECT_RUN_STATES)[number];

/** The origins the package itself knows; an application adds its own initiator types. */
export const AGENT_INSPECT_ORIGINS = ["OWNER", "SLACK", "DELEGATION", "SCHEDULE", "ADMIN_TASK", "PHONE_CALL", "EXTERNAL_AGENT"] as const;

// ── List and metrics ─────────────────────────────────────────────────────────────────────────────────────────────

/** `AgentInspectLabel`: the application's label of an account or an agent space. */
export interface AgentInspectLabel {
  id?: number | null;
  label?: string | null;
  /** A second line (the kind of the space, the role of the account). */
  description?: string | null;
}

/** `AgentInspectedConversation`: one row of the list; cost and tokens are those of the conversation's tree. */
export interface AgentInspectedConversation {
  aiConversationId?: number | null;
  rootConversationId?: number | null;
  accountId?: number | null;
  agentSpaceId?: number | null;
  title?: string | null;
  purposeName?: string | null;
  /** The start of the first message of the owner, and of the newest answer of the assistant. */
  firstOwnerTextExcerpt?: string | null;
  lastAnswerTextExcerpt?: string | null;
  runState?: string | null;
  initiatorType?: string | null;
  isSubAgentConversation?: boolean | null;
  scheduleId?: number | null;
  created?: string | null;
  lastActivityAt?: string | null;
  lastMessageAt?: string | null;
  runHeartbeatAt?: string | null;
  costInUSD?: number | null;
  overheadCostsInUSD?: number | null;
  inputTokens?: number | null;
  outputTokens?: number | null;
  cachedInputTokens?: number | null;
  turnCount?: number | null;
  messageCount?: number | null;
  failedRowCount?: number | null;
  modelNames?: string[] | null;
  /** Those models as the model catalog names them ("GPT-6 Luna"), in the order of the names. */
  modelLabels?: string[] | null;
  subAgentCount?: number | null;
  /** Where the conversation runs in a chat channel (the channel chip); absent outside one. */
  chatPlace?: AgentInspectChatPlace | null;
}

/** `AgentTraceChatPlace`: where a listed conversation runs in a chat channel. */
export interface AgentInspectChatPlace {
  agentConnectionId?: number | null;
  /** The conversation in the chat connection's view. */
  agentConnectionThreadId?: number | null;
  provider?: string | null;
  channelId?: string | null;
  /** The channel's label; null for a direct conversation. */
  place?: string | null;
  /** `CHANNEL`, `THREAD` or `DIRECT`. */
  scope?: string | null;
}

/** The filters of `GET /list` and `GET /metrics`, as the request carries them. */
export interface AgentInspectListArg {
  /** The first day of the period of last activity (`YYYY-MM-DD`, UTC, inclusive). */
  from?: string;
  /** The last day of the period (`YYYY-MM-DD`, UTC, inclusive). */
  to?: string;
  accountIds?: readonly number[];
  agentSpaceIds?: readonly number[];
  runStates?: readonly string[];
  purposeName?: string;
  origin?: string;
  /** With origin `SLACK`: only the conversations of this channel. */
  chatChannelId?: string;
  modelName?: string;
  toolName?: string;
  loadedSkillName?: string;
  minimumCostInUSD?: number;
  search?: string;
  segment?: AgentInspectSegment;
  /** The order of the list; left out = last activity first. The metrics ignore it. */
  sortBy?: AgentInspectSortOrder;
  /** Lists the runs of evaluation suites too (they are left out by default). */
  includeEvalRuns?: boolean;
  limit?: number;
  offset?: number;
}

/** `GET /list`: the page (`AgentInspectedConversations`, an object set: its conversations under `elements`) and the labels. */
export interface AgentInspectConversationsResponse {
  conversations?: AdminWireSet<AgentInspectedConversation> | null;
  hasMore?: boolean | null;
  limit?: number | null;
  offset?: number | null;
  accountLabels?: AdminWireSet<AgentInspectLabel> | null;
  agentSpaceLabels?: AdminWireSet<AgentInspectLabel> | null;
}

/** `AgentInspectMetric`: a figure of the period and of the period of equal length before. */
export interface AgentInspectMetric {
  value?: number | null;
  previousValue?: number | null;
}

/** `AgentInspectMetrics`. */
export interface AgentInspectMetrics {
  activeFrom?: string | null;
  activeUntil?: string | null;
  previousActiveFrom?: string | null;
  previousActiveUntil?: string | null;
  conversationCount?: AgentInspectMetric | null;
  costInUSD?: AgentInspectMetric | null;
  /** `USAGE_LOG` / `MESSAGE_ROWS` (the period cost, same figure as the control-panel statistics) or `CONVERSATION_TREES` (a narrowed list). */
  costSource?: string | null;
  /** First day the cost source holds data for (`Y-m-d`); null when unknown. */
  costDataAvailableFrom?: string | null;
  averageCostInUSD?: AgentInspectMetric | null;
  conversationWithErrorsCount?: AgentInspectMetric | null;
  cacheHitPercent?: AgentInspectMetric | null;
  medianAnswerSeconds?: AgentInspectMetric | null;
}

/** `AgentInspectSegmentCount`: the conversations one segment lists under the list's other filters. */
export interface AgentInspectSegmentCount {
  segment?: string | null;
  conversationCount?: number | null;
}

/** `GET /metrics`. */
export interface AgentInspectMetricsResponse {
  metrics?: AgentInspectMetrics | null;
  /** Per segment, under the list's filters (its period as the list reads it); a server before the counts sends none. */
  segmentCounts?: AdminWireSet<AgentInspectSegmentCount> | null;
}

// ── One conversation ─────────────────────────────────────────────────────────────────────────────────────────────

/** `AgentInspectConversationHeader`. */
export interface AgentInspectConversationHeader {
  aiConversationId?: number | null;
  rootConversationId?: number | null;
  delegatedFromMessageId?: number | null;
  accountId?: number | null;
  agentSpaceId?: number | null;
  title?: string | null;
  purposeName?: string | null;
  initiatorType?: string | null;
  scheduleId?: number | null;
  created?: string | null;
  lastInboundMessageAt?: string | null;
  modelName?: string | null;
  /** The configured model (`modelName`) as the model catalog names it ("GPT-6 Luna"). */
  modelLabel?: string | null;
  modelNameOverride?: string | null;
  reasoningEffort?: string | null;
  runSettingsOverrideCount?: number | null;
  budgetBypass?: boolean | null;
  storesFullRequestSnapshots?: boolean | null;
  /** The sum of the four parts below. */
  treeCostInUSD?: number | null;
  /** What the model calls of the conversation itself cost. */
  modelCallsCostInUSD?: number | null;
  /** What the tool executions of the conversation itself booked. */
  toolExecutionCostInUSD?: number | null;
  /** The overhead booked on the conversation itself (overhead exists per conversation, never per step). */
  overheadCostInUSD?: number | null;
  /** What the other conversations of the tree cost (sub-agents, supervisor), their overhead included; 0 on a sub-agent's header. */
  subAgentsCostInUSD?: number | null;
  treeOverheadCostsInUSD?: number | null;
  treeInputTokens?: number | null;
  treeOutputTokens?: number | null;
  treeCachedInputTokens?: number | null;
  treeConversationCount?: number | null;
  turnCount?: number | null;
  modelCallCount?: number | null;
  toolCallCount?: number | null;
  failedRowCount?: number | null;
  messageCount?: number | null;
  runState?: string | null;
  isRunLive?: boolean | null;
  runHeartbeatAt?: string | null;
  resumeAttempts?: number | null;
  taskPlanTitle?: string | null;
  taskPlanItemCount?: number | null;
  taskPlanOpenItemCount?: number | null;
  taskPlanDoneItemCount?: number | null;
  taskPlanBlockedItemCount?: number | null;
  /** The plan's items with their state: the open plan, or the newest snapshot once the plan is closed (a set on the wire). */
  taskPlanItems?: WireSet<WireTraceTaskPlanItem> | null;
  /** True when the plan figures come from the newest snapshot of a closed plan. */
  isTaskPlanClosed?: boolean | null;
  contextTokens?: number | null;
  contextThresholdTokens?: number | null;
  contextFillPercent?: number | null;
  compactionNodeCount?: number | null;
  loadedSkillCount?: number | null;
  loadedToolCount?: number | null;
}

/** `GET /{id}`. */
export interface AgentInspectConversationResponse {
  header?: AgentInspectConversationHeader | null;
  accountLabel?: AgentInspectLabel | null;
  agentSpaceLabel?: AgentInspectLabel | null;
}

export interface AgentInspectConversationArg {
  conversationId: number | string;
}

/** Which turns `GET /{id}/trace` returns. */
export interface AgentInspectTraceArg extends AgentInspectConversationArg {
  detailLevel?: ConversationTraceLevel;
  fromTurnNumber?: number;
  limit?: number;
  afterMessageIndex?: number;
  includeTruncated?: boolean;
  /** Only the steps (and turns) that worked on this record; ignored by the server at level RESULT. */
  onlySubjectEntityClass?: string;
  onlySubjectEntityId?: number;
}

/** `GET /{id}/trace` as sent: `AgentTurnTraces` under `trace`. */
export interface AgentInspectTraceResponse {
  trace?: unknown;
}

// ── The trace as the admin reads it ──────────────────────────────────────────────────────────────────────────────

/** `AgentTraceCompaction`: one compaction node. */
export interface AgentInspectCompactionNode {
  compactionNodeId?: number | null;
  /** 0 = over stored rows, higher = over nodes. */
  level?: number | null;
  coveredFromMessageIndex?: number | null;
  coveredToMessageIndex?: number | null;
  coveredMessageCount?: number | null;
  coveredTokens?: number | null;
  summaryTokens?: number | null;
  modelName?: string | null;
  fromRawMessages?: boolean | null;
  createdAt?: string | null;
  /** Debug level: the summary. */
  summaryText?: string | null;
  isSummaryCut?: boolean | null;
}

/** The facts of a model call the conversation contract leaves out. */
export interface AgentInspectModelCallFacts {
  wireApi: string | null;
  cacheWriteTokens: number | null;
  /** The forced tool choice of the call (`none` = a step without tools). */
  forceToolChoice: string | null;
  providerCallMs: number | null;
  loopOverheadMs: number | null;
  hasStoredPayload: boolean;
}

/** A side decision of a turn, as the conversation contract carries it. */
export type AgentInspectDecision = ConversationTraceDecision;

/** A sub-agent with the facts of its delegation. */
export interface AgentInspectSubAgent extends ConversationTraceSubAgent {
  delegateCallMessageId: number | null;
  requestedByToolName: string | null;
  notifiesParentWithoutResuming: boolean;
  /** The run state of the sub-agent's conversation. */
  childRunState: string | null;
  /** The tokens are the total of the sub-agent's conversation, because its runs carry no stamp of their own. */
  tokensAreChildConversationTotal: boolean;
  /** When each run was queued, by run number (the swimlanes start a queued run there). */
  queuedAtByRunNumber: Record<number, string>;
}

/** A file change with what the files table reads beside the contract's fields. */
export interface AgentInspectFileChange extends ConversationFileChange {
  conversationId: number | null;
  messageId: number | null;
  toolName: string | null;
  changedAt: string | null;
  hasStoredDiff: boolean;
}

/** One step of a turn: the contract's step and the admin facts of its row. */
export interface AgentInspectStep extends ConversationTraceStep {
  /** The id a link names the step by (`?step=`): the server's, else the step's key in its turn. */
  stepId: string;
  /** The message whose context composition is this model call's (the call's own message unless the server names another). */
  contextMessageId: number | null;
  /** The position of the step's message (`indexInConversation`): where a truncation starts. */
  messageIndex: number | null;
  detailKind: string | null;
  isSilent: boolean;
  /** The row belongs to a branch an admin truncated. */
  isTruncated: boolean;
  isCallToolWithoutToolName: boolean;
  wasRefusedByGate: boolean;
  wasRefusedAsDuplicate: boolean;
  wasRefusedAsFinal: boolean;
  wasRemovedForSecurity: boolean;
  errorCode: string | null;
  executionCostInUsd: number | null;
  modelCallFacts: AgentInspectModelCallFacts | null;
  /** The loaded skills are those of the model call before (the server sends them only when they changed). */
  loadedSkillsSameAsPreviousModelCall: boolean;
  /** The compaction node a `COMPACTION` step wrote, with the messages it covers. */
  compactionNode: AgentInspectCompactionNode | null;
  signalSource: string | null;
  signalText: string | null;
  eventKind: string | null;
  eventSite: string | null;
  eventSubject: string | null;
  eventPayloadExcerpt: string | null;
  subAgent: AgentInspectSubAgent | null;
  fileChanges: AgentInspectFileChange[];
}

/** One turn: the contract's turn and what the admin reads of its start and its end. */
export interface AgentInspectTurn extends ConversationTurnTrace {
  /** The position of the message that started the turn (`indexInConversation`). */
  initiatorMessageIndex: number | null;
  /** The start of the initiator's text (the trace carries no more). */
  initiatorTextExcerpt: string | null;
  /** `OWNER`, `SIGNAL`, `ORCHESTRATOR` or `PLATFORM`. */
  initiatorAuthor: string | null;
  initiatorSignalSource: string | null;
  endedAt: string | null;
  isTruncated: boolean;
  modelCallCount: number;
  toolCallCount: number;
  subAgentCount: number;
  /** The assistant's text messages of the turn, in order. */
  answerMessageIds: number[];
  steps: AgentInspectStep[];
}

/** `AgentTurnTraces` as the admin reads it. */
export interface AgentInspectTrace {
  conversationId: number | null;
  level: ConversationTraceLevel;
  /** Oldest first. */
  turns: AgentInspectTurn[];
  /** How the window was asked for; null when the server does not say. */
  windowMode: ConversationTraceWindowMode | null;
  totalTurnCount: number;
  /** The numbers of the first and the last turn of `turns`; null without turns. */
  firstTurnNumber: number | null;
  lastTurnNumber: number | null;
  /** Facts of a page read (`NEWEST`, `FROM_TURN`); both false on a follow-up read. */
  hasOlderTurns: boolean;
  hasNewerTurns: boolean;
  newestMessageIndex: number | null;
  isRunLive: boolean;
  runState: string | null;
  /** The union of the notable issues of the loaded rounds ("Notable in the conversation"); empty without any. */
  notableIssues: ConversationTraceNotableIssue[];
  /** Where the conversation runs in a chat channel; null outside one. */
  chatThread: ConversationTraceChatThread | null;
}

// ── Delegation, sandbox, files ───────────────────────────────────────────────────────────────────────────────────

/** `AgentInspectDelegationBatch`. */
export interface AgentInspectDelegationBatch {
  delegationBatchId?: number | null;
  spawnedByMessageId?: number | null;
  expectedDelegationCount?: number | null;
  /** When the parent resumes (`ALL`, `ANY`, `QUORUM`, `BACKGROUND`, …). */
  delegateWakeCondition?: string | null;
  quorumSuccessThreshold?: number | null;
  timeoutSeconds?: number | null;
  createdAt?: string | null;
  deadlineAt?: string | null;
  settledAt?: string | null;
  foldedAt?: string | null;
}

/** `AgentInspectWaitingWindow`: a window in which the conversation waited for sub-agents. */
export interface AgentInspectWaitingWindow {
  startedAt?: string | null;
  /** Null while the waiting lasts. */
  endedAt?: string | null;
  delegationBatchIds?: number[] | null;
  /** The `delegate` call messages whose runs without a batch row lie in the window. */
  delegateCallMessageIds?: number[] | null;
  /** What the window was derived from: `DELEGATION_BATCHES`, `SUB_AGENT_RUNS` (the times of runs without a batch row) or `BOTH`. */
  source?: string | null;
}

/** `GET /{id}/delegations` as sent (`AgentInspectDelegationTree` under `delegationTree`). */
export interface AgentInspectDelegationsResponse {
  delegationTree?: {
    aiConversationId?: number | null;
    runState?: string | null;
    subAgents?: unknown;
    batches?: AgentInspectDelegationBatch[] | null;
    waitingWindows?: AgentInspectWaitingWindow[] | null;
    waitingWindowSource?: string | null;
  } | null;
}

/** The delegation tree with its sub-agents mapped. */
export interface AgentInspectDelegationTree {
  conversationId: number | null;
  runState: string | null;
  subAgents: AgentInspectSubAgent[];
  batches: AgentInspectDelegationBatch[];
  waitingWindows: AgentInspectWaitingWindow[];
  /** What the waiting windows were derived from (`DELEGATION_BATCHES`, `SUB_AGENT_RUNS`, `BOTH`); null without windows. */
  waitingWindowSource: string | null;
}

/** `GET /{id}/fileChanges` as sent. */
export interface AgentInspectFileChangesResponse {
  fileChanges?: unknown;
}

/** `GET /{id}/workedSubjects`: one page (keyset over the row id). */
export interface AgentInspectWorkedSubjectsArg extends AgentInspectConversationArg {
  afterId?: number;
  limit?: number;
}

/** `GET /{id}/workedSubjects`. */
export interface AgentInspectWorkedSubjectsResponse {
  workedSubjects?: unknown;
  /** The `afterId` of the next page; absent or null when this page is the last. */
  nextAfterId?: number | null;
}

/** `GET /{id}/backgroundJobs`: the background jobs of the conversation's tree (`AgentBackgroundJobs` under `elements`). */
export interface AgentInspectBackgroundJobsResponse {
  elements?: unknown;
}

/** What a background job's work answered when it ended (`AgentBackgroundJobOutcome`). */
export interface AgentInspectBackgroundJobOutcome {
  /** What the agent read: shortened, with the location of the whole result where the provider kept one. */
  text: string | null;
  fullResultLocation: string | null;
  exitCode: number | null;
  runSeconds: number | null;
}

/**
 * One background job of the conversation's tree with every stored field (`AgentBackgroundJob`): the inspection sees
 * the provider's reference and workspace the owner's chat never reads.
 */
export interface AgentInspectBackgroundJob {
  id: number;
  rootConversationId: number | null;
  /** The conversation whose tool call started it (a sub-agent's own id when a sub-agent started it). */
  startedByConversationId: number | null;
  toolCallMessageId: number | null;
  toolCallId: string | null;
  toolName: string | null;
  workspaceKey: string | null;
  kind: string | null;
  reference: string | null;
  label: string;
  /** `RUNNING`, `SUCCEEDED`, `FAILED`, `TIMED_OUT`, `CANCELLED` or `LOST`. */
  state: string | null;
  /** `RESUME` or `WITHOUT_RESUME`. */
  delivery: string | null;
  liveStatus: string | null;
  liveNote: string | null;
  startedAt: string | null;
  dueAt: string | null;
  deadlineAt: string | null;
  nextCheckAt: string | null;
  lastCheckedAt: string | null;
  checkCount: number;
  endedAt: string | null;
  reportedAt: string | null;
  reportKind: string | null;
  outcome: AgentInspectBackgroundJobOutcome | null;
}

/**
 * One record a writing call of the conversation (or of a sub-agent of it) changed or tried to change: the
 * conversation's worked record (`AIConversationWorkedSubjectEntry`). Facts only; `name` and `link` come from the
 * application's describer and are data, never markup.
 */
export interface AgentInspectWorkedSubject {
  /** The conversation of the calls (a sub-agent's own id when a sub-agent worked on the record). */
  conversationId: number | null;
  rootConversationId: number | null;
  /** The fully qualified class of the record. */
  subjectEntityClass: string;
  subjectEntityId: number;
  /** Writing calls on the record that ran (or failed after they wrote). */
  writeCallCount: number;
  /** Writing calls on the record held for the owner. */
  heldCallCount: number;
  firstToolCallId: string | null;
  lastToolCallId: string | null;
  firstWorkedAt: string | null;
  lastWorkedAt: string | null;
  name: string | null;
  link: string | null;
}

export interface AgentInspectFileChangeArg extends AgentInspectConversationArg {
  fileChangeId: number | string;
}

/** `GET /{id}/fileChanges/{fileChangeId}/diff`. */
export interface AgentInspectFileChangeDiffResponse {
  fileChange?: unknown;
  /** The whole diff; null for a change without one. */
  diff?: string | null;
}

/** `GET /{id}/sandbox` as sent (`AgentInspectSandboxChronicle` under `sandboxChronicle`). */
export interface AgentInspectSandboxResponse {
  sandboxChronicle?: {
    aiConversationId?: number | null;
    entries?: unknown;
    mounts?: unknown;
    commandCount?: number | null;
    fileChangeCount?: number | null;
    linesAdded?: number | null;
    linesRemoved?: number | null;
  } | null;
}

/** One entry of the sandbox chronicle: a shell command or a file change. */
export interface AgentInspectSandboxEntry {
  key: string;
  kind: "COMMAND" | "FILE_CHANGE";
  at: string | null;
  messageId: number | null;
  messageIndex: number | null;
  toolName: string | null;
  status: string | null;
  terminal: ConversationTraceStep["terminal"];
  fileChange: AgentInspectFileChange | null;
}

/** `AgentInspectTouchedFile`. */
export interface AgentInspectTouchedFile {
  path: string;
  changeCount: number;
  lastChangeType: string | null;
  linesAdded: number;
  linesRemoved: number;
  /** The changes of the file, oldest first. */
  history: AgentInspectFileChange[];
}

/** `AgentInspectTouchedMount`. */
export interface AgentInspectTouchedMount {
  mountKind: string | null;
  mountName: string | null;
  driveSpaceId: number | null;
  files: AgentInspectTouchedFile[];
}

/** The sandbox chronicle with its entries and mounts mapped. */
export interface AgentInspectSandboxChronicle {
  conversationId: number | null;
  entries: AgentInspectSandboxEntry[];
  mounts: AgentInspectTouchedMount[];
  commandCount: number;
  fileChangeCount: number;
  linesAdded: number;
  linesRemoved: number;
}

/** `GET /{id}/compactionNodes`. */
export interface AgentInspectCompactionNodesResponse {
  compactionNodes?: AdminWireSet<AgentInspectCompactionNode> | null;
}

export interface AgentInspectMessageRouteArg extends AgentInspectConversationArg {
  messageId: number | string;
}

/** `GET /{id}/messages/{messageId}/text` as sent: an `AgentTraceMessage` with the whole text under `message`. */
export interface AgentInspectMessageTextResponse {
  message?: unknown;
}

/** The step lines of an inspected conversation's turn, read-only (`GET /{id}/activity`; `mapWireConversationActivity` reads the answer). */
export interface AgentInspectActivityArg extends AgentInspectConversationArg {
  /** The message that started the turn the lines follow; absent: the newest turn. */
  turnMessageId?: number | null;
}

/** One stored step of an inspected conversation (`GET /{id}/stepConfirmations/{stepConfirmationId}`). */
export interface AgentInspectStepConfirmationArg extends AgentInspectConversationArg {
  stepConfirmationId: number | string;
}

/** `GET /{id}/stepConfirmations/{stepConfirmationId}` as sent (`AIConversationStepConfirmationGetResponseDto`; `mapWireStepConfirmation` reads it). */
export type AgentInspectStepConfirmationResponse = WireStepConfirmationResponse;

/** `GET /{id}/realtimeToken` as sent: the read grant of the conversation's change signal. */
export interface AgentInspectRealtimeTokenResponse {
  token: string;
  path: string;
  conversationId: number;
  expiresInSeconds: number;
}

/** A message of a turn with its text (`AgentTraceMessage`). */
export type AgentInspectMessage = ConversationTraceMessage;

/** `GET /{id}/toolCalls/{messageId}/result`. */
export interface AgentInspectToolCallResultResponse {
  messageId?: number | null;
  result?: string | null;
  resultChars?: number | null;
}

// ── Admin actions ────────────────────────────────────────────────────────────────────────────────────────────────

/** `RunSettingsOverride`, the switches the action dialog offers; a field left out stays as it is. */
export interface AgentInspectRunSettingsOverride {
  /** The kill switch of every decision site. */
  decisionModelOff?: boolean;
  /** `inherit`, `off`, `low`, `medium`, `high`. */
  decisionModelReasoningEffort?: string;
  /** `inherit`, `chatCompletions`, `responses`, `messages`. */
  agentWireApi?: string;
  [setting: string]: unknown;
}

/** `POST /{id}/drive`. */
export interface AgentInspectDriveArg extends AgentInspectConversationArg {
  message: string;
  aiModelName?: string;
  budgetBypass?: boolean;
  /** Truncates from this position (`indexInConversation`) before the message is written. */
  truncateFromIndex?: number;
  runSettingsOverride?: AgentInspectRunSettingsOverride;
  /** The turn runs on a worker (default) or inside the request. */
  async?: boolean;
}

export interface AgentInspectDriveResponse {
  aiConversationId?: number | null;
  runState?: string | null;
  isAsync?: boolean | null;
}

/** `POST /{id}/truncate`. */
export interface AgentInspectTruncateArg extends AgentInspectConversationArg {
  fromIndex: number;
}

export interface AgentInspectTruncateResponse {
  truncatedMessageCount?: number | null;
}

/** `POST /{id}/runSettings`. */
export interface AgentInspectRunSettingsArg extends AgentInspectConversationArg {
  runSettingsOverride: AgentInspectRunSettingsOverride;
}

export interface AgentInspectRunSettingsResponse {
  runSettings?: Record<string, unknown> | null;
}

/** `AgentToolCallReplay`: the answer of a tool run again with the stored arguments. */
export interface AgentInspectToolCallReplay {
  messageId?: number | null;
  toolName?: string | null;
  argumentsJson?: string | null;
  result?: string | null;
  resultChars?: number | null;
  isResultCut?: boolean | null;
  isError?: boolean | null;
  durationMs?: number | null;
  isSameAsStoredResult?: boolean | null;
}

/** `POST /{id}/toolCalls/{messageId}/replay`. */
export interface AgentInspectToolCallReplayResponse {
  replay?: AgentInspectToolCallReplay | null;
}

/** `POST /{id}/cancel` and `POST /{id}/stop`. */
export interface AgentInspectRunControlResponse {
  runState?: string | null;
  [field: string]: unknown;
}

// ── Workspace files and runs ───────────────────────────────────

/** The drive's state of a file for the reader (`AgentConversationFileState`); `UNKNOWN` filters the files without one. */
export const AGENT_INSPECT_FILE_STATES = ["RELEASED", "PENDING_SCAN", "BLOCKED", "QUARANTINED", "MISSING"] as const;
export type AgentInspectFileState = (typeof AGENT_INSPECT_FILE_STATES)[number];

/** `GET /{id}/workspaceFiles`: the filters of the tab, lists comma-separated on the wire. */
export interface AgentInspectWorkspaceFilesArg extends AgentInspectConversationArg {
  /** Only the files of this round. */
  turnNumber?: number;
  /** Only these change types (`DOWNLOADED`, `ADDED`, `MODIFIED` …). */
  changeTypes?: readonly string[];
  /** Only these states; `UNKNOWN` = the files without a state. */
  states?: readonly string[];
  onlyPosted?: boolean;
  onlyShown?: boolean;
  /** Only the files a background job stored. */
  agentBackgroundJobId?: number;
  /** Only the files of one step. */
  stepId?: string;
  /** Default 200, at most 500. */
  limit?: number;
  offset?: number;
}

export interface AgentInspectWorkspaceFilesResponse {
  workspace?: unknown;
}

/** One file of the conversation (`AgentInspectConversationFile`). */
export interface AgentInspectWorkspaceFile {
  /** `FILE_CHANGE`: a recorded change; `OUTCOME`: a file a call's outcome names without a change row. */
  origin: "FILE_CHANGE" | "OUTCOME";
  file: AgentInspectFileChange;
  turnNumber: number | null;
  stepId: string | null;
  folder: string | null;
  /** The drive's state for the reader; null when the reader may not see it in the drive or none is known. */
  state: AgentInspectFileState | null;
  /** The reader may see the file in the drive (preview, download, state). */
  isVisibleToReader: boolean;
  /** Why the reader may not see it (data, English). */
  refusalReason: string | null;
  /** A widget of the conversation shows the file. */
  isShown: boolean;
  /** An outbound chat message carried the file. */
  isPosted: boolean;
}

/** A file a call looked for and did not store (`AgentInspectMissingFile`): an issue of its outcome. */
export interface AgentInspectMissingFile {
  turnNumber: number | null;
  stepId: string | null;
  toolName: string | null;
  subjectKey: string | null;
  subjectLabel: string | null;
  reasonCode: string;
  targetLabel: string | null;
}

/** A count per round, for the chips of the round filter. */
export interface AgentInspectRoundCount {
  turnNumber: number;
  count: number;
}

/** A page of the conversation's files with the sums of all of them (`AgentInspectConversationFilesPage`). */
export interface AgentInspectWorkspace {
  files: AgentInspectWorkspaceFile[];
  /** Files that match the filter. */
  totalCount: number;
  /** Files of the conversation, whatever the filter. */
  allFileCount: number;
  allByteCount: number;
  releasedCount: number;
  pendingScanCount: number;
  blockedCount: number;
  /** Files without a state for the reader (no drive right, no drive file). */
  withoutStateCount: number;
  /** Bytes of the files that match the filter (a round's size when the filter is a round). */
  matchingByteCount: number;
  /** Released / waiting for the scan / blocked among the files that match the filter (for the reader). */
  matchingReleasedCount: number;
  matchingPendingScanCount: number;
  matchingBlockedCount: number;
  /** Files per round, each file once in the round of the first step that stored or named it (the one count). */
  roundCounts: AgentInspectRoundCount[];
  missingFiles: AgentInspectMissingFile[];
  limit: number;
  offset: number;
  /** The host shows the scan state to every reader of the conversation, not only to a reader with drive rights. */
  isScanStateShownToEveryReader: boolean;
  /** The outcomes of the steps the files of this page belong to, once per step (the group heads). */
  stepOutcomes: AgentInspectStepOutcome[];
}

/** The outcome of a step of the workspace page (`AgentInspectStepOutcome`), without its file references. */
export interface AgentInspectStepOutcome {
  stepId: string;
  toolName: string | null;
  outcome: ConversationToolCallOutcome;
}

/** `GET /{id}/runs`. */
export interface AgentInspectRunsArg extends AgentInspectConversationArg {
  turnNumber?: number;
}

export interface AgentInspectRunsResponse {
  runs?: unknown;
  roundCounts?: unknown;
  countedRunCount?: unknown;
  hasRunningRun?: unknown;
}

/** One run of a background-job tool (`AgentInspectRun`): detached as a job, or ended in its step. */
export interface AgentInspectRun {
  /** `JOB`: it ran as a background job; `IN_STEP`: it ended within the detach window ("ran in the step"). */
  kind: "JOB" | "IN_STEP";
  turnNumber: number | null;
  stepId: string | null;
  toolCallMessageId: number | null;
  toolName: string | null;
  state: string | null;
  startedAt: string | null;
  endedAt: string | null;
  durationMs: number | null;
  foregroundMs: number | null;
  detachWindowMs: number | null;
  outcome: ConversationToolCallOutcome | null;
  fileCount: number;
  backgroundJob: AgentInspectBackgroundJob | null;
  /**
   * The run counts (chip, tab counter, line at its step): it detached, stored files, carries a notice, failed or held
   * the turn past the detach window. A short run without any of these is listed only ("kurz").
   */
  isCounted: boolean;
}

/** The runs of the conversation and their counts per round (counted runs only). */
export interface AgentInspectRuns {
  runs: AgentInspectRun[];
  roundCounts: AgentInspectRoundCount[];
  /** Counted runs of the conversation, whatever the filter: the tab's counter. */
  countedRunCount: number;
  /** A run of the conversation still runs, whatever the filter: the live dot of the tab's counter. */
  hasRunningRun: boolean;
}
