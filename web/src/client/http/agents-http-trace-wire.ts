import type { WireSet } from "./agents-http-wire";

/**
 * The wire shapes of the module's trace routes (`GET …/{id}/trace`, `GET …/{id}/messages/{messageId}/contextComposition`,
 * `GET …/fileChanges/{fileChangeId}/diff`): the value objects the routes serialize, as far as the HTTP binding reads
 * them. Every field is optional on the wire and the mappers (`agents-http-trace-mappers.ts`) default each one; a field
 * the binding does not know is ignored.
 */

/** `AgentTraceEntityReference`. */
export interface WireTraceEntityReference {
  argumentName?: string | null;
  id?: number | null;
}

/** `ToolCallFieldChange`. */
export interface WireTraceFieldChange {
  fieldName?: string | null;
  before?: string | null;
  after?: string | null;
  isCut?: boolean | null;
}

/** `ToolCallRecordChange`. */
export interface WireTraceRecordChange {
  operation?: string | null;
  tableName?: string | null;
  recordId?: number | null;
  fieldChanges?: WireSet<WireTraceFieldChange> | null;
  omittedFieldCount?: number | null;
}

/** `ToolCallRecordChanges`: an object set of the changed records with the count of the left-out ones. */
export interface WireTraceRecordChanges {
  elements?: WireTraceRecordChange[] | null;
  omittedRecordCount?: number | null;
}

/** `AgentTraceModelCall`. */
export interface WireTraceModelCall {
  modelName?: string | null;
  reasoningEffort?: string | null;
  inputTokens?: number | null;
  outputTokens?: number | null;
  cachedInputTokens?: number | null;
  cachePercent?: number | null;
  costInUSD?: number | null;
  costInUsd?: number | null;
  reasoningTokens?: number | null;
  cacheWriteTokens?: number | null;
  wireApi?: string | null;
  forceToolChoice?: string | null;
  forcedToolChoice?: string | null;
  providerCallMs?: number | null;
  loopOverheadMs?: number | null;
  hasStoredPayload?: boolean | null;
  contextMessageId?: number | null;
  callNumberInTurn?: number | null;
  toolNames?: WireSet<string> | null;
  stopReason?: string | null;
  toolDelivery?: string | null;
  retryCount?: number | null;
}

/** `AgentTraceDecision`. */
export interface WireTraceDecision {
  site?: string | null;
  siteLabel?: string | null;
  subject?: string | null;
  engine?: string | null;
  engineLabel?: string | null;
  decidedBy?: string | null;
  mode?: string | null;
  status?: string | null;
  isApplied?: boolean | null;
  resultSummary?: string | null;
  modelName?: string | null;
  modelVersion?: string | null;
  sharedRequestDecisionCount?: number | null;
  durationMs?: number | null;
  confidence?: number | null;
  probabilities?: Record<string, unknown> | null;
  fallbackReason?: string | null;
  skipReason?: string | null;
  inputJson?: string | null;
  isInputCut?: boolean | null;
  questionsJson?: string | null;
  isQuestionsCut?: boolean | null;
  outputJson?: string | null;
  isOutputCut?: boolean | null;
  outcomeJson?: string | null;
  isOutcomeCut?: boolean | null;
}

/** `AgentTraceCompaction`. */
export interface WireTraceCompaction {
  level?: number | null;
  coveredFromMessageIndex?: number | null;
  coveredToMessageIndex?: number | null;
  coveredMessageCount?: number | null;
  coveredTokens?: number | null;
  summaryTokens?: number | null;
  compressionPercent?: number | null;
  modelName?: string | null;
  summaryText?: string | null;
  isSummaryCut?: boolean | null;
  preservedFactsJson?: string | null;
}

/** `AgentTraceSkillLoadEntry`. */
export interface WireTraceSkillLoadEntry {
  name?: string | null;
  type?: string | null;
  outcome?: string | null;
  cause?: string | null;
  residentTokens?: number | null;
  residentTokensWithTools?: number | null;
  tools?: WireSet<WireTraceLoadedSkillTool> | null;
}

/** `AgentTraceSkillLoad`. */
export interface WireTraceSkillLoad {
  cause?: string | null;
  loadedCount?: number | null;
  notLoadedCount?: number | null;
  requestedNames?: WireSet<string> | null;
  skills?: WireSet<WireTraceSkillLoadEntry> | null;
  notLoadedText?: string | null;
}

