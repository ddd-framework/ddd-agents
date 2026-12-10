import type {
  ConversationTraceBackgroundJob,
  ConversationContextComposition,
  ConversationContextSegment,
  ConversationFileChange,
  ConversationFileChangeDiff,
  ConversationFileChangeDiffState,
  ConversationFileChangeType,
  ConversationTraceCompaction,
  ConversationTraceDecision,
  ConversationTraceDecisionProbability,
  ConversationTraceEntityReference,
  ConversationTraceFieldChange,
  ConversationTraceLevel,
  ConversationTraceViewPolicy,
  ConversationTraceLoadedSkill,
  ConversationTraceLoadedSkillTool,
  ConversationTraceMessage,
  ConversationTraceModelCall,
  ConversationTraceRecordChange,
  ConversationTraceRecordChangeOperation,
  ConversationTraceRefusalReason,
  ConversationTraceSignal,
  ConversationTraceSkillLoad,
  ConversationTraceSkillLoadEntry,
  ConversationTraceStep,
  ConversationTraceStepKind,
  ConversationTraceStepStatus,
  ConversationTraceSubAgent,
  ConversationTraceSubAgentRun,
  ConversationTraceSubAgentTaskKind,
  ConversationTraceTaskPlanItem,
  ConversationTraceTaskPlanRejection,
  ConversationTraceTerminal,
  ConversationTraceToolEffect,
  ConversationTraceWidget,
  ConversationTraceWindowMode,
  ConversationTurnStop,
  ConversationTurnTrace,
  ConversationTurnTraces,
  ConversationTurnTraceTotals,
  ConversationToolCallOutcome,
  ConversationToolCallOutcomeStatus,
  ConversationToolCallOutcomeTargetKind,
  ConversationTraceAttemptGroup,
  ConversationTraceChatDelivery,
  ConversationTraceChatReadAlong,
  ConversationTraceChatThread,
  ConversationTraceNotableIssue,
  ConversationTraceNotableIssueKind,
  ConversationTurnOutcomeState,
  ConversationTurnSummary,
} from "../../contract/conversation-trace";
import { CONVERSATION_TRACE_LEVELS } from "../../contract/conversation-trace";
import type { AgentCompactionThreshold, AgentContextCompositionResponse, AgentContextSegment } from "../../context-composition/agent-inspect-context-types";
import { readWireSetElements } from "./agents-http-mappers";
import type {
  WireCompactionThreshold,
  WireContextComposition,
  WireContextCompositionResponse,
  WireContextSegment,
  WireFileChangeDiffResponse,
  WireModelCallComposition,
  WireTurnStopResponse,
  WireTraceCompaction,
  WireTraceDecision,
  WireTraceFieldChange,
  WireTraceFileChange,
  WireTraceLoadedSkill,
  WireTraceMessage,
  WireTraceModelCall,
  WireTraceRecordChange,
  WireTraceRecordChanges,
  WireTraceSkillLoad,
  WireTraceSkillLoadEntry,
  WireTraceBackgroundJob,
  WireTraceStep,
  WireTraceSubAgent,
  WireTraceSubAgentRun,
  WireTraceTaskPlanItem,
  WireTraceTaskPlanItemDeclaration,
  WireTraceTaskPlanRejection,
  WireTraceTerminal,
  WireTraceWidget,
  WireTurnTrace,
  WireTurnTraces,
  WireTurnTracesResponse,
  WireTurnTraceTotals,
  WireToolCallOutcome,
  WireTraceChatDelivery,
  WireTraceChatPeer,
  WireTraceChatReadAlong,
  WireTraceChatThread,
  WireTraceNotableIssue,
  WireTurnSummary,
} from "./agents-http-trace-wire";

// The mappers of the trace routes. They are tolerant on purpose: a field the server does not send reads as null (or
// false, or an empty list), a value outside a vocabulary reads as null, a field the binding does not know is ignored.

const TRACE_LEVELS: readonly ConversationTraceLevel[] = CONVERSATION_TRACE_LEVELS;

/**
 * The server's `AgentTraceViewPolicy` (`traceViewPolicy` of a conversation or trace read) as the contract's policy;
 * null when absent or without a known maximum. The default never exceeds the maximum; a policy that allows one level
 * shows no switch, whatever the wire says.
 */
export const mapWireTraceViewPolicy = (wirePolicy: unknown): ConversationTraceViewPolicy | null => {
  if (wirePolicy === null || typeof wirePolicy !== "object") return null;
  const fields = wirePolicy as { maxDetailLevel?: unknown; defaultDetailLevel?: unknown; isSwitchShown?: unknown };
  const maxDetailLevel = readVocabularyValue(TRACE_LEVELS, typeof fields.maxDetailLevel === "string" ? fields.maxDetailLevel : null);
  if (maxDetailLevel === null) return null;
  const requestedDefault = readVocabularyValue(TRACE_LEVELS, typeof fields.defaultDetailLevel === "string" ? fields.defaultDetailLevel : null);
  const defaultDetailLevel =
    requestedDefault !== null && TRACE_LEVELS.indexOf(requestedDefault) <= TRACE_LEVELS.indexOf(maxDetailLevel) ? requestedDefault : maxDetailLevel;
  const isSwitchShown = maxDetailLevel !== "RESULT" && fields.isSwitchShown !== false;
  return { maxDetailLevel, defaultDetailLevel, isSwitchShown };
};
const TRACE_WINDOW_MODES: readonly ConversationTraceWindowMode[] = ["NEWEST", "FROM_TURN", "FOLLOW_UP"];
const STEP_KINDS: readonly ConversationTraceStepKind[] = [
  "THINKING",
  "MODEL_CALL",
  "TOOL_CALL",
  "SKILL_LOAD",
  "SUB_AGENT",
  "WIDGET",
  "COMPACTION",
  "SIGNAL",
  "DECISION",
  "TASK_PLAN",
  "ERROR",
];
const TOOL_EFFECTS: readonly ConversationTraceToolEffect[] = ["READ", "WORKSPACE", "WRITE", "DELETE"];
const STEP_STATUSES: readonly ConversationTraceStepStatus[] = [
  "PENDING",
  "RUNNING",
  "COMPLETED",
  "FAILED",
  "CANCEL_REQUESTED",
  "CANCELLED",
  "ERROR",
  "REFUSED",
];
const REFUSAL_REASONS: readonly ConversationTraceRefusalReason[] = ["turnAnswersOwner", "ownerWroteDuringTurn", "noSubAgentRunning", "other"];
const SUB_AGENT_TASK_KINDS: readonly ConversationTraceSubAgentTaskKind[] = ["agent", "toolRun", "awaitedRun"];
const FILE_CHANGE_TYPES: readonly ConversationFileChangeType[] = ["ADDED", "MODIFIED", "DELETED", "RENAMED", "DIRECTORY_CREATED", "DOWNLOADED"];
const OUTCOME_STATUSES: readonly ConversationToolCallOutcomeStatus[] = ["DONE", "PARTIAL", "NOTHING", "FAILED", "STOPPED"];
const OUTCOME_TARGET_KINDS: readonly ConversationToolCallOutcomeTargetKind[] = ["URL", "FILE", "FOLDER", "RECORD", "CHANNEL", "MAILBOX", "COMMAND"];
const OUTCOME_ISSUE_SEVERITIES: readonly ("INFO" | "WARNING" | "ERROR")[] = ["INFO", "WARNING", "ERROR"];
const NOTABLE_ISSUE_KINDS: readonly ConversationTraceNotableIssueKind[] = ["ATTEMPTS_WITHOUT_SUCCESS", "OVER_DETACH_WINDOW", "FILES_NOT_RELEASED", "STEP_FAILED"];
const TURN_OUTCOME_STATES: readonly ConversationTurnOutcomeState[] = ["ANSWERED", "STOPPED", "CANCELLED", "FAILED", "AWAITING_APPROVAL", "RUNNING"];
const DIFF_STATES: readonly ConversationFileChangeDiffState[] = ["NONE", "INLINE", "STORED", "BINARY", "TOO_LARGE", "UNAVAILABLE"];

const readVocabularyValue = <Value extends string>(vocabulary: readonly Value[], value: unknown): Value | null =>
  typeof value === "string" && (vocabulary as readonly string[]).includes(value) ? (value as Value) : null;

const readNumberOrNull = (value: unknown): number | null =>
  typeof value === "number" && Number.isFinite(value) ? value : null;

