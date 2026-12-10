import { mapWireToolCallOutcome, mapWireTraceChatThread, mapWireTraceFileChange, mapWireTraceMessage, mapWireTraceNotableIssues, mapWireTraceStep, mapWireTurnTrace } from "../../client/http/agents-http-trace-mappers";
import type { WireToolCallOutcome, WireTraceFileChange, WireTraceMessage, WireTraceStep, WireTurnTrace } from "../../client/http/agents-http-trace-wire";
import type { ConversationTraceLevel, ConversationTraceSubAgent, ConversationTraceWindowMode } from "../../contract/conversation-trace";
import type {
  AgentInspectBackgroundJob,
  AgentInspectBackgroundJobsResponse,
  AgentInspectCompactionNode,
  AgentInspectDelegationsResponse,
  AgentInspectDelegationTree,
  AgentInspectFileChange,
  AgentInspectFileChangesResponse,
  AgentInspectFileState,
  AgentInspectMissingFile,
  AgentInspectRoundCount,
  AgentInspectRun,
  AgentInspectRuns,
  AgentInspectRunsResponse,
  AgentInspectWorkspace,
  AgentInspectStepOutcome,
  AgentInspectWorkspaceFile,
  AgentInspectWorkspaceFilesResponse,
  AgentInspectMessage,
  AgentInspectMessageTextResponse,
  AgentInspectSandboxChronicle,
  AgentInspectSandboxEntry,
  AgentInspectSandboxResponse,
  AgentInspectStep,
  AgentInspectSubAgent,
  AgentInspectTouchedFile,
  AgentInspectTouchedMount,
  AgentInspectTrace,
  AgentInspectTraceResponse,
  AgentInspectTurn,
  AgentInspectWorkedSubject,
  AgentInspectWorkedSubjectsResponse,
} from "./agent-inspect-types";

// The mappers of the inspection reads. Tolerant like the client's trace mappers they stand on: a field the server
// does not send reads as null, false or an empty list, and a list arrives as an array or as a set (`{ elements }`).

type WireObject = Record<string, unknown>;

const isWireObject = (value: unknown): value is WireObject => typeof value === "object" && value !== null && !Array.isArray(value);

const numberOrNull = (value: unknown): number | null => (typeof value === "number" && Number.isFinite(value) ? value : null);

const stringOrNull = (value: unknown): string | null => (typeof value === "string" ? value : null);

/** The elements of a list that arrives as an array or as a set. */
export const readInspectList = (value: unknown): unknown[] => {
  if (Array.isArray(value)) return value;
  if (isWireObject(value) && Array.isArray(value.elements)) return value.elements;
  return [];
};

const objectsOf = (value: unknown): WireObject[] => readInspectList(value).filter(isWireObject);

/** An `AgentTraceFileChange` with the facts the files table reads. */
export const mapAgentInspectFileChange = (wireFileChange: unknown): AgentInspectFileChange | null => {
  if (!isWireObject(wireFileChange)) return null;
  return {
    ...mapWireTraceFileChange(wireFileChange as WireTraceFileChange),
    conversationId: numberOrNull(wireFileChange.aiConversationId),
    messageId: numberOrNull(wireFileChange.aiConversationMessageId),
    toolName: stringOrNull(wireFileChange.toolName),
    changedAt: stringOrNull(wireFileChange.changedAt),
    hasStoredDiff: wireFileChange.hasStoredDiff === true,
  };
};

const fileChangesOf = (value: unknown): AgentInspectFileChange[] =>
  readInspectList(value)
    .map(mapAgentInspectFileChange)
    .filter((fileChange): fileChange is AgentInspectFileChange => fileChange !== null);

/** `GET /{id}/fileChanges`: the file changes, oldest first. */
export const mapAgentInspectFileChanges = (response: AgentInspectFileChangesResponse | null | undefined): AgentInspectFileChange[] =>
  fileChangesOf(response?.fileChanges);