/** `AgentTraceTaskPlanItem`. */
export interface WireTraceTaskPlanItem {
  key?: string | null;
  numberPath?: string | null;
  depth?: number | null;
  title?: string | null;
  status?: string | null;
  shownStatus?: string | null;
  statusNote?: string | null;
  requiresUserAction?: boolean | null;
  retryable?: boolean | null;
  isSeeded?: boolean | null;
  isPreResolvedAtSeed?: boolean | null;
  closesItself?: boolean | null;
  wasClosedByPlatform?: boolean | null;
  doneCriterion?: string | null;
  customerProgressStepKey?: string | null;
  instruction?: string | null;
  skillNames?: WireSet<string> | null;
  declarations?: WireSet<WireTraceTaskPlanItemDeclaration> | null;
  evidenceMessageIndex?: number | null;
  platformResolvedAtMessageIndex?: number | null;
}

/** `AgentTraceTaskPlanItemDeclaration`. */
export interface WireTraceTaskPlanItemDeclaration {
  name?: string | null;
  kind?: string | null;
  value?: string | null;
}

/** `AgentTraceTaskPlanRejection`. */
export interface WireTraceTaskPlanRejection {
  line?: string | null;
  itemKey?: string | null;
}

/** `AgentTraceLoadedSkillTool`. */
export interface WireTraceLoadedSkillTool {
  name?: string | null;
  residentTokens?: number | null;
  usageCount?: number | null;
}

/** `AgentTraceLoadedSkill`. */
export interface WireTraceLoadedSkill {
  name?: string | null;
  residentTokens?: number | null;
  isNew?: boolean | null;
  isAlwaysLoaded?: boolean | null;
  cause?: string | null;
  source?: string | null;
  tools?: WireSet<WireTraceLoadedSkillTool> | null;
}

/** `AgentTraceTerminal`. */
export interface WireTraceTerminal {
  command?: string | null;
  cwd?: string | null;
  exitCode?: number | null;
  durationMs?: number | null;
  output?: string | null;
  errorOutput?: string | null;
  isTruncated?: boolean | null;
  isBackground?: boolean | null;
  timedOut?: boolean | null;
}

/** `AgentTraceFileChange`. */
export interface WireTraceFileChange {
  fileChangeId?: number | null;
  id?: number | null;
  source?: string | null;
  mountKind?: string | null;
  mountName?: string | null;
  driveSpaceId?: number | null;
  path?: string | null;
  previousPath?: string | null;
  changeType?: string | null;
  sizeBefore?: number | null;
  sizeAfter?: number | null;
  sha256Before?: string | null;
  sha256After?: string | null;
  contentType?: string | null;
  isBinary?: boolean | null;
  linesAdded?: number | null;
  linesRemoved?: number | null;
  diffState?: string | null;
  diffPreview?: string | null;
  driveNodeId?: number | null;
  driveFileVersionId?: number | null;
  externalRevisionId?: string | null;
  sourceUrl?: string | null;
  agentBackgroundJobId?: number | null;
  fileRole?: string | null;
}

/** `ToolCallOutcome` and its parts (lists arrive as arrays or as sets). */
export interface WireToolCallOutcome {
  actionKey?: string | null;
  target?: { label?: string | null; kind?: string | null; reference?: string | null } | null;
  status?: string | null;
  counts?: WireSet<{ unitKey?: string | null; value?: number | null }> | null;
  issues?: WireSet<{ subjectKey?: string | null; subjectLabel?: string | null; reasonCode?: string | null; severity?: string | null }> | null;
  notes?: WireSet<{ noteKey?: string | null; parameters?: Record<string, unknown> | unknown[] | null }> | null;
  attemptKey?: string | null;
  phases?: WireSet<{
    phaseKey?: string | null;
    startedAt?: string | null;
    endedAt?: string | null;
    budgetSeconds?: number | null;
    inForeground?: boolean | null;
    followedByKey?: string | null;
  }> | null;
  order?: WireSet<{ labelKey?: string | null; value?: string | null }> | null;
  fileReferences?: WireSet<{
    path?: string | null;
    mountName?: string | null;
    driveNodeId?: number | null;
    role?: string | null;
    sizeBytes?: number | null;
    contentType?: string | null;
  }> | null;
  omittedFileReferenceCount?: number | null;
}

/** `AgentTraceNotableIssue`. */
export interface WireTraceNotableIssue {
  kind?: string | null;
  turnNumber?: number | null;
  stepId?: string | null;
  toolName?: string | null;
  attemptKey?: string | null;
  subjectKey?: string | null;
  subjectLabel?: string | null;
  reasonCode?: string | null;
  count?: number | null;
  limitMs?: number | null;
  valueMs?: number | null;
}

