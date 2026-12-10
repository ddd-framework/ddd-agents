import type { AgentContextCompositionResponse } from "../context-composition/agent-inspect-context-types";
/**
 * The turn trace of a conversation as the conversation client port returns it: what the agent did in each turn, step by
 * step, for the step rows of the chat and of an analysis view. The shape follows the server's trace read
 * (`GET …/{id}/trace`): a field keeps the server's name where it is neutral, and a server name that carries its entity
 * vocabulary is renamed (`initiatorMessageId` → `turnMessageId`, `wasHeldForOwnerConsent` → `isHeldForConsent`,
 * `fileChangeId` → `id`). The server decides how much a read carries (`level`): the fields marked "debug level" are
 * null or absent in a read at the level of steps.
 */

// ── Vocabulary ───────────────────────────────────────────────────────────────────────────────────────────────────

/** How much a trace read carries: the steps as the owner may read them, or the debug facts beside them. */
export type ConversationTraceLevel = "RESULT" | "STEPS" | "DEBUG";

/** The trace levels from the least to the most: RESULT (the answers only, no steps) < STEPS < DEBUG. */
export const CONVERSATION_TRACE_LEVELS: readonly ConversationTraceLevel[] = ["RESULT", "STEPS", "DEBUG"];

/**
 * Which trace levels a reader may see in a conversation (the server's `AgentTraceViewPolicy`, decided by the app's
 * `AgentTraceViewPolicyService`): every level up to `maxDetailLevel`, starting at `defaultDetailLevel`. The server holds
 * the lock (a read above the maximum is lowered); a client only offers what is allowed. `isSwitchShown` is false when
 * a single level is allowed: no Short / Normal / Verbose switch then.
 */
export interface ConversationTraceViewPolicy {
  maxDetailLevel: ConversationTraceLevel;
  defaultDetailLevel: ConversationTraceLevel;
  isSwitchShown: boolean;
}

export type ConversationTraceStepKind =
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

/** What a tool does to the data it works on, as the tool declared it. */
export type ConversationTraceToolEffect = "READ" | "WORKSPACE" | "WRITE" | "DELETE";

/** The status of a step: the stored status of its call, or `ERROR` for an error row. */
export type ConversationTraceStepStatus =
  | "PENDING"
  | "RUNNING"
  | "COMPLETED"
  | "FAILED"
  | "CANCEL_REQUESTED"
  | "CANCELLED"
  | "ERROR"
  /** A control tool of the loop refused the call by design (`wait_for_sub_agents` on a turn that owes an answer): no failure. */
  | "REFUSED";

/** Why a control call was refused (`step.refusalReason`); `other` for a refusal text the server does not know. */
export type ConversationTraceRefusalReason = "turnAnswersOwner" | "ownerWroteDuringTurn" | "noSubAgentRunning" | "other";

/** What a sub-agent's task is (`subAgent.taskKind`): a task in words, a background job (one tool or operation, no model call), a run that exists already. */
export type ConversationTraceSubAgentTaskKind = "agent" | "toolRun" | "awaitedRun";

export type ConversationFileChangeType = "ADDED" | "MODIFIED" | "DELETED" | "RENAMED" | "DIRECTORY_CREATED" | "DOWNLOADED";

/**
 * What a file change carries as its diff: none (not a content change), the whole diff inline (`diffPreview`), a
 * preview with the whole diff stored (`getFileChangeDiff`), a binary file, a file over the size cap, or a diff that
 * could not be computed.
 */
export type ConversationFileChangeDiffState = "NONE" | "INLINE" | "STORED" | "BINARY" | "TOO_LARGE" | "UNAVAILABLE";

// ── Parts of a step ──────────────────────────────────────────────────────────────────────────────────────────────

/** A record a call's arguments name by id; the host maps the argument name to a label and a route. */
export interface ConversationTraceEntityReference {
  argumentName: string;
  id: number;
}

/** One field a call changed on one record: the stored column name and its value before and after the call, as text. */
export interface ConversationTraceFieldChange {
  fieldName: string;
  /** Null when the record did not exist yet or the field was empty. */
  before: string | null;
  /** Null when the record was deleted or the field was emptied. */
  after: string | null;
  /** A value was cut (a long text, a credential shortened to its first characters). */
  isCut: boolean;
}

/** What a call did to one record. */
export type ConversationTraceRecordChangeOperation = "CREATED" | "CHANGED" | "DELETED";

/** One record a call created, changed or deleted, captured at the call's own write statements. */
export interface ConversationTraceRecordChange {
  operation: ConversationTraceRecordChangeOperation;
  /** The table of the record (`SupportDirectives`). */
  tableName: string;
  /** Null for a created record whose id the database assigned. */
  recordId: number | null;
  fieldChanges: ConversationTraceFieldChange[];
  /** Changed fields left out beyond the server's cap. */
  omittedFieldCount: number;
}

