import {
  type ConversationDecisionLayerStatus,
  AGENTS_CLIENT_CONTEXT_LIMITS,
  AgentsClientError,
  CONVERSATION_BACKGROUND_JOB_LIVE_STATUSES,
  CONVERSATION_BACKGROUND_JOB_STATES,
  CONVERSATION_OPTIMISATION_GOALS,
  type ConversationOptimisationGoal,
  type ConversationOptimisationGoals,
  type AgentsClientContext,
  type AgentsClientErrorKind,
  type AgentsConversation,
  type AgentsConversationMessage,
  type BoundConversationSubject,
  type ConversationActivity,
  type ConversationActivityElement,
  type ConversationBackgroundJob,
  type ConversationBackgroundJobStop,
  type ConversationLivePhase,
  CONVERSATION_STEP_CONFIRMATION_STATUSES,
  type ConversationStepConfirmation,
  type ConversationStepConfirmationLine,
  type ConversationStepPreview,
  type ConversationConnectionCapabilityLevel,
  type ConversationConnectionStatus,
  type ConversationMessageAuthorType,
  type ConversationMessageRole,
  type ConversationMessageSearchHit,
  type ConversationMessageStatus,
  type ConversationMessageType,
  type ConversationProgressStep,
  type ConversationRunState,
  type ConversationRunStateRead,
  type ConversationSearchGroup,
  type ConversationSubAgent,
  type SelectableModel,
  type AgentSpaceKind,
  type ConversationAgentSpaceCount,
  type ConversationHistoryKindCounts,
  type ListedAgentSpace,
} from "../../contract/conversation";
import type {
  WireActivityLine,
  WireBackgroundJob,
  WireBackgroundJobStopResponse,
  WireOwnerConsentLine,
  WireStepConfirmation,
  WireStepConfirmationResponse,
  WireStepPreview,
  WireConnectionCapabilityLevel,
  WireConversationConnectionsResponse,
  WireBoundConversationSubject,
  WireClientContext,
  WireClientContextRouteParameter,
  WireConversation,
  WireConversationActivityResponse,
  WireConversationMessage,
  WireConversationRunStateResponse,
  WireConversationSearchGroup,
  WireCustomerProgressStep,
  WireDelegationSubAgentRecord,
  WireErrorBody,
  WireReaderLivePhase,
  WireSelectableModel,
  WireAgentSpaceChoice,
  WireAgentSpaceConversationCount,
  WireAgentSpaceKindConversationCounts,
  WireSemanticSearchHit,
  WireSet,
  WireConversationOptimisationGoalsResponse,
} from "./agents-http-wire";

// The vocabularies of the contract: a wire value outside one maps to null.
const RUN_STATES: readonly ConversationRunState[] = [
  "IDLE",
  "QUEUED",
  "RUNNING",
  "AWAITING_DELEGATES",
  "FAILED",
  "COMPLETED",
  "CANCELLED",
];
const MESSAGE_ROLES: readonly ConversationMessageRole[] = ["SYSTEM", "USER", "ASSISTANT"];
const MESSAGE_TYPES: readonly ConversationMessageType[] = [
  "TEXT",
  "TOOL_CALL",
  "CHECKPOINT",
  "ERROR",
  "SIGNAL",
  "TOOL_MESSAGE",
];
const MESSAGE_STATUSES: readonly ConversationMessageStatus[] = [
  "PENDING",
  "RUNNING",
  "CANCEL_REQUESTED",
  "CANCELLED",
  "COMPLETED",
  "FAILED",
];
const AUTHOR_TYPES: readonly ConversationMessageAuthorType[] = ["USER", "ASSISTANT", "AGENT", "TOOL"];
const PROGRESS_STEP_STATUSES: readonly ConversationProgressStep["status"][] = ["done", "active", "upcoming"];
const ACTIVITY_STATES: readonly NonNullable<ConversationActivityElement["state"]>[] = [
  "queued",
  "running",
  "finished",
  "failed",
  "skipped",
];
const ACTIVITY_KINDS: readonly NonNullable<ConversationActivityElement["kind"]>[] = [
  "tool",
  "delegation",
  "background",
  "long",
  "turnStart",
];

const readVocabularyValue = <Value extends string>(vocabulary: readonly Value[], value: unknown): Value | null =>
  typeof value === "string" && (vocabulary as readonly string[]).includes(value) ? (value as Value) : null;

const readNumberOrNull = (value: unknown): number | null =>
  typeof value === "number" && Number.isFinite(value) ? value : null;

