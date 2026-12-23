/**
 * The wire shapes of the module's own conversation routes (`AgentConversationReadsTrait`, `AgentConversationWritesTrait`,
 * `AgentConversationStartTrait`, `AgentSelectableModelsTrait`): the response DTOs and the entities they serialize, as far
 * as the HTTP binding reads them. Every field is optional on the wire — a read hides some (the forensics outside an admin
 * session, the summary on message rows), and an application may derive the classes — so the mappers
 * (`agents-http-mappers.ts`) default each one. An entity set arrives as `{ elements: [...] }`; the mappers also take a
 * plain array.
 */

/** An entity set or object set as the server serializes it. */
export type WireSet<Element> = { elements?: Element[] | null } | Element[];

/** `AIConversationSummary`. */
export interface WireConversationSummary {
  title?: string | null;
  text?: string | null;
  manuallyEdited?: boolean | null;
}

/** `CustomerProgressStep`. */
export interface WireCustomerProgressStep {
  key?: string | null;
  customerLabel?: string | null;
  status?: string | null;
}

/** `ChangeHistory` (`ChangeHistoryTrait`). */
export interface WireChangeHistory {
  createdTime?: string | null;
  modifiedTime?: string | null;
}

/** `AIConversation`. */
export interface WireConversation {
  id?: number | null;
  agentSpaceId?: number | null;
  workingContextAgentSpaceId?: number | null;
  runState?: string | null;
  agentTurnOwedAt?: string | null;
  summary?: WireConversationSummary | null;
  changeHistory?: WireChangeHistory | null;
  /** Flat date-times, as a derived class or a projection may write them. */
  created?: string | null;
  updated?: string | null;
  purposeName?: string | null;
  initiatorType?: string | null;
  scheduleId?: number | null;
  entryPointKey?: string | null;
  customerProgressSteps?: WireSet<WireCustomerProgressStep> | null;
  lastMessageId?: number | null;
  aiPromptExtensionId?: number | null;
  /** The model the conversation runs on when it was picked; null = the agent's default. */
  aiModelNameOverride?: string | null;
  messages?: WireSet<WireConversationMessage> | null;
}

/** `ToolCall`. */
export interface WireToolCall {
  toolCallId?: string | null;
  name?: string | null;
  arguments?: unknown;
  status?: string | null;
}

/** `DelegationSubAgentRun`. */
export interface WireDelegationSubAgentRun {
  runNumber?: number | null;
  status?: string | null;
}

/** `DelegationSubAgentRecord`. */
export interface WireDelegationSubAgentRecord {
  currentRunNumber?: number | null;
  runs?: WireSet<WireDelegationSubAgentRun> | Record<string, WireDelegationSubAgentRun> | null;
}

/** `AIConversationMessage`. */
export interface WireConversationMessage {
  id?: number | null;
  aiConversationId?: number | null;
  indexInConversation?: number | null;
  role?: string | null;
  messageType?: string | null;
  status?: string | null;
  authorType?: string | null;
  signalSource?: string | null;
  message?: string | null;
  createdDate?: string | null;
  /** The message's `ChangeHistory`: its `createdTime` is when it was written. */
  changeHistory?: WireChangeHistory | null;
  toolCall?: WireToolCall | null;
  delegatedConversations?: WireSet<{ id?: number | null; runState?: string | null }> | null;
  /** `DelegationResults`: the sub-agent record of a newer `delegate` call row. */
  delegationResults?: { subAgent?: WireDelegationSubAgentRecord | null } | null;
  /** The admin-only forensics; hidden outside an impersonating admin session. */
  inputTokens?: number | null;
  outputTokens?: number | null;
  costInUSD?: number | null;
  requestSnapshot?: unknown;
}

/** `AgentActivityLine`. */
export interface WireActivityLine {
  toolCallMessageId?: number | null;
  batchId?: string | null;
  state?: string | null;
  kind?: string | null;
  childCount?: number | null;
  helperIndex?: number | null;
  line?: string | null;
  /** The step in words: the read of a reader who only looks (an inspection, a chat transcript); absent from the owner's read. */
  stepName?: string | null;
}

/** `SemanticSearchHit`. */
export interface WireSemanticSearchHit {
  messageId?: number | null;
  conversationId?: number | null;
  indexInConversation?: number | null;
  role?: string | null;
  excerpt?: string | null;
  relevance?: number | null;
  created?: string | null;
  updated?: string | null;
  title?: string | null;
}

/** `AIConversationSearchGroup`. */
export interface WireConversationSearchGroup {
  conversationId?: number | null;
  title?: string | null;
  summary?: string | null;
  created?: string | null;
  updated?: string | null;
  relevance?: number | null;
  hits?: WireSet<WireSemanticSearchHit> | null;
}