/** The facts of one model call (debug level). */
export interface ConversationTraceModelCall {
  modelName: string | null;
  effort: string | null;
  inputTokens: number | null;
  outputTokens: number | null;
  cachedInputTokens: number | null;
  /** The share of the input tokens read from the cache, 0–100. */
  cachePercent: number | null;
  costInUsd: number | null;
  reasoningTokens: number | null;
  /** Input tokens the call wrote to the cache. */
  cacheWriteTokens: number | null;
  /** The provider API the call went through, as the server names it. */
  wireApi: string | null;
  /** The tool the call was forced to choose, when one was forced. */
  forcedToolChoice: string | null;
  /** Milliseconds the provider took, and milliseconds the loop spent around the call. */
  providerCallMs: number | null;
  loopOverheadMs: number | null;
  /** The request of the call is stored (the sent payload can be read). */
  hasStoredPayload: boolean;
  /** The message whose context composition is the context of this call; null when the server names none. */
  contextMessageId: number | null;
  /** 1 for the first model call of the turn, 2 for the next. */
  callNumberInTurn: number | null;
  /** The tools the model called in this call, in order; empty when it answered with text. */
  toolNames: string[];
  /** How the call ended (`toolCalls`, `answer`, `empty`), as the server derives it. */
  stopReason: string | null;
  /** How tools were delivered on the call (`callTool`, `direct`), when stored. */
  toolDelivery: string | null;
  retryCount: number | null;
}

/** One probability a decision stored beside its answer. */
export interface ConversationTraceDecisionProbability {
  name: string;
  /** 0–1. */
  probability: number;
}

/** A decision the agent's loop took beside the model (a `DECISION` step; debug level). */
export interface ConversationTraceDecision {
  /** Which decision it is, as the server keys it (`replyLanguage`, `skillPreload`, `reasoningEffort`, …). */
  site: string | null;
  /** The decision's name in words, as the server words it ("Reply language"). */
  siteLabel: string | null;
  /** What keeps two decisions of one site apart (a pass, the tool of a consent, the evicted skill). */
  subject: string | null;
  /** Who decided (`decisionModel`, `rule`, `default`), and the same in words ("Decision model", "Rule · platform"). */
  engine: string | null;
  engineLabel: string | null;
  /** The site's mode when it decided (`on`, `shadow`). */
  mode: string | null;
  /**
   * Where the decision stands: `APPLIED` (the loop acted on it), `DECIDED` (answered, nothing to apply), `SHADOW`
   * (answered, recorded only), `FALLBACK` (no answer), `SKIPPED` (nobody was asked).
   */
  status: string | null;
  /** What came of it, in one line ("effort medium → high"). */
  resultSummary: string | null;
  modelName: string | null;
  modelVersion: string | null;
  /** The call's time; the decisions of one request share it. */
  durationMs: number | null;
  /**
   * How many decisions of the turn one request answered together (all with its duration): the step of the first of
   * them alone carries the duration on its row. Null or absent for a decision with a request of its own.
   */
  sharedRequestDecisionCount?: number | null;
  /** The leading probability of the answer, 0–1. */
  confidence: number | null;
  /** The probabilities the decision stored, highest first. */
  probabilities: ConversationTraceDecisionProbability[];
  /** Why the loop went on without the decision's answer (`FALLBACK`). */
  fallbackReason: string | null;
  /** Why the answer led to no action. */
  skipReason: string | null;
  /** The state the decision was sent, the questions it was asked, the model's raw answers and what the loop resolved from them, each as JSON text. */
  inputJson: string | null;
  isInputCut: boolean;
  questionsJson: string | null;
  isQuestionsCut: boolean;
  outputJson: string | null;
  isOutputCut: boolean;
  outcomeJson: string | null;
  isOutcomeCut: boolean;
}

/** One skill (or single tool) of a skill load. */
export interface ConversationTraceSkillLoadEntry {
  name: string;
  /** `SKILL` or `TOOL`. */
  type: string | null;
  /** `LOADED`, `ALREADY_LOADED`, `NOT_LOADED`. */
  outcome: string | null;
  /** `MODEL`, `DECISION_MODEL`, `PLAN_ITEM`, `STRUCTURAL`, `ALWAYS_LOADED`, `TOOL_CALL`. */
  cause: string | null;
  residentTokens: number | null;
  /** Tokens of the skill with the schemas of its tools. */
  residentTokensWithTools: number | null;
  tools: ConversationTraceLoadedSkillTool[];
}

/** What a step loaded: a `SKILL_LOAD` step, or a tool call that loaded skills (the entries at debug level only). */
export interface ConversationTraceSkillLoad {
  /** `MODEL` (the model asked for it), `PRELOAD` (loaded without a call of the model), `TOOL_CALL` (another tool's call loaded it). */
  cause: string | null;
  loadedCount: number | null;
  notLoadedCount: number | null;
  /** The names the model asked for. */
  requestedNames: string[];
  skills: ConversationTraceSkillLoadEntry[];
  /** What was not loaded and why, as the server stored it. */
  notLoadedText: string | null;
}

/** One item of a task plan. */
export interface ConversationTraceTaskPlanItem {
  key: string;
  /** The item's number in the plan ("1", "1.2"). */
  numberPath: string | null;
  depth: number;
  title: string;
  /** `open`, `done`, `blocked`, … as the server stores it. */
  status: string | null;
  /**
   * The state the plan shows (`open`, `done`, `blocked`, `not_applicable`): a container derives it from its subtasks, an
   * item below a blocked or not applicable container takes that state. Null from a server that does not send it.
   */
  shownStatus?: string | null;
  /** The one-line note of a terminal state: what was produced, why it is blocked, why it does not apply. */
  statusNote?: string | null;
  /** Only the owner can lift the block. */
  requiresUserAction?: boolean;
  /** The block is transient: the item may be tried again. */
  retryable?: boolean;
  /** The item came from the purpose's seeded plan (false: the agent added it). */
  isSeeded?: boolean;
  /** The seed found the item already satisfied and closed it at the start. */
  isPreResolvedAtSeed?: boolean;
  /** The platform closes the item from the record (a tool call, a widget, a delivered answer), never the agent's tick. */
  closesItself?: boolean;
  /** The platform wrote the item's current terminal state. */
  wasClosedByPlatform?: boolean;
  /** The machine done criterion of a seeded item. */
  doneCriterion?: string | null;
  /** The customer-facing progress step the item belongs to. */
  customerProgressStepKey?: string | null;
  /** Debug level: the agent's instruction, when the title is the customer-facing name. */
  instruction?: string | null;
  /** Debug level: the skills the item needs when it is the plan's next. */
  skillNames?: string[];
  /** Debug level: the seeded declarations that are set. */
  declarations?: ConversationTraceTaskPlanItemDeclaration[];
  /** Debug level: the message index of the evidence the item was closed on, and where the platform closed it. */
  evidenceMessageIndex?: number | null;
  platformResolvedAtMessageIndex?: number | null;
}

