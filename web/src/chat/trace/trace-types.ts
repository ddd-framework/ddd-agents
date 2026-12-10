import type { ComponentType, ReactNode } from "react";
import type { AgentsIconName } from "../../provider/components";

/**
 * The data the trace blocks render. The blocks are presentational: a host maps what it read (the client's
 * `getTurnTraces`, a list of its own) onto these shapes. They follow the conversation contract's trace
 * (`contract/conversation-trace.ts`), with every field optional that a block can do without, so a contract step or
 * file change is a valid value as it is.
 */

/**
 * How much of a turn's trace the chat shows: `summary` nothing but the result, `normal` the steps folded with their
 * narrated lines, `verbose` every step open to its details (tool names, thinking, the turn's figures).
 */
export type TraceViewMode = "summary" | "normal" | "verbose";

export type TraceStepKind =
  | "THINKING"
  | "MODEL_CALL"
  | "TOOL_CALL"
  | "SKILL_LOAD"
  | "SUB_AGENT"
  | "WIDGET"
  | "COMPACTION"
  | "SIGNAL"
  | "DECISION"
  | "TASK_PLAN"
  | "ERROR";

export type TraceToolEffect = "READ" | "WORKSPACE" | "WRITE" | "DELETE";

/** Where a step or a task stands, as its row shows it. */
export type TraceStepState = "running" | "done" | "failed" | "waiting" | "cancelled";

/** A record a step names by id; the host turns the argument name into a label, an icon and a route. */
export interface TraceEntityReference {
  argumentName: string;
  id: number;
}

/** How a host describes a referenced record for its chip. */
export interface TraceEntityDescription {
  /** The chip's text ("Ticket #13082"). */
  label: string;
  /** A small icon before the label (12 px). */
  icon?: ReactNode;
  /** Where the chip links to; a plain chip without it. */
  href?: string | null;
}

export interface TraceModelCall {
  modelName?: string | null;
  effort?: string | null;
  inputTokens?: number | null;
  outputTokens?: number | null;
  cachedInputTokens?: number | null;
  /** The share of the input tokens read from the cache, 0–100. */
  cachePercent?: number | null;
  costInUsd?: number | null;
  reasoningTokens?: number | null;
  cacheWriteTokens?: number | null;
  wireApi?: string | null;
  forcedToolChoice?: string | null;
  providerCallMs?: number | null;
  loopOverheadMs?: number | null;
  hasStoredPayload?: boolean;
  /** The message whose context composition is the context of this call. */
  contextMessageId?: number | null;
  callNumberInTurn?: number | null;
  toolNames?: string[];
  stopReason?: string | null;
  toolDelivery?: string | null;
  retryCount?: number | null;
}

/** A decision the agent's loop took beside the model. */
export interface TraceDecision {
  site?: string | null;
  siteLabel?: string | null;
  subject?: string | null;
  engine?: string | null;
  engineLabel?: string | null;
  mode?: string | null;
  /** `APPLIED`, `DECIDED`, `SHADOW`, `FALLBACK`, `SKIPPED`, as the server stores it. */
  status?: string | null;
  resultSummary?: string | null;
  modelName?: string | null;
  modelVersion?: string | null;
  durationMs?: number | null;
  /** How many decisions of the turn one request answered together; only the first one's row shows the duration. */
  sharedRequestDecisionCount?: number | null;
  /** 0–1. */
  confidence?: number | null;
  probabilities?: { name: string; probability: number }[];
  fallbackReason?: string | null;
  skipReason?: string | null;
  inputJson?: string | null;
  isInputCut?: boolean;
  questionsJson?: string | null;
  isQuestionsCut?: boolean;
  outputJson?: string | null;
  isOutputCut?: boolean;
  outcomeJson?: string | null;
  isOutcomeCut?: boolean;
}

export interface TraceCompaction {
  level?: number | null;
  foldedMessageCount?: number | null;
  foldedFromMessageIndex?: number | null;
  foldedToMessageIndex?: number | null;
  tokensBefore?: number | null;
  tokensAfter?: number | null;
  /** 0–100. */
  compressionPercent?: number | null;
  modelName?: string | null;
  summaryText?: string | null;
  isSummaryCut?: boolean;
  preservedFactsJson?: string | null;
}

export interface TraceSignal {
  source?: string | null;
  kind?: string | null;
  text?: string | null;
  isTextCut?: boolean;
}

export interface TraceWidget {
  type?: string | null;
  emittedBy?: string | null;
  isValid?: boolean;
  title?: string | null;
  summary?: string | null;
  payloadJson?: string | null;
  isPayloadCut?: boolean;
}