/** `AgentCustomerSelectableModel`. */
export interface WireSelectableModel {
  name?: string | null;
  displayName?: string | null;
  description?: string | null;
  strengthLevel?: number | null;
  speedLevel?: number | null;
  creditsMultiplier?: number | null;
  isAgentDefault?: boolean | null;
  inputCostPer1MUsd?: number | null;
  outputCostPer1MUsd?: number | null;
  cachedInputCostPer1MUsd?: number | null;
  cacheWriteCostPer1MUsd?: number | null;
  longContextThresholdTokens?: number | null;
  longContextInputCostPer1MUsd?: number | null;
  longContextOutputCostPer1MUsd?: number | null;
  costRelativeToAgentDefault?: number | null;
}

/** `AIConversationModelChangePostResponseDto`. */
export interface WireConversationModelChangeResponse {
  aiConversationId?: number | null;
  aiModelName?: string | null;
}

/** `AgentSpaceChoice` (an anchored space the caller may choose). */
export interface WireAgentSpaceChoice {
  agentSpaceKey?: string | null;
  kind?: string | null;
  label?: string | null;
  icon?: string | null;
  groupKey?: string | null;
  groupLabel?: string | null;
  agentSpaceId?: number | null;
  isReadByOthers?: boolean | null;
  isDefault?: boolean | null;
  recordKind?: string | null;
  recordId?: number | null;
}

/** `AgentSpacesGetResponseDto`. */
export interface WireAgentSpacesResponse {
  agentSpaceChoices?: WireSet<WireAgentSpaceChoice> | null;
  totalCount?: number | null;
  defaultAgentSpaceKey?: string | null;
  isAvailable?: boolean | null;
}

/** `AIConversationAgentSpaceMovePostResponseDto`. */
export interface WireConversationAgentSpaceMoveResponse {
  aiConversationId?: number | null;
  agentSpaceId?: number | null;
  agentSpaceKey?: string | null;
  agentSpaceChoice?: WireAgentSpaceChoice | null;
  workingContextAgentSpaceId?: number | null;
}

/** `AIConversationApplicationAgentSpaceMovePostResponseDto`. */
export interface WireConversationApplicationAgentSpaceMoveResponse {
  aiConversationId?: number | null;
  agentSpaceId?: number | null;
}

/** `AIConversationAgentSpaceMovePreviewGetResponseDto`. */
export interface WireConversationAgentSpaceMovePreviewResponse {
  aiConversationId?: number | null;
  targetAgentSpaceKey?: string | null;
  targetAgentSpaceId?: number | null;
  reasonAgainstMove?: string | null;
  isSharingConfirmationRequired?: boolean | null;
  isTargetReadByOthers?: boolean | null;
  fileReferencesStayingBehindCount?: number | null;
  isFileCountComplete?: boolean | null;
  connectionNamesNotUsableInTarget?: string[] | null;
  sourceSpaceMemoriesStayBehind?: boolean | null;
}

/** `AIConversationWorkingContextPostResponseDto`. */
export interface WireConversationWorkingContextResponse {
  aiConversationId?: number | null;
  workingContextAgentSpaceId?: number | null;
  isWorkingContextAvailable?: boolean | null;
}

/** `AIConversationGetResponseDto` (get, postMessage, injectSignal, retry, title). */
export interface WireConversationResponse {
  aiConversation?: WireConversation | null;
  /** `AgentTraceViewPolicy`: which trace levels the reader may see (`AIConversationGetResponseDto`). */
  traceViewPolicy?: unknown;
  /** `AgentDecisionLayerStatus`: only while a validated admin operates the session (`AIConversationGetResponseDto`). */
  decisionLayer?: unknown;
  /** Whether the reader may write into the conversation (the conversation read only; `AIConversationGetResponseDto`). */
  isWritableByReader?: boolean | null;
}

/** `AIConversationStartWithMessagePostResponseDto`. */
export interface WireConversationStartResponse extends WireConversationResponse {
  reopenedExistingConversation?: boolean | null;
}

/** `AIConversationStartPurposePostResponseDto`. */
export interface WirePurposeStartResponse {
  aiConversationId?: number | null;
  resumedExistingConversation?: boolean | null;
  prefillDelivered?: boolean | null;
}

/** `AIConversationBoundSubject`. */
export interface WireBoundConversationSubject {
  aiConversationId?: number | null;
  subjectEntityClass?: string | null;
  subjectEntityId?: number | null;
  purposeName?: string | null;
  name?: string | null;
  link?: string | null;
}