/** One seeded declaration of a task plan item (debug level). */
export interface ConversationTraceTaskPlanItemDeclaration {
  name: string;
  /** `text`, `nonEmptyArray`, `nameList`, `bool`, `connectedChannel`, `closedQuestionOptions`, `reasoningEffort`. */
  kind: string;
  value: string;
}

/** One line of the rejection block a refused plan call returned to the agent (debug level). */
export interface ConversationTraceTaskPlanRejection {
  line: string;
  /** The first item key the line names; null when it names none. */
  itemKey: string | null;
}

/** The compaction of a `COMPACTION` step (the summary text at debug level only). */
export interface ConversationTraceCompaction {
  /** The level of the summary (a summary of summaries has a higher one). */
  level: number | null;
  /** Messages the summary stands for, and the positions of the first and the last of them. */
  foldedMessageCount: number | null;
  foldedFromMessageIndex: number | null;
  foldedToMessageIndex: number | null;
  /** Tokens of those messages, and tokens of the summary in their place. */
  tokensBefore: number | null;
  tokensAfter: number | null;
  /** The share of the folded tokens the summary saved, 0–100. */
  compressionPercent: number | null;
  modelName: string | null;
  summaryText: string | null;
  isSummaryCut: boolean;
  /** The facts the compaction keeps beside its summary, as JSON text. */
  preservedFactsJson: string | null;
}

/** The signal of a `SIGNAL` step: a note the platform wrote into the conversation. */
export interface ConversationTraceSignal {
  source: string | null;
  /** The tag of a text that starts with `[SIGNAL:<kind>]` (`plan`, `ui`), else the source in words. */
  kind: string | null;
  /** The tag of a text that starts with `[SIGNAL:<tag>]`, as written; null when the text carries none (the source stays in `source`). */
  tag?: string | null;
  text: string | null;
  isTextCut: boolean;
}

/** The widget of a `WIDGET` step (the payload at debug level only). */
export interface ConversationTraceWidget {
  type: string | null;
  /** Who emitted it (`model`, a tool), as the server names it. */
  emittedBy: string | null;
  /** The payload passed the widget's validation. */
  isValid: boolean;
  /** The widget's own title and summary, where its payload names them. */
  title: string | null;
  summary: string | null;
  payloadJson: string | null;
  isPayloadCut: boolean;
  /** The message that holds the widget. */
  messageId?: number | null;
  /** The id of the `WIDGET` step of the widget (`m<messageId>.widget<ordinal>`). */
  stepId?: string | null;
}

export interface ConversationTraceLoadedSkillTool {
  name: string;
  /** Tokens the tool's schema holds in the context. */
  residentTokens: number | null;
  /** Calls of the tool in the conversation so far. */
  usageCount: number | null;
}

/** A skill loaded at a model call, with its tools (debug level). */
export interface ConversationTraceLoadedSkill {
  name: string;
  residentTokens: number | null;
  /** Loaded since the model call before. */
  isNew: boolean;
  /** Loaded by the conversation itself, never by a `load` call. */
  isAlwaysLoaded: boolean;
  /** What loaded the skill (`MODEL`, `DECISION_MODEL`, `PLAN_ITEM`, `STRUCTURAL`, `ALWAYS_LOADED`, …), as the server names it. */
  cause: string | null;
  tools: ConversationTraceLoadedSkillTool[];
}

/** The shell command of a call (the output at debug level only). */
export interface ConversationTraceTerminal {
  command: string | null;
  cwd: string | null;
  exitCode: number | null;
  durationMs: number | null;
  output: string | null;
  errorOutput: string | null;
  /** The output was shortened by the runner. */
  isTruncated: boolean;
  isBackground: boolean;
  timedOut: boolean;
}

/** One file a call changed (the diff preview at debug level only). */
export interface ConversationFileChange {
  id: number | null;
  /** Where the change happened (`SANDBOX`, `CLOUDDRIVE`, `EXTERNAL_DRIVE`). */
  source: string | null;
  /** The kind of the mount (`OWN_DRIVE`, `SHARED_DRIVE`, `EXTERNAL_DRIVE`, `SCRATCH`); the host labels it. */
  mountKind: string | null;
  mountName: string | null;
  driveSpaceId: number | null;
  path: string;
  /** The path before a rename. */
  previousPath: string | null;
  changeType: ConversationFileChangeType | null;
  sizeBefore: number | null;
  sizeAfter: number | null;
  sha256Before: string | null;
  sha256After: string | null;
  contentType: string | null;
  isBinary: boolean;
  linesAdded: number | null;
  linesRemoved: number | null;
  diffState: ConversationFileChangeDiffState | null;
  /** The diff as unified diff text: all of it (`INLINE`) or its start (`STORED`). */
  diffPreview: string | null;
  driveNodeId: number | null;
  driveFileVersionId: number | null;
  externalRevisionId: string | null;
  /** A downloaded file (`DOWNLOADED`): the address it came from, host and path without the query; null otherwise. */
  sourceUrl?: string | null;
  /** The background job whose work stored the file; null for a file the step stored itself. */
  agentBackgroundJobId?: number | null;
  /** The role the file played for the tool that stored it (`image`, `stylesheet`, `manifest`, `pageText`, `logo` …). */
  fileRole?: string | null;
}