const readStringOrNull = (value: unknown): string | null => (typeof value === "string" ? value : null);

/** The elements of a serialized set (`{ elements: [...] }`), a plain array, or the values of a keyed object. */
export const readWireSetElements = <Element>(
  wireSet: WireSet<Element> | Record<string, Element> | null | undefined,
): Element[] => {
  if (!wireSet) return [];
  if (Array.isArray(wireSet)) return wireSet;
  if (typeof wireSet === "object" && "elements" in wireSet) {
    const elements = (wireSet as { elements?: Element[] | null }).elements;
    return Array.isArray(elements) ? elements : [];
  }
  return Object.values(wireSet as Record<string, Element>);
};

const mapWireProgressStep = (wireStep: WireCustomerProgressStep): ConversationProgressStep => ({
  key: wireStep.key ?? "",
  label: wireStep.customerLabel ?? "",
  status: readVocabularyValue(PROGRESS_STEP_STATUSES, wireStep.status) ?? "upcoming",
});

/**
 * The decision layer of a conversation read (`AIConversationGetResponseDto.decisionLayer`, `AgentDecisionLayerStatus`):
 * null when the read carries none (only an operating admin gets it) or it is no object.
 */
export const mapWireDecisionLayerStatus = (wireStatus: unknown): ConversationDecisionLayerStatus | null => {
  if (wireStatus === null || typeof wireStatus !== "object" || Array.isArray(wireStatus)) return null;
  const status = wireStatus as Record<string, unknown>;
  const readLine = (name: string): string | null => {
    const value = status[name];
    return typeof value === "string" && value !== "" ? value : null;
  };
  // a toggle the server does not name reads as enabled: the server is the lock
  const readFlag = (name: string): boolean => status[name] === true;
  return {
    globalMode: readLine("globalMode"),
    decisionModelOff: readFlag("decisionModelOff"),
    skillPreloadResolvedLine: readLine("skillPreloadResolvedLine"),
    skillPreloadToggleDisabled: readFlag("skillPreloadToggleDisabled"),
    turnClosingResolvedLine: readLine("turnClosingResolvedLine"),
    turnClosingToggleDisabled: readFlag("turnClosingToggleDisabled"),
    reasoningEffortResolvedLine: readLine("reasoningEffortResolvedLine"),
    reasoningEffortBaselineLine: readLine("reasoningEffortBaselineLine"),
    reasoningEffortToggleDisabled: readFlag("reasoningEffortToggleDisabled"),
    stallRecoveryResolvedLine: readLine("stallRecoveryResolvedLine"),
    stallRecoveryToggleDisabled: readFlag("stallRecoveryToggleDisabled"),
    replyLanguageResolvedLine: readLine("replyLanguageResolvedLine"),
    replyLanguageToggleDisabled: readFlag("replyLanguageToggleDisabled"),
    planDynamicsResolvedLine: readLine("planDynamicsResolvedLine"),
    planDynamicsToggleDisabled: readFlag("planDynamicsToggleDisabled"),
    planDynamicsAskDecisionModel: readFlag("planDynamicsAskDecisionModel"),
  };
};

/** An `AIConversation` as the contract's conversation. */
export const mapWireConversation = (wireConversation: WireConversation): AgentsConversation => {
  const conversation: AgentsConversation = {
    id: wireConversation.id ?? 0,
    agentSpaceKey: readNumberOrNull(wireConversation.agentSpaceId),
    runState: readVocabularyValue(RUN_STATES, wireConversation.runState),
    agentTurnOwedAt: readStringOrNull(wireConversation.agentTurnOwedAt),
    title: readStringOrNull(wireConversation.summary?.title),
    titleManuallyEdited: wireConversation.summary?.manuallyEdited === true,
    summary: readStringOrNull(wireConversation.summary?.text),
    created: readStringOrNull(wireConversation.created ?? wireConversation.changeHistory?.createdTime),
    updated: readStringOrNull(wireConversation.updated ?? wireConversation.changeHistory?.modifiedTime),
    purposeName: readStringOrNull(wireConversation.purposeName),
    initiatorType: readStringOrNull(wireConversation.initiatorType),
    scheduleId: readNumberOrNull(wireConversation.scheduleId),
    entryPointKey: readStringOrNull(wireConversation.entryPointKey),
    progressSteps: readWireSetElements(wireConversation.customerProgressSteps).map(mapWireProgressStep),
  };
  if (wireConversation.lastMessageId !== undefined) conversation.lastMessageId = readNumberOrNull(wireConversation.lastMessageId);
  if (wireConversation.aiModelNameOverride !== undefined) conversation.modelName = readStringOrNull(wireConversation.aiModelNameOverride);
  if (wireConversation.aiPromptExtensionId !== undefined) {
    conversation.promptExtensionId = readNumberOrNull(wireConversation.aiPromptExtensionId);
  }
  return conversation;
};