/** One worked record as sent; null without a class or a positive id. */
export const mapAgentInspectWorkedSubject = (wireEntry: unknown): AgentInspectWorkedSubject | null => {
  if (!isWireObject(wireEntry)) return null;
  const subjectEntityClass = stringOrNull(wireEntry.subjectEntityClass);
  const subjectEntityId = numberOrNull(wireEntry.subjectEntityId);
  if (subjectEntityClass === null || subjectEntityClass === "" || subjectEntityId === null || subjectEntityId < 1) return null;
  return {
    conversationId: numberOrNull(wireEntry.aiConversationId),
    rootConversationId: numberOrNull(wireEntry.rootConversationId),
    subjectEntityClass,
    subjectEntityId,
    writeCallCount: numberOrNull(wireEntry.writeCallCount) ?? 0,
    heldCallCount: numberOrNull(wireEntry.heldCallCount) ?? 0,
    firstToolCallId: stringOrNull(wireEntry.firstToolCallId),
    lastToolCallId: stringOrNull(wireEntry.lastToolCallId),
    firstWorkedAt: stringOrNull(wireEntry.firstWorkedAt),
    lastWorkedAt: stringOrNull(wireEntry.lastWorkedAt),
    name: stringOrNull(wireEntry.name),
    link: stringOrNull(wireEntry.link),
  };
};

/** `GET /{id}/workedSubjects`: the records the run worked on, in the server's order (first work first). */
export const mapAgentInspectWorkedSubjects = (response: AgentInspectWorkedSubjectsResponse | null | undefined): AgentInspectWorkedSubject[] =>
  objectsOf(response?.workedSubjects)
    .map(mapAgentInspectWorkedSubject)
    .filter((workedSubject): workedSubject is AgentInspectWorkedSubject => workedSubject !== null);

const mapAgentInspectBackgroundJob = (wireJob: WireObject): AgentInspectBackgroundJob | null => {
  const id = numberOrNull(wireJob.id);
  if (id === null) return null;
  const wireOutcome = isWireObject(wireJob.outcome) ? wireJob.outcome : null;
  return {
    id,
    rootConversationId: numberOrNull(wireJob.rootConversationId),
    startedByConversationId: numberOrNull(wireJob.startedByConversationId),
    toolCallMessageId: numberOrNull(wireJob.toolCallMessageId),
    toolCallId: stringOrNull(wireJob.toolCallId),
    toolName: stringOrNull(wireJob.toolName),
    workspaceKey: stringOrNull(wireJob.workspaceKey),
    kind: stringOrNull(wireJob.kind),
    reference: stringOrNull(wireJob.reference),
    label: stringOrNull(wireJob.label) ?? "",
    state: stringOrNull(wireJob.state),
    delivery: stringOrNull(wireJob.delivery),
    liveStatus: stringOrNull(wireJob.liveStatus),
    liveNote: stringOrNull(wireJob.liveNote),
    startedAt: stringOrNull(wireJob.startedAt),
    dueAt: stringOrNull(wireJob.dueAt),
    deadlineAt: stringOrNull(wireJob.deadlineAt),
    nextCheckAt: stringOrNull(wireJob.nextCheckAt),
    lastCheckedAt: stringOrNull(wireJob.lastCheckedAt),
    checkCount: numberOrNull(wireJob.checkCount) ?? 0,
    endedAt: stringOrNull(wireJob.endedAt),
    reportedAt: stringOrNull(wireJob.reportedAt),
    reportKind: stringOrNull(wireJob.reportKind),
    outcome:
      wireOutcome === null
        ? null
        : {
            text: stringOrNull(wireOutcome.text),
            fullResultLocation: stringOrNull(wireOutcome.fullResultLocation),
            exitCode: numberOrNull(wireOutcome.exitCode),
            runSeconds: numberOrNull(wireOutcome.runSeconds),
          },
  };
};

/** The background jobs of the conversation's tree (`GET /{id}/backgroundJobs`), newest first as the server sends them; a job without an id is left out. */
export const mapAgentInspectBackgroundJobs = (response: AgentInspectBackgroundJobsResponse | null | undefined): AgentInspectBackgroundJob[] =>
  objectsOf(response?.elements)
    .map(mapAgentInspectBackgroundJob)
    .filter((backgroundJob): backgroundJob is AgentInspectBackgroundJob => backgroundJob !== null);