export interface ConversationTraceSubAgentRun {
  runNumber: number | null;
  /** `QUEUED`, `RUNNING`, `COMPLETED`, `FAILED`, `CANCELLED`, … as the server stores it. */
  status: string | null;
  startedAt: string | null;
  finishedAt: string | null;
  /** What the sub-agent answered its parent. */
  verdict: string | null;
  failureReason: string | null;
  costInUsd: number | null;
  inputTokens: number | null;
  outputTokens: number | null;
  /** What the run reported, readable: the text of a tool response, never its JSON (both levels). */
  resultText?: string | null;
  isResultTextCut?: boolean;
  /** The run stored the serialized response of a tool; `verdict` (the raw JSON) is then debug level only. */
  isToolResponse?: boolean;
  /** A tool response only: it reported an error; null otherwise. */
  isError?: boolean | null;
}

/** The sub-agent of a `SUB_AGENT` step. */
export interface ConversationTraceSubAgent {
  /** The number of the sub-agent in its parent conversation. */
  number: number | null;
  label: string;
  taskText: string | null;
  skillNames: string[];
  childConversationId: number | null;
  /** The status of the newest run. */
  status: string | null;
  runs: ConversationTraceSubAgentRun[];
  /** The model the sub-agent's conversation ran on (debug level). */
  modelName: string | null;
  /** That model as the model catalog names it ("GPT-6 Luna"); null when the server names none (debug level). */
  modelLabel?: string | null;
  /** The totals of the sub-agent's conversation over all its runs (debug level). */
  costInUsd: number | null;
  inputTokens: number | null;
  outputTokens: number | null;
  cachedInputTokens: number | null;
  messageCount: number | null;
  /** What the task is; null when the server names none. */
  taskKind?: ConversationTraceSubAgentTaskKind | null;
  /** A `toolRun` task: the tool it runs; null for an operation the application names. */
  toolName?: string | null;
  /** A `toolRun` task: the operation (`executeTool` for a tool, else the application's operation name). */
  operationName?: string | null;
  /** A `toolRun` task: the stable id of the background job, `<operation>:<tool name>` (`executeTool:countRows`) or the operation. */
  backgroundJobKey?: string | null;
  /** The readable verdict of the current run (the text of a tool response for a background job). */
  verdictText?: string | null;
  /** What the current run reported, readable (both levels). */
  resultText?: string | null;
  isResultTextCut?: boolean;
}

// ── Outcomes of tool calls, round summaries, chat delivery ───────────────────────────────────────────────────────

/** How a call ended as its tool reports it (`ToolCallOutcome::STATUSES`). */
export type ConversationToolCallOutcomeStatus = "DONE" | "PARTIAL" | "NOTHING" | "FAILED" | "STOPPED";

/** What kind of thing an outcome's target is (`ToolCallOutcomeTarget::KINDS`). */
export type ConversationToolCallOutcomeTargetKind = "URL" | "FILE" | "FOLDER" | "RECORD" | "CHANNEL" | "MAILBOX" | "COMMAND";

/** What the call acted on: a label for reading (an address is host and path), its kind and an optional reference. */
export interface ConversationToolCallOutcomeTarget {
  label: string;
  kind: ConversationToolCallOutcomeTargetKind | null;
  reference: string | null;
}

/** A counted result: a unit key of the tool's package (`files`) and its value. */
export interface ConversationToolCallOutcomeCount {
  unitKey: string;
  value: number;
}

/** Something the call looked for and did not get, or a hint: the subject, a reason code and how severe it is. */
export interface ConversationToolCallOutcomeIssue {
  subjectKey: string | null;
  subjectLabel: string | null;
  reasonCode: string;
  /** `INFO`, `WARNING` or `ERROR`. */
  severity: "INFO" | "WARNING" | "ERROR";
}

/** A fact worth a second line (`redirected` → `example.com/fi-fi`): a note key and its parameters. */
export interface ConversationToolCallOutcomeNote {
  noteKey: string;
  parameters: Record<string, string>;
}

/** One readable argument of the call ("Address", "Looked for"): a label key and its value. */
export interface ConversationToolCallOutcomeFact {
  labelKey: string;
  value: string;
}

/** A phase the call went through (`capture`, `download`), with its budget and whether it held the turn. */
export interface ConversationToolCallPhase {
  phaseKey: string;
  /** Server time (`Y-m-d H:i:s.v`, UTC). */
  startedAt: string | null;
  endedAt: string | null;
  budgetSeconds: number | null;
  inForeground: boolean;
  /** The phase that follows (in the background when this one ends in the foreground). */
  followedByKey: string | null;
}

/** A file the call stored or changed. */
export interface ConversationToolCallFileReference {
  path: string;
  mountName: string | null;
  driveNodeId: number | null;
  role: string | null;
  sizeBytes: number | null;
  contentType: string | null;
}