const mapWireSubAgent = (wireSubAgent: WireDelegationSubAgentRecord | null | undefined): ConversationSubAgent | null =>
  wireSubAgent
    ? {
        currentRunNumber: readNumberOrNull(wireSubAgent.currentRunNumber),
        runs: readWireSetElements(wireSubAgent.runs).map((wireRun) => ({
          runNumber: readNumberOrNull(wireRun.runNumber),
          status: readStringOrNull(wireRun.status),
        })),
      }
    : null;

/** An `AIConversationMessage` as the contract's message. */
export const mapWireConversationMessage = (wireMessage: WireConversationMessage): AgentsConversationMessage => {
  const message: AgentsConversationMessage = {
    id: wireMessage.id ?? 0,
    conversationId: readNumberOrNull(wireMessage.aiConversationId),
    indexInConversation: readNumberOrNull(wireMessage.indexInConversation),
    role: readVocabularyValue(MESSAGE_ROLES, wireMessage.role),
    messageType: readVocabularyValue(MESSAGE_TYPES, wireMessage.messageType),
    status: readVocabularyValue(MESSAGE_STATUSES, wireMessage.status),
    authorType: readVocabularyValue(AUTHOR_TYPES, wireMessage.authorType),
    signalSource: readStringOrNull(wireMessage.signalSource),
    message: wireMessage.message ?? "",
    createdDate: readStringOrNull(wireMessage.createdDate),
    createdAt: readStringOrNull(wireMessage.changeHistory?.createdTime),
    toolCall: wireMessage.toolCall
      ? {
          toolCallId: readStringOrNull(wireMessage.toolCall.toolCallId),
          name: readStringOrNull(wireMessage.toolCall.name),
          arguments: wireMessage.toolCall.arguments ?? null,
          status: readStringOrNull(wireMessage.toolCall.status),
        }
      : null,
    delegatedConversations: readWireSetElements(wireMessage.delegatedConversations).map((delegated) => ({
      id: delegated.id ?? 0,
      runState: readVocabularyValue(RUN_STATES, delegated.runState),
    })),
    subAgent: mapWireSubAgent(wireMessage.delegationResults?.subAgent),
  };
  const hasForensics =
    wireMessage.inputTokens != null || wireMessage.outputTokens != null || wireMessage.requestSnapshot != null;
  if (hasForensics) {
    message.forensics = {
      inputTokens: readNumberOrNull(wireMessage.inputTokens),
      outputTokens: readNumberOrNull(wireMessage.outputTokens),
      costInUSD: readNumberOrNull(wireMessage.costInUSD),
      requestSnapshot: wireMessage.requestSnapshot ?? null,
    };
  }
  return message;
};

/** The run-state read (`AIConversationRunStateGetResponseDto`). */
export const mapWireConversationRunState = (wireRunState: WireConversationRunStateResponse): ConversationRunStateRead => ({
  id: wireRunState.id ?? 0,
  runState: readVocabularyValue(RUN_STATES, wireRunState.runState),
  agentTurnOwedAt: readStringOrNull(wireRunState.agentTurnOwedAt),
  lastMessageId: readNumberOrNull(wireRunState.lastMessageId),
  title: readStringOrNull(wireRunState.title),
  titleManuallyEdited: wireRunState.titleManuallyEdited === true,
  summary: readStringOrNull(wireRunState.summary),
  updated: readStringOrNull(wireRunState.updated),
});

const mapWireActivityLine = (wireLine: WireActivityLine): ConversationActivityElement => ({
  toolCallMessageId: wireLine.toolCallMessageId ?? 0,
  batchId: readStringOrNull(wireLine.batchId),
  state: readVocabularyValue(ACTIVITY_STATES, wireLine.state),
  kind: readVocabularyValue(ACTIVITY_KINDS, wireLine.kind),
  childCount: readNumberOrNull(wireLine.childCount),
  helperIndex: readNumberOrNull(wireLine.helperIndex),
  line: readStringOrNull(wireLine.line),
  ...(readStringOrNull(wireLine.stepName) !== null ? { stepName: readStringOrNull(wireLine.stepName) } : {}),
});