export interface TraceSkillLoadEntry {
  name: string;
  type?: string | null;
  /** `LOADED`, `ALREADY_LOADED`, `NOT_LOADED`. */
  outcome?: string | null;
  cause?: string | null;
  residentTokens?: number | null;
  residentTokensWithTools?: number | null;
  tools?: TraceLoadedSkillTool[];
}

/** What a step loaded. */
export interface TraceSkillLoad {
  /** `MODEL`, `PRELOAD`, `TOOL_CALL`. */
  cause?: string | null;
  loadedCount?: number | null;
  notLoadedCount?: number | null;
  requestedNames?: string[];
  skills?: TraceSkillLoadEntry[];
  notLoadedText?: string | null;
}

export interface TraceTaskPlanStepItem {
  key: string;
  numberPath?: string | null;
  depth?: number;
  title: string;
  status?: string | null;
  /** What the server adds about an item (`ConversationTraceTaskPlanItem`): the shown state, the note, the origin, … */
  shownStatus?: string | null;
  statusNote?: string | null;
  requiresUserAction?: boolean;
  retryable?: boolean;
  isSeeded?: boolean;
  isPreResolvedAtSeed?: boolean;
  closesItself?: boolean;
  wasClosedByPlatform?: boolean;
  doneCriterion?: string | null;
  customerProgressStepKey?: string | null;
  instruction?: string | null;
  skillNames?: string[];
  declarations?: { name: string; kind: string; value: string }[];
  evidenceMessageIndex?: number | null;
  platformResolvedAtMessageIndex?: number | null;
}

export interface TraceLoadedSkillTool {
  name: string;
  residentTokens?: number | null;
  usageCount?: number | null;
}

export interface TraceLoadedSkill {
  name: string;
  residentTokens?: number | null;
  isNew?: boolean;
  isAlwaysLoaded?: boolean;
  /** What loaded the skill, as the server names it. */
  cause?: string | null;
  /** `LOADED`, `ALREADY_LOADED`, `NOT_LOADED`, for a skill of a load step. */
  outcome?: string | null;
  tools?: TraceLoadedSkillTool[];
}

export interface TraceTerminal {
  command?: string | null;
  cwd?: string | null;
  exitCode?: number | null;
  durationMs?: number | null;
  output?: string | null;
  errorOutput?: string | null;
  /** The output was shortened where it was recorded. */
  isTruncated?: boolean;
  isBackground?: boolean;
  timedOut?: boolean;
}

export type TraceFileChangeType = "ADDED" | "MODIFIED" | "DELETED" | "RENAMED" | "DIRECTORY_CREATED" | "DOWNLOADED";

export type TraceFileDiffState = "NONE" | "INLINE" | "STORED" | "BINARY" | "TOO_LARGE" | "UNAVAILABLE";

export interface TraceFileChange {
  id?: number | null;
  source?: string | null;
  mountKind?: string | null;
  mountName?: string | null;
  driveSpaceId?: number | null;
  path: string;
  previousPath?: string | null;
  changeType?: TraceFileChangeType | null;
  sizeBefore?: number | null;
  sizeAfter?: number | null;
  sha256Before?: string | null;
  sha256After?: string | null;
  contentType?: string | null;
  isBinary?: boolean;
  linesAdded?: number | null;
  linesRemoved?: number | null;
  diffState?: TraceFileDiffState | null;
  /** Unified diff text: the whole diff (`INLINE`) or its start (`STORED`). */
  diffPreview?: string | null;
  driveNodeId?: number | null;
  driveFileVersionId?: number | null;
  externalRevisionId?: string | null;
  /** A downloaded file: the address it came from (host and path). */
  sourceUrl?: string | null;
  /** The background job whose work stored the file. */
  agentBackgroundJobId?: number | null;
  /** The role of the file for its tool (`image`, `stylesheet`, `logo` …). */
  fileRole?: string | null;
}

/** How a mount is named on a file block: its label and the tint of its chip. */
export interface TraceMountDescription {
  label: string;
  /** own = the reader's own drive, shared = a shared drive, external = a drive of another service. Default neutral. */
  tone?: "own" | "shared" | "external" | "neutral";
}

/** Names the mount of a file change; a string is a label with the default tint of its kind. */
export type TraceDescribeMount = (
  mountKind: string | null,
  mountName: string | null,
  driveSpaceId: number | null,
) => TraceMountDescription | string | null;