/** What a tool call did, as typed facts (`ToolCallOutcome`). */
export interface ConversationToolCallOutcome {
  /** What the tool did: a text key of the tool's package (`web.pageSaved`). */
  actionKey: string;
  target: ConversationToolCallOutcomeTarget | null;
  status: ConversationToolCallOutcomeStatus;
  counts: ConversationToolCallOutcomeCount[];
  issues: ConversationToolCallOutcomeIssue[];
  notes: ConversationToolCallOutcomeNote[];
  /** What the call tried to get (`logo@example.com`); calls with the same key are attempts of one goal. */
  attemptKey: string | null;
  phases: ConversationToolCallPhase[];
  order: ConversationToolCallOutcomeFact[];
  fileReferences: ConversationToolCallFileReference[];
  /** Files beyond the cap of the references. */
  omittedFileReferenceCount: number;
}

/** How a round ended (`AgentTurnSummary::OUTCOMES`). */
export type ConversationTurnOutcomeState = "ANSWERED" | "STOPPED" | "CANCELLED" | "FAILED" | "AWAITING_APPROVAL" | "RUNNING";

/** Calls of a round that pursued one goal (the same attempt key). */
export interface ConversationTraceAttemptGroup {
  attemptKey: string;
  attemptCount: number;
  /** One of the attempts reached its goal. */
  hasDone: boolean;
  stepIds: string[];
  subjectKey: string | null;
  subjectLabel: string | null;
  lastReasonCode: string | null;
}

/** What a notable issue is (`AgentTraceNotableIssue::KINDS`). */
export type ConversationTraceNotableIssueKind = "ATTEMPTS_WITHOUT_SUCCESS" | "OVER_DETACH_WINDOW" | "FILES_NOT_RELEASED" | "STEP_FAILED";

/** Something notable of a round, derived by fixed rules ("Auffällig"), with the place it points to. */
export interface ConversationTraceNotableIssue {
  kind: ConversationTraceNotableIssueKind;
  turnNumber: number | null;
  stepId: string | null;
  toolName: string | null;
  attemptKey: string | null;
  subjectKey: string | null;
  subjectLabel: string | null;
  reasonCode: string | null;
  /** Attempts, files or steps the issue counts. */
  count: number;
  /** For a wait: the limit and the value in milliseconds. */
  limitMs: number | null;
  valueMs: number | null;
}

/** The summary of one round (`AgentTurnSummary`): who asked where, how it ended and what it produced. */
export interface ConversationTurnSummary {
  /** `OWNER`, `SIGNAL`, … as the server names the author of the request. */
  originAuthorKind: string | null;
  originAuthorName: string | null;
  /** Where the request came from (`int-support`); null outside a chat channel. */
  originPlace: string | null;
  /** The provider of that place (`SLACK`). */
  originProvider: string | null;
  /** The request in its author's own words when it came from a chat channel (not the wrapper the agent read). */
  originText?: string | null;
  /** The request's message in the channel: only for a member of the channel. */
  originLink?: string | null;
  /** A link exists, the reader is no member of the channel. */
  isOriginLinkHidden?: boolean;
  /** The stored chat message of the request (its place in the chat connection's view). */
  originThreadMessageId?: number | null;
  /** What the agent read along in the channel after the round, up to the next one. */
  readAlongAfter?: ConversationTraceChatReadAlong | null;
  outcomeState: ConversationTurnOutcomeState | null;
  /** The first characters of the final answer. */
  answerExcerpt: string | null;
  durationMs: number | null;
  costInUsd: number | null;
  fileCount: number;
  runCount: number;
  requestCount: number;
  stepCount: number;
  attemptGroups: ConversationTraceAttemptGroup[];
  notableIssues: ConversationTraceNotableIssue[];
}

/** The messages of a chat channel read along after a round without an answer (`AgentTraceChatReadAlong`). */
export interface ConversationTraceChatReadAlong {
  messageCount: number;
  firstAuthorName: string | null;
  firstPostedAt: string | null;
  firstThreadMessageId: number | null;
}

/** Another person's conversation in the same chat thread. */
export interface ConversationTraceChatPeer {
  agentConnectionThreadId: number;
  aiConversationId: number;
  authorName: string | null;
  /** `RUNNING`, `ENDED` or `LASTING`. */
  state: string;
}

/** Where a conversation runs in a chat channel (`AgentTraceChatThread`). */
export interface ConversationTraceChatThread {
  agentConnectionId: number;
  /** The conversation in the chat connection's view. */
  agentConnectionThreadId: number;
  provider: string | null;
  /** The channel's label; null for a direct conversation. */
  place: string | null;
  /** `CHANNEL`, `THREAD` or `DIRECT`. */
  scope: string;
  /** `RUNNING`, `ENDED` or `LASTING`. */
  state: string;
  /** Until when the agent reads the place without being mentioned; null when that does not end it. */
  watchedUntil: string | null;
  endedAt: string | null;
  roundCount: number;
  readAlongCount: number;
  /** The conversation in the channel: only for a member of the channel. */
  link: string | null;
  isLinkHidden: boolean;
  peerConversations: ConversationTraceChatPeer[];
}

/** Whether an answer reached its chat channel (`AgentTraceChatDelivery`). */
export interface ConversationTraceChatDelivery {
  /** `POSTED` or `NOT_POSTED`. */
  state: "POSTED" | "NOT_POSTED";
  postedAt: string | null;
  /** The provider's link to the post: only for a member of the channel. */
  permalink: string | null;
  /** A link exists, the reader is no member of the channel. */
  isPermalinkHidden: boolean;
  place: string | null;
  provider: string | null;
}

// ── Steps and turns ──────────────────────────────────────────────────────────────────────────────────────────────