/** A background job of the activity answer (`AgentBackgroundJob`); a job without an id is no job. */
export const mapWireBackgroundJob = (wireJob: WireBackgroundJob): ConversationBackgroundJob | null => {
  const id = readNumberOrNull(wireJob.id);
  if (id === null) return null;
  return {
    id,
    kind: readStringOrNull(wireJob.kind),
    label: readStringOrNull(wireJob.label) ?? "",
    state: readVocabularyValue(CONVERSATION_BACKGROUND_JOB_STATES, wireJob.state),
    liveStatus: readVocabularyValue(CONVERSATION_BACKGROUND_JOB_LIVE_STATUSES, wireJob.liveStatus),
    liveNote: readStringOrNull(wireJob.liveNote),
    startedAt: readStringOrNull(wireJob.startedAt),
    deadlineAt: readStringOrNull(wireJob.deadlineAt),
    dueAt: readStringOrNull(wireJob.dueAt),
  };
};

/** The background jobs of an activity answer (`runningBackgroundJobs`); an answer without the field has none. */
export const mapWireRunningBackgroundJobs = (wireJobs: WireSet<WireBackgroundJob> | null | undefined): ConversationBackgroundJob[] =>
  readWireSetElements(wireJobs)
    .map(mapWireBackgroundJob)
    .filter((backgroundJob): backgroundJob is ConversationBackgroundJob => backgroundJob !== null);

/** The activity of a turn (`AIConversationActivityGetResponseDto`). */
export const mapWireConversationActivity = (wireActivity: WireConversationActivityResponse): ConversationActivity => ({
  turnMessageId: readNumberOrNull(wireActivity.turnMessageId),
  turnRunning: wireActivity.turnRunning === true,
  elements: readWireSetElements(wireActivity.elements).map(mapWireActivityLine),
  runningBackgroundJobs: mapWireRunningBackgroundJobs(wireActivity.runningBackgroundJobs),
  // the facts of a reader's read (the inspection); absent from the owner's own read
  livePhases:
    wireActivity.livePhases == null
      ? undefined
      : readWireSetElements(wireActivity.livePhases)
          .map(mapWireReaderLivePhase)
          .filter((livePhase): livePhase is ConversationLivePhase => livePhase !== null),
  turnStartedAt: readStringOrNull(wireActivity.turnStartedAt) ?? undefined,
  stepCount: readNumberOrNull(wireActivity.stepCount) ?? undefined,
  pendingScanFileCount: readNumberOrNull(wireActivity.pendingScanFileCount) ?? undefined,
  taskPlanItemCount: readNumberOrNull(wireActivity.taskPlanItemCount) ?? undefined,
  taskPlanDoneItemCount: readNumberOrNull(wireActivity.taskPlanDoneItemCount) ?? undefined,
  taskPlanCurrentItemTitle: readStringOrNull(wireActivity.taskPlanCurrentItemTitle) ?? undefined,
});

/** The phase of a running call (`AgentReaderLivePhase`); null without the call's message id. */
export const mapWireReaderLivePhase = (wireLivePhase: WireReaderLivePhase | null | undefined): ConversationLivePhase | null => {
  if (wireLivePhase === null || typeof wireLivePhase !== "object") return null;
  const toolCallMessageId = readNumberOrNull(wireLivePhase.toolCallMessageId);
  if (toolCallMessageId === null) return null;
  const wirePhase = wireLivePhase.phase !== null && typeof wireLivePhase.phase === "object" ? wireLivePhase.phase : null;
  return {
    toolCallMessageId,
    toolName: readStringOrNull(wireLivePhase.toolName),
    stepId: readStringOrNull(wireLivePhase.stepId),
    phaseKey: readStringOrNull(wirePhase?.phaseKey) || null,
    phaseStartedAt: readStringOrNull(wirePhase?.startedAt),
    budgetSeconds: readNumberOrNull(wirePhase?.budgetSeconds),
    inForeground: wirePhase?.inForeground !== false,
    followedByKey: readStringOrNull(wirePhase?.followedByKey) || null,
    detachWindowMs: readNumberOrNull(wireLivePhase.detachWindowMs),
    callStartedAt: readStringOrNull(wireLivePhase.callStartedAt),
    targetLabel: readStringOrNull(wireLivePhase.targetLabel) || null,
  };
};