/** `AgentTraceAttemptGroup`. */
export interface WireTraceAttemptGroup {
  attemptKey?: string | null;
  attemptCount?: number | null;
  hasDone?: boolean | null;
  stepIds?: WireSet<string> | null;
  subjectKey?: string | null;
  subjectLabel?: string | null;
  lastReasonCode?: string | null;
}

/** `AgentTurnSummary`. */
export interface WireTurnSummary {
  originAuthorKind?: string | null;
  originAuthorName?: string | null;
  originPlace?: string | null;
  originProvider?: string | null;
  originText?: string | null;
  originLink?: string | null;
  isOriginLinkHidden?: boolean | null;
  originThreadMessageId?: number | null;
  readAlongAfter?: WireTraceChatReadAlong | null;
  outcomeState?: string | null;
  answerExcerpt?: string | null;
  durationMs?: number | null;
  costInUSD?: number | null;
  fileCount?: number | null;
  runCount?: number | null;
  requestCount?: number | null;
  stepCount?: number | null;
  attemptGroups?: WireSet<WireTraceAttemptGroup> | null;
  notableIssues?: WireSet<WireTraceNotableIssue> | null;
}

/** `AgentTraceChatReadAlong`. */
export interface WireTraceChatReadAlong {
  messageCount?: number | null;
  firstAuthorName?: string | null;
  firstPostedAt?: string | null;
  firstThreadMessageId?: number | null;
}

/** `AgentConnectionChatConversationSummary` as a peer of a thread. */
export interface WireTraceChatPeer {
  agentConnectionThreadId?: number | null;
  aiConversationId?: number | null;
  authorName?: string | null;
  state?: string | null;
}

/** `AgentTraceChatThread`. */
export interface WireTraceChatThread {
  agentConnectionId?: number | null;
  agentConnectionThreadId?: number | null;
  provider?: string | null;
  place?: string | null;
  scope?: string | null;
  state?: string | null;
  watchedUntil?: string | null;
  endedAt?: string | null;
  roundCount?: number | null;
  readAlongCount?: number | null;
  link?: string | null;
  isLinkHidden?: boolean | null;
  peerConversations?: WireSet<WireTraceChatPeer> | null;
}

/** `AgentTraceChatDelivery`. */
export interface WireTraceChatDelivery {
  state?: string | null;
  postedAt?: string | null;
  permalink?: string | null;
  isPermalinkHidden?: boolean | null;
  place?: string | null;
  provider?: string | null;
}

/** `AgentTraceSubAgentRun`. */
export interface WireTraceSubAgentRun {
  runNumber?: number | null;
  status?: string | null;
  startedAt?: string | null;
  finishedAt?: string | null;
  verdict?: string | null;
  failureReason?: string | null;
  costInUsd?: number | null;
  costInUSD?: number | null;
  inputTokens?: number | null;
  outputTokens?: number | null;
  resultText?: string | null;
  isResultTextCut?: boolean | null;
  isToolResponse?: boolean | null;
  isError?: boolean | null;
}

/** `AgentTraceSubAgent`. */
export interface WireTraceSubAgent {
  number?: number | null;
  label?: string | null;
  taskText?: string | null;
  skillNames?: WireSet<string> | null;
  childConversationId?: number | null;
  status?: string | null;
  runs?: WireSet<WireTraceSubAgentRun> | null;
  modelName?: string | null;
  childModelNames?: string | null;
  childModelLabels?: string | null;
  childCostInUSD?: number | null;
  childCostInUsd?: number | null;
  childInputTokens?: number | null;
  childOutputTokens?: number | null;
  childCachedInputTokens?: number | null;
  childMessageCount?: number | null;
  taskKind?: string | null;
  toolName?: string | null;
  operationName?: string | null;
  backgroundJobKey?: string | null;
  verdictText?: string | null;
  resultText?: string | null;
  isResultTextCut?: boolean | null;
}

/** `AgentTraceWidget`. */
export interface WireTraceWidget {
  type?: string | null;
  emittedBy?: string | null;
  isValid?: boolean | null;
  title?: string | null;
  summary?: string | null;
  payloadJson?: string | null;
  isPayloadCut?: boolean | null;
  messageId?: number | null;
  stepId?: string | null;
}