const readStringOrNull = (value: unknown): string | null => (typeof value === "string" ? value : null);

const isPlainObject = (value: unknown): value is Record<string, unknown> =>
  typeof value === "object" && value !== null && !Array.isArray(value);

/** The same check for a value whose wire shape is known: the shape stays, null and a non-object are ruled out. */
const isWireObject = <Wire extends object>(value: Wire | null | undefined): value is Wire => isPlainObject(value);

/** A list of strings from a set, an array or a comma-separated text. */
const readStringList = (value: unknown): string[] => {
  if (typeof value === "string") return value.split(",").map((part) => part.trim()).filter((part) => part !== "");
  if (!isPlainObject(value) && !Array.isArray(value)) return [];
  return readWireSetElements(value as string[]).filter((element): element is string => typeof element === "string");
};

const mapWireTraceModelCall = (wireModelCall: WireTraceModelCall | null | undefined): ConversationTraceModelCall | null =>
  isPlainObject(wireModelCall)
    ? {
        modelName: readStringOrNull(wireModelCall.modelName),
        effort: readStringOrNull(wireModelCall.reasoningEffort),
        inputTokens: readNumberOrNull(wireModelCall.inputTokens),
        outputTokens: readNumberOrNull(wireModelCall.outputTokens),
        cachedInputTokens: readNumberOrNull(wireModelCall.cachedInputTokens),
        cachePercent: readNumberOrNull(wireModelCall.cachePercent),
        costInUsd: readNumberOrNull(wireModelCall.costInUSD ?? wireModelCall.costInUsd),
        reasoningTokens: readNumberOrNull(wireModelCall.reasoningTokens),
        cacheWriteTokens: readNumberOrNull(wireModelCall.cacheWriteTokens),
        wireApi: readStringOrNull(wireModelCall.wireApi),
        forcedToolChoice: readStringOrNull(wireModelCall.forcedToolChoice ?? wireModelCall.forceToolChoice),
        providerCallMs: readNumberOrNull(wireModelCall.providerCallMs),
        loopOverheadMs: readNumberOrNull(wireModelCall.loopOverheadMs),
        hasStoredPayload: wireModelCall.hasStoredPayload === true,
        contextMessageId: readNumberOrNull(wireModelCall.contextMessageId),
        callNumberInTurn: readNumberOrNull(wireModelCall.callNumberInTurn),
        toolNames: readStringList(wireModelCall.toolNames),
        stopReason: readStringOrNull(wireModelCall.stopReason),
        toolDelivery: readStringOrNull(wireModelCall.toolDelivery),
        retryCount: readNumberOrNull(wireModelCall.retryCount),
      }
    : null;

/** A JSON text from a field that carries text, or an object the server did not encode. */
const readJsonTextOrNull = (value: unknown): string | null => {
  if (typeof value === "string") return value === "" ? null : value;
  if (isPlainObject(value) || Array.isArray(value)) return JSON.stringify(value);
  return null;
};

/** The probabilities of a decision (name → probability), highest first. */
const readDecisionProbabilities = (value: unknown): ConversationTraceDecisionProbability[] =>
  isPlainObject(value)
    ? Object.entries(value)
        .filter((entry): entry is [string, number] => typeof entry[1] === "number" && Number.isFinite(entry[1]))
        .map(([name, probability]) => ({ name, probability }))
        .sort((left, right) => right.probability - left.probability)
    : [];

/**
 * The decision of a `DECISION` step. The server's `decision` object is read as it is. A server that sends only the
 * stored event (`eventSite`, `eventPayloadExcerpt`) still names the decision: its site, and from the payload's start
 * who decided and whether the loop acted on it; the payload is what the loop resolved (`outcomeJson`).
 */
const mapWireTraceDecision = (wireStep: WireTraceStep): ConversationTraceDecision | null => {
  const wireDecision: WireTraceDecision | null = isWireObject(wireStep.decision) ? wireStep.decision : null;
  const eventSite = readStringOrNull(wireStep.eventSite);
  const eventPayload = readStringOrNull(wireStep.eventPayloadExcerpt);
  if (wireDecision === null && eventSite === null && eventPayload === null) return null;
  // The excerpt may be cut in the middle of its JSON: the two facts are read by their names, not by parsing it.
  const decidedBy = readStringOrNull(wireDecision?.decidedBy) ?? (eventPayload === null ? null : (/"decidedBy"\s*:\s*"([^"]*)"/.exec(eventPayload)?.[1] ?? null));
  const appliedFlag = eventPayload === null ? null : (/"applied"\s*:\s*(true|false)/.exec(eventPayload)?.[1] ?? null);
  const isApplied = wireDecision?.isApplied === true || (wireDecision?.isApplied == null && appliedFlag === "true");
  const isFallback = decidedBy !== null && decidedBy.startsWith("fallback");
  const derivedStatus = isFallback ? "FALLBACK" : decidedBy === "shadow" ? "SHADOW" : isApplied ? "APPLIED" : decidedBy !== null || appliedFlag !== null ? "DECIDED" : null;
  const derivedFallbackReason = isFallback ? (decidedBy ?? "").replace(/^fallback:?\s*/, "") || null : null;
  return {
    site: readStringOrNull(wireDecision?.site) ?? eventSite,
    siteLabel: readStringOrNull(wireDecision?.siteLabel),
    subject: readStringOrNull(wireDecision?.subject) ?? readStringOrNull(wireStep.eventSubject),
    engine: readStringOrNull(wireDecision?.engine),
    engineLabel: readStringOrNull(wireDecision?.engineLabel) ?? (isFallback ? null : decidedBy),
    mode: readStringOrNull(wireDecision?.mode),
    status: readStringOrNull(wireDecision?.status) ?? derivedStatus,
    resultSummary: readStringOrNull(wireDecision?.resultSummary),
    modelName: readStringOrNull(wireDecision?.modelName),
    modelVersion: readStringOrNull(wireDecision?.modelVersion),
    durationMs: readNumberOrNull(wireDecision?.durationMs) ?? readNumberOrNull(wireStep.durationMs),
    sharedRequestDecisionCount: readNumberOrNull(wireDecision?.sharedRequestDecisionCount),
    confidence: readNumberOrNull(wireDecision?.confidence),
    probabilities: readDecisionProbabilities(wireDecision?.probabilities),
    fallbackReason: readStringOrNull(wireDecision?.fallbackReason) ?? derivedFallbackReason,
    skipReason: readStringOrNull(wireDecision?.skipReason),
    inputJson: readJsonTextOrNull(wireDecision?.inputJson),
    isInputCut: wireDecision?.isInputCut === true,
    questionsJson: readJsonTextOrNull(wireDecision?.questionsJson),
    isQuestionsCut: wireDecision?.isQuestionsCut === true,
    outputJson: readJsonTextOrNull(wireDecision?.outputJson),
    isOutputCut: wireDecision?.isOutputCut === true,
    outcomeJson: readJsonTextOrNull(wireDecision?.outcomeJson) ?? eventPayload,
    isOutcomeCut: wireDecision?.isOutcomeCut === true,
  };
};

const mapWireTraceCompaction = (wireCompaction: WireTraceCompaction | null | undefined): ConversationTraceCompaction | null => {
  if (!isWireObject(wireCompaction)) return null;
  const tokensBefore = readNumberOrNull(wireCompaction.coveredTokens);
  const tokensAfter = readNumberOrNull(wireCompaction.summaryTokens);
  const compressionPercentOfTokens =
    tokensBefore !== null && tokensAfter !== null && tokensBefore > 0 ? Math.round(((tokensBefore - tokensAfter) / tokensBefore) * 100) : null;
  return {
    level: readNumberOrNull(wireCompaction.level),
    foldedMessageCount: readNumberOrNull(wireCompaction.coveredMessageCount),
    foldedFromMessageIndex: readNumberOrNull(wireCompaction.coveredFromMessageIndex),
    foldedToMessageIndex: readNumberOrNull(wireCompaction.coveredToMessageIndex),
    tokensBefore,
    tokensAfter,
    compressionPercent: readNumberOrNull(wireCompaction.compressionPercent) ?? compressionPercentOfTokens,
    modelName: readStringOrNull(wireCompaction.modelName),
    summaryText: readStringOrNull(wireCompaction.summaryText),
    isSummaryCut: wireCompaction.isSummaryCut === true,
    preservedFactsJson: readJsonTextOrNull(wireCompaction.preservedFactsJson),
  };
};