/** The short name of a record's class (`App\\Orders\\Order` → `Order`), the label when no describer named the record. */
export const shortAgentInspectSubjectClass = (subjectEntityClass: string): string => subjectEntityClass.split("\\").pop() ?? subjectEntityClass;

const mapSubAgent = (wireSubAgent: unknown, mapped: ConversationTraceSubAgent | null): AgentInspectSubAgent | null => {
  if (!isWireObject(wireSubAgent) || mapped === null) return null;
  const queuedAtByRunNumber: Record<number, string> = {};
  for (const wireRun of objectsOf(wireSubAgent.runs)) {
    const runNumber = numberOrNull(wireRun.runNumber);
    const queuedAt = stringOrNull(wireRun.queuedAt);
    if (runNumber !== null && queuedAt !== null) queuedAtByRunNumber[runNumber] = queuedAt;
  }
  return {
    ...mapped,
    delegateCallMessageId: numberOrNull(wireSubAgent.delegateCallMessageId),
    requestedByToolName: stringOrNull(wireSubAgent.requestedByToolName),
    notifiesParentWithoutResuming: wireSubAgent.notifiesParentWithoutResuming === true,
    childRunState: stringOrNull(wireSubAgent.childRunState),
    tokensAreChildConversationTotal: wireSubAgent.tokensAreChildConversationTotal === true,
    queuedAtByRunNumber,
  };
};

/** An `AgentTraceSubAgent` outside a step (the delegation tree). */
export const mapAgentInspectSubAgent = (wireSubAgent: unknown): AgentInspectSubAgent | null => {
  if (!isWireObject(wireSubAgent)) return null;
  const step = mapWireTraceStep({ kind: "SUB_AGENT", subAgent: wireSubAgent } as WireTraceStep, 0);
  return mapSubAgent(wireSubAgent, step?.subAgent ?? null);
};

/** A compaction node as sent; null for anything else. */
export const mapAgentInspectCompactionNode = (wireNode: unknown): AgentInspectCompactionNode | null =>
  isWireObject(wireNode) ? (wireNode as AgentInspectCompactionNode) : null;

/** An `AgentTraceStep`: the contract's step and the admin facts; null for a step of an unknown kind. */
export const mapAgentInspectStep = (wireStep: unknown, position: number, turnNumber: number | null = null): AgentInspectStep | null => {
  if (!isWireObject(wireStep)) return null;
  const step = mapWireTraceStep(wireStep as WireTraceStep, position);
  if (step === null) return null;
  const wireModelCall = isWireObject(wireStep.modelCall) ? wireStep.modelCall : null;
  return {
    ...step,
    stepId: step.stepId ?? (turnNumber === null ? step.key : `t${turnNumber}.${step.key}`),
    contextMessageId: step.modelCall?.contextMessageId ?? (step.kind === "MODEL_CALL" ? step.messageId : null),
    messageIndex: numberOrNull(wireStep.messageIndex),
    detailKind: stringOrNull(wireStep.detailKind),
    isSilent: wireStep.isSilent === true,
    isTruncated: wireStep.isTruncated === true,
    isCallToolWithoutToolName: wireStep.isCallToolWithoutToolName === true,
    wasRefusedByGate: wireStep.wasRefusedByGate === true,
    wasRefusedAsDuplicate: wireStep.wasRefusedAsDuplicate === true,
    wasRefusedAsFinal: wireStep.wasRefusedAsFinal === true,
    wasRemovedForSecurity: wireStep.wasRemovedForSecurity === true,
    errorCode: stringOrNull(wireStep.errorCode),
    executionCostInUsd: numberOrNull(wireStep.executionCostInUSD ?? wireStep.executionCostInUsd),
    modelCallFacts: wireModelCall
      ? {
          wireApi: stringOrNull(wireModelCall.wireApi),
          cacheWriteTokens: numberOrNull(wireModelCall.cacheWriteTokens),
          forceToolChoice: stringOrNull(wireModelCall.forceToolChoice),
          providerCallMs: numberOrNull(wireModelCall.providerCallMs),
          loopOverheadMs: numberOrNull(wireModelCall.loopOverheadMs),
          hasStoredPayload: wireModelCall.hasStoredPayload === true,
        }
      : null,
    loadedSkillsSameAsPreviousModelCall: wireStep.loadedSkillsSameAsPreviousModelCall === true,
    compactionNode: mapAgentInspectCompactionNode(wireStep.compaction),
    signalSource: stringOrNull(wireStep.signalSource),
    signalText: stringOrNull(wireStep.signalText),
    eventKind: stringOrNull(wireStep.eventKind),
    eventSite: stringOrNull(wireStep.eventSite),
    eventSubject: stringOrNull(wireStep.eventSubject),
    eventPayloadExcerpt: stringOrNull(wireStep.eventPayloadExcerpt),
    subAgent: mapSubAgent(wireStep.subAgent, step.subAgent),
    fileChanges: fileChangesOf(wireStep.fileChanges),
  };
};