export interface TraceSubAgentRun {
  runNumber?: number | null;
  status?: string | null;
  startedAt?: string | null;
  finishedAt?: string | null;
  verdict?: string | null;
  failureReason?: string | null;
  costInUsd?: number | null;
  inputTokens?: number | null;
  outputTokens?: number | null;
}

export interface TraceSubAgent {
  number?: number | null;
  label: string;
  taskText?: string | null;
  /** What the task is: an agent with a task in words, a background job that runs one tool (`toolRun`), an awaited run. */
  taskKind?: "agent" | "toolRun" | "awaitedRun" | null;
  /** The tool a background job runs. */
  toolName?: string | null;
  skillNames?: string[];
  childConversationId?: number | null;
  /** The status of the newest run (`QUEUED`, `RUNNING`, `COMPLETED`, `FAILED`, `CANCELLED`). */
  status?: string | null;
  runs?: TraceSubAgentRun[];
  modelName?: string | null;
  /** That model as the model catalog names it ("GPT-6 Luna"); shown before the words read from `modelName`. */
  modelLabel?: string | null;
  /** The totals of the sub-agent's conversation. */
  costInUsd?: number | null;
  inputTokens?: number | null;
  outputTokens?: number | null;
  cachedInputTokens?: number | null;
  messageCount?: number | null;
}

/** The background job a tool call started, at the step of that call (`ConversationTraceBackgroundJob`). */
export interface TraceBackgroundJob {
  id: number;
  kind?: string | null;
  label?: string | null;
  /** `RUNNING`, `SUCCEEDED`, `FAILED`, `TIMED_OUT`, `CANCELLED` or `LOST`. */
  state?: string | null;
  /** `RUNNING` or `WAITING_FOR_HOST` while it runs. */
  liveStatus?: string | null;
  startedAt?: string | null;
  endedAt?: string | null;
  deadlineAt?: string | null;
  dueAt?: string | null;
  checkCount?: number | null;
  lastCheckedAt?: string | null;
  reportKind?: string | null;
  reportedAt?: string | null;
}

/** One step of a turn, as its row and its detail read it. */
export interface TraceStep {
  /** A key that is stable within the turn. */
  key: string;
  kind: TraceStepKind;
  messageId?: number | null;
  toolName?: string | null;
  toolNameInWords?: string | null;
  deliveredThroughCallTool?: boolean;
  effect?: TraceToolEffect | null;
  /** The stored status of the step's call (`PENDING`, `RUNNING`, `COMPLETED`, `FAILED`, `CANCELLED`, `ERROR`, …). */
  status?: string | null;
  startedAt?: string | null;
  durationMs?: number | null;
  /** The narrated line of the step. */
  line?: string | null;
  entityReferences?: TraceEntityReference[];
  isHeldForConsent?: boolean;
  /** The held write waits for the owner's click on its step widget (no approval card). */
  isAwaitingOwnerClick?: boolean;
  isRefused?: boolean;
  errorText?: string | null;
  errorCode?: string | null;
  wasRetried?: boolean;
  stepId?: string | null;
  toolSkillNames?: string[];
  modelLabel?: string | null;
  skillLoad?: TraceSkillLoad | null;
  taskPlanItems?: TraceTaskPlanStepItem[];
  widgetType?: string | null;
  widget?: TraceWidget | null;
  decision?: TraceDecision | null;
  compaction?: TraceCompaction | null;
  signal?: TraceSignal | null;
  taskPlanTitle?: string | null;
  taskPlanItemCount?: number | null;
  taskPlanOpenItemCount?: number | null;
  taskPlanDoneItemCount?: number | null;
  taskPlanBlockedItemCount?: number | null;
  terminal?: TraceTerminal | null;
  fileChanges?: TraceFileChange[];
  subAgent?: TraceSubAgent | null;
  /** A tool call that started a background job: that job. */
  backgroundJob?: TraceBackgroundJob | null;
  /** The platform-written result row of a detached call: the job whose result it carries (no call of the model). */
  resultOfBackgroundJobId?: number | null;
  argumentsJson?: string | null;
  isArgumentsCut?: boolean;
  result?: string | null;
  resultChars?: number | null;
  isResultCut?: boolean;
  modelCall?: TraceModelCall | null;
  loadedSkills?: TraceLoadedSkill[] | null;
  loadedSkillNames?: string[];
  /** A summary of the model's reasoning, where the provider returned one. */
  thinkingSummary?: string | null;
  /** The text the assistant wrote in the model call of this step, before the call's tools ran. */
  assistantText?: string | null;
  assistantTextChars?: number | null;
  isAssistantTextCut?: boolean;
}