/** The signal of a `SIGNAL` step (the server writes its fields on the step itself). */
const mapWireTraceSignal = (wireStep: WireTraceStep): ConversationTraceSignal | null => {
  const source = readStringOrNull(wireStep.signalSource);
  const text = readStringOrNull(wireStep.signalText);
  const kind = readStringOrNull(wireStep.signalKind) ?? (text === null ? null : (/^\[SIGNAL:([^\]]+)\]/.exec(text)?.[1] ?? null));
  const tag = readStringOrNull(wireStep.signalTag) ?? (text === null ? null : (/^\s*\[SIGNAL:([^\]\s]+)\]/.exec(text)?.[1] ?? null));
  return source === null && text === null && kind === null ? null : { source, kind, tag, text, isTextCut: wireStep.isSignalTextCut === true };
};

const mapWireTraceWidget = (wireWidget: WireTraceWidget | null | undefined): ConversationTraceWidget | null =>
  isWireObject(wireWidget)
    ? {
        type: readStringOrNull(wireWidget.type),
        emittedBy: readStringOrNull(wireWidget.emittedBy),
        isValid: wireWidget.isValid !== false,
        title: readStringOrNull(wireWidget.title),
        summary: readStringOrNull(wireWidget.summary),
        payloadJson: readJsonTextOrNull(wireWidget.payloadJson),
        isPayloadCut: wireWidget.isPayloadCut === true,
        messageId: readNumberOrNull(wireWidget.messageId),
        stepId: readStringOrNull(wireWidget.stepId),
      }
    : null;

const mapWireTraceLoadedSkillTools = (wireTools: WireTraceSkillLoadEntry["tools"]): ConversationTraceLoadedSkillTool[] =>
  readWireSetElements(wireTools)
    .filter(isPlainObject)
    .map((wireTool) => ({
      name: readStringOrNull(wireTool.name) ?? "",
      residentTokens: readNumberOrNull(wireTool.residentTokens),
      usageCount: readNumberOrNull(wireTool.usageCount),
    }));

const mapWireTraceSkillLoad = (wireSkillLoad: WireTraceSkillLoad | null | undefined): ConversationTraceSkillLoad | null =>
  isWireObject(wireSkillLoad)
    ? {
        cause: readStringOrNull(wireSkillLoad.cause),
        loadedCount: readNumberOrNull(wireSkillLoad.loadedCount),
        notLoadedCount: readNumberOrNull(wireSkillLoad.notLoadedCount),
        requestedNames: readStringList(wireSkillLoad.requestedNames),
        skills: readWireSetElements(wireSkillLoad.skills)
          .filter(isPlainObject)
          .map(
            (wireEntry: WireTraceSkillLoadEntry): ConversationTraceSkillLoadEntry => ({
              name: readStringOrNull(wireEntry.name) ?? "",
              type: readStringOrNull(wireEntry.type),
              outcome: readStringOrNull(wireEntry.outcome),
              cause: readStringOrNull(wireEntry.cause),
              residentTokens: readNumberOrNull(wireEntry.residentTokens),
              residentTokensWithTools: readNumberOrNull(wireEntry.residentTokensWithTools),
              tools: mapWireTraceLoadedSkillTools(wireEntry.tools),
            }),
          ),
        notLoadedText: readStringOrNull(wireSkillLoad.notLoadedText),
      }
    : null;

export const mapWireTraceTaskPlanItems = (wireItems: WireTraceStep["taskPlanItems"]): ConversationTraceTaskPlanItem[] =>
  readWireSetElements(wireItems)
    .filter(isPlainObject)
    .map((wireItem: WireTraceTaskPlanItem, position) => ({
      key: readStringOrNull(wireItem.key) ?? readStringOrNull(wireItem.numberPath) ?? String(position),
      numberPath: readStringOrNull(wireItem.numberPath),
      depth: readNumberOrNull(wireItem.depth) ?? 0,
      title: readStringOrNull(wireItem.title) ?? "",
      status: readStringOrNull(wireItem.status),
      shownStatus: readStringOrNull(wireItem.shownStatus),
      statusNote: readStringOrNull(wireItem.statusNote),
      requiresUserAction: wireItem.requiresUserAction === true,
      retryable: wireItem.retryable === true,
      isSeeded: wireItem.isSeeded === true,
      isPreResolvedAtSeed: wireItem.isPreResolvedAtSeed === true,
      closesItself: wireItem.closesItself === true,
      wasClosedByPlatform: wireItem.wasClosedByPlatform === true,
      doneCriterion: readStringOrNull(wireItem.doneCriterion),
      customerProgressStepKey: readStringOrNull(wireItem.customerProgressStepKey),
      instruction: readStringOrNull(wireItem.instruction),
      skillNames: readWireSetElements(wireItem.skillNames).filter((name): name is string => typeof name === "string" && name !== ""),
      declarations: readWireSetElements(wireItem.declarations)
        .filter(isPlainObject)
        .map((wireDeclaration: WireTraceTaskPlanItemDeclaration) => ({
          name: readStringOrNull(wireDeclaration.name) ?? "",
          kind: readStringOrNull(wireDeclaration.kind) ?? "",
          value: readStringOrNull(wireDeclaration.value) ?? "",
        }))
        .filter((declaration) => declaration.name !== ""),
      evidenceMessageIndex: readNumberOrNull(wireItem.evidenceMessageIndex),
      platformResolvedAtMessageIndex: readNumberOrNull(wireItem.platformResolvedAtMessageIndex),
    }));

export const mapWireTraceTaskPlanRejections = (wireRejections: WireTraceStep["taskPlanRejections"]): ConversationTraceTaskPlanRejection[] =>
  readWireSetElements(wireRejections)
    .filter(isPlainObject)
    .map((wireRejection: WireTraceTaskPlanRejection) => ({
      line: readStringOrNull(wireRejection.line) ?? "",
      itemKey: readStringOrNull(wireRejection.itemKey),
    }))
    .filter((rejection) => rejection.line !== "");

const mapWireTraceLoadedSkill = (wireSkill: WireTraceLoadedSkill): ConversationTraceLoadedSkill => ({
  name: readStringOrNull(wireSkill.name) ?? "",
  residentTokens: readNumberOrNull(wireSkill.residentTokens),
  isNew: wireSkill.isNew === true,
  isAlwaysLoaded: wireSkill.isAlwaysLoaded === true,
  cause: readStringOrNull(wireSkill.cause ?? wireSkill.source),
  tools: mapWireTraceLoadedSkillTools(wireSkill.tools),
});

const mapWireTraceTerminal = (wireTerminal: WireTraceTerminal | null | undefined): ConversationTraceTerminal | null =>
  isPlainObject(wireTerminal)
    ? {
        command: readStringOrNull(wireTerminal.command),
        cwd: readStringOrNull(wireTerminal.cwd),
        exitCode: readNumberOrNull(wireTerminal.exitCode),
        durationMs: readNumberOrNull(wireTerminal.durationMs),
        output: readStringOrNull(wireTerminal.output),
        errorOutput: readStringOrNull(wireTerminal.errorOutput),
        isTruncated: wireTerminal.isTruncated === true,
        isBackground: wireTerminal.isBackground === true,
        timedOut: wireTerminal.timedOut === true,
      }
    : null;