/** The answer of the owner's stop of one background job (`AIConversationBackgroundJobStopPostResponseDto`). */
export const mapWireBackgroundJobStop = (response: WireBackgroundJobStopResponse | null | undefined): ConversationBackgroundJobStop => {
  const wireStop: WireBackgroundJobStopResponse = response !== null && typeof response === "object" ? response : {};
  return {
    isStopped: wireStop.isStopped === true,
    state: readVocabularyValue(CONVERSATION_BACKGROUND_JOB_STATES, wireStop.state),
  };
};

/** A line of a step as a text key; null without a template (a free line). Values other than text and numbers are dropped. */
const mapWireOwnerConsentLine = (wireLine: WireOwnerConsentLine | null | undefined): ConversationStepConfirmationLine | null => {
  if (wireLine === null || typeof wireLine !== "object" || typeof wireLine.template !== "string" || wireLine.template === "") return null;
  const replacements: Record<string, string> = {};
  const wireReplacements = wireLine.replacements;
  if (wireReplacements !== null && typeof wireReplacements === "object" && !Array.isArray(wireReplacements)) {
    for (const [name, value] of Object.entries(wireReplacements)) {
      if (typeof value === "string" || typeof value === "number") replacements[name] = String(value);
    }
  }
  return { template: wireLine.template, replacements };
};

/** One stored step of the wire, without its bundle; null without a step id. */
const mapWireStepConfirmationRow = (wireStep: WireStepConfirmation | null | undefined): ConversationStepConfirmation | null => {
  const id = wireStep && typeof wireStep === "object" ? readNumberOrNull(wireStep.id) : null;
  if (!wireStep || id === null) return null;
  return {
    id,
    toolName: readStringOrNull(wireStep.toolName),
    contentHash: readStringOrNull(wireStep.contentHash),
    targetLine: readStringOrNull(wireStep.targetLine) ?? "",
    consequenceLine: readStringOrNull(wireStep.consequenceLine) ?? "",
    targetText: mapWireOwnerConsentLine(wireStep.targetText),
    consequenceText: mapWireOwnerConsentLine(wireStep.consequenceText),
    status: readVocabularyValue(CONVERSATION_STEP_CONFIRMATION_STATUSES, wireStep.status),
    expiresAt: readStringOrNull(wireStep.expiresAt),
    answeredAt: readStringOrNull(wireStep.answeredAt),
    resultExcerpt: readStringOrNull(wireStep.resultExcerpt),
    preview: mapWireStepPreview(wireStep.preview),
    bundleStepConfirmationId: readNumberOrNull(wireStep.bundleStepConfirmationId),
    bundleKey: readStringOrNull(wireStep.bundleKey),
    bundleSteps: [],
    bundleHash: null,
  };
};

/**
 * A stored step that waits for the owner's click (`AIConversationStepConfirmationGetResponseDto`), with the steps of its
 * bundle (head first) and the bundle's hash; null without a step id. A server before bundles sends neither: the list is
 * the step alone and the hash null.
 */
export const mapWireStepConfirmation = (response: WireStepConfirmationResponse | null | undefined): ConversationStepConfirmation | null => {
  const isResponse = response !== null && typeof response === "object";
  const stepConfirmation = mapWireStepConfirmationRow(isResponse ? response.agentStepConfirmation : null);
  if (stepConfirmation === null) return null;
  const bundleSteps: ConversationStepConfirmation[] = [];
  for (const wireBundleStep of readWireSetElements(isResponse ? response.bundleSteps : null)) {
    const bundleStep = mapWireStepConfirmationRow(wireBundleStep);
    if (bundleStep !== null) bundleSteps.push(bundleStep);
  }
  return {
    ...stepConfirmation,
    bundleSteps: bundleSteps.length > 0 ? bundleSteps : [{ ...stepConfirmation }],
    bundleHash: isResponse ? readStringOrNull(response.bundleHash) : null,
    // only a read-only reader's route names who answered; the owner's read stays without the field
    ...(isResponse && readStringOrNull(response.answeredByName) !== null ? { answeredByName: readStringOrNull(response.answeredByName) } : {}),
  };
};

/** An `AgentStepPreview`; null without a kind or with data that is no object (an empty PHP array arrives as `[]`). */
export const mapWireStepPreview = (wirePreview: WireStepPreview | null | undefined): ConversationStepPreview | null => {
  if (!wirePreview || typeof wirePreview !== "object") return null;
  const kind = readStringOrNull(wirePreview.kind)?.trim() ?? "";
  if (kind === "") return null;
  const data = wirePreview.data;
  return { kind, data: data !== null && typeof data === "object" && !Array.isArray(data) ? data : {} };
};