/**
 * A message of a turn as the trace carries it: the message that started the turn, or a text the assistant wrote in
 * it. The text is the stored one (widget blocks and line breaks kept) with credentials shortened; a long text is cut
 * (`isTextCut`) and its whole text is read by the per-message read of the audience.
 */
export interface ConversationTraceMessage {
  messageId: number | null;
  /** The position of the message in the conversation (`indexInConversation`). */
  messageIndex: number | null;
  /** Who wrote it: `OWNER`, `SIGNAL`, `ORCHESTRATOR` or `PLATFORM` for the message that started a turn, `ASSISTANT` for a text of the assistant. */
  authorKind: string | null;
  text: string;
  /** Characters of the whole text. */
  textChars: number;
  isTextCut: boolean;
  createdAt: string | null;
  /** The source of a signal that started the turn, or the marker of a text the platform wrote in the agent's name; null for a plain message. */
  signalSource: string | null;
  /** A text of the assistant: the model call that wrote it also called tools (a text between two steps, not the turn's answer). */
  isInterim: boolean;
  /** A text of the assistant: the model that wrote it, as the model catalog names it ("GPT-6 Luna"), else in words. */
  modelLabel: string | null;
  /** Debug level: the name of that model as the server stores it. */
  modelName: string | null;
  /** The types of the widget blocks the text holds, in order. */
  widgetTypes: string[];
  /** An answer: the widgets it shows, in order (type, title, message; the payload at debug level only). */
  widgets?: ConversationTraceWidget[];
  /** An owner message that arrived while a turn ran, so it started no turn of its own at that moment. */
  isQueuedDuringRun?: boolean;
  /** Such a message: the number of the turn that was running when it arrived. */
  arrivedDuringTurnNumber?: number | null;
  /** Such a message: the number of the turn that took it up (the same turn or the next one); null while none has. */
  handledInTurnNumber?: number | null;
  /** Such a message: the platform note that handed it to the model. */
  foldSignalMessageId?: number | null;
  /** An answer of a conversation that runs in a chat channel: whether and when it reached the channel; null outside one. */
  chatDelivery?: ConversationTraceChatDelivery | null;
}

/**
 * The background job a tool call started (`AgentTraceBackgroundJob`), at the step of that call: its state, deadline
 * and checks. Its end is the signal step of its notification.
 */
export interface ConversationTraceBackgroundJob {
  /** The job's number (`#12`). */
  id: number;
  /** The provider's key (`sandbox.exec`, `timer`, …). */
  kind: string | null;
  label: string;
  /** `RUNNING`, `SUCCEEDED`, `FAILED`, `TIMED_OUT`, `CANCELLED` or `LOST`, as the server stores it. */
  state: string | null;
  /** The last reading while it runs: `RUNNING` or `WAITING_FOR_HOST`. */
  liveStatus: string | null;
  startedAt: string | null;
  endedAt: string | null;
  deadlineAt: string | null;
  /** The known end of a wake-up. */
  dueAt: string | null;
  /** The checks made so far. */
  checkCount: number;
  lastCheckedAt: string | null;
  /** How its end was reported (`NOTIFICATION`, `OWNER_STOP`, `TURN_STOP`, …); null while unreported. */
  reportKind: string | null;
  reportedAt: string | null;
}