/** An `AgentTraceFileChange` as the contract's file change. */
export const mapWireTraceFileChange = (wireFileChange: WireTraceFileChange): ConversationFileChange => ({
  id: readNumberOrNull(wireFileChange.fileChangeId ?? wireFileChange.id),
  source: readStringOrNull(wireFileChange.source),
  mountKind: readStringOrNull(wireFileChange.mountKind),
  mountName: readStringOrNull(wireFileChange.mountName),
  driveSpaceId: readNumberOrNull(wireFileChange.driveSpaceId),
  path: readStringOrNull(wireFileChange.path) ?? "",
  previousPath: readStringOrNull(wireFileChange.previousPath),
  changeType: readVocabularyValue(FILE_CHANGE_TYPES, wireFileChange.changeType),
  sizeBefore: readNumberOrNull(wireFileChange.sizeBefore),
  sizeAfter: readNumberOrNull(wireFileChange.sizeAfter),
  sha256Before: readStringOrNull(wireFileChange.sha256Before),
  sha256After: readStringOrNull(wireFileChange.sha256After),
  contentType: readStringOrNull(wireFileChange.contentType),
  isBinary: wireFileChange.isBinary === true,
  linesAdded: readNumberOrNull(wireFileChange.linesAdded),
  linesRemoved: readNumberOrNull(wireFileChange.linesRemoved),
  diffState: readVocabularyValue(DIFF_STATES, wireFileChange.diffState),
  diffPreview: readStringOrNull(wireFileChange.diffPreview),
  driveNodeId: readNumberOrNull(wireFileChange.driveNodeId),
  driveFileVersionId: readNumberOrNull(wireFileChange.driveFileVersionId),
  externalRevisionId: readStringOrNull(wireFileChange.externalRevisionId),
  sourceUrl: readStringOrNull(wireFileChange.sourceUrl),
  agentBackgroundJobId: readNumberOrNull(wireFileChange.agentBackgroundJobId),
  fileRole: readStringOrNull(wireFileChange.fileRole),
});

/** The values of a note's parameters as texts (a number reads as its digits); an empty set may arrive as `[]`. */
const readNoteParameters = (value: unknown): Record<string, string> => {
  if (!isPlainObject(value)) return {};
  const parameters: Record<string, string> = {};
  for (const [name, parameterValue] of Object.entries(value)) {
    if (typeof parameterValue === "string") parameters[name] = parameterValue;
    else if (typeof parameterValue === "number" && Number.isFinite(parameterValue)) parameters[name] = String(parameterValue);
  }
  return parameters;
};

/**
 * What a tool call did (`ToolCallOutcome`); null for anything that is no object or names no action. A part outside
 * its vocabulary reads as null (a target kind) or is left out (a count without a unit, an issue without a reason).
 */
export const mapWireToolCallOutcome = (wireOutcome: WireToolCallOutcome | null | undefined): ConversationToolCallOutcome | null => {
  if (!isWireObject(wireOutcome)) return null;
  const actionKey = readStringOrNull(wireOutcome.actionKey) ?? "";
  if (actionKey === "") return null;
  const wireTarget = isPlainObject(wireOutcome.target) ? wireOutcome.target : null;
  const targetLabel = readStringOrNull(wireTarget?.label) ?? "";
  return {
    actionKey,
    target: wireTarget !== null && targetLabel !== "" ? { label: targetLabel, kind: readVocabularyValue(OUTCOME_TARGET_KINDS, wireTarget.kind), reference: readStringOrNull(wireTarget.reference) } : null,
    status: readVocabularyValue(OUTCOME_STATUSES, wireOutcome.status) ?? "DONE",
    counts: readWireSetElements(wireOutcome.counts)
      .filter(isPlainObject)
      .flatMap((wireCount) => {
        const unitKey = readStringOrNull(wireCount.unitKey);
        const value = readNumberOrNull(wireCount.value);
        return unitKey && value !== null ? [{ unitKey, value }] : [];
      }),
    issues: readWireSetElements(wireOutcome.issues)
      .filter(isPlainObject)
      .flatMap((wireIssue) => {
        const reasonCode = readStringOrNull(wireIssue.reasonCode);
        if (!reasonCode) return [];
        return [
          {
            subjectKey: readStringOrNull(wireIssue.subjectKey) || null,
            subjectLabel: readStringOrNull(wireIssue.subjectLabel) || null,
            reasonCode,
            severity: readVocabularyValue(OUTCOME_ISSUE_SEVERITIES, wireIssue.severity) ?? "WARNING",
          },
        ];
      }),
    notes: readWireSetElements(wireOutcome.notes)
      .filter(isPlainObject)
      .flatMap((wireNote) => {
        const noteKey = readStringOrNull(wireNote.noteKey);
        return noteKey ? [{ noteKey, parameters: readNoteParameters(wireNote.parameters) }] : [];
      }),
    attemptKey: readStringOrNull(wireOutcome.attemptKey) || null,
    phases: readWireSetElements(wireOutcome.phases)
      .filter(isPlainObject)
      .flatMap((wirePhase) => {
        const phaseKey = readStringOrNull(wirePhase.phaseKey);
        if (!phaseKey) return [];
        return [
          {
            phaseKey,
            startedAt: readStringOrNull(wirePhase.startedAt),
            endedAt: readStringOrNull(wirePhase.endedAt),
            budgetSeconds: readNumberOrNull(wirePhase.budgetSeconds),
            inForeground: wirePhase.inForeground !== false,
            followedByKey: readStringOrNull(wirePhase.followedByKey) || null,
          },
        ];
      }),
    order: readWireSetElements(wireOutcome.order)
      .filter(isPlainObject)
      .flatMap((wireFact) => {
        const labelKey = readStringOrNull(wireFact.labelKey);
        const value = readStringOrNull(wireFact.value);
        return labelKey && value !== null && value !== "" ? [{ labelKey, value }] : [];
      }),
    fileReferences: readWireSetElements(wireOutcome.fileReferences)
      .filter(isPlainObject)
      .flatMap((wireReference) => {
        const path = readStringOrNull(wireReference.path);
        if (!path) return [];
        return [
          {
            path,
            mountName: readStringOrNull(wireReference.mountName),
            driveNodeId: readNumberOrNull(wireReference.driveNodeId),
            role: readStringOrNull(wireReference.role),
            sizeBytes: readNumberOrNull(wireReference.sizeBytes),
            contentType: readStringOrNull(wireReference.contentType),
          },
        ];
      }),
    omittedFileReferenceCount: readNumberOrNull(wireOutcome.omittedFileReferenceCount) ?? 0,
  };
};

/** A notable issue of a round (`AgentTraceNotableIssue`); null for anything of an unknown kind. */
export const mapWireTraceNotableIssue = (wireIssue: WireTraceNotableIssue | null | undefined): ConversationTraceNotableIssue | null => {
  if (!isWireObject(wireIssue)) return null;
  const kind = readVocabularyValue(NOTABLE_ISSUE_KINDS, wireIssue.kind);
  if (kind === null) return null;
  return {
    kind,
    turnNumber: readNumberOrNull(wireIssue.turnNumber),
    stepId: typeof wireIssue.stepId === "number" ? String(wireIssue.stepId) : readStringOrNull(wireIssue.stepId) || null,
    toolName: readStringOrNull(wireIssue.toolName),
    attemptKey: readStringOrNull(wireIssue.attemptKey),
    subjectKey: readStringOrNull(wireIssue.subjectKey),
    subjectLabel: readStringOrNull(wireIssue.subjectLabel),
    reasonCode: readStringOrNull(wireIssue.reasonCode),
    count: readNumberOrNull(wireIssue.count) ?? 0,
    limitMs: readNumberOrNull(wireIssue.limitMs),
    valueMs: readNumberOrNull(wireIssue.valueMs),
  };
};

/** The notable issues of a set; the ones of an unknown kind are left out. */
export const mapWireTraceNotableIssues = (wireIssues: unknown): ConversationTraceNotableIssue[] =>
  readWireSetElements(wireIssues as WireTraceNotableIssue[] | null | undefined)
    .map((wireIssue) => mapWireTraceNotableIssue(wireIssue))
    .filter((issue): issue is ConversationTraceNotableIssue => issue !== null);