const mapWireConnectionCapabilityLevel = (wireLevel: WireConnectionCapabilityLevel): ConversationConnectionCapabilityLevel => ({
  capability: readStringOrNull(wireLevel.capability) ?? "",
  level: readStringOrNull(wireLevel.level) ?? "OFF",
  ceiling: readStringOrNull(wireLevel.ceiling) ?? "OFF",
});

/** The connections of a `GET …/{id}/connections` answer; a row without an id is left out. */
export const mapWireConversationConnections = (response: WireConversationConnectionsResponse | null | undefined): ConversationConnectionStatus[] => {
  const connectionStatuses: ConversationConnectionStatus[] = [];
  for (const wireView of readWireSetElements(response?.connections)) {
    const connectionId = readNumberOrNull(wireView?.connectionId);
    if (!wireView || connectionId === null || connectionId <= 0) continue;
    connectionStatuses.push({
      connectionId,
      name: readStringOrNull(wireView.name) ?? "",
      provider: readStringOrNull(wireView.provider) ?? "",
      externalAddress: readStringOrNull(wireView.externalAddress),
      status: readStringOrNull(wireView.status) ?? "",
      visibility: readStringOrNull(wireView.visibility) ?? "",
      isDefault: wireView.isDefault === true,
      isAgentOwned: wireView.isAgentOwned === true,
      mayManage: wireView.mayManage === true,
      levels: readWireSetElements(wireView.levels)
        .map(mapWireConnectionCapabilityLevel)
        .filter((capabilityLevel) => capabilityLevel.capability !== ""),
      lowerLevelNote: readStringOrNull(wireView.lowerLevelNote),
      lastErrorText: readStringOrNull(wireView.lastErrorText),
      lastErrorAt: readStringOrNull(wireView.lastErrorAt),
      lastUsedAt: readStringOrNull(wireView.lastUsedAt),
    });
  }
  return connectionStatuses;
};

/** A `SemanticSearchHit`. */
export const mapWireSearchHit = (wireHit: WireSemanticSearchHit): ConversationMessageSearchHit => ({
  messageId: readNumberOrNull(wireHit.messageId),
  conversationId: readNumberOrNull(wireHit.conversationId),
  indexInConversation: readNumberOrNull(wireHit.indexInConversation),
  role: readStringOrNull(wireHit.role),
  excerpt: wireHit.excerpt ?? "",
  relevance: readNumberOrNull(wireHit.relevance) ?? 0,
  created: readStringOrNull(wireHit.created),
  updated: readStringOrNull(wireHit.updated),
  title: readStringOrNull(wireHit.title),
});

/** An `AIConversationSearchGroup`. */
export const mapWireSearchGroup = (wireGroup: WireConversationSearchGroup): ConversationSearchGroup => ({
  conversationId: readNumberOrNull(wireGroup.conversationId),
  title: readStringOrNull(wireGroup.title),
  summary: readStringOrNull(wireGroup.summary),
  created: readStringOrNull(wireGroup.created),
  updated: readStringOrNull(wireGroup.updated),
  relevance: readNumberOrNull(wireGroup.relevance) ?? 0,
  hits: readWireSetElements(wireGroup.hits).map(mapWireSearchHit),
});

/** An `AgentSpaceChoice`; an unknown kind reads as `RECORD` (reserved), never as a kind the chip offers. */
export const mapWireAgentSpaceChoice = (wireChoice: WireAgentSpaceChoice): ListedAgentSpace => {
  const kind: AgentSpaceKind = wireChoice.kind === "SHARED" || wireChoice.kind === "PERSONAL" ? wireChoice.kind : "RECORD";
  return {
    agentSpaceKey: wireChoice.agentSpaceKey ?? "",
    kind,
    label: wireChoice.label ?? "",
    icon: wireChoice.icon ?? null,
    groupKey: wireChoice.groupKey ?? kind.toLowerCase(),
    groupLabel: wireChoice.groupLabel ?? "",
    agentSpaceId: wireChoice.agentSpaceId ?? null,
    isReadByOthers: wireChoice.isReadByOthers === true,
    isDefault: wireChoice.isDefault === true,
    recordKind: wireChoice.recordKind ?? null,
    recordId: wireChoice.recordId ?? null,
  };
};