/** One step of a turn. */
export interface ConversationTraceStep {
  /** A key that is stable within the turn: the server's step id, else the row's message id, its kind and its position. */
  key: string;
  /** The id the server gives the step, unique within the conversation (never parsed, only compared); null when it sends none. */
  stepId: string | null;
  /** The number of the turn the step belongs to; null when the server names none. */
  turnNumber: number | null;
  kind: ConversationTraceStepKind;
  /** The stored message the step comes from; null for a step from an event. */
  messageId: number | null;
  /** The tool that was called: the real tool, also when the model called it through `call_tool`. */
  toolName: string | null;
  deliveredThroughCallTool: boolean;
  effect: ConversationTraceToolEffect | null;
  status: ConversationTraceStepStatus | null;
  /** The stored status of the call when `status` tells something else (`FAILED` behind `REFUSED`). */
  storedStatus?: string | null;
  /** A `REFUSED` step: why the call was refused. */
  refusalReason?: ConversationTraceRefusalReason | null;
  /** The step of a background job in the trace of its own conversation: the operation it ran (`executeTool` or the application's). */
  backgroundOperationName?: string | null;
  /** That step: the stable id of the job, `<operation>:<tool name>` or the operation. */
  backgroundJobKey?: string | null;
  /** A tool call that started a background job (a command still running after the detach window, a wake-up): that job. */
  backgroundJob?: ConversationTraceBackgroundJob | null;
  /** The platform-written result row of a detached call: the job whose result it carries (no call of the model). */
  resultOfBackgroundJobId?: number | null;
  startedAt: string | null;
  durationMs: number | null;
  /** The narrated activity line, as the owner read it; null when none was narrated. */
  line: string | null;
  /** The tool name in words (`searchServiceAreas` reads "search service areas"). */
  toolNameInWords: string | null;
  /** The loaded skills that brought the tool at the time of the call; empty when unknown. */
  toolSkillNames: string[];
  /** The model of a `MODEL_CALL` or `THINKING` step in words ("GPT6 LUNA"). */
  modelLabel: string | null;
  /** What the model wrote about its thinking at a `THINKING` or `MODEL_CALL` step, where the provider returned it readable. */
  thinkingSummary?: string | null;
  entityReferences: ConversationTraceEntityReference[];
  /** The records a writing call created, changed or deleted, each field before and after; empty for a read. */
  recordChanges?: ConversationTraceRecordChange[];
  /** Changed records left out beyond the server's cap. */
  omittedRecordChangeCount?: number;
  /** The owner-consent check held a write of the call back; the owner answers in the chat (the approval card). */
  isHeldForConsent: boolean;
  /** The held write was stored as a step that waits for the owner's click on its widget: waiting, no approval card. */
  isAwaitingOwnerClick?: boolean;
  /** A gate refused the call before it ran, or it was dropped as a repeat. */
  isRefused: boolean;
  /** The start of the text of an `ERROR` step. */
  errorText: string | null;
  /** The code of an `ERROR` step, as the server names it, and whether the turn went on with another model call after it. */
  errorCode: string | null;
  wasRetried: boolean;
  /** The widget type of a `WIDGET` step. */
  widgetType: string | null;
  /** The widget of a `WIDGET` step. */
  widget: ConversationTraceWidget | null;
  /** The decision of a `DECISION` step. */
  decision: ConversationTraceDecision | null;
  /** The compaction of a `COMPACTION` step. */
  compaction: ConversationTraceCompaction | null;
  /** The signal of a `SIGNAL` step. */
  signal: ConversationTraceSignal | null;
  /** What the step loaded: a `SKILL_LOAD` step, or a tool call that loaded skills. */
  skillLoad: ConversationTraceSkillLoad | null;
  /** The items of the task plan after a `TASK_PLAN` step; empty when the server sends none. */
  taskPlanItems: ConversationTraceTaskPlanItem[];
  /** Debug level: the rejection lines of a refused plan call. Absent from a server that does not send them. */
  taskPlanRejections?: ConversationTraceTaskPlanRejection[];
  /** The task plan after a `TASK_PLAN` step. */
  taskPlanTitle: string | null;
  /** Top-level items of the plan, and how many of them are open (neither done nor blocked). */
  taskPlanItemCount: number | null;
  taskPlanOpenItemCount: number | null;
  /** Top-level items that are done (or do not apply) and that are blocked; absent from a server that does not send them. */
  taskPlanDoneItemCount?: number | null;
  taskPlanBlockedItemCount?: number | null;
  terminal: ConversationTraceTerminal | null;
  fileChanges: ConversationFileChange[];
  subAgent: ConversationTraceSubAgent | null;
  /**
   * What the call did as typed facts (`ToolCallOutcome`): the view composes the step's sentence from them in the
   * reader's language. Null for a tool that reports none (its row keeps the name in words and the duration).
   */
  outcome?: ConversationToolCallOutcome | null;
  /** The call's place among the turn's calls with the same attempt key ("Logo 2/3"), from 1; null without a group. */
  attemptNumber?: number | null;
  /** How many calls of the turn share that attempt key. */
  attemptCount?: number | null;
  /** The tool is declared to run as a background job (its foreground time is measured against the detach window). */
  runsAsBackgroundJobTool?: boolean;
  /** The milliseconds the call held the turn in the foreground; set for a background-job tool. */
  foregroundMs?: number | null;
  /** The detach window of the call in milliseconds; set for a background-job tool. */
  detachWindowMs?: number | null;
  /** Files the call stored that the malware scan still holds; null when none or unknown. */
  pendingScanFileCount?: number | null;
  /**
   * Files of the conversation this step stored or named first (each file once, at its first step): the steps add up to
   * the round's count. Null when unknown (an older server, a step that is no tool call).
   */
  fileCount?: number | null;
  /** The run of this step counts (a line at the step, the round's chip); null for a step that is no run. */
  isCountedRun?: boolean | null;
  /** Debug level: the arguments of the call as JSON. */
  argumentsJson: string | null;
  isArgumentsCut: boolean;
  /** Debug level: the stored result of the call (its start when `isResultCut`). */
  result: string | null;
  /** Debug level: characters of the whole stored result. */
  resultChars: number | null;
  isResultCut: boolean;
  /** Debug level: the facts of a `MODEL_CALL` or `THINKING` step. */
  modelCall: ConversationTraceModelCall | null;
  /** Debug level: the skills loaded at a model call; null when they are those of the model call before. */
  loadedSkills: ConversationTraceLoadedSkill[] | null;
  /** Debug level: the skills the call loaded. */
  loadedSkillNames: string[];
  /** The text the assistant wrote in the model call of this step, before the call's tools ran; null without one. */
  assistantText: string | null;
  /** Characters of that whole text. */
  assistantTextChars: number | null;
  isAssistantTextCut: boolean;
}

/** The figures of one turn (tokens, cost, model and effort at debug level only). */
export interface ConversationTurnTraceTotals {
  durationMs: number | null;
  inputTokens: number | null;
  outputTokens: number | null;
  cachedInputTokens: number | null;
  /** The share of the input tokens read from the cache, 0–100. */
  cachePercent: number | null;
  costInUsd: number | null;
  /** The model calls of the turn; the input and output tokens above add up all of them. Absent or null when not known. */
  modelCallCount?: number | null;
  /** The input tokens of the turn's last model call (its context); null without a model call step that names them. */
  newestModelCallInputTokens?: number | null;
  stepCount: number;
  commandCount: number;
  fileCount: number;
  linesAdded: number;
  linesRemoved: number;
  modelName: string | null;
  effort: string | null;
  /** How the turn ended (`answered`, `gaveUp`, `failed`, `cancelled`, `expired`, `waitingForSubAgents`); null while it runs. */
  outcome: string | null;
}