/** The summary of a round (`AgentTurnSummary`); null without one. */
export const mapWireTurnSummary = (wireSummary: WireTurnSummary | null | undefined): ConversationTurnSummary | null => {
  if (!isWireObject(wireSummary)) return null;
  return {
    originAuthorKind: readStringOrNull(wireSummary.originAuthorKind),
    originAuthorName: readStringOrNull(wireSummary.originAuthorName),
    originPlace: readStringOrNull(wireSummary.originPlace),
    originProvider: readStringOrNull(wireSummary.originProvider),
    originText: readStringOrNull(wireSummary.originText) || null,
    originLink: readStringOrNull(wireSummary.originLink) || null,
    isOriginLinkHidden: wireSummary.originLink == null && wireSummary.isOriginLinkHidden === true,
    originThreadMessageId: readNumberOrNull(wireSummary.originThreadMessageId),
    readAlongAfter: mapWireTraceChatReadAlong(wireSummary.readAlongAfter),
    outcomeState: readVocabularyValue(TURN_OUTCOME_STATES, wireSummary.outcomeState),
    answerExcerpt: readStringOrNull(wireSummary.answerExcerpt) || null,
    durationMs: readNumberOrNull(wireSummary.durationMs),
    costInUsd: readNumberOrNull(wireSummary.costInUSD),
    fileCount: readNumberOrNull(wireSummary.fileCount) ?? 0,
    runCount: readNumberOrNull(wireSummary.runCount) ?? 0,
    requestCount: readNumberOrNull(wireSummary.requestCount) ?? 0,
    stepCount: readNumberOrNull(wireSummary.stepCount) ?? 0,
    attemptGroups: readWireSetElements(wireSummary.attemptGroups)
      .filter(isPlainObject)
      .flatMap((wireGroup): ConversationTraceAttemptGroup[] => {
        const attemptKey = readStringOrNull(wireGroup.attemptKey);
        if (!attemptKey) return [];
        return [
          {
            attemptKey,
            attemptCount: readNumberOrNull(wireGroup.attemptCount) ?? 0,
            hasDone: wireGroup.hasDone === true,
            stepIds: readWireSetElements(wireGroup.stepIds as string[] | null | undefined).flatMap((stepId) =>
              typeof stepId === "string" ? [stepId] : typeof stepId === "number" ? [String(stepId)] : [],
            ),
            subjectKey: readStringOrNull(wireGroup.subjectKey),
            subjectLabel: readStringOrNull(wireGroup.subjectLabel),
            lastReasonCode: readStringOrNull(wireGroup.lastReasonCode),
          },
        ];
      }),
    notableIssues: mapWireTraceNotableIssues(wireSummary.notableIssues),
  };
};

/** Whether an answer reached its chat channel (`AgentTraceChatDelivery`); null outside a channel. */
/** What was read along after a round; null without any. */
export const mapWireTraceChatReadAlong = (wireReadAlong: WireTraceChatReadAlong | null | undefined): ConversationTraceChatReadAlong | null => {
  if (!isWireObject(wireReadAlong)) return null;
  const messageCount = readNumberOrNull(wireReadAlong.messageCount) ?? 0;
  if (messageCount <= 0) return null;
  return {
    messageCount,
    firstAuthorName: readStringOrNull(wireReadAlong.firstAuthorName),
    firstPostedAt: readStringOrNull(wireReadAlong.firstPostedAt),
    firstThreadMessageId: readNumberOrNull(wireReadAlong.firstThreadMessageId),
  };
};

/** Where a conversation runs in a chat channel; null outside one. */
export const mapWireTraceChatThread = (wireThread: unknown): ConversationTraceChatThread | null => {
  if (!isWireObject(wireThread as WireTraceChatThread | null | undefined)) return null;
  const thread = wireThread as WireTraceChatThread;
  const agentConnectionId = readNumberOrNull(thread.agentConnectionId);
  const agentConnectionThreadId = readNumberOrNull(thread.agentConnectionThreadId);
  if (agentConnectionId === null || agentConnectionThreadId === null) return null;
  const link = readStringOrNull(thread.link) || null;
  return {
    agentConnectionId,
    agentConnectionThreadId,
    provider: readStringOrNull(thread.provider),
    place: readStringOrNull(thread.place),
    scope: readStringOrNull(thread.scope) ?? "THREAD",
    state: readStringOrNull(thread.state) ?? "RUNNING",
    watchedUntil: readStringOrNull(thread.watchedUntil),
    endedAt: readStringOrNull(thread.endedAt),
    roundCount: readNumberOrNull(thread.roundCount) ?? 0,
    readAlongCount: readNumberOrNull(thread.readAlongCount) ?? 0,
    link,
    isLinkHidden: link === null && thread.isLinkHidden === true,
    peerConversations: readWireSetElements(thread.peerConversations as WireTraceChatPeer[] | null | undefined)
      .filter(isWireObject)
      .map((peer) => ({
        agentConnectionThreadId: readNumberOrNull(peer.agentConnectionThreadId) ?? 0,
        aiConversationId: readNumberOrNull(peer.aiConversationId) ?? 0,
        authorName: readStringOrNull(peer.authorName),
        state: readStringOrNull(peer.state) ?? "RUNNING",
      }))
      .filter((peer) => peer.agentConnectionThreadId > 0),
  };
};

export const mapWireTraceChatDelivery = (wireDelivery: WireTraceChatDelivery | null | undefined): ConversationTraceChatDelivery | null => {
  if (!isWireObject(wireDelivery)) return null;
  return {
    state: wireDelivery.state === "NOT_POSTED" ? "NOT_POSTED" : "POSTED",
    postedAt: readStringOrNull(wireDelivery.postedAt),
    permalink: readStringOrNull(wireDelivery.permalink) || null,
    isPermalinkHidden: wireDelivery.isPermalinkHidden === true,
    place: readStringOrNull(wireDelivery.place),
    provider: readStringOrNull(wireDelivery.provider),
  };
};

const mapWireTraceSubAgentRun = (wireRun: WireTraceSubAgentRun): ConversationTraceSubAgentRun => ({
  runNumber: readNumberOrNull(wireRun.runNumber),
  status: readStringOrNull(wireRun.status),
  startedAt: readStringOrNull(wireRun.startedAt),
  finishedAt: readStringOrNull(wireRun.finishedAt),
  verdict: readStringOrNull(wireRun.verdict),
  failureReason: readStringOrNull(wireRun.failureReason),
  costInUsd: readNumberOrNull(wireRun.costInUsd ?? wireRun.costInUSD),
  inputTokens: readNumberOrNull(wireRun.inputTokens),
  outputTokens: readNumberOrNull(wireRun.outputTokens),
  resultText: readStringOrNull(wireRun.resultText),
  isResultTextCut: wireRun.isResultTextCut === true,
  isToolResponse: wireRun.isToolResponse === true,
  isError: typeof wireRun.isError === "boolean" ? wireRun.isError : null,
});

const mapWireTraceSubAgent = (wireSubAgent: WireTraceSubAgent | null | undefined): ConversationTraceSubAgent | null => {
  if (!isWireObject(wireSubAgent)) return null;
  const runs = readWireSetElements(wireSubAgent.runs).filter(isPlainObject).map(mapWireTraceSubAgentRun);
  return {
    number: readNumberOrNull(wireSubAgent.number),
    label: readStringOrNull(wireSubAgent.label) ?? "",
    taskText: readStringOrNull(wireSubAgent.taskText),
    skillNames: readStringList(wireSubAgent.skillNames),
    childConversationId: readNumberOrNull(wireSubAgent.childConversationId),
    status: readStringOrNull(wireSubAgent.status) ?? runs[runs.length - 1]?.status ?? null,
    runs,
    modelName: readStringOrNull(wireSubAgent.modelName ?? wireSubAgent.childModelNames),
    modelLabel: readStringOrNull(wireSubAgent.childModelLabels),
    costInUsd: readNumberOrNull(wireSubAgent.childCostInUSD ?? wireSubAgent.childCostInUsd),
    inputTokens: readNumberOrNull(wireSubAgent.childInputTokens),
    outputTokens: readNumberOrNull(wireSubAgent.childOutputTokens),
    cachedInputTokens: readNumberOrNull(wireSubAgent.childCachedInputTokens),
    messageCount: readNumberOrNull(wireSubAgent.childMessageCount),
    taskKind: readVocabularyValue(SUB_AGENT_TASK_KINDS, wireSubAgent.taskKind),
    toolName: readStringOrNull(wireSubAgent.toolName),
    operationName: readStringOrNull(wireSubAgent.operationName),
    backgroundJobKey: readStringOrNull(wireSubAgent.backgroundJobKey),
    verdictText: readStringOrNull(wireSubAgent.verdictText),
    resultText: readStringOrNull(wireSubAgent.resultText),
    isResultTextCut: wireSubAgent.isResultTextCut === true,
  };
};

const mapWireTraceEntityReference = (wireReference: unknown): ConversationTraceEntityReference | null => {
  if (!isPlainObject(wireReference)) return null;
  const argumentName = readStringOrNull(wireReference.argumentName);
  const id = readNumberOrNull(wireReference.id);
  return argumentName !== null && argumentName !== "" && id !== null ? { argumentName, id } : null;
};

const RECORD_CHANGE_OPERATIONS: readonly ConversationTraceRecordChangeOperation[] = ["CREATED", "CHANGED", "DELETED"];