/** An `AgentSpaceConversationCount` (the conversations list with `includeCountsByAgentSpace`). */
export const mapWireAgentSpaceConversationCount = (wireCount: WireAgentSpaceConversationCount): ConversationAgentSpaceCount => ({
  agentSpaceId: wireCount.agentSpaceId ?? null,
  agentSpaceKey: wireCount.agentSpaceKey ?? null,
  kind: wireCount.kind === "SHARED" || wireCount.kind === "PERSONAL" || wireCount.kind === "RECORD" ? wireCount.kind : null,
  count: wireCount.count ?? 0,
});

/** The `AgentSpaceKindConversationCounts` (the conversations list with `includeCountsByAgentSpaceKind`). */
export const mapWireAgentSpaceKindConversationCounts = (wireCounts: WireAgentSpaceKindConversationCounts): ConversationHistoryKindCounts => ({
  shared: wireCounts.shared ?? 0,
  personal: wireCounts.personal ?? 0,
  all: wireCounts.all ?? 0,
});

/** An `AgentCustomerSelectableModel`. */
export const mapWireSelectableModel = (wireModel: WireSelectableModel): SelectableModel => ({
  name: wireModel.name ?? "",
  displayName: wireModel.displayName ?? wireModel.name ?? "",
  description: wireModel.description ?? "",
  strengthLevel: readNumberOrNull(wireModel.strengthLevel),
  speedLevel: readNumberOrNull(wireModel.speedLevel),
  creditsMultiplier: readNumberOrNull(wireModel.creditsMultiplier),
  ...readSelectableModelExtensions(wireModel),
});

/** The optional fields of a picker entry an application adds (the default flag, the list prices): only those the wire carries. */
const readSelectableModelExtensions = (wireModel: WireSelectableModel): Partial<SelectableModel> => {
  const extensions: Partial<SelectableModel> = {};
  if (wireModel.isAgentDefault !== undefined && wireModel.isAgentDefault !== null) extensions.isAgentDefault = wireModel.isAgentDefault === true;
  const numberFieldNames = [
    "inputCostPer1MUsd",
    "outputCostPer1MUsd",
    "cachedInputCostPer1MUsd",
    "cacheWriteCostPer1MUsd",
    "longContextThresholdTokens",
    "longContextInputCostPer1MUsd",
    "longContextOutputCostPer1MUsd",
    "costRelativeToAgentDefault",
  ] as const;
  for (const fieldName of numberFieldNames) {
    if (wireModel[fieldName] !== undefined) extensions[fieldName] = readNumberOrNull(wireModel[fieldName]);
  }
  return extensions;
};

/** The stable codes of the server's refusals the chat tells apart. */
const ERROR_KIND_BY_CODE: Readonly<Record<string, AgentsClientErrorKind>> = {
  AI_BUDGET_REACHED: "budget",
  RATE_LIMIT_EXCEEDED: "rateLimit",
  CONVERSATION_CLOSED: "closed",
};

/**
 * A refused request as the port's error: the stable code first (`errorCode` of the JSON body), then the status — 429
 * `rateLimit` (with `Retry-After`), 404 `notFound`, 403 and 401 `forbidden`, 5xx `network`, everything else `other`.
 */
export const mapHttpFailureToAgentsClientError = (
  httpStatus: number,
  wireErrorBody: WireErrorBody | null,
  retryAfterHeader: string | null,
): AgentsClientError => {
  const code = wireErrorBody?.errorCode ?? wireErrorBody?.code ?? null;
  const message = wireErrorBody?.error ?? wireErrorBody?.message ?? undefined;
  const retryAfterOfHeader = retryAfterHeader !== null && /^\d+$/.test(retryAfterHeader.trim()) ? Number(retryAfterHeader) : null;
  const retryAfterSeconds = readNumberOrNull(wireErrorBody?.retryAfterSeconds) ?? retryAfterOfHeader;
  const kindOfCode = code !== null ? ERROR_KIND_BY_CODE[code] : undefined;
  const kind: AgentsClientErrorKind =
    kindOfCode ??
    (httpStatus === 429
      ? "rateLimit"
      : httpStatus === 404
        ? "notFound"
        : httpStatus === 403 || httpStatus === 401
          ? "forbidden"
          : httpStatus >= 500
            ? "network"
            : "other");
  return new AgentsClientError(kind, { message: message ?? undefined, code, retryAfterSeconds, httpStatus });
};

// eslint-disable-next-line no-control-regex
const CONTROL_CHARACTERS = /[\u0000-\u001f\u007f]/;

/** A text field of the client context as it goes out: trimmed, or left out when empty, over its cap or not one line. */
const readClientContextText = (value: string | number | null | undefined, maxChars: number): string | undefined => {
  if (value === null || value === undefined) return undefined;
  const text = String(value).trim();
  if (text === "" || text.length > maxChars || CONTROL_CHARACTERS.test(text)) return undefined;
  return text;
};