/** An `AgentTurnTrace`. */
export const mapAgentInspectTurn = (wireTurn: unknown): AgentInspectTurn | null => {
  if (!isWireObject(wireTurn)) return null;
  const turn = mapWireTurnTrace(wireTurn as WireTurnTrace);
  const steps = readInspectList(wireTurn.steps)
    .map((wireStep, position) => mapAgentInspectStep(wireStep, position, turn.turnNumber))
    .filter((step): step is AgentInspectStep => step !== null);
  return {
    ...turn,
    steps,
    initiatorMessageIndex: numberOrNull(wireTurn.initiatorMessageIndex),
    initiatorTextExcerpt: stringOrNull(wireTurn.initiatorTextExcerpt),
    initiatorAuthor: stringOrNull(wireTurn.initiatorAuthor),
    initiatorSignalSource: stringOrNull(wireTurn.initiatorSignalSource),
    endedAt: stringOrNull(wireTurn.endedAt),
    isTruncated: wireTurn.isTruncated === true,
    modelCallCount: numberOrNull(wireTurn.modelCallCount) ?? 0,
    toolCallCount: numberOrNull(wireTurn.toolCallCount) ?? 0,
    subAgentCount: numberOrNull(wireTurn.subAgentCount) ?? 0,
    answerMessageIds: readInspectList(wireTurn.answerMessageIds).filter((id): id is number => typeof id === "number"),
  };
};

const TRACE_LEVELS: readonly ConversationTraceLevel[] = ["STEPS", "DEBUG"];
const TRACE_WINDOW_MODES: readonly ConversationTraceWindowMode[] = ["NEWEST", "FROM_TURN", "FOLLOW_UP"];

/** `GET /{id}/messages/{messageId}/text`: the message with its whole text; null for an answer without one. */
export const mapAgentInspectMessageText = (response: AgentInspectMessageTextResponse | null | undefined): AgentInspectMessage | null =>
  mapWireTraceMessage(isWireObject(response?.message) ? (response.message as WireTraceMessage) : null);