const mapWireTraceFieldChange = (wireFieldChange: WireTraceFieldChange | null | undefined): ConversationTraceFieldChange | null => {
  if (!isWireObject(wireFieldChange)) return null;
  const fieldName = readStringOrNull(wireFieldChange.fieldName);
  if (fieldName === null || fieldName === "") return null;
  return {
    fieldName,
    before: readStringOrNull(wireFieldChange.before),
    after: readStringOrNull(wireFieldChange.after),
    isCut: wireFieldChange.isCut === true,
  };
};

const mapWireTraceRecordChange = (wireRecordChange: WireTraceRecordChange | null | undefined): ConversationTraceRecordChange | null => {
  if (!isWireObject(wireRecordChange)) return null;
  const operation = readVocabularyValue(RECORD_CHANGE_OPERATIONS, wireRecordChange.operation);
  const tableName = readStringOrNull(wireRecordChange.tableName);
  if (operation === null || tableName === null || tableName === "") return null;
  return {
    operation,
    tableName,
    recordId: readNumberOrNull(wireRecordChange.recordId),
    fieldChanges: readWireSetElements(wireRecordChange.fieldChanges)
      .map(mapWireTraceFieldChange)
      .filter((fieldChange): fieldChange is ConversationTraceFieldChange => fieldChange !== null),
    omittedFieldCount: readNumberOrNull(wireRecordChange.omittedFieldCount) ?? 0,
  };
};

/** The readable thinking of a model call, with an ellipsis when the server cut it; null without one. */
const readThinkingSummary = (wireStep: WireTraceStep): string | null => {
  const thinkingSummary = readStringOrNull(wireStep.thinkingSummary);
  if (thinkingSummary === null || thinkingSummary.trim() === "") return null;
  return wireStep.isThinkingSummaryCut === true ? `${thinkingSummary}…` : thinkingSummary;
};

/** The record changes of a writing call (`ToolCallRecordChanges`); empty without them. */
const mapWireTraceRecordChanges = (
  wireRecordChanges: WireTraceRecordChanges | null | undefined,
): { recordChanges: ConversationTraceRecordChange[]; omittedRecordChangeCount: number } => {
  if (!isWireObject(wireRecordChanges)) return { recordChanges: [], omittedRecordChangeCount: 0 };
  return {
    recordChanges: readWireSetElements(wireRecordChanges.elements)
      .map(mapWireTraceRecordChange)
      .filter((recordChange): recordChange is ConversationTraceRecordChange => recordChange !== null),
    omittedRecordChangeCount: readNumberOrNull(wireRecordChanges.omittedRecordCount) ?? 0,
  };
};

/** The background job a tool call started (`AgentTraceBackgroundJob`); null without one or without an id. */
export const mapWireTraceBackgroundJob = (wireJob: WireTraceBackgroundJob | null | undefined): ConversationTraceBackgroundJob | null => {
  if (!isWireObject(wireJob)) return null;
  const id = readNumberOrNull(wireJob.id);
  if (id === null) return null;
  return {
    id,
    kind: readStringOrNull(wireJob.kind),
    label: readStringOrNull(wireJob.label) ?? "",
    state: readStringOrNull(wireJob.state),
    liveStatus: readStringOrNull(wireJob.liveStatus),
    startedAt: readStringOrNull(wireJob.startedAt),
    endedAt: readStringOrNull(wireJob.endedAt),
    deadlineAt: readStringOrNull(wireJob.deadlineAt),
    dueAt: readStringOrNull(wireJob.dueAt),
    checkCount: readNumberOrNull(wireJob.checkCount) ?? 0,
    lastCheckedAt: readStringOrNull(wireJob.lastCheckedAt),
    reportKind: readStringOrNull(wireJob.reportKind),
    reportedAt: readStringOrNull(wireJob.reportedAt),
  };
};

/**
 * An `AgentTraceStep` as the contract's step. A step of a kind the binding does not know is mapped to null and left
 * out of its turn. `position` is the step's place in its turn (part of its key when the server sends no step id).
 */
export const mapWireTraceStep = (wireStep: WireTraceStep, position: number): ConversationTraceStep | null => {
  if (!isWireObject(wireStep)) return null;
  const kind = readVocabularyValue(STEP_KINDS, wireStep.kind);
  if (kind === null) return null;
  const messageId = readNumberOrNull(wireStep.messageId);
  const loadedSkills =
    wireStep.loadedSkills == null ? null : readWireSetElements(wireStep.loadedSkills).filter(isPlainObject).map(mapWireTraceLoadedSkill);
  const stepId = typeof wireStep.stepId === "number" ? String(wireStep.stepId) : readStringOrNull(wireStep.stepId) || null;
  const widget = mapWireTraceWidget(wireStep.widget);
  return {
    key: stepId ?? `${messageId ?? "event"}:${kind}:${readStringOrNull(wireStep.toolCallId) ?? position}`,
    stepId,
    turnNumber: readNumberOrNull(wireStep.turnNumber),
    kind,
    messageId,
    toolName: readStringOrNull(wireStep.toolName),
    deliveredThroughCallTool: wireStep.deliveredThroughCallTool === true,
    effect: readVocabularyValue(TOOL_EFFECTS, wireStep.effect),
    status: readVocabularyValue(STEP_STATUSES, wireStep.status),
    storedStatus: readStringOrNull(wireStep.storedStatus),
    refusalReason:
      wireStep.refusalReason == null ? null : (readVocabularyValue(REFUSAL_REASONS, wireStep.refusalReason) ?? "other"),
    backgroundOperationName: readStringOrNull(wireStep.backgroundOperationName),
    backgroundJobKey: readStringOrNull(wireStep.backgroundJobKey),
    backgroundJob: mapWireTraceBackgroundJob(wireStep.backgroundJob),
    resultOfBackgroundJobId: readNumberOrNull(wireStep.resultOfBackgroundJobId),
    startedAt: readStringOrNull(wireStep.startedAt),
    durationMs: readNumberOrNull(wireStep.durationMs),
    line: readStringOrNull(wireStep.line),
    toolNameInWords: readStringOrNull(wireStep.toolNameInWords),
    toolSkillNames: readStringList(wireStep.toolSkillNames),
    modelLabel: readStringOrNull(wireStep.modelLabel),
    thinkingSummary: readThinkingSummary(wireStep),
    entityReferences: readWireSetElements(wireStep.entityReferences)
      .map(mapWireTraceEntityReference)
      .filter((reference): reference is ConversationTraceEntityReference => reference !== null),
    ...mapWireTraceRecordChanges(wireStep.recordChanges),
    isHeldForConsent: wireStep.wasHeldForOwnerConsent === true || wireStep.isHeldForConsent === true,
    isAwaitingOwnerClick: wireStep.isAwaitingOwnerClick === true,
    isRefused:
      wireStep.wasRefusedByGate === true || wireStep.wasRefusedAsDuplicate === true || wireStep.wasRefusedAsFinal === true,
    errorText: readStringOrNull(wireStep.errorText),
    errorCode: readStringOrNull(wireStep.errorCode),
    wasRetried: wireStep.wasRetried === true,
    widgetType: widget?.type ?? null,
    widget,
    decision: kind === "DECISION" ? mapWireTraceDecision(wireStep) : null,
    compaction: mapWireTraceCompaction(wireStep.compaction),
    signal: kind === "SIGNAL" ? mapWireTraceSignal(wireStep) : null,
    skillLoad: mapWireTraceSkillLoad(wireStep.skillLoad),
    taskPlanItems: mapWireTraceTaskPlanItems(wireStep.taskPlanItems),
    taskPlanRejections: mapWireTraceTaskPlanRejections(wireStep.taskPlanRejections),
    taskPlanTitle: readStringOrNull(wireStep.taskPlanTitle),
    taskPlanItemCount: readNumberOrNull(wireStep.taskPlanItemCount),
    taskPlanOpenItemCount: readNumberOrNull(wireStep.taskPlanOpenItemCount),
    taskPlanDoneItemCount: readNumberOrNull(wireStep.taskPlanDoneItemCount),
    taskPlanBlockedItemCount: readNumberOrNull(wireStep.taskPlanBlockedItemCount),
    terminal: mapWireTraceTerminal(wireStep.terminal),
    fileChanges: readWireSetElements(wireStep.fileChanges).filter(isPlainObject).map(mapWireTraceFileChange),
    subAgent: mapWireTraceSubAgent(wireStep.subAgent),
    argumentsJson: readStringOrNull(wireStep.argumentsJson),
    isArgumentsCut: wireStep.isArgumentsCut === true,
    result: readStringOrNull(wireStep.result),
    resultChars: readNumberOrNull(wireStep.resultChars),
    isResultCut: wireStep.isResultCut === true,
    modelCall: mapWireTraceModelCall(wireStep.modelCall),
    loadedSkills,
    loadedSkillNames: readStringList(wireStep.loadedSkillNames),
    assistantText: readStringOrNull(wireStep.assistantText) || null,
    assistantTextChars: readNumberOrNull(wireStep.assistantTextChars),
    isAssistantTextCut: wireStep.isAssistantTextCut === true,
    outcome: mapWireToolCallOutcome(wireStep.outcome),
    attemptNumber: readNumberOrNull(wireStep.attemptNumber),
    attemptCount: readNumberOrNull(wireStep.attemptCount),
    runsAsBackgroundJobTool: wireStep.runsAsBackgroundJobTool === true,
    foregroundMs: readNumberOrNull(wireStep.foregroundMs),
    detachWindowMs: readNumberOrNull(wireStep.detachWindowMs),
    pendingScanFileCount: readNumberOrNull(wireStep.pendingScanFileCount) ?? undefined,
    fileCount: readNumberOrNull(wireStep.fileCount),
    isCountedRun: typeof wireStep.isCountedRun === "boolean" ? wireStep.isCountedRun : null,
  };
};