/** `AIConversationSubjectGetResponseDto`. */
export interface WireConversationSubjectResponse {
  subject?: WireBoundConversationSubject | null;
}

/** `AIConversationBoundSubjectsGetResponseDto`: `subjects` is the set `AIConversationBoundSubjects`. */
export interface WireBoundConversationSubjectsResponse {
  subjects?: WireSet<WireBoundConversationSubject> | null;
}

/** `AIConversationsOfSubjectGetResponseDto`. */
export interface WireConversationsOfSubjectResponse extends WireConversationsResponse {
  subject?: WireBoundConversationSubject | null;
}

/** `AgentSpaceConversationCount`. */
export interface WireAgentSpaceConversationCount {
  agentSpaceId?: number | null;
  agentSpaceKey?: string | null;
  kind?: string | null;
  count?: number | null;
}

/** `AgentSpaceKindConversationCounts`. */
export interface WireAgentSpaceKindConversationCounts {
  shared?: number | null;
  personal?: number | null;
  all?: number | null;
}

/** `AIConversationsGetResponseDto`. */
export interface WireConversationsResponse {
  aiConversations?: WireSet<WireConversation> | null;
  /** absent from a server before the total count */
  totalCount?: number | null;
  countsByAgentSpace?: WireSet<WireAgentSpaceConversationCount> | null;
  countsByAgentSpaceKind?: WireAgentSpaceKindConversationCounts | null;
}

/** `AIConversationMessagesGetResponseDto`. */
export interface WireConversationMessagesResponse {
  messages?: WireSet<WireConversationMessage> | null;
  hasMoreOlder?: boolean | null;
}

/** `AIConversationRunStateGetResponseDto`. */
export interface WireConversationRunStateResponse {
  id?: number | null;
  runState?: string | null;
  agentTurnOwedAt?: string | null;
  lastMessageId?: number | null;
  title?: string | null;
  titleManuallyEdited?: boolean | null;
  summary?: string | null;
  updated?: string | null;
  /** A request of `Agent.UI` for the reading client (`AgentClientToolRequestDelivery`) */
  clientToolRequest?: { id: number; requestType: string; argumentsJson: string; secondsLeft: number } | null;
  /** The open messages of the realtime port for the reading client (`AgentRealtimeMessageDeliveries`) */
  realtimeMessages?: WireSet<{ messageType: string; messageKey: string; payloadJson: string; secondsLeft: number }> | null;
  /** What the client needs to listen on the host's transport (`AgentRealtimeListenerCredential`) */
  realtimeListenerCredential?: { transportName: string; credential: string; listenPath?: string | null; expiresAt?: string | null } | null;
}

/** `AgentAccountRealtimeMessagesGetResponseDto`. */
export interface WireAccountRealtimeMessagesResponse {
  /** The open messages of the realtime port addressed to the account (`AgentRealtimeMessageDeliveries`) */
  realtimeMessages?: WireSet<{ messageType: string; messageKey: string; payloadJson: string; secondsLeft: number }> | null;
  /** What the client needs to listen on the host's transport without a conversation (`AgentRealtimeListenerCredential`) */
  realtimeListenerCredential?: { transportName: string; credential: string; listenPath?: string | null; expiresAt?: string | null } | null;
}

/** `AgentBackgroundJob` as the activity answer carries it (without reference, workspace, outcome and call id). */
export interface WireBackgroundJob {
  id?: number | null;
  kind?: string | null;
  label?: string | null;
  state?: string | null;
  liveStatus?: string | null;
  liveNote?: string | null;
  startedAt?: string | null;
  deadlineAt?: string | null;
  dueAt?: string | null;
}

/** `AIConversationActivityGetResponseDto`. */
export interface WireConversationActivityResponse {
  turnMessageId?: number | null;
  turnRunning?: boolean | null;
  elements?: WireSet<WireActivityLine> | null;
  runningBackgroundJobs?: WireSet<WireBackgroundJob> | null;
  livePhases?: WireSet<WireReaderLivePhase> | null;
  turnStartedAt?: string | null;
  stepCount?: number | null;
  pendingScanFileCount?: number | null;
  taskPlanItemCount?: number | null;
  taskPlanDoneItemCount?: number | null;
  taskPlanCurrentItemTitle?: string | null;
}

/** `ToolCallPhase`. */
export interface WireToolCallPhase {
  phaseKey?: string | null;
  startedAt?: string | null;
  endedAt?: string | null;
  budgetSeconds?: number | null;
  inForeground?: boolean | null;
  followedByKey?: string | null;
}