/** `GET /{id}/trace`; an answer without turns reads as an empty trace. */
export const mapAgentInspectTrace = (response: AgentInspectTraceResponse | null | undefined): AgentInspectTrace => {
  const wireTrace: WireObject = isWireObject(response?.trace)
    ? response.trace
    : isWireObject(response) && ("elements" in response || "turns" in response || "totalTurnCount" in response)
      ? (response as WireObject)
      : {};
  const level = TRACE_LEVELS.find((candidate) => candidate === wireTrace.detailLevel) ?? "STEPS";
  // `AgentTurnTraces` is an object set: its turns are its elements (`turns` is the form of an older server)
  const turns = readInspectList(Array.isArray(wireTrace.elements) ? wireTrace.elements : wireTrace.turns)
    .map(mapAgentInspectTurn)
    .filter((turn): turn is AgentInspectTurn => turn !== null);
  return {
    conversationId: numberOrNull(wireTrace.aiConversationId),
    level,
    turns,
    windowMode: TRACE_WINDOW_MODES.find((candidate) => candidate === wireTrace.windowMode) ?? null,
    totalTurnCount: numberOrNull(wireTrace.totalTurnCount) ?? turns.length,
    firstTurnNumber: numberOrNull(wireTrace.firstTurnNumber) ?? turns[0]?.turnNumber ?? null,
    lastTurnNumber: numberOrNull(wireTrace.lastTurnNumber) ?? turns[turns.length - 1]?.turnNumber ?? null,
    hasOlderTurns: wireTrace.hasOlderTurns === true,
    hasNewerTurns: wireTrace.hasNewerTurns === true,
    newestMessageIndex: numberOrNull(wireTrace.newestMessageIndex),
    isRunLive: wireTrace.isRunLive === true,
    runState: stringOrNull(wireTrace.runState),
    notableIssues: mapWireTraceNotableIssues(wireTrace.notableIssues),
    chatThread: mapWireTraceChatThread(wireTrace.chatThread),
  };
};

/** `GET /{id}/delegations`. */
export const mapAgentInspectDelegationTree = (response: AgentInspectDelegationsResponse | null | undefined): AgentInspectDelegationTree => {
  const wireTree = response?.delegationTree ?? null;
  return {
    conversationId: numberOrNull(wireTree?.aiConversationId),
    runState: stringOrNull(wireTree?.runState),
    subAgents: readInspectList(wireTree?.subAgents)
      .map(mapAgentInspectSubAgent)
      .filter((subAgent): subAgent is AgentInspectSubAgent => subAgent !== null),
    batches: objectsOf(wireTree?.batches),
    waitingWindows: objectsOf(wireTree?.waitingWindows),
    waitingWindowSource: stringOrNull(wireTree?.waitingWindowSource),
  };
};

const mapTouchedFile = (wireFile: WireObject): AgentInspectTouchedFile => ({
  path: stringOrNull(wireFile.path) ?? "",
  changeCount: numberOrNull(wireFile.changeCount) ?? 0,
  lastChangeType: stringOrNull(wireFile.lastChangeType),
  linesAdded: numberOrNull(wireFile.linesAdded) ?? 0,
  linesRemoved: numberOrNull(wireFile.linesRemoved) ?? 0,
  history: fileChangesOf(wireFile.history),
});

const mapTouchedMount = (wireMount: WireObject): AgentInspectTouchedMount => ({
  mountKind: stringOrNull(wireMount.mountKind),
  mountName: stringOrNull(wireMount.mountName),
  driveSpaceId: numberOrNull(wireMount.driveSpaceId),
  files: objectsOf(wireMount.files).map(mapTouchedFile),
});

const mapSandboxEntry = (wireEntry: WireObject, position: number): AgentInspectSandboxEntry => {
  const kind = wireEntry.kind === "FILE_CHANGE" ? "FILE_CHANGE" : "COMMAND";
  // The terminal goes through the step mapper, so a command reads here as it does in a turn.
  const terminalStep = isWireObject(wireEntry.terminal) ? mapWireTraceStep({ kind: "TOOL_CALL", terminal: wireEntry.terminal } as WireTraceStep, position) : null;
  const messageId = numberOrNull(wireEntry.messageId);
  return {
    key: `${kind}:${messageId ?? "none"}:${position}`,
    kind,
    at: stringOrNull(wireEntry.at),
    messageId,
    messageIndex: numberOrNull(wireEntry.messageIndex),
    toolName: stringOrNull(wireEntry.toolName),
    status: stringOrNull(wireEntry.status),
    terminal: terminalStep?.terminal ?? null,
    fileChange: mapAgentInspectFileChange(wireEntry.fileChange),
  };
};