/** The trace of one turn: the message that started it and what the agent did until its answer. */
export interface ConversationTurnTrace {
  /** The number of the turn in its conversation, from 1, oldest first. */
  turnNumber: number;
  /** The message that started the turn (the owner's message, a signal); null for rows before the first one. */
  turnMessageId: number | null;
  /** The position of that message in the conversation (`indexInConversation`); null when the server names none. */
  turnMessageIndex: number | null;
  startedAt: string | null;
  isRunning: boolean;
  /** The owner stopped the turn. */
  isStoppedByOwner: boolean;
  /** The message that started the turn, with its text; null when the server sends none. */
  initiatorMessage: ConversationTraceMessage | null;
  /** The texts the assistant wrote in the turn, in order: interim texts (`isInterim`) and the answer. */
  answerMessages: ConversationTraceMessage[];
  /** Owner messages that arrived while this turn ran (`isQueuedDuringRun`), in order; place them by `messageIndex`. */
  queuedMessages?: ConversationTraceMessage[];
  /** The loop started this turn for a queued owner message after the turn before had ended. */
  isStartedForQueuedOwnerMessage?: boolean;
  /** Such a turn: the platform note that is its first row. */
  startedBySignalMessageId?: number | null;
  steps: ConversationTraceStep[];
  totals: ConversationTurnTraceTotals;
  /** The round's summary (request, outcome, figures, notable issues); null from a server that sends none. */
  summary?: ConversationTurnSummary | null;
}

/**
 * How a trace read was asked for: the page of the newest turns, a page from a turn number, or the follow-up read of a
 * running conversation ("the turns that hold a row after this position"), which is no page.
 */
export type ConversationTraceWindowMode = "NEWEST" | "FROM_TURN" | "FOLLOW_UP";

/** The answer of a trace read. */
export interface ConversationTurnTraces {
  conversationId: number | null;
  level: ConversationTraceLevel;
  /** Oldest first. */
  turns: ConversationTurnTrace[];
  /** How the window was asked for; null when the server does not say. */
  windowMode: ConversationTraceWindowMode | null;
  /** Turns of the whole conversation; null when the server names no count. */
  totalTurnCount: number | null;
  /** The numbers of the first and the last turn of `turns`; null for an answer without turns. */
  firstTurnNumber: number | null;
  lastTurnNumber: number | null;
  /**
   * A page read (`NEWEST`, `FROM_TURN`): turns exist before the first, and after the last, turn of the page. Both are
   * false on a follow-up read, which is no page: a reader keeps the paging facts of its page reads.
   */
  hasOlderTurns: boolean;
  hasNewerTurns: boolean;
  /** The position (`indexInConversation`) of the newest row the read saw: the `afterMessageIndex` of the next read. */
  newestMessageIndex: number | null;
  /** A turn runs right now. */
  isRunLive: boolean;
  /** Who may see which level in this conversation; null when the server sends none (an older server). */
  traceViewPolicy: ConversationTraceViewPolicy | null;
  /** The union of the notable issues of the window's rounds, oldest round first; empty at RESULT and without any. */
  notableIssues?: ConversationTraceNotableIssue[];
  /** Where the conversation runs in a chat channel; null outside one. */
  chatThread?: ConversationTraceChatThread | null;
}

/** Which turns a trace read returns. Without options: the newest turns, as many as the server's default window holds. */
export interface ConversationTurnTracesOptions {
  /** The level asked for; the server answers at most the level the reader is allowed. */
  level?: ConversationTraceLevel;
  /** The first turn of the window (turns are numbered from 1, oldest first). */
  fromTurnNumber?: number;
  /** Turns of the window. */
  limit?: number;
  /** Only the turns that hold a row after this position, each of them whole: the read that follows a running turn. */
  afterMessageIndex?: number;
}

/** The answer of a stop of the running turn. */
export interface ConversationTurnStop {
  /** A running turn was stopped; false when none ran. */
  isStopped: boolean;
  /** The run state of the conversation after the stop, as the server stores it; null when it names none. */
  runState: string | null;
}

// ── Context composition and stored diffs ─────────────────────────────────────────────────────────────────────────

/** One part of what a model call was sent (the system prompt, a skill, the tool schemas, the history, …). */
export interface ConversationContextSegment {
  key: string;
  /** The segment's name as the server words it. */
  label: string;
  tokens: number;
  /** The share of the context, 0–100. */
  percent: number | null;
}

/** What one model call was sent, by segment (debug level; the context ring's and the composition bar's data). */
export interface ConversationContextComposition {
  messageId: number | null;
  /** Tokens in the context at this call: the provider's count of the newest call when the server names it, else the segments' sum. */
  totalTokens: number | null;
  /**
   * The size the context may reach before the conversation is compacted (the compaction threshold in effect, at most
   * the model's context window); null when the server names none.
   */
  contextWindowTokens: number | null;
  /** The share of that size in use, 0–100 (above 100 while a compaction is due). */
  fillPercent: number | null;
  segments: ConversationContextSegment[];
  /**
   * The whole breakdown as the route answers it (segment types, texts, provenance, the reconstruction mark, the
   * compaction threshold), for the chat's `AgentChatContextPanel`; read it with `agentContextCompositionOf`. The HTTP
   * binding fills it from a composition answer; a binding without it leaves it out (the panel then shows the flat
   * segments without their texts).
   */
  breakdown?: AgentContextCompositionResponse | null;
}

/** The whole diff of one file change (`diffState` `STORED`). */
export interface ConversationFileChangeDiff {
  fileChangeId: number;
  /** Unified diff text. */
  diff: string;
  /** The stored diff itself was cut at the server's cap. */
  isCut: boolean;
}