/** `AgentTraceMessage`. */
export interface WireTraceMessage {
  messageId?: number | null;
  messageIndex?: number | null;
  authorKind?: string | null;
  text?: string | null;
  textChars?: number | null;
  isTextCut?: boolean | null;
  createdAt?: string | null;
  signalSource?: string | null;
  isInterim?: boolean | null;
  modelLabel?: string | null;
  modelName?: string | null;
  widgetTypes?: WireSet<string> | null;
  widgets?: WireSet<WireTraceWidget> | null;
  isQueuedDuringRun?: boolean | null;
  arrivedDuringTurnNumber?: number | null;
  handledInTurnNumber?: number | null;
  foldSignalMessageId?: number | null;
  chatDelivery?: WireTraceChatDelivery | null;
}

/** `AgentTraceStep`. */
export interface WireTraceStep {
  stepId?: string | number | null;
  turnNumber?: number | null;
  kind?: string | null;
  messageId?: number | null;
  toolCallId?: string | null;
  toolName?: string | null;
  deliveredThroughCallTool?: boolean | null;
  effect?: string | null;
  status?: string | null;
  startedAt?: string | null;
  durationMs?: number | null;
  line?: string | null;
  toolNameInWords?: string | null;
  toolSkillNames?: WireSet<string> | null;
  modelLabel?: string | null;
  thinkingSummary?: string | null;
  isThinkingSummaryCut?: boolean | null;
  entityReferences?: WireSet<WireTraceEntityReference> | null;
  recordChanges?: WireTraceRecordChanges | null;
  wasHeldForOwnerConsent?: boolean | null;
  isHeldForConsent?: boolean | null;
  isAwaitingOwnerClick?: boolean | null;
  wasRefusedByGate?: boolean | null;
  wasRefusedAsDuplicate?: boolean | null;
  wasRefusedAsFinal?: boolean | null;
  terminal?: WireTraceTerminal | null;
  fileChanges?: WireSet<WireTraceFileChange> | null;
  subAgent?: WireTraceSubAgent | null;
  widget?: WireTraceWidget | null;
  taskPlanTitle?: string | null;
  taskPlanItemCount?: number | null;
  taskPlanOpenItemCount?: number | null;
  taskPlanDoneItemCount?: number | null;
  taskPlanBlockedItemCount?: number | null;
  errorText?: string | null;
  errorCode?: string | null;
  wasRetried?: boolean | null;
  decision?: WireTraceDecision | null;
  compaction?: WireTraceCompaction | null;
  skillLoad?: WireTraceSkillLoad | null;
  taskPlanItems?: WireSet<WireTraceTaskPlanItem> | null;
  taskPlanRejections?: WireSet<WireTraceTaskPlanRejection> | null;
  signalSource?: string | null;
  signalKind?: string | null;
  signalText?: string | null;
  isSignalTextCut?: boolean | null;
  /** The stored event of a step that comes from one: its site (which decision) and the start of its payload as JSON. */
  eventKind?: string | null;
  eventSite?: string | null;
  eventSubject?: string | null;
  eventPayloadExcerpt?: string | null;
  argumentsJson?: string | null;
  isArgumentsCut?: boolean | null;
  result?: string | null;
  resultChars?: number | null;
  isResultCut?: boolean | null;
  loadedSkillNames?: WireSet<string> | null;
  modelCall?: WireTraceModelCall | null;
  loadedSkills?: WireSet<WireTraceLoadedSkill> | null;
  assistantText?: string | null;
  assistantTextChars?: number | null;
  isAssistantTextCut?: boolean | null;
  storedStatus?: string | null;
  refusalReason?: string | null;
  backgroundOperationName?: string | null;
  backgroundJobKey?: string | null;
  backgroundJob?: WireTraceBackgroundJob | null;
  outcome?: WireToolCallOutcome | null;
  attemptNumber?: number | null;
  attemptCount?: number | null;
  runsAsBackgroundJobTool?: boolean | null;
  foregroundMs?: number | null;
  detachWindowMs?: number | null;
  pendingScanFileCount?: number | null;
  fileCount?: number | null;
  isCountedRun?: boolean | null;
  resultOfBackgroundJobId?: number | null;
  signalTag?: string | null;
}