/** `AgentReaderLivePhase`. */
export interface WireReaderLivePhase {
  toolCallMessageId?: number | null;
  toolName?: string | null;
  stepId?: string | null;
  phase?: WireToolCallPhase | null;
  detachWindowMs?: number | null;
  callStartedAt?: string | null;
  targetLabel?: string | null;
}

/** `AIConversationBackgroundJobStopPostResponseDto`. */
export interface WireBackgroundJobStopResponse {
  isStopped?: boolean | null;
  state?: string | null;
}

/** `OwnerConsentLine`: a line of a step as a text key. */
export interface WireOwnerConsentLine {
  template?: string | null;
  /** An object of the values; an empty one may arrive as `[]`. */
  replacements?: Record<string, unknown> | unknown[] | null;
}

/** `AgentStepConfirmation`, as the step confirmation routes answer it. */
export interface WireStepConfirmation {
  id?: number | null;
  toolName?: string | null;
  contentHash?: string | null;
  targetLine?: string | null;
  consequenceLine?: string | null;
  targetText?: WireOwnerConsentLine | null;
  consequenceText?: WireOwnerConsentLine | null;
  status?: string | null;
  expiresAt?: string | null;
  answeredAt?: string | null;
  resultExcerpt?: string | null;
  preview?: WireStepPreview | null;
  bundleStepConfirmationId?: number | null;
  bundleKey?: string | null;
  /** How the step was confirmed: `TYPED` = the owner's typed message in the chat; absent / null = a click. */
  confirmationChannel?: string | null;
}

/** `AgentStepPreview`. */
export interface WireStepPreview {
  kind?: string | null;
  data?: Record<string, unknown> | unknown[] | null;
}

/** `AgentConnectionCapabilityLevel`. */
export interface WireConnectionCapabilityLevel {
  capability?: string | null;
  level?: string | null;
  ceiling?: string | null;
}

/** `AgentConnectionStatusView`. */
export interface WireConnectionStatusView {
  connectionId?: number | null;
  name?: string | null;
  provider?: string | null;
  externalAddress?: string | null;
  status?: string | null;
  visibility?: string | null;
  isDefault?: boolean | null;
  isAgentOwned?: boolean | null;
  mayManage?: boolean | null;
  levels?: WireSet<WireConnectionCapabilityLevel> | null;
  lowerLevelNote?: string | null;
  lastErrorText?: string | null;
  lastErrorAt?: string | null;
  lastUsedAt?: string | null;
}

/** `AIConversationConnectionsGetResponseDto`. */
export interface WireConversationConnectionsResponse {
  connections?: WireSet<WireConnectionStatusView> | null;
}

/** `AIConversationStepConfirmationGetResponseDto` (the read, the run and the discard of a step answer it). */
export interface WireStepConfirmationResponse {
  agentStepConfirmation?: WireStepConfirmation | null;
  /** The steps of the bundle, head first (one step outside a bundle); absent from a server before bundles. */
  bundleSteps?: WireSet<WireStepConfirmation> | null;
  /** The hash of the bundle's list; absent from a server before bundles. */
  bundleHash?: string | null;
  /** Who answered the step, by name: the read of an admin's inspection; absent from the owner's read. */
  answeredByName?: string | null;
  /** How the step was answered in a chat connection (`BUTTON` / `TEXT`): the read of a chat transcript; absent elsewhere. */
  answeredVia?: string | null;
}

/** `AIConversationSearchGetResponseDto`. */
export interface WireConversationSearchResponse {
  conversations?: WireSet<WireConversationSearchGroup> | null;
}

/** `AIConversationMessageSearchGetResponseDto`. */
export interface WireConversationMessageSearchResponse {
  hits?: WireSet<WireSemanticSearchHit> | null;
}

/** `AIConversationSelectableModelsGetResponseDto`. */
export interface WireSelectableModelsResponse {
  models?: WireSet<WireSelectableModel> | null;
}

/** One route parameter of `AgentClientContext` on the wire. */
export interface WireClientContextRouteParameter {
  name: string;
  value: string;
}

/** `AgentClientContext`: the body field `clientContext` of a start, a posted message and an injected signal. */
export interface WireClientContext {
  routePath?: string;
  routeParameters?: WireClientContextRouteParameter[];
  recordKind?: string;
  recordId?: string;
  tab?: string;
}

/** The JSON error body of a refused request (`errorCode` on the coded exceptions, `retryAfterSeconds` on a quota). */
export interface WireErrorBody {
  error?: string | null;
  message?: string | null;
  errorCode?: string | null;
  code?: string | null;
  retryAfterSeconds?: number | null;
}