/** The figures of a turn. */
export interface TraceTurnTotals {
  durationMs?: number | null;
  inputTokens?: number | null;
  outputTokens?: number | null;
  cachedInputTokens?: number | null;
  cachePercent?: number | null;
  costInUsd?: number | null;
  /** The model calls of the turn; the tokens above add up the input and output of all of them. */
  modelCallCount?: number | null;
  /** The input tokens of the turn's last model call: what the model read on that call (its context). */
  newestModelCallInputTokens?: number | null;
  stepCount?: number | null;
  commandCount?: number | null;
  fileCount?: number | null;
  linesAdded?: number | null;
  linesRemoved?: number | null;
  modelName?: string | null;
  effort?: string | null;
  outcome?: string | null;
}

/** A link as a host's router draws it (`next/link`, a router link); the blocks render a plain anchor without one. */
export type TraceLinkComponent = ComponentType<{
  href: string;
  className?: string;
  title?: string;
  children?: ReactNode;
}>;

/**
 * What a host binds once for the trace blocks that render steps: its records, links, mounts, money and the callbacks
 * of a file block. Every member is optional; a block without a binding shows the plain value.
 */
export interface TraceHostBindings {
  /** The host's link (an in-app route); a plain anchor otherwise. */
  linkComponent?: TraceLinkComponent;
  /** The chip of a record a step names; null leaves the reference out. Default: no chips. */
  describeEntity?: (reference: TraceEntityReference) => TraceEntityDescription | null;
  /** The route of a record, for a host that only links (`describeEntity` wins when it names an `href`). */
  buildEntityHref?: (argumentName: string, id: number) => string | null;
  describeMount?: TraceDescribeMount;
  /** A cost in the host's currency and format. Default: US dollars. */
  formatCost?: (costInUsd: number) => string;
  /** The icon of a tool's row, for a host that knows its tools. Default: by the tool's effect. */
  resolveToolIcon?: (step: TraceStep) => AgentsIconName | undefined;
  /** Loads the whole diff of a file change whose preview is cut (`STORED`). */
  loadFullDiff?: (fileChange: TraceFileChange) => Promise<string>;
  /** Opens a changed file in the host's viewer. */
  openFileInViewer?: (fileChange: TraceFileChange) => void;
  /**
   * The route of the screen that shows a conversation's sandbox (its commands and touched files), with a file or one
   * change of it preselected when `target` names one. Null: no link. The blocks link the step group of a turn that ran
   * a command or changed a file, and every changed file.
   */
  buildSandboxHref?: (conversationId: number, target: { path?: string; fileChangeId?: number }) => string | null;
  /**
   * Opens what one model call was sent (its context composition, its payload) in a view of the host; `messageId` is
   * the message the composition is read by. The open detail of a model call offers "Context of this call" with it.
   */
  openModelCallContext?: (messageId: number) => void;
  /** Whether the host's viewer can show this file (a file it stores); a block offers "open" only then. Default: every file. */
  canOpenFileInViewer?: (fileChange: TraceFileChange) => boolean;
  /** A small picture of a changed file (a thumbnail), for the preview card of a binary file. */
  renderFileThumbnail?: (fileChange: TraceFileChange) => ReactNode;
  /** The route of a sub-agent's conversation. */
  buildChildConversationHref?: (childConversationId: number) => string | null;
  /** Opens a sub-agent's conversation (when the host has no route for it). */
  openChildConversation?: (childConversationId: number) => void;
  /** The trace of a sub-agent's conversation, loaded by the host when its row opens. */
  renderChildTrace?: (childConversationId: number) => ReactNode;
  /**
   * Further content of the host inside the open detail of a step, below what the step shows itself (the actions of an
   * analysis view on a model call or a tool call). Null or undefined adds nothing; a step that has nothing else to
   * show opens for it.
   */
  renderStepExtras?: (step: TraceStep, viewMode: TraceViewMode) => ReactNode;
  /**
   * The host's marks on the closed row of a step, before its duration (the outcome's chip, "Logo 2/3", "Job #7",
   * "2×"); null or an empty list for none.
   */
  renderStepMeta?: (step: TraceStep, viewMode: TraceViewMode) => ReactNode[] | null;
  /**
   * The host's line under the row of a step, shown whether the row is open or closed (a run at its step: what it did,
   * how long, how it ended; live with its phase while it runs). Null or undefined adds nothing.
   */
  renderStepFooter?: (step: TraceStep, viewMode: TraceViewMode) => ReactNode;
}