/** An `AgentTraceMessage`: a message of a turn with its text; null for anything that is no object. */
export const mapWireTraceMessage = (wireMessage: WireTraceMessage | null | undefined): ConversationTraceMessage | null => {
  if (!isWireObject(wireMessage)) return null;
  const text = readStringOrNull(wireMessage.text) ?? "";
  return {
    messageId: readNumberOrNull(wireMessage.messageId),
    messageIndex: readNumberOrNull(wireMessage.messageIndex),
    authorKind: readStringOrNull(wireMessage.authorKind),
    text,
    textChars: readNumberOrNull(wireMessage.textChars) ?? text.length,
    isTextCut: wireMessage.isTextCut === true,
    createdAt: readStringOrNull(wireMessage.createdAt),
    signalSource: readStringOrNull(wireMessage.signalSource),
    isInterim: wireMessage.isInterim === true,
    modelLabel: readStringOrNull(wireMessage.modelLabel),
    modelName: readStringOrNull(wireMessage.modelName),
    widgetTypes: readStringList(wireMessage.widgetTypes),
    widgets: readWireSetElements(wireMessage.widgets)
      .map((wireWidget) => mapWireTraceWidget(wireWidget))
      .filter((widget): widget is ConversationTraceWidget => widget !== null),
    isQueuedDuringRun: wireMessage.isQueuedDuringRun === true,
    arrivedDuringTurnNumber: readNumberOrNull(wireMessage.arrivedDuringTurnNumber),
    handledInTurnNumber: readNumberOrNull(wireMessage.handledInTurnNumber),
    foldSignalMessageId: readNumberOrNull(wireMessage.foldSignalMessageId),
    chatDelivery: mapWireTraceChatDelivery(wireMessage.chatDelivery),
  };
};

/** The share of the input tokens read from the cache, when the server sends the two counts but not the share. */
const readCachePercent = (wireTotals: WireTurnTraceTotals): number | null => {
  const cachePercent = readNumberOrNull(wireTotals.cachePercent);
  if (cachePercent !== null) return cachePercent;
  const inputTokens = readNumberOrNull(wireTotals.inputTokens);
  const cachedInputTokens = readNumberOrNull(wireTotals.cachedInputTokens);
  if (inputTokens === null || cachedInputTokens === null || inputTokens <= 0) return null;
  return Math.round((cachedInputTokens / inputTokens) * 100);
};

/** The input tokens of the turn's last model call step (what the model read on it); null without such a step. */
const readNewestModelCallInputTokens = (steps: ConversationTraceStep[]): number | null => {
  for (let position = steps.length - 1; position >= 0; position -= 1) {
    const step = steps[position];
    if (step.kind === "MODEL_CALL" && step.modelCall !== null) return step.modelCall.inputTokens;
  }
  return null;
};

const mapWireTurnTraceTotals = (wireTurn: WireTurnTrace, steps: ConversationTraceStep[]): ConversationTurnTraceTotals => {
  // The server writes the totals on the turn itself; an object of their own wins when one arrives.
  const wireTotals: WireTurnTraceTotals = isPlainObject(wireTurn.totals) ? { ...wireTurn, ...wireTurn.totals } : wireTurn;
  return {
    durationMs: readNumberOrNull(wireTotals.durationMs),
    inputTokens: readNumberOrNull(wireTotals.inputTokens),
    outputTokens: readNumberOrNull(wireTotals.outputTokens),
    cachedInputTokens: readNumberOrNull(wireTotals.cachedInputTokens),
    cachePercent: readCachePercent(wireTotals),
    costInUsd: readNumberOrNull(wireTotals.costInUSD ?? wireTotals.costInUsd),
    modelCallCount: readNumberOrNull(wireTotals.modelCallCount),
    newestModelCallInputTokens: readNewestModelCallInputTokens(steps),
    stepCount: readNumberOrNull(wireTotals.stepCount) ?? steps.length,
    commandCount: readNumberOrNull(wireTotals.commandCount) ?? steps.filter((step) => step.terminal !== null).length,
    fileCount: readNumberOrNull(wireTotals.fileCount) ?? steps.reduce((count, step) => count + step.fileChanges.length, 0),
    linesAdded: readNumberOrNull(wireTotals.linesAdded) ?? 0,
    linesRemoved: readNumberOrNull(wireTotals.linesRemoved) ?? 0,
    modelName: readStringOrNull(wireTotals.modelName),
    effort: readStringOrNull(wireTotals.reasoningEffort ?? wireTotals.effort),
    outcome: readStringOrNull(wireTotals.outcome),
  };
};

/** An `AgentTurnTrace` as the contract's turn trace. */
export const mapWireTurnTrace = (wireTurn: WireTurnTrace): ConversationTurnTrace => {
  const steps = readWireSetElements(wireTurn.steps)
    .map((wireStep, position) => mapWireTraceStep(wireStep, position))
    .filter((step): step is ConversationTraceStep => step !== null);
  return {
    turnNumber: readNumberOrNull(wireTurn.turnNumber) ?? 0,
    turnMessageId: readNumberOrNull(wireTurn.initiatorMessageId ?? wireTurn.turnMessageId),
    turnMessageIndex: readNumberOrNull(wireTurn.initiatorMessageIndex),
    startedAt: readStringOrNull(wireTurn.startedAt),
    isRunning: wireTurn.isRunning === true,
    isStoppedByOwner: wireTurn.isStoppedByOwner === true,
    initiatorMessage: mapWireTraceMessage(wireTurn.initiatorMessage),
    answerMessages: readWireSetElements(wireTurn.answerMessages)
      .map(mapWireTraceMessage)
      .filter((message): message is ConversationTraceMessage => message !== null),
    queuedMessages: readWireSetElements(wireTurn.queuedMessages)
      .map(mapWireTraceMessage)
      .filter((message): message is ConversationTraceMessage => message !== null),
    isStartedForQueuedOwnerMessage: wireTurn.isStartedForQueuedOwnerMessage === true,
    startedBySignalMessageId: readNumberOrNull(wireTurn.startedBySignalMessageId),
    steps,
    totals: mapWireTurnTraceTotals(wireTurn, steps),
    summary: mapWireTurnSummary(wireTurn.summary),
  };
};

/** The object of an answer that carries `fieldName`: the answer itself, or the first of its fields that does. */
const findObjectWithField = <Found>(response: unknown, fieldName: string): Found | null => {
  if (!isPlainObject(response)) return null;
  if (fieldName in response) return response as Found;
  for (const value of Object.values(response)) {
    if (isPlainObject(value) && fieldName in value) return value as Found;
  }
  return null;
};

/** The traces of an answer: the object that carries the turns (`elements` of the set, or `turns`) or its paging facts. */
const findWireTurnTraces = (response: unknown): WireTurnTraces =>
  findObjectWithField<WireTurnTraces>(response, "totalTurnCount") ?? findObjectWithField<WireTurnTraces>(response, "turns") ?? {};