/** `GET /{id}/sandbox`. */
export const mapAgentInspectSandboxChronicle = (response: AgentInspectSandboxResponse | null | undefined): AgentInspectSandboxChronicle => {
  const wireChronicle = response?.sandboxChronicle ?? null;
  const entries = objectsOf(wireChronicle?.entries).map(mapSandboxEntry);
  return {
    conversationId: numberOrNull(wireChronicle?.aiConversationId),
    entries,
    mounts: objectsOf(wireChronicle?.mounts).map(mapTouchedMount),
    commandCount: numberOrNull(wireChronicle?.commandCount) ?? entries.filter((entry) => entry.kind === "COMMAND").length,
    fileChangeCount: numberOrNull(wireChronicle?.fileChangeCount) ?? entries.filter((entry) => entry.kind === "FILE_CHANGE").length,
    linesAdded: numberOrNull(wireChronicle?.linesAdded) ?? 0,
    linesRemoved: numberOrNull(wireChronicle?.linesRemoved) ?? 0,
  };
};

const FILE_STATES: readonly AgentInspectFileState[] = ["RELEASED", "PENDING_SCAN", "BLOCKED", "QUARANTINED", "MISSING"];

/** The counts per round of a read (`AgentInspectRoundCounts`), oldest round first; a count without a round is left out. */
export const mapAgentInspectRoundCounts = (wireCounts: unknown): AgentInspectRoundCount[] =>
  objectsOf(wireCounts)
    .flatMap((wireCount) => {
      const turnNumber = numberOrNull(wireCount.turnNumber);
      return turnNumber === null || turnNumber <= 0 ? [] : [{ turnNumber, count: numberOrNull(wireCount.count) ?? 0 }];
    })
    .sort((left, right) => left.turnNumber - right.turnNumber);

const mapAgentInspectWorkspaceFile = (wireFile: WireObject): AgentInspectWorkspaceFile | null => {
  const file = mapAgentInspectFileChange(wireFile.file);
  if (file === null) return null;
  const state = stringOrNull(wireFile.state);
  return {
    origin: wireFile.origin === "OUTCOME" ? "OUTCOME" : "FILE_CHANGE",
    file,
    turnNumber: numberOrNull(wireFile.turnNumber),
    stepId: stringOrNull(wireFile.stepId) || null,
    folder: stringOrNull(wireFile.folder) || null,
    state: FILE_STATES.find((candidate) => candidate === state) ?? null,
    isVisibleToReader: wireFile.isVisibleToReader === true,
    refusalReason: stringOrNull(wireFile.refusalReason),
    isShown: wireFile.isShown === true,
    isPosted: wireFile.isPosted === true,
  };
};

const mapAgentInspectMissingFile = (wireMissingFile: WireObject): AgentInspectMissingFile | null => {
  const reasonCode = stringOrNull(wireMissingFile.reasonCode);
  if (!reasonCode) return null;
  return {
    turnNumber: numberOrNull(wireMissingFile.turnNumber),
    stepId: stringOrNull(wireMissingFile.stepId) || null,
    toolName: stringOrNull(wireMissingFile.toolName),
    subjectKey: stringOrNull(wireMissingFile.subjectKey) || null,
    subjectLabel: stringOrNull(wireMissingFile.subjectLabel) || null,
    reasonCode,
    targetLabel: stringOrNull(wireMissingFile.targetLabel) || null,
  };
};