/** `AgentTraceBackgroundJob`: the job a tool call started, at the step of that call. */
export interface WireTraceBackgroundJob {
  id?: number | null;
  kind?: string | null;
  label?: string | null;
  state?: string | null;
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

/** The totals of a turn, when the server writes them as an object of their own instead of on the turn. */
export interface WireTurnTraceTotals {
  durationMs?: number | null;
  inputTokens?: number | null;
  outputTokens?: number | null;
  cachedInputTokens?: number | null;
  cachePercent?: number | null;
  costInUSD?: number | null;
  costInUsd?: number | null;
  /** `AgentTurnTrace::$modelCallCount`: the model calls of the turn. */
  modelCallCount?: number | null;
  stepCount?: number | null;
  commandCount?: number | null;
  fileCount?: number | null;
  linesAdded?: number | null;
  linesRemoved?: number | null;
  modelName?: string | null;
  reasoningEffort?: string | null;
  effort?: string | null;
  outcome?: string | null;
}

/** `AgentTurnTrace`: the totals sit on the turn itself. */
export interface WireTurnTrace extends WireTurnTraceTotals {
  turnNumber?: number | null;
  initiatorMessageId?: number | null;
  initiatorMessageIndex?: number | null;
  turnMessageId?: number | null;
  startedAt?: string | null;
  isRunning?: boolean | null;
  isStoppedByOwner?: boolean | null;
  initiatorMessage?: WireTraceMessage | null;
  answerMessages?: WireSet<WireTraceMessage> | null;
  steps?: WireSet<WireTraceStep> | null;
  totals?: WireTurnTraceTotals | null;
  queuedMessages?: WireSet<WireTraceMessage> | null;
  isStartedForQueuedOwnerMessage?: boolean | null;
  startedBySignalMessageId?: number | null;
  summary?: WireTurnSummary | null;
}

/** `AgentTurnTraces`: an object set, its turns under `elements` and its paging facts beside them. */
export interface WireTurnTraces {
  aiConversationId?: number | null;
  detailLevel?: string | null;
  /** The turns of the window, oldest first. */
  elements?: WireTurnTrace[] | null;
  /** The turns as an older server sent them. */
  turns?: WireSet<WireTurnTrace> | null;
  windowMode?: string | null;
  totalTurnCount?: number | null;
  firstTurnNumber?: number | null;
  lastTurnNumber?: number | null;
  hasOlderTurns?: boolean | null;
  hasNewerTurns?: boolean | null;
  newestMessageIndex?: number | null;
  isRunLive?: boolean | null;
  notableIssues?: WireSet<WireTraceNotableIssue> | null;
  chatThread?: WireTraceChatThread | null;
}

/** The trace read: the traces themselves, or a response DTO that carries them in one of its fields. */
export type WireTurnTracesResponse = WireTurnTraces & Record<string, unknown>;

/** `AgentContextSegment`: one labelled piece of a model call's context. */
export interface WireContextSegment {
  type?: string | null;
  key?: string | null;
  name?: string | null;
  label?: string | null;
  tokenCount?: number | null;
  tokens?: number | null;
  percent?: number | null;
  sourceMessageIndex?: number | null;
}

/** `ModelCallComposition`: the segments of the system message, of the tool schemas and of the wire messages. */
export interface WireModelCallComposition {
  systemSegments?: WireSet<WireContextSegment> | null;
  toolSchemaSegments?: WireSet<WireContextSegment> | null;
  messageSegments?: WireSet<WireContextSegment> | null;
  isUnavailable?: boolean | null;
  isReconstructed?: boolean | null;
}

/** `CompactionThresholdBreakdown`, as far as the context fill reads it. */
export interface WireCompactionThreshold {
  thresholdTokens?: number | null;
  latestContextInputTokens?: number | null;
}

/**
 * The context composition read (`AIConversationMessageContextCompositionGetResponseDto`): the composition in
 * `composition` (`contextComposition` on an application's older route) with the compaction threshold beside it. A
 * flat answer (`segments`, `totalTokens`, `contextWindowTokens`, `fillPercent`) is read as well.
 */
export interface WireContextComposition {
  messageId?: number | null;
  aiConversationMessageId?: number | null;
  composition?: WireModelCallComposition | null;
  contextComposition?: WireModelCallComposition | null;
  /** The reconstruction mark beside `composition` (the module's routes). */
  isReconstructed?: boolean | null;
  compactionThreshold?: WireCompactionThreshold | null;
  totalTokens?: number | null;
  contextWindowTokens?: number | null;
  fillPercent?: number | null;
  segments?: WireSet<WireContextSegment> | null;
}
export type WireContextCompositionResponse = WireContextComposition & Record<string, unknown>;

/** The whole diff of a file change (`AIConversationFileChangeDiffGetResponseDto`). */
export interface WireFileChangeDiffResponse {
  fileChangeId?: number | null;
  fileChange?: WireTraceFileChange | null;
  diff?: string | null;
  diffText?: string | null;
  isCut?: boolean | null;
  isDiffCut?: boolean | null;
}

/** The answer of the stop route (`POST …/{id}/stop`). */
export interface WireTurnStopResponse {
  isStopped?: boolean | null;
  runState?: string | null;
}