/**
 * The trace read (`AgentTurnTraces`) as the contract's turn traces: the traces may be the answer itself or sit in one
 * of its fields (a response DTO). The turns are the elements of the set. An answer without turns reads as an empty
 * trace.
 */
export const mapWireTurnTraces = (response: WireTurnTracesResponse | null | undefined): ConversationTurnTraces => {
  const wireTraces = findWireTurnTraces(response);
  const turns = readWireSetElements(Array.isArray(wireTraces.elements) ? wireTraces.elements : wireTraces.turns).filter(isPlainObject).map(mapWireTurnTrace);
  return {
    conversationId: readNumberOrNull(wireTraces.aiConversationId),
    level: readVocabularyValue(TRACE_LEVELS, wireTraces.detailLevel) ?? "STEPS",
    turns,
    windowMode: readVocabularyValue(TRACE_WINDOW_MODES, wireTraces.windowMode),
    totalTurnCount: readNumberOrNull(wireTraces.totalTurnCount),
    firstTurnNumber: readNumberOrNull(wireTraces.firstTurnNumber) ?? turns[0]?.turnNumber ?? null,
    lastTurnNumber: readNumberOrNull(wireTraces.lastTurnNumber) ?? turns[turns.length - 1]?.turnNumber ?? null,
    hasOlderTurns: wireTraces.hasOlderTurns === true,
    hasNewerTurns: wireTraces.hasNewerTurns === true,
    newestMessageIndex: readNumberOrNull(wireTraces.newestMessageIndex),
    isRunLive: wireTraces.isRunLive === true,
    // the policy sits beside the traces in the response DTO (or on the traces themselves)
    // absent from a server that sends none (an older one, the level RESULT)
    notableIssues: wireTraces.notableIssues == null ? undefined : mapWireTraceNotableIssues(wireTraces.notableIssues),
    chatThread: mapWireTraceChatThread(wireTraces.chatThread),
    traceViewPolicy: mapWireTraceViewPolicy(
      (response as Record<string, unknown> | null | undefined)?.traceViewPolicy ?? (wireTraces as Record<string, unknown>).traceViewPolicy,
    ),
  };
};

const mapWireContextSegment = (wireSegment: WireContextSegment, position: number): ConversationContextSegment => {
  const key = readStringOrNull(wireSegment.key) ?? readStringOrNull(wireSegment.name) ?? readStringOrNull(wireSegment.type) ?? "segment";
  return {
    // The segments of a kind repeat (one per wire message): the position makes the key unique.
    key: `${key}:${position}`,
    label: readStringOrNull(wireSegment.label) ?? key,
    tokens: readNumberOrNull(wireSegment.tokenCount ?? wireSegment.tokens) ?? 0,
    percent: readNumberOrNull(wireSegment.percent),
  };
};

/**
 * The context composition of one model call. The server's answer carries the composition in `composition` (the
 * segments of the system message, of the tool schemas and of the wire messages, in the order the model read them) and
 * the compaction threshold beside it: the context's size is the provider's count of the newest call, the size it may
 * reach is the threshold in effect. A flat answer (`segments`, `totalTokens`, `contextWindowTokens`) is read as well.
 */
export const mapWireContextComposition = (
  response: WireContextCompositionResponse | null | undefined,
): ConversationContextComposition => {
  const wireResponse: WireContextComposition = isPlainObject(response) ? response : {};
  const wireComposition = isWireObject(wireResponse.composition)
    ? wireResponse.composition
    : isWireObject(wireResponse.contextComposition)
      ? wireResponse.contextComposition
      : null;
  const wireSegments =
    wireComposition !== null
      ? [
          ...readWireSetElements(wireComposition.systemSegments),
          ...readWireSetElements(wireComposition.toolSchemaSegments),
          ...readWireSetElements(wireComposition.messageSegments),
        ]
      : readWireSetElements((findObjectWithField<WireContextComposition>(response, "segments") ?? {}).segments);
  const mappedSegments = wireSegments.filter(isPlainObject).map(mapWireContextSegment);
  const segmentTokens = mappedSegments.length > 0 ? mappedSegments.reduce((sum, segment) => sum + segment.tokens, 0) : null;
  const wireThreshold = isWireObject(wireResponse.compactionThreshold) ? wireResponse.compactionThreshold : null;
  const totalTokens = readNumberOrNull(wireResponse.totalTokens) ?? readNumberOrNull(wireThreshold?.latestContextInputTokens) ?? segmentTokens;
  const thresholdTokens = readNumberOrNull(wireThreshold?.thresholdTokens);
  const contextWindowTokens = readNumberOrNull(wireResponse.contextWindowTokens) ?? (thresholdTokens !== null && thresholdTokens > 0 ? thresholdTokens : null);
  const fillPercentOfTokens =
    totalTokens !== null && contextWindowTokens !== null && contextWindowTokens > 0
      ? Math.round((totalTokens / contextWindowTokens) * 100)
      : null;
  // The share of each segment in the composition, when the server sends none.
  const segments = mappedSegments.map((segment) =>
    segment.percent === null && segmentTokens !== null && segmentTokens > 0
      ? { ...segment, percent: Math.round((segment.tokens / segmentTokens) * 1000) / 10 }
      : segment,
  );
  return {
    messageId: readNumberOrNull(wireResponse.messageId ?? wireResponse.aiConversationMessageId),
    totalTokens,
    contextWindowTokens,
    fillPercent: readNumberOrNull(wireResponse.fillPercent) ?? fillPercentOfTokens,
    segments,
    ...(wireComposition !== null ? { breakdown: mapWireContextBreakdown(wireResponse, wireComposition, wireThreshold) } : {}),
  };
};

/** The segments of one list of the breakdown as sent (a set or a plain list), each with every field it carries. */
const readWireBreakdownSegments = (wireSegments: unknown): AgentContextSegment[] =>
  readWireSetElements(wireSegments as Parameters<typeof readWireSetElements<unknown>>[0]).filter(isPlainObject) as unknown as AgentContextSegment[];

/**
 * The whole breakdown of a composition answer, its lists read as plain lists, for the chat's context panel: the
 * segments keep their types, texts and provenance, the reconstruction mark and the compaction threshold stay beside.
 */
const mapWireContextBreakdown = (
  wireResponse: WireContextComposition,
  wireComposition: WireModelCallComposition,
  wireThreshold: WireCompactionThreshold | null,
): AgentContextCompositionResponse => {
  const isReconstructed = typeof wireResponse.isReconstructed === "boolean" ? wireResponse.isReconstructed : wireComposition.isReconstructed;
  return {
    composition: {
      systemSegments: readWireBreakdownSegments(wireComposition.systemSegments),
      toolSchemaSegments: readWireBreakdownSegments(wireComposition.toolSchemaSegments),
      messageSegments: readWireBreakdownSegments(wireComposition.messageSegments),
      isUnavailable: wireComposition.isUnavailable ?? null,
      isReconstructed: typeof isReconstructed === "boolean" ? isReconstructed : null,
    },
    compactionThreshold: wireThreshold as AgentCompactionThreshold | null,
  };
};

/** The whole diff of a file change. */
export const mapWireFileChangeDiff = (
  response: WireFileChangeDiffResponse | null | undefined,
  fileChangeId: number,
): ConversationFileChangeDiff => {
  const wireDiff = findObjectWithField<WireFileChangeDiffResponse>(response, "diff") ??
    findObjectWithField<WireFileChangeDiffResponse>(response, "diffText") ?? {};
  const wireFileChange = isWireObject(wireDiff.fileChange) ? wireDiff.fileChange : null;
  return {
    fileChangeId: readNumberOrNull(wireDiff.fileChangeId) ?? readNumberOrNull(wireFileChange?.fileChangeId ?? wireFileChange?.id) ?? fileChangeId,
    diff: readStringOrNull(wireDiff.diff) ?? readStringOrNull(wireDiff.diffText) ?? "",
    isCut: wireDiff.isCut === true || wireDiff.isDiffCut === true,
  };
};

/** The answer of the stop route: whether a running turn was stopped, and the run state after it. */
export const mapWireTurnStop = (response: WireTurnStopResponse | null | undefined): ConversationTurnStop => {
  const wireStop: WireTurnStopResponse = isPlainObject(response) ? response : {};
  return { isStopped: wireStop.isStopped === true, runState: readStringOrNull(wireStop.runState) };
};