/**
 * The client context as the body field `clientContext` carries it (`AgentClientContext`): the route parameters as a
 * list of `{name, value}`. A field over its cap ({@link AGENTS_CLIENT_CONTEXT_LIMITS}) or with a control character is
 * left out — never cut — so a send never fails on the context; the route parameters go together or not at all.
 * Undefined when nothing is left.
 */
export const mapClientContextToWire = (clientContext: AgentsClientContext | null | undefined): WireClientContext | undefined => {
  if (!clientContext) return undefined;
  const wireClientContext: WireClientContext = {};
  const routePath = readClientContextText(clientContext.routePath, AGENTS_CLIENT_CONTEXT_LIMITS.routePathChars);
  if (routePath !== undefined) wireClientContext.routePath = routePath;
  const routeParameters: WireClientContextRouteParameter[] = Object.entries(clientContext.routeParameters ?? {})
    .filter(([name, value]) => name.trim() !== "" && value !== null && value !== undefined)
    .map(([name, value]) => ({ name, value: String(value) }));
  const routeParametersText = routeParameters.map((routeParameter) => `${routeParameter.name}=${routeParameter.value}`).join("&");
  if (
    routeParameters.length > 0 &&
    routeParameters.length <= AGENTS_CLIENT_CONTEXT_LIMITS.routeParameterCount &&
    routeParametersText.length <= AGENTS_CLIENT_CONTEXT_LIMITS.routeParametersChars &&
    !CONTROL_CHARACTERS.test(routeParametersText)
  ) {
    wireClientContext.routeParameters = routeParameters;
  }
  const recordKind = readClientContextText(clientContext.recordKind, AGENTS_CLIENT_CONTEXT_LIMITS.recordKindChars);
  if (recordKind !== undefined) wireClientContext.recordKind = recordKind;
  const recordId = readClientContextText(clientContext.recordId, AGENTS_CLIENT_CONTEXT_LIMITS.recordIdChars);
  if (recordId !== undefined) wireClientContext.recordId = recordId;
  const tab = readClientContextText(clientContext.tab, AGENTS_CLIENT_CONTEXT_LIMITS.tabChars);
  if (tab !== undefined) wireClientContext.tab = tab;
  return Object.keys(wireClientContext).length > 0 ? wireClientContext : undefined;
};

/** The record of an answer (`AIConversationBoundSubject`), or null when it names none. */
export const mapWireBoundConversationSubject = (wireSubject: WireBoundConversationSubject | null | undefined): BoundConversationSubject | null => {
  const entityId = Number(wireSubject?.subjectEntityId ?? 0);
  if (!wireSubject || !wireSubject.subjectEntityClass || !Number.isInteger(entityId) || entityId < 1) return null;
  return {
    conversationId: wireSubject.aiConversationId ?? null,
    entityClass: wireSubject.subjectEntityClass,
    entityId,
    name: wireSubject.name ?? null,
    link: wireSubject.link ?? null,
    purposeId: wireSubject.purposeName ?? null,
  };
};

/** The goals of a wire list that the client knows (`COST`, `QUALITY`, `SPEED`), in their order, each once. */
const readWireOptimisationGoals = (goals: string[] | null | undefined): ConversationOptimisationGoal[] => {
  const knownGoals: ConversationOptimisationGoal[] = [];
  for (const goal of goals ?? []) {
    const knownGoal = CONVERSATION_OPTIMISATION_GOALS.find((candidate) => candidate === goal);
    if (knownGoal !== undefined && !knownGoals.includes(knownGoal)) knownGoals.push(knownGoal);
  }
  return knownGoals;
};

/** `AIConversationOptimisationGoalsResponseDto` → {@link ConversationOptimisationGoals}. */
export const mapWireConversationOptimisationGoals = (
  response: WireConversationOptimisationGoalsResponse,
  conversationId: number,
): ConversationOptimisationGoals => ({
  conversationId: response.aiConversationId ?? conversationId,
  goals: readWireOptimisationGoals(response.goals),
  conversationGoals: readWireOptimisationGoals(response.conversationGoals),
  defaultGoals: readWireOptimisationGoals(response.defaultGoals),
  availableGoals: response.availableGoals ? readWireOptimisationGoals(response.availableGoals) : [...CONVERSATION_OPTIMISATION_GOALS],
  mayChange: response.mayChange === true,
});