/** `GET /{id}/workspaceFiles`: a page of the conversation's files; an answer without a page reads as an empty one. */
export const mapAgentInspectWorkspace = (response: AgentInspectWorkspaceFilesResponse | null | undefined): AgentInspectWorkspace => {
  const wirePage: WireObject = isWireObject(response?.workspace) ? response.workspace : {};
  return {
    files: objectsOf(wirePage.files)
      .map(mapAgentInspectWorkspaceFile)
      .filter((file): file is AgentInspectWorkspaceFile => file !== null),
    totalCount: numberOrNull(wirePage.totalCount) ?? 0,
    allFileCount: numberOrNull(wirePage.allFileCount) ?? 0,
    allByteCount: numberOrNull(wirePage.allByteCount) ?? 0,
    releasedCount: numberOrNull(wirePage.releasedCount) ?? 0,
    pendingScanCount: numberOrNull(wirePage.pendingScanCount) ?? 0,
    blockedCount: numberOrNull(wirePage.blockedCount) ?? 0,
    withoutStateCount: numberOrNull(wirePage.withoutStateCount) ?? 0,
    matchingByteCount: numberOrNull(wirePage.matchingByteCount) ?? 0,
    matchingReleasedCount: numberOrNull(wirePage.matchingReleasedCount) ?? 0,
    matchingPendingScanCount: numberOrNull(wirePage.matchingPendingScanCount) ?? 0,
    matchingBlockedCount: numberOrNull(wirePage.matchingBlockedCount) ?? 0,
    roundCounts: mapAgentInspectRoundCounts(wirePage.roundCounts),
    missingFiles: objectsOf(wirePage.missingFiles)
      .map(mapAgentInspectMissingFile)
      .filter((missingFile): missingFile is AgentInspectMissingFile => missingFile !== null),
    limit: numberOrNull(wirePage.limit) ?? 0,
    offset: numberOrNull(wirePage.offset) ?? 0,
    isScanStateShownToEveryReader: wirePage.isScanStateShownToEveryReader === true,
    stepOutcomes: objectsOf(wirePage.stepOutcomes)
      .map(mapAgentInspectStepOutcome)
      .filter((stepOutcome): stepOutcome is AgentInspectStepOutcome => stepOutcome !== null),
  };
};

/** A step's outcome of the workspace page; null without a step id or an outcome. */
const mapAgentInspectStepOutcome = (wireStepOutcome: WireObject): AgentInspectStepOutcome | null => {
  const stepId = stringOrNull(wireStepOutcome.stepId);
  const outcome = mapWireToolCallOutcome(isWireObject(wireStepOutcome.outcome) ? (wireStepOutcome.outcome as WireToolCallOutcome) : null);
  if (!stepId || outcome === null) return null;
  return { stepId, toolName: stringOrNull(wireStepOutcome.toolName) || null, outcome };
};

const mapAgentInspectRun = (wireRun: WireObject): AgentInspectRun => ({
  kind: wireRun.kind === "JOB" ? "JOB" : "IN_STEP",
  turnNumber: numberOrNull(wireRun.turnNumber),
  stepId: stringOrNull(wireRun.stepId) || null,
  toolCallMessageId: numberOrNull(wireRun.toolCallMessageId),
  toolName: stringOrNull(wireRun.toolName),
  state: stringOrNull(wireRun.state),
  startedAt: stringOrNull(wireRun.startedAt),
  endedAt: stringOrNull(wireRun.endedAt),
  durationMs: numberOrNull(wireRun.durationMs),
  foregroundMs: numberOrNull(wireRun.foregroundMs),
  detachWindowMs: numberOrNull(wireRun.detachWindowMs),
  outcome: mapWireToolCallOutcome(isWireObject(wireRun.outcome) ? (wireRun.outcome as WireToolCallOutcome) : null),
  fileCount: numberOrNull(wireRun.fileCount) ?? 0,
  backgroundJob: isWireObject(wireRun.backgroundJob) ? mapAgentInspectBackgroundJob(wireRun.backgroundJob) : null,
  // an answer of a server before the rule counts every run
  isCounted: wireRun.isCounted !== false,
});

/** `GET /{id}/runs`: every run of the conversation, newest first, with the counted runs per round and in all. */
export const mapAgentInspectRuns = (response: AgentInspectRunsResponse | null | undefined): AgentInspectRuns => {
  const runs = objectsOf(response?.runs).map(mapAgentInspectRun);
  return {
    runs,
    roundCounts: mapAgentInspectRoundCounts(response?.roundCounts),
    countedRunCount: numberOrNull(response?.countedRunCount) ?? runs.filter((run) => run.isCounted).length,
    hasRunningRun: response?.hasRunningRun === true,
  };
};
