import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent, cn, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { Archive, ChevronsUp, CircleStop, ClipboardCheck, Clock, Eye, FileJson, GitBranch, LayoutPanelTop, ListTree, PanelRightOpen, Play, RotateCcw, ScrollText } from "lucide-react";
import { Fragment, type ReactNode, useCallback, useEffect, useMemo, useRef, useState } from "react";
import { FileChangesSummary } from "../../chat/trace/FileChangesSummary";
import { LoadedSkillsDisclosure } from "../../chat/trace/LoadedSkillsDisclosure";
import { ToolStepGroup } from "../../chat/trace/ToolStepGroup";
import { createTraceFormat, describeTraceEffort, describeTraceModelName, readTraceMoment } from "../../chat/trace/trace-format";
import type { TraceHostBindings, TraceLoadedSkill, TraceStep, TraceViewMode } from "../../chat/trace/trace-types";
import { TurnMetaLine } from "../../chat/trace/TurnMetaLine";
import { CodeBlock } from "../blocks/CodeBlock";
import { convertChatLinkMarkup, convertChatLinkMarkupToPlain } from "./chat-markup";
import { type AgentInspectStepWithRepeats, composeOutcomeSentence, foldRepeatedSteps, readDetachWait } from "./outcome-words";
import { ChatReadAlongLine } from "./chat-links";
import { RoundSummary } from "./RoundSummary";
import { isCountedRunStep, RoundRunLine } from "./RoundRunLine";
import { RoundSideFacts, RoundWorkspaceBlock, RoundWorkspaceSheet, scrollIntoViewSoon } from "./RoundWorkspaceBlock";
import { useIsNarrowScreen } from "./use-narrow-screen";
import { ChatDeliveryLine } from "./ChatDeliveryLine";
import { buildStepOutcomeMarks, StepOutcomeFacts, useOutcomeWords } from "./StepOutcomeParts";
import { AdminConversationTranscriptMessage as ConversationTranscriptMessage, AdminConversationTranscriptScope as ConversationTranscriptScope } from "./lazy-transcript";
import { InspectOwnerMessage } from "./inspect-transcript-parts";
import { ReadOnlyTurnActivity } from "./ReadOnlyTurnActivity";
import type { ConversationTraceMessage } from "../../contract/conversation-trace";
import { Disclosure } from "../blocks/Disclosure";
import { mapAgentInspectMessageText, mapAgentInspectTrace } from "./agent-inspect-mappers";
import type { AgentInspectCompactionNode, AgentInspectStep, AgentInspectTrace, AgentInspectTraceArg, AgentInspectTurn } from "./agent-inspect-types";
import {
  type AgentInspectDebugSwitches,
  applyAgentInspectDebugSwitches,
  applyAgentInspectDebugSwitchesToTotals,
} from "./debug-switches";
import { readAgentInspectModelLabel } from "./header-facts";
import { formatAgentInspectCount } from "./inspect-format";
import { AgentTraceFrame, InspectActionButton, LiveDot } from "./inspect-parts";
import { type AgentInspectSubjectFilter, useAgentInspectScope } from "./inspect-scope";
import { formatJsonForReading, withInspectStepLine } from "./step-descriptions";
import {
  AGENT_INSPECT_TURN_PAGE_SIZE,
  type AgentInspectTurnPage,
  type AgentInspectTurnWindow,
  findAgentInspectStep,
  followUpPositionOfAgentInspectTrace,
  mergeAgentInspectTraces,
  previousAgentInspectTurnWindow,
} from "./turn-paging";
import { readAgentInspectTurnAnswers, splitAgentInspectTurnAtInterimTexts, splitAgentInspectWidgetFences } from "./turn-segments";
import { buildTurnTimeline, type TurnTimelineSegmentKind } from "./turn-timeline";

const OUTCOME_CONTEXT = "agent-turn-outcome";

/** How a turn ended, in words; `answered` is the usual end and gets no mark, a stop by the owner a quiet one of its own. */
const OUTCOME_LABELS: Readonly<Record<string, { label: string; tone: "neutral" | "warning" | "danger" }>> = {
  gaveUp: { label: m("gave up", { context: "agent-turn-outcome" }), tone: "warning" },
  failed: { label: m("failed", { context: "agent-turn-outcome" }), tone: "danger" },
  cancelled: { label: m("cancelled", { context: "agent-turn-outcome" }), tone: "neutral" },
  expired: { label: m("expired", { context: "agent-turn-outcome" }), tone: "warning" },
  waitingForSubAgents: { label: m("waits for sub-agents", { context: "agent-turn-outcome" }), tone: "warning" },
};

const TIMELINE_SEGMENT_CLASS_NAMES: Readonly<Record<TurnTimelineSegmentKind, string>> = {
  modelCall: "bg-info/45",
  toolCall: "bg-brand",
  subAgent: "bg-success/50",
  failed: "bg-destructive/70",
};

/** Whether the admin view adds facts or actions of its own to the open row of a step, beside the link to its detail. */
const hasStepExtras = (step: AgentInspectStep, isDebug: boolean, canDrive: boolean): boolean => {
  if (step.kind === "MODEL_CALL") return step.messageId !== null;
  if (step.outcome || readDetachWait(step)?.exceeds) return true;
  if (step.kind === "SIGNAL") return Boolean(step.signalText) || Boolean(step.signalSource);
  if (step.kind === "DECISION") return Boolean(step.eventKind) || Boolean(step.eventPayloadExcerpt);
  if (step.kind === "COMPACTION") return step.compactionNode !== null;
  if (step.kind === "WIDGET") return isDebug && step.widget !== null;
  if (step.kind !== "TOOL_CALL" && step.kind !== "SKILL_LOAD" && step.kind !== "TASK_PLAN") return false;
  if (!isDebug) return false;
  return (
    step.isResultCut ||
    step.executionCostInUsd !== null ||
    step.isRefused ||
    step.wasRemovedForSecurity ||
    step.isCallToolWithoutToolName ||
    (canDrive && step.messageIndex !== null) ||
    (canDrive && step.effect === "READ" && step.messageId !== null)
  );
};

/** The whole stored result of a tool call, read when the admin asks for it. */
const FullToolCallResult = ({ messageId }: { messageId: number }) => {
  const { t } = useTranslate();
  const { api, conversationId } = useAgentInspectScope();
  const query = api.useToolCallResultQuery({ conversationId, messageId });
  if (query.isError) {
    return <p className="text-xs text-destructive">{normalizeDddError(query.error, t("The result could not be loaded.")).message}</p>;
  }
  if (query.data === undefined) return <Skeleton className="h-24 w-full" />;
  return (
    <CodeBlock
      code={query.data.result ?? ""}
      caption={t("Whole result, %count% characters", { replacements: { count: formatUiNumber(query.data.resultChars ?? 0) } })}
      aria-label={t("Whole result of the tool call")}
    />
  );
};

/** A compaction node in one line, its summary behind a fold. */
export const CompactionNodeLine = ({ node, className }: { node: AgentInspectCompactionNode; className?: string }) => {
  const { t } = useTranslate();
  const { locale, describeModelName } = useAgentInspectScope();
  const facts = [
    node.coveredFromMessageIndex != null && node.coveredToMessageIndex != null
      ? t("messages %from%–%to%", { replacements: { from: node.coveredFromMessageIndex, to: node.coveredToMessageIndex } })
      : null,
    node.coveredTokens != null && node.summaryTokens != null
      ? t("%before% → %after% tokens", {
          replacements: { before: formatAgentInspectCount(node.coveredTokens, locale), after: formatAgentInspectCount(node.summaryTokens, locale) },
        })
      : null,
    node.level != null && node.level > 0 ? t("level %level%, over older summaries", { replacements: { level: node.level } }) : null,
    (node.modelName ? describeModelName?.(node.modelName) : null) || describeTraceModelName(node.modelName),
  ].filter((fact): fact is string => fact !== null);
  return (
    <div className={cn("rounded-xl bg-muted px-3 py-2 text-xs text-foreground", className)} data-slot="agent-compaction-node">
      <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
        <Archive className="size-3.5 shrink-0 text-muted-foreground" aria-hidden />
        <span className="font-semibold">{t("Compaction", { context: "agent-step-kind" })}</span>
        <span className="text-muted-foreground">{facts.join(" · ")}</span>
      </div>
      {node.summaryText ? (
        <Disclosure size="sm" title={t("Summary")} meta={node.isSummaryCut ? <Tag size="sm">{t("shortened", { context: "agent-inspect" })}</Tag> : undefined} className="mt-1">
          <p className="max-h-80 overflow-auto whitespace-pre-wrap break-words pt-1 text-xs leading-5">{node.summaryText}</p>
        </Disclosure>
      ) : null}
    </div>
  );
};

/** Why the loop refused a control call, in words (a `REFUSED` step: quiet, no failure). */
const REFUSAL_REASON_LABELS: Readonly<Record<string, string>> = {
  turnAnswersOwner: m("not run: this turn owes the owner an answer first", { context: "agent-step-refusal" }),
  ownerWroteDuringTurn: m("not run: the owner wrote during the turn", { context: "agent-step-refusal" }),
  noSubAgentRunning: m("not run: no sub-agent was running", { context: "agent-step-refusal" }),
  other: m("not run: the loop refused the call by design", { context: "agent-step-refusal" }),
};

/** What the admin view adds to the open detail of a step: its facts and the actions on it. */
export const InspectStepExtras = ({
  step,
  showsDetailLink = true,
  showsModelCallFacts = true,
  showsOutcome = true,
  showsWait = true,
}: {
  step: AgentInspectStep;
  /** The wait against the detach window in the outcome's facts; off where the run's line under the step shows it. */
  showsWait?: boolean;
  /** The button that opens the step's detail (off inside that detail and for the steps of a sub-agent). */
  showsDetailLink?: boolean;
  /** The line of a model call's technical facts (off where they stand as a grid already). */
  showsModelCallFacts?: boolean;
  /** The facts of the call's outcome (order, result, hints, wait); off where the detail shows them in sections. */
  showsOutcome?: boolean;
}) => {
  const { t } = useTranslate();
  const { isDebug, actions, openModelContext, openStepDetail, canReadModelContext, formatCost, locale } = useAgentInspectScope();
  const [showsFullResult, setShowsFullResult] = useState(false);
  const facts: string[] = [];
  if (step.modelCallFacts && showsModelCallFacts) {
    const { wireApi, forceToolChoice, providerCallMs, loopOverheadMs, cacheWriteTokens, hasStoredPayload } = step.modelCallFacts;
    const format = createTraceFormat(locale);
    if (wireApi) facts.push(t("wire API %name%", { replacements: { name: wireApi } }));
    if (forceToolChoice) facts.push(t("tool choice %choice%", { replacements: { choice: forceToolChoice } }));
    if (providerCallMs !== null) facts.push(t("provider %duration%", { replacements: { duration: format.duration(providerCallMs) } }));
    if (loopOverheadMs !== null) facts.push(t("loop %duration%", { replacements: { duration: format.duration(loopOverheadMs) } }));
    if (cacheWriteTokens !== null && cacheWriteTokens > 0) {
      facts.push(t("%count% tokens written to the cache", { replacements: { count: formatAgentInspectCount(cacheWriteTokens, locale) } }));
    }
    facts.push(hasStoredPayload ? t("payload stored as sent") : t("payload can only be rebuilt"));
  }
  if (step.executionCostInUsd !== null) facts.push(t("execution booked %cost%", { replacements: { cost: formatCost(step.executionCostInUsd) } }));
  if ((step.status ?? "").toUpperCase() === "REFUSED") {
    const reason = step.refusalReason ?? "other";
    facts.push(t(REFUSAL_REASON_LABELS[Object.hasOwn(REFUSAL_REASON_LABELS, reason) ? reason : "other"], { context: "agent-step-refusal" }));
    if (isDebug && step.storedStatus) facts.push(t("stored as %status%", { replacements: { status: step.storedStatus } }));
  }
  if (step.wasRefusedByGate) facts.push(t("refused by a gate before it ran"));
  if (step.wasRefusedAsDuplicate) facts.push(t("refused as an identical repeat"));
  if (step.wasRefusedAsFinal) facts.push(t("refused for good: the same arguments are refused again"));
  if (step.isCallToolWithoutToolName) facts.push(t("call_tool named no tool"));
  if (step.wasRemovedForSecurity) facts.push(t("result removed: it carried instructions aimed at the assistant"));
  if (step.signalSource) facts.push(t("source %source%", { replacements: { source: step.signalSource } }));
  if (step.kind === "DECISION" && step.decision === null) {
    for (const fact of [step.eventKind, step.eventSite, step.eventSubject]) if (fact) facts.push(fact);
  }
  if (step.widget?.emittedBy) facts.push(t("written by %author%", { replacements: { author: step.widget.emittedBy } }));
  if (step.widget && !step.widget.isValid) facts.push(t("not a readable widget"));

  const messageId = step.messageId;
  const messageIndex = step.messageIndex;
  const isReplayable = isDebug && actions !== null && step.effect === "READ" && messageId !== null && step.kind === "TOOL_CALL";
  return (
    <div className="flex flex-col gap-2 pt-1 font-sans" data-slot="agent-inspect-step-extras">
      {showsOutcome ? <StepOutcomeFacts step={step} showsWait={showsWait} /> : null}
      {facts.length > 0 ? <p className="text-xs text-muted-foreground">{facts.join(" · ")}</p> : null}
      {step.signalText ? <p className="whitespace-pre-wrap break-words rounded-lg bg-muted px-3 py-2 text-xs leading-5">{step.signalText}</p> : null}
      {step.eventPayloadExcerpt && step.decision === null ? <CodeBlock code={step.eventPayloadExcerpt} language="json" aria-label={t("Payload of the decision")} /> : null}
      {step.compactionNode ? <CompactionNodeLine node={step.compactionNode} /> : null}
      {isDebug && step.widget?.payloadJson ? <CodeBlock code={step.widget.payloadJson} language="json" aria-label={t("Fields of the widget")} /> : null}
      {showsFullResult && messageId !== null ? <FullToolCallResult messageId={messageId} /> : null}
      <div className="flex flex-wrap items-center gap-1.5">
        {showsDetailLink ? (
          <InspectActionButton icon={<PanelRightOpen aria-hidden />} onClick={() => openStepDetail(step.stepId)} testId="agent-inspect-open-step">
            {t("Step details")}
          </InspectActionButton>
        ) : null}
        {step.kind === "MODEL_CALL" && messageId !== null && canReadModelContext ? (
          <>
            <InspectActionButton icon={<Eye aria-hidden />} onClick={() => openModelContext(messageId, "composition")} testId="agent-inspect-open-context">
              {t("What the model saw")}
            </InspectActionButton>
            {isDebug ? (
              <InspectActionButton icon={<FileJson aria-hidden />} onClick={() => openModelContext(messageId, "payload")} testId="agent-inspect-open-payload">
                {t("Sent payload")}
              </InspectActionButton>
            ) : null}
          </>
        ) : null}
        {isDebug && step.isResultCut && messageId !== null && !showsFullResult ? (
          <InspectActionButton icon={<ScrollText aria-hidden />} onClick={() => setShowsFullResult(true)} testId="agent-inspect-load-result">
            {t("Load the whole result (%count% characters)", { replacements: { count: formatUiNumber(step.resultChars ?? 0) } })}
          </InspectActionButton>
        ) : null}
        {isReplayable ? (
          <InspectActionButton
            icon={<Play aria-hidden />}
            onClick={() => actions.replayToolCall(step)}
            disabled={!actions.writesAllowed}
            title={actions.writesAllowed ? undefined : t("Writes are locked in this environment.")}
            testId="agent-inspect-replay"
          >
            {t("Run the tool again")}
          </InspectActionButton>
        ) : null}
        {isDebug && actions !== null && messageIndex !== null && !step.isTruncated ? (
          <InspectActionButton
            icon={<GitBranch aria-hidden />}
            onClick={() =>
              actions.openDrive({
                truncateFromIndex: messageIndex,
                truncateLabel: step.toolName ?? step.modelLabel ?? describeTraceModelName(step.modelCall?.modelName) ?? t("message %index%", { replacements: { index: messageIndex } }),
              })
            }
            disabled={!actions.writesAllowed}
            title={actions.writesAllowed ? undefined : t("Writes are locked in this environment.")}
            testId="agent-inspect-branch"
          >
            {t("Branch from here")}
          </InspectActionButton>
        ) : null}
      </div>
    </div>
  );
};

/**
 * The host bindings of a turn's steps: the scope's, the lazy trace of a sub-agent and the admin extras of a step. With
 * `opensStepDetails` every step opens, at least to the link to its detail (the steps of the conversation itself); a
 * sub-agent's steps, whose details live on its own page, open only where the admin view has something to add.
 */
const useStepHostBindings = (opensStepDetails: boolean, isRoundRunning = false): TraceHostBindings => {
  const { host, isDebug, actions } = useAgentInspectScope();
  const { t } = useTranslate();
  const words = useOutcomeWords();
  return useMemo(
    (): TraceHostBindings => ({
      ...host,
      renderStepMeta: (step: TraceStep) =>
        buildStepOutcomeMarks(step as AgentInspectStepWithRepeats, words, {
          job: (id) => t("Job #%number%", { context: "agent-step-outcome", replacements: { number: id } }),
          overWindow: t("Held the round longer than its detach window", { context: "agent-step-outcome" }),
        }),
      renderChildTrace: (childConversationId) => <ChildConversationTrace conversationId={childConversationId} />,
      renderStepExtras: (step: TraceStep) => {
        const inspectStep = step as AgentInspectStep;
        // the run's line under the step shows the wait: the open step does not repeat it
        if (opensStepDetails) return <InspectStepExtras step={inspectStep} showsWait={!isCountedRunStep(inspectStep)} />;
        return hasStepExtras(inspectStep, isDebug, actions !== null) ? <InspectStepExtras step={inspectStep} showsDetailLink={false} /> : null;
      },
      // a counted run keeps its line at its step, open or closed (the steps of the conversation itself)
      renderStepFooter: opensStepDetails
        ? (step: TraceStep) => {
            const inspectStep = step as AgentInspectStep;
            return isCountedRunStep(inspectStep) ? <RoundRunLine step={inspectStep} isRoundRunning={isRoundRunning} /> : null;
          }
        : undefined,
    }),
    [host, isDebug, actions, opensStepDetails, isRoundRunning, t, words],
  );
};

/**
 * The steps of a turn with the lines the admin view words itself: a side decision, a signal, and a tool call by the
 * sentence of its outcome ("Seite example.com gespeichert · 2 Dateien · Logo nicht gefunden"), which
 * wins over a narrated line. Identical calls in a row fold into one row ("2×"); the focused step keeps its own.
 */
const useStepsWithLines = (steps: AgentInspectStep[], focusStepId: string | null = null): AgentInspectStepWithRepeats[] => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  return useMemo(
    () =>
      foldRepeatedSteps(
        steps.map((step) => {
          const withLine = withInspectStepLine(
            step,
            (text, context) => t(text, { context }),
            (text, replacements) => t(text, { replacements }),
          );
          return withLine.kind === "TOOL_CALL" && withLine.outcome ? { ...withLine, line: composeOutcomeSentence(withLine.outcome, words.translate, words.formatNumber) } : withLine;
        }),
        focusStepId,
      ),
    [steps, t, words, focusStepId],
  );
};

/**
 * The trace of a sub-agent's conversation, inside the open row of its delegate call: its turns as nested step groups
 * with their figures. It is mounted (and so read) only while the row is open.
 */
export const ChildConversationTrace = ({ conversationId, className }: { conversationId: number; className?: string }) => {
  const { t } = useTranslate();
  const { api, level, isDebug, formatCost, locale } = useAgentInspectScope();
  const stepHost = useStepHostBindings(false);
  const query = api.useTraceQuery({ conversationId, detailLevel: level, limit: 20 });
  const trace = useMemo(() => (query.data ? mapAgentInspectTrace(query.data) : null), [query.data]);
  const format = useMemo(() => createTraceFormat(locale), [locale]);
  if (query.isError) {
    return (
      <p className="font-sans text-xs text-destructive" data-testid="agent-child-trace-error">
        {normalizeDddError(query.error, t("The trace of the sub-agent could not be loaded.")).message}
      </p>
    );
  }
  if (trace === null) return <Skeleton className="h-16 w-full" />;
  if (trace.turns.length === 0) return <p className="font-sans text-xs text-muted-foreground">{t("The sub-agent has not taken a step yet.")}</p>;
  return (
    <div className={cn("flex flex-col gap-2 font-sans", className)} data-testid="agent-child-trace" data-conversation-id={conversationId}>
      {trace.hasOlderTurns ? (
        <p className="text-xs text-muted-foreground">{t("The newest %count% turns of the sub-agent; its conversation holds the earlier ones.", { replacements: { count: trace.turns.length } })}</p>
      ) : null}
      {trace.turns.map((turn) => (
        <div key={turn.turnNumber} className="flex flex-col gap-1">
          <div className="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
            <span className="font-semibold text-foreground">{t("Turn %number%", { replacements: { number: turn.turnNumber } })}</span>
            {turn.isRunning ? <LiveDot label={t("A turn runs right now")} /> : null}
            {turn.totals.durationMs !== null && !turn.isRunning ? <span>{format.duration(turn.totals.durationMs)}</span> : null}
            {isDebug && turn.totals.costInUsd !== null ? <span>{formatCost(turn.totals.costInUsd)}</span> : null}
            {isDebug && turn.totals.inputTokens !== null ? (
              <span>
                {t("%count% tokens in total", {
                  replacements: { count: formatAgentInspectCount((turn.totals.inputTokens ?? 0) + (turn.totals.outputTokens ?? 0), locale) },
                })}
              </span>
            ) : null}
          </div>
          <ToolStepGroup
            steps={turn.steps}
            viewMode={isDebug ? "verbose" : "normal"}
            durationMs={turn.totals.durationMs}
            isRunning={turn.isRunning}
            defaultOpen
            host={stepHost}
            isCompact
          />
        </div>
      ))}
    </div>
  );
};

interface MessageRowProps {
  /** Who wrote the message. */
  author: string;
  isAgent?: boolean;
  /** Right of the author: a mark, an action. */
  aside?: ReactNode;
  children: ReactNode;
}

/** One message of a turn: the author in a narrow column, the text beside it. */
const MessageRow = ({ author, isAgent = false, aside, children }: MessageRowProps) => (
  <div className="grid grid-cols-1 gap-x-3 gap-y-1 sm:grid-cols-[132px_minmax(0,1fr)]" data-slot="agent-inspect-message" data-author={isAgent ? "agent" : "other"}>
    <div className="flex min-w-0 flex-wrap items-start gap-x-2 gap-y-1 pt-0.5 sm:flex-col sm:flex-nowrap sm:gap-1">
      <span className={cn("max-w-full min-w-0 truncate text-xs font-bold", isAgent ? "text-brand-emphasis" : "text-muted-foreground")} title={author}>
        {author}
      </span>
      {aside}
    </div>
    <div className="min-w-0 text-sm leading-6">{children}</div>
  </div>
);

interface MessageTextProps {
  /** The stored message the text belongs to; without it a cut text cannot be read whole. */
  messageId: number | null;
  /** The text as the trace carries it: whole, or its start when `isCut`. */
  text: string;
  /** Characters of the whole text. */
  textChars: number | null;
  isCut: boolean;
  /** Draws the text as markdown (a text of the assistant); a message of the owner stays plain. */
  asMarkdown: boolean;
}

/**
 * The text of one message of a turn. A text the trace cut shows its start with "Show the whole text", which reads the
 * whole text through the per-message read; a failed read keeps the start and says so.
 */
const MessageText = ({ messageId, text, textChars, isCut, asMarkdown }: MessageTextProps) => {
  const { t } = useTranslate();
  const { api, conversationId } = useAgentInspectScope();
  const [showsWholeText, setShowsWholeText] = useState(false);
  const wholeTextQuery = api.useMessageTextQuery({ conversationId, messageId: messageId ?? 0 }, { skip: !showsWholeText || messageId === null });
  const wholeMessage = useMemo(() => (wholeTextQuery.data ? mapAgentInspectMessageText(wholeTextQuery.data) : null), [wholeTextQuery.data]);
  // An answer renders as the chat renders it: markdown and its widgets, read-only (the transcript's renderer).
  // a chat channel's link markup (`<url|text>`, `<@U…>`) reads as links and names; the stored text stays as it is
  const storedText = wholeMessage?.text || text;
  const shownText = asMarkdown ? convertChatLinkMarkup(storedText) : convertChatLinkMarkupToPlain(storedText);
  const isStillCut = isCut && (wholeMessage === null || wholeMessage.isTextCut);
  return (
    <div className="min-w-0" data-slot="agent-inspect-message-text" data-cut={isStillCut ? "true" : undefined}>
      {asMarkdown ? (
        <ConversationTranscriptMessage role="ASSISTANT" text={shownText} messageId={messageId} />
      ) : (
        <p className="whitespace-pre-wrap break-words">{shownText}</p>
      )}
      {isStillCut ? (
        <div className="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
          <Tag size="sm">{t("shortened", { context: "agent-inspect" })}</Tag>
          {messageId !== null && !showsWholeText ? (
            <InspectActionButton icon={<ScrollText aria-hidden />} onClick={() => setShowsWholeText(true)} testId="agent-inspect-load-message-text">
              {textChars !== null && textChars > 0
                ? t("Show the whole text (%count% characters)", { replacements: { count: formatUiNumber(textChars) } })
                : t("Show the whole text")}
            </InspectActionButton>
          ) : null}
          {showsWholeText && wholeTextQuery.isError ? (
            <span className="text-destructive">{normalizeDddError(wholeTextQuery.error, t("The whole text could not be loaded.")).message}</span>
          ) : showsWholeText && wholeMessage === null ? (
            <Skeleton className="h-4 w-32" />
          ) : null}
        </div>
      ) : null}
    </div>
  );
};

/**
 * A row of the agent that shows a widget a tool wrote (a gallery, an approval card) and that is no answer of the turn:
 * read whole through the message text route and rendered as the chat renders it, read-only.
 */
const WidgetRowMessage = ({ messageId }: { messageId: number }) => {
  const { api, conversationId } = useAgentInspectScope();
  const textQuery = api.useMessageTextQuery({ conversationId, messageId });
  const message = useMemo(() => (textQuery.data ? mapAgentInspectMessageText(textQuery.data) : null), [textQuery.data]);
  if (message === null || message.text === "") return textQuery.isLoading ? <Skeleton className="h-16 w-full" /> : null;
  return (
    <div className="flex min-w-0 flex-col gap-1" data-slot="agent-inspect-widget-row" data-message-id={messageId}>
      <ConversationTranscriptMessage role="ASSISTANT" text={message.text} messageId={messageId} />
    </div>
  );
};

interface InspectAnswerProps {
  messageId: number | null;
  text: string;
  textChars: number | null;
  isCut: boolean;
  /** Above the answer: who wrote it when it was the platform, an interim mark, the context of its model call. */
  meta?: ReactNode;
  /** Under the answer: whether it reached its chat channel. */
  footer?: ReactNode;
  children?: ReactNode;
}

/** An answer of the agent as the chat shows it (markdown and widgets, read-only), its marks above it. */
const InspectAnswer = ({ messageId, text, textChars, isCut, meta, footer, children }: InspectAnswerProps) => (
  <div className="flex min-w-0 flex-col gap-1" data-slot="agent-inspect-answer" data-message-id={messageId ?? undefined}>
    {meta ? <div className="flex flex-wrap items-center gap-2">{meta}</div> : null}
    <MessageText messageId={messageId} text={text} textChars={textChars} isCut={isCut} asMarkdown />
    {children}
    {footer}
  </div>
);

interface TurnCardProps {
  turn: AgentInspectTurn;
  viewMode: TraceViewMode;
  /** The switches of the debug bar; null while Debug is off (nothing is left out). */
  debugSwitches: AgentInspectDebugSwitches | null;
  /** The skills loaded at the turn's newest model call (carried from an earlier call when the set did not change). */
  loadedSkills: TraceLoadedSkill[] | null;
  ownerLabel: string;
  /** The turn a link named: it is marked and scrolled into view once. */
  isFocused: boolean;
  /** The step a link named: it stays whatever the switches say. */
  focusStepId: string | null;
  /** The newest turn of the conversation: it shows what a running turn does and the open background jobs, live. */
  isNewest?: boolean;
  /** Grows with every refresh and change signal: the newest turn reads its step lines again. */
  liveVersion?: number;
}

/** The step lines of a queued message: who wrote it and where it was taken up. */
const QueuedMessageRow = ({ message, ownerLabel, turnNumber }: { message: ConversationTraceMessage; ownerLabel: string; turnNumber: number }) => {
  const { t } = useTranslate();
  const { agentDisplayName } = useAgentInspectScope();
  const handledInTurnNumber = message.handledInTurnNumber ?? null;
  return (
    <MessageRow
      author={ownerLabel}
      aside={
        <span className="inline-flex items-center gap-1 text-[11px] text-muted-foreground" data-testid="agent-inspect-queued-message">
          <Clock className="size-3" aria-hidden />
          {t("sent while %agentName% was working", { replacements: { agentName: agentDisplayName } })}
        </span>
      }
    >
      <MessageText messageId={message.messageId} text={message.text} textChars={message.textChars} isCut={message.isTextCut} asMarkdown={false} />
      <p className="mt-1 text-xs text-muted-foreground">
        {handledInTurnNumber === null
          ? t("Not taken up yet.")
          : handledInTurnNumber === turnNumber
            ? t("Taken up in this turn.")
            : t("Taken up in turn %number%.", { replacements: { number: handledInTurnNumber } })}
      </p>
    </MessageRow>
  );
};

/** A widget under an answer as the admin view lists it. */
interface AnswerWidget {
  key: string;
  type: string | null;
  title: string | null;
  summary: string | null;
  isValid: boolean;
  /** The fields as JSON: at the debug level only. */
  payloadJson: string | null;
  isPayloadCut: boolean;
}

/**
 * The widgets of an answer: the trace's widgets of the message (title, type, the fields at the debug level), else the
 * blocks its text carries (their fields at the debug level too), else the types the trace names.
 */
const readAnswerWidgets = (answer: AgentInspectTurn["answerMessages"][number], isDebug: boolean): AnswerWidget[] => {
  const traceWidgets = answer.widgets ?? [];
  if (traceWidgets.length > 0) {
    return traceWidgets.map((widget, position) => ({
      key: widget.stepId ?? `${widget.type ?? "widget"}-${position}`,
      type: widget.type,
      title: widget.title,
      summary: widget.summary,
      isValid: widget.isValid,
      payloadJson: isDebug && widget.payloadJson ? formatJsonForReading(widget.payloadJson) : null,
      isPayloadCut: widget.isPayloadCut,
    }));
  }
  const fences = splitAgentInspectWidgetFences(answer.text).fences;
  if (fences.length > 0) {
    return fences.map((fence, position) => ({
      key: `fence-${position}`,
      type: fence.type,
      title: fence.title,
      summary: null,
      isValid: fence.type !== null,
      payloadJson: isDebug ? formatJsonForReading(fence.json) : null,
      isPayloadCut: answer.isTextCut,
    }));
  }
  return answer.widgetTypes.map((widgetType, position) => ({
    key: `type-${position}`,
    type: widgetType,
    title: null,
    summary: null,
    isValid: true,
    payloadJson: null,
    isPayloadCut: false,
  }));
};

/** The widgets under an answer: each with its title and type, the fields behind a fold at the debug level. */
const AnswerWidgets = ({ widgets }: { widgets: readonly AnswerWidget[] }) => {
  const { t } = useTranslate();
  if (widgets.length === 0) return null;
  return (
    <div className="mt-2 flex flex-col gap-1.5" data-testid="agent-inspect-answer-widgets">
      {widgets.map((widget) => (
        <div key={widget.key} className="rounded-xl bg-muted/60 px-3 py-2 text-xs">
          <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
            <LayoutPanelTop className="size-3.5 shrink-0 text-muted-foreground" aria-hidden />
            <span className="font-semibold text-foreground">{widget.title || widget.type || t("Widget", { context: "agent-turn-answer" })}</span>
            {widget.title && widget.type ? <Tag size="sm">{widget.type}</Tag> : null}
            {!widget.isValid ? <StatusBadge tone="warning" label={t("not a readable widget")} /> : null}
            {widget.summary ? <span className="min-w-0 truncate text-muted-foreground">{widget.summary}</span> : null}
          </div>
          {widget.payloadJson ? (
            <Disclosure
              size="sm"
              title={t("Fields of the widget")}
              meta={widget.isPayloadCut ? <Tag size="sm">{t("shortened", { context: "agent-inspect" })}</Tag> : undefined}
              className="mt-1"
            >
              <CodeBlock code={widget.payloadJson} language="json" aria-label={t("Fields of the widget")} />
            </Disclosure>
          ) : null}
        </div>
      ))}
    </div>
  );
};

const TurnCard = ({ turn, viewMode, debugSwitches, loadedSkills, ownerLabel, isFocused, focusStepId, isNewest = false, liveVersion = 0 }: TurnCardProps) => {
  const { t } = useTranslate();
  const { isDebug, locale, formatCost, frameAttributes, agentDisplayName, actions, openModelContext, openStepDetail, openEvalCase, canReadModelContext, linkComponent, transcriptClient, conversationId, isRoundOnly = false } =
    useAgentInspectScope();
  const stepHost = useStepHostBindings(true, turn.isRunning);
  const steps = useStepsWithLines(turn.steps, focusStepId);
  const isPhone = useIsNarrowScreen();
  // the steps blocks of the round: "Show the steps" opens them all; a reader's own fold wins afterwards
  const [openSegments, setOpenSegments] = useState<Readonly<Record<string, boolean>>>({});
  const stepsRef = useRef<HTMLDivElement>(null);
  const workspaceBlockRef = useRef<HTMLDivElement>(null);
  const [isWorkspaceSheetOpen, setIsWorkspaceSheetOpen] = useState(false);
  // the files of each step by the one count of the conversation (each file once, at its first step)
  const fileCountByStepId = useMemo(() => {
    const counts = new Map<string, number>();
    for (const step of turn.steps) if (step.stepId && step.fileCount != null) counts.set(step.stepId, step.fileCount);
    return counts;
  }, [turn.steps]);
  const hasStepFileCounts = fileCountByStepId.size > 0 || turn.steps.some((step) => step.fileCount != null);
  const format = useMemo(() => createTraceFormat(locale), [locale]);
  // With Debug on, the switches of the debug bar choose what the turn shows; without it nothing is left out.
  const shows = (name: keyof AgentInspectDebugSwitches): boolean => debugSwitches === null || debugSwitches[name];
  const totals = useMemo(() => (debugSwitches === null ? turn.totals : applyAgentInspectDebugSwitchesToTotals(turn.totals, debugSwitches)), [debugSwitches, turn.totals]);
  const cardRef = useRef<HTMLDivElement>(null);
  // a finished round folds as a whole to its summary line; the running one and a jump target stay open
  const [isCollapsed, setIsCollapsed] = useState(false);
  const isShownCollapsed = isCollapsed && !turn.isRunning && !isFocused;
  useEffect(() => {
    if (isFocused) {
      setIsCollapsed(false);
      cardRef.current?.scrollIntoView({ block: "start", behavior: "smooth" });
    }
  }, [isFocused]);
  const startedAt = readTraceMoment(turn.startedAt);
  // The owner's stop has its own quiet mark; a turn of an older server names it only as its outcome.
  const isStoppedByOwner = turn.isStoppedByOwner || turn.totals.outcome === "stoppedByOwner";
  const outcome = !isStoppedByOwner && turn.totals.outcome !== null && Object.hasOwn(OUTCOME_LABELS, turn.totals.outcome) ? OUTCOME_LABELS[turn.totals.outcome] : null;
  const showsTimes = debugSwitches === null || debugSwitches.times;
  const timeline = useMemo(() => (isDebug && showsTimes ? buildTurnTimeline(turn) : null), [isDebug, showsTimes, turn]);
  const compactionSteps = shows("compaction") ? turn.steps.filter((step) => step.kind === "COMPACTION" && step.compactionNode !== null) : [];
  const contextMessageId = [...turn.steps].reverse().find((step) => step.kind === "MODEL_CALL" && step.messageId !== null)?.messageId ?? turn.answerMessageIds[turn.answerMessageIds.length - 1] ?? null;
  // The turn is cut at its interim texts first, so a text stays where it was written when its model call is hidden.
  const segments = useMemo(
    () =>
      splitAgentInspectTurnAtInterimTexts(steps).map((segment) =>
        debugSwitches === null ? segment : { ...segment, steps: applyAgentInspectDebugSwitches(segment.steps, debugSwitches, focusStepId) },
      ),
    [steps, debugSwitches, focusStepId],
  );
  const answers = useMemo(() => readAgentInspectTurnAnswers(turn), [turn]);
  // An answer the trace names by id only (a read of a server that sends no texts) keeps its place as a note.
  // the rows of the turn that show a tool's widget (written by the tool, no answer text of their own)
  const widgetRowIds = useMemo(() => {
    const answerIds = new Set(answers.map((answer) => answer.messageId));
    const ids: number[] = [];
    for (const step of turn.steps) {
      const messageId = step.kind === "WIDGET" ? step.messageId : null;
      if (messageId !== null && !answerIds.has(messageId) && !turn.answerMessageIds.includes(messageId) && !ids.includes(messageId)) ids.push(messageId);
    }
    return ids;
  }, [answers, turn]);
  // whether a text of the assistant reached its chat channel: the answers carry it, an interim text is found by its id
  const chatDeliveryOf = (messageId: number | null): ReactNode => {
    const delivery = messageId === null ? null : (turn.answerMessages.find((message) => message.messageId === messageId)?.chatDelivery ?? null);
    return delivery ? <ChatDeliveryLine delivery={delivery} /> : null;
  };
  const answerIdsWithoutText = turn.answerMessageIds.filter((messageId) => !turn.answerMessages.some((message) => message.messageId === messageId));

  const author =
    turn.initiatorAuthor === "SIGNAL"
      ? t("Signal", { context: "agent-turn-author" })
      : turn.initiatorAuthor === "ORCHESTRATOR"
        ? t("Parent agent", { context: "agent-turn-author" })
        : turn.initiatorAuthor === "PLATFORM"
          ? t("Platform", { context: "agent-turn-author" })
          : ownerLabel;
  const initiatorMessage = turn.initiatorMessage;
  const initiatorSignalSource = turn.initiatorSignalSource ?? initiatorMessage?.signalSource ?? null;
  const counts = [
    turn.modelCallCount > 0 ? t("{count, plural, one {# model call} other {# model calls}}", { count: turn.modelCallCount }) : null,
    turn.toolCallCount > 0 ? t("{count, plural, one {# tool call} other {# tool calls}}", { count: turn.toolCallCount }) : null,
    turn.subAgentCount > 0 ? t("{count, plural, one {# sub-agent} other {# sub-agents}}", { count: turn.subAgentCount }) : null,
  ].filter((count): count is string => count !== null);
  const tokens = (totals.inputTokens ?? 0) + (totals.outputTokens ?? 0);
  const modelLabel = useMemo(() => readAgentInspectModelLabel(totals.modelName, [turn]), [totals.modelName, turn]);
  const queuedMessages = turn.queuedMessages ?? [];
  // Running the turn again: the same message, from the position where the turn started (a branch).
  const initiatorText = turn.initiatorMessage?.text ?? null;
  const canRunAgain =
    actions !== null && turn.initiatorMessageIndex !== null && !turn.isTruncated && turn.initiatorAuthor !== "SIGNAL" && initiatorText !== null && !turn.initiatorMessage?.isTextCut;

  const contextButtonOf = (messageId: number | null) =>
    canReadModelContext && messageId !== null ? (
      <button
        type="button"
        className="inline-flex items-center gap-1 text-[11px] font-semibold text-muted-foreground hover:text-foreground"
        onClick={() => openModelContext(messageId, "composition")}
        data-testid="agent-inspect-answer-context"
        title={t("What the model was sent when it wrote this message")}
      >
        <Eye className="size-3" aria-hidden />
        {t("Context", { context: "agent-inspect-action" })}
      </button>
    ) : null;

  // The admin's actions on the message that started the turn (debug): truncate, run again, save as evaluation case.
  const hasInitiatorActions = isDebug && ((actions !== null && turn.initiatorMessageIndex !== null && !turn.isTruncated) || (openEvalCase !== undefined && turn.turnMessageId !== null));
  const initiatorActions = hasInitiatorActions ? (
    <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
      {actions !== null && turn.initiatorMessageIndex !== null && !turn.isTruncated ? (
        <InspectActionButton
          icon={<GitBranch aria-hidden />}
          onClick={() => actions.truncateFrom(turn.initiatorMessageIndex as number, t("turn %number%", { replacements: { number: turn.turnNumber } }))}
          disabled={!actions.writesAllowed}
          title={actions.writesAllowed ? undefined : t("Writes are locked in this environment.")}
          testId="agent-inspect-truncate-turn"
        >
          {t("Truncate from this turn")}
        </InspectActionButton>
      ) : null}
      {canRunAgain && actions !== null ? (
        <InspectActionButton
          icon={<RotateCcw aria-hidden />}
          onClick={() =>
            actions.openDrive({
              truncateFromIndex: turn.initiatorMessageIndex as number,
              truncateLabel: t("turn %number%", { replacements: { number: turn.turnNumber } }),
              initialMessage: initiatorText ?? "",
            })
          }
          disabled={!actions.writesAllowed}
          title={
            actions.writesAllowed
              ? t("Truncates from this turn and sends its message again; the model and the run settings can be changed first.")
              : t("Writes are locked in this environment.")
          }
          testId="agent-inspect-retry-turn"
        >
          {t("Run this turn again")}
        </InspectActionButton>
      ) : null}
      {openEvalCase && turn.turnMessageId !== null ? (
        <InspectActionButton icon={<ClipboardCheck aria-hidden />} onClick={() => openEvalCase(turn.turnMessageId as number)} testId="agent-inspect-save-eval-case">
          {t("Save as evaluation case")}
        </InspectActionButton>
      ) : null}
    </div>
  ) : null;
  // The owner's (or an admin's) message is the chat's bubble; a signal, a parent agent or the platform keep their row.
  const isOwnerInitiator = turn.initiatorAuthor !== "SIGNAL" && turn.initiatorAuthor !== "ORCHESTRATOR" && turn.initiatorAuthor !== "PLATFORM";
  const firstStepId = turn.steps[0]?.stepId ?? null;
  // "Show the steps": opens every steps block of the round and scrolls to the first (not a step's drawer)
  const showSteps = () => {
    setOpenSegments(Object.fromEntries(segments.map((segment) => [segment.key, true])));
    scrollIntoViewSoon(stepsRef);
  };
  // the chips of the round ("73 files", "3 runs"): open the round at its workspace; a phone opens the sheet
  const openRoundWorkspace = () => {
    if (isPhone) {
      setIsWorkspaceSheetOpen(true);
      return;
    }
    setIsCollapsed(false);
    scrollIntoViewSoon(workspaceBlockRef);
  };

  return (
    <Card
      ref={cardRef}
      className={cn(
        "scroll-mt-24 gap-0 py-0",
        turn.isTruncated && "opacity-60",
        // the running round carries the outline of the live strip, so both read as one thing
        turn.isRunning && !isFocused && "shadow-[inset_0_0_0_2px_color-mix(in_oklab,var(--info)_55%,transparent)]",
        isFocused && "shadow-[inset_0_0_0_2px_var(--brand-emphasis)]",
      )}
      data-running={turn.isRunning ? "true" : undefined}
      data-testid="agent-inspect-turn"
      data-turn-number={turn.turnNumber}
      data-focused={isFocused ? "true" : undefined}
      data-collapsed={isShownCollapsed ? "true" : undefined}
    >
      <div className={cn("flex flex-col gap-1 px-4 py-3 sm:px-5", !isShownCollapsed && "border-b")} data-slot="agent-inspect-turn-head">
        <RoundSummary
          turn={turn}
          authorLabel={author}
          requestExcerpt={initiatorMessage?.text ? initiatorMessage.text.replace(/\s+/g, " ").slice(0, 160) : turn.initiatorTextExcerpt}
          collapse={turn.isRunning ? null : { isCollapsed: isShownCollapsed, onToggle: () => setIsCollapsed(!isShownCollapsed) }}
          onOpenWorkspace={openRoundWorkspace}
        />
        <RoundWorkspaceSheet
          turnNumber={turn.turnNumber}
          steps={turn.steps}
          isRunning={turn.isRunning}
          liveVersion={liveVersion}
          isOpen={isWorkspaceSheetOpen}
          onOpenChange={setIsWorkspaceSheetOpen}
        />
      {isShownCollapsed ? null : (
      <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs text-muted-foreground empty:hidden" data-slot="agent-inspect-turn-facts-line">
        {startedAt !== null && isDebug ? <span className="tabular-nums">{new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "medium" }).format(startedAt)}</span> : null}
        {isDebug && modelLabel ? (
          <span title={totals.modelName ?? undefined}>
            {modelLabel}
            {totals.effort ? ` · ${describeTraceEffort(totals.effort) ?? totals.effort}` : ""}
          </span>
        ) : null}
        {isDebug && counts.length > 0 ? <span>{counts.join(" · ")}</span> : null}
        {isStoppedByOwner ? (
          <span className="inline-flex items-center gap-1" data-testid="agent-inspect-turn-stopped">
            <CircleStop className="size-3.5" aria-hidden />
            {t("stopped by the owner")}
          </span>
        ) : null}
        {outcome && !turn.summary ? <StatusBadge tone={outcome.tone} label={t(outcome.label, { context: OUTCOME_CONTEXT })} /> : null}
        {turn.isTruncated ? <Tag size="sm">{t("truncated branch")}</Tag> : null}
        {isDebug ? (
          <span className="ml-auto flex items-center gap-2 font-semibold text-foreground tabular-nums">
            {!turn.summary && totals.durationMs !== null && !turn.isRunning ? <span>{format.duration(totals.durationMs)}</span> : null}
            {!turn.summary && totals.costInUsd !== null ? <span>{formatCost(totals.costInUsd)}</span> : null}
            {tokens > 0 ? <span>{t("%count% tokens", { replacements: { count: formatAgentInspectCount(tokens, locale) } })}</span> : null}
          </span>
        ) : null}
      </div>
      )}
      </div>
      {isShownCollapsed ? null : (
      <CardContent className={cn("grid grid-cols-1 gap-x-6 gap-y-3 px-4 py-4 sm:px-5", !isRoundOnly && "xl:grid-cols-[minmax(0,1fr)_13rem]")}>
        <div className="flex min-w-0 flex-col gap-3" data-slot="agent-inspect-turn-body">
          {timeline !== null && timeline.segments.length > 0 ? (
            <div className="relative h-3 overflow-hidden rounded-md bg-muted" role="group" aria-label={t("Where the time of the turn went")} data-slot="agent-turn-timeline">
              {timeline.segments.map((segment) => (
                <button
                  key={segment.key}
                  type="button"
                  className={cn("absolute inset-y-0.5 rounded-sm hover:brightness-90 focus-visible:outline-2 focus-visible:outline-ring", TIMELINE_SEGMENT_CLASS_NAMES[segment.kind])}
                  style={{ left: `${segment.leftPercent}%`, width: `${segment.widthPercent}%` }}
                  title={`${segment.label} · ${format.duration(segment.durationMs)}`}
                  aria-label={`${segment.label} · ${format.duration(segment.durationMs)}`}
                  onClick={() => openStepDetail(segment.stepId)}
                />
              ))}
            </div>
          ) : null}

          {isOwnerInitiator && initiatorMessage !== null && !initiatorMessage.isTextCut ? (
            <InspectOwnerMessage
              text={initiatorMessage.text}
              messageId={initiatorMessage.messageId ?? turn.turnMessageId}
              agentDisplayName={agentDisplayName}
              isDebug={isDebug}
              footer={initiatorActions !== null ? <div className="flex justify-end">{initiatorActions}</div> : undefined}
            />
          ) : turn.turnMessageId !== null || initiatorMessage !== null || turn.initiatorTextExcerpt ? (
            <MessageRow author={author} aside={turn.initiatorAuthor === "SIGNAL" && initiatorSignalSource ? <Tag size="sm">{initiatorSignalSource}</Tag> : undefined}>
              {turn.summary?.originText && !isDebug ? (
                // a request from a chat channel in its author's words; the wrapper the agent read stays behind Debug
                <p className="whitespace-pre-wrap break-words" data-testid="agent-inspect-origin-text">
                  {turn.summary.originText}
                </p>
              ) : initiatorMessage !== null ? (
                <MessageText
                  messageId={initiatorMessage.messageId ?? turn.turnMessageId}
                  text={initiatorMessage.text}
                  textChars={initiatorMessage.textChars}
                  isCut={initiatorMessage.isTextCut}
                  asMarkdown={false}
                />
              ) : (
                // A server that sends no texts: the start of the message, as the trace always carried it.
                <p className="whitespace-pre-wrap break-words">
                  {turn.initiatorTextExcerpt ?? ""}
                  {(turn.initiatorTextExcerpt ?? "").length >= 280 ? <span className="text-muted-foreground"> …</span> : null}
                </p>
              )}
              {initiatorActions}
            </MessageRow>
          ) : null}

          {segments.map((segment, position) => {
            const isLastSegment = position === segments.length - 1;
            const interimStep = segment.interimStep;
            // the files of this block: its steps' share of the one count (the blocks add up to the round's count)
            const segmentFileCount = hasStepFileCounts
              ? segment.steps.reduce(
                  (sum, step) =>
                    sum +
                    [step.stepId, ...((step as AgentInspectStepWithRepeats).repeatedStepIds ?? [])].reduce(
                      (stepSum, stepId) => stepSum + (stepId ? (fileCountByStepId.get(stepId) ?? 0) : 0),
                      0,
                    ),
                  0,
                )
              : isLastSegment
                ? turn.totals.fileCount
                : 0;
            const segmentCommandCount = isLastSegment ? turn.totals.commandCount : 0;
            return (
              <div key={segment.key} ref={position === 0 ? stepsRef : undefined} className="flex scroll-mt-24 flex-col gap-3" data-slot="agent-inspect-turn-segment">
                {interimStep !== null ? (
                  <InspectAnswer
                    messageId={interimStep.messageId}
                    text={interimStep.assistantText ?? ""}
                    textChars={interimStep.assistantTextChars}
                    isCut={interimStep.isAssistantTextCut}
                    footer={chatDeliveryOf(interimStep.messageId)}
                    meta={
                      <>
                        <span className="text-[11px] text-muted-foreground" title={t("The assistant wrote this text and went on with the steps below.")}>
                          {t("before the next steps", { context: "agent-turn-interim" })}
                        </span>
                        {contextButtonOf(interimStep.messageId)}
                      </>
                    }
                  />
                ) : null}
                <div>
                  {isLastSegment && compactionSteps.length > 0 && viewMode !== "verbose" ? (
                    <div className="mb-2 flex flex-col gap-1.5">
                      {compactionSteps.map((step) => (
                        <CompactionNodeLine key={step.key} node={step.compactionNode as AgentInspectCompactionNode} />
                      ))}
                    </div>
                  ) : null}
                  <AgentTraceFrame frameAttributes={frameAttributes} data-testid="agent-inspect-turn-steps">
                    <ToolStepGroup
                      steps={segment.steps}
                      viewMode={viewMode}
                      durationMs={isLastSegment ? totals.durationMs : null}
                      isRunning={isLastSegment && turn.isRunning}
                      host={stepHost}
                      isOpen={openSegments[segment.key]}
                      onOpenChange={(isOpen) => setOpenSegments((current) => ({ ...current, [segment.key]: isOpen }))}
                      summary={
                        segmentCommandCount > 0 || segmentFileCount > 0 ? (
                          <FileChangesSummary
                            commandCount={segmentCommandCount}
                            fileCount={segmentFileCount}
                            linesAdded={isLastSegment ? turn.totals.linesAdded : 0}
                            linesRemoved={isLastSegment ? turn.totals.linesRemoved : 0}
                          />
                        ) : undefined
                      }
                      metaLine={
                        isLastSegment ? (
                          <TurnMetaLine
                            {...totals}
                            modelLabel={modelLabel}
                            onOpenContext={contextMessageId !== null && canReadModelContext ? () => openModelContext(contextMessageId, "composition") : undefined}
                            formatCost={formatCost}
                            linkComponent={linkComponent}
                          />
                        ) : undefined
                      }
                    />
                    {isLastSegment && debugSwitches !== null && debugSwitches.skills && loadedSkills !== null && loadedSkills.length > 0 ? (
                      <LoadedSkillsDisclosure skills={loadedSkills} className="mt-2" />
                    ) : null}
                  </AgentTraceFrame>
                </div>
              </div>
            );
          })}

          {/* the round's workspace: its files with preview and scan state, what was not stored, the link into the tab */}
          {!turn.isTruncated ? (
            <div ref={workspaceBlockRef} className="scroll-mt-24">
              <RoundWorkspaceBlock turnNumber={turn.turnNumber} isRunning={turn.isRunning} liveVersion={liveVersion} steps={turn.steps} />
            </div>
          ) : null}
          {/* while the round runs the live strip says what it does; afterwards the jobs it left running show here */}
          {isNewest && !turn.isTruncated && !turn.isRunning ? (
            <ReadOnlyTurnActivity
              client={transcriptClient}
              conversationId={conversationId}
              runStatus={turn.isRunning ? "running" : "idle"}
              signalVersion={liveVersion}
              agentName={agentDisplayName}
              startedAt={turn.startedAt}
            />
          ) : null}
          {queuedMessages.map((message, position) => (
            <QueuedMessageRow key={message.messageId ?? `queued-${position}`} message={message} ownerLabel={ownerLabel} turnNumber={turn.turnNumber} />
          ))}
          {widgetRowIds.map((messageId) => (
            <WidgetRowMessage key={`widget-${messageId}`} messageId={messageId} />
          ))}
          {answers.map((answer, position) => (
            <InspectAnswer
              key={answer.messageId ?? `answer-${position}`}
              messageId={answer.messageId}
              text={answer.text}
              textChars={answer.textChars}
              isCut={answer.isTextCut}
              meta={
                answer.signalSource || answer.isInterim || (canReadModelContext && answer.messageId !== null) ? (
                  <>
                    {answer.signalSource ? (
                      <span className="text-[11px] text-muted-foreground" title={answer.signalSource}>
                        {t("written by the platform", { context: "agent-turn-answer" })}
                      </span>
                    ) : null}
                    {answer.isInterim ? <span className="text-[11px] text-muted-foreground">{t("before the next steps", { context: "agent-turn-interim" })}</span> : null}
                    {contextButtonOf(answer.messageId)}
                  </>
                ) : undefined
              }
            >
              {/* the widgets render in the message itself; with Debug on their raw fields follow */}
              {isDebug && shows("widgets") ? <AnswerWidgets widgets={readAnswerWidgets(answer, isDebug)} /> : null}
              {answer.chatDelivery ? <ChatDeliveryLine delivery={answer.chatDelivery} /> : null}
            </InspectAnswer>
          ))}
          {answerIdsWithoutText.map((messageId) => (
            <MessageRow key={messageId} author={agentDisplayName} isAgent aside={contextButtonOf(messageId)}>
              <p className="text-xs text-muted-foreground">{t("Message #%id%: its text is not part of the trace read.", { replacements: { id: messageId } })}</p>
            </MessageRow>
          ))}
        </div>
        {isRoundOnly ? null : (
        <aside className="flex flex-col gap-3 border-t pt-3 text-xs xl:border-t-0 xl:border-l xl:pt-0 xl:pl-5" aria-label={t("Facts of the turn")} data-slot="agent-inspect-turn-facts">
          <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
            {t("Round %number%", { context: "agent-round", replacements: { number: turn.turnNumber } })}
          </p>
          <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5">
            {modelLabel ? (
              <>
                <dt className="text-muted-foreground">{t("Model", { context: "agent-conversation-fact" })}</dt>
                <dd className="min-w-0 font-semibold break-words">
                  {modelLabel}
                  {totals.effort ? ` · ${describeTraceEffort(totals.effort) ?? totals.effort}` : ""}
                </dd>
              </>
            ) : null}
            {totals.durationMs !== null && !turn.isRunning ? (
              <>
                <dt className="text-muted-foreground">{t("Duration", { context: "agent-inspect-turn-facts" })}</dt>
                <dd className="font-semibold tabular-nums">{format.duration(totals.durationMs)}</dd>
              </>
            ) : null}
            {isDebug && totals.costInUsd !== null ? (
              <>
                <dt className="text-muted-foreground">{t("Cost", { context: "agent-inspect-turn-facts" })}</dt>
                <dd className="font-semibold tabular-nums">{formatCost(totals.costInUsd)}</dd>
              </>
            ) : null}
            {isDebug && tokens > 0 ? (
              <>
                <dt className="text-muted-foreground">{t("Tokens", { context: "agent-inspect-turn-facts" })}</dt>
                <dd className="font-semibold tabular-nums">{formatAgentInspectCount(tokens, locale)}</dd>
              </>
            ) : null}
            <dt className="text-muted-foreground">{t("Rights", { context: "agent-inspect-turn-facts" })}</dt>
            <dd className="min-w-0 font-semibold break-words">{ownerLabel}</dd>
          </dl>
          <div className="flex flex-col items-start gap-1.5">
            {firstStepId !== null ? (
              <button type="button" className="inline-flex items-center gap-1.5 font-semibold text-brand-emphasis hover:underline" onClick={showSteps} data-testid="agent-inspect-turn-open-steps">
                <ListTree className="size-3.5" aria-hidden />
                {t("Show the steps", { context: "agent-inspect-turn-facts" })}
              </button>
            ) : null}
            {contextMessageId !== null && canReadModelContext ? (
              <button type="button" className="inline-flex items-center gap-1.5 font-semibold text-brand-emphasis hover:underline" onClick={() => openModelContext(contextMessageId, "composition")}>
                <Eye className="size-3.5" aria-hidden />
                {t("Context of this turn", { context: "agent-inspect-turn-facts" })}
              </button>
            ) : null}
          </div>
          {!turn.isTruncated && !isPhone ? (
            <RoundSideFacts
              turnNumber={turn.turnNumber}
              steps={turn.steps}
              isRunning={turn.isRunning}
              liveVersion={liveVersion}
              requestCount={canReadModelContext ? (turn.summary?.requestCount ?? null) : null}
            />
          ) : null}
        </aside>
        )}
      </CardContent>
      )}
    </Card>
  );
};

/** The trace arguments of the record filter of the scope (`onlySubject`); none without one. */
const subjectFilterArgOf = (onlySubject: AgentInspectSubjectFilter | null): Pick<AgentInspectTraceArg, "onlySubjectEntityClass" | "onlySubjectEntityId"> =>
  onlySubject === null ? {} : { onlySubjectEntityClass: onlySubject.subjectEntityClass, onlySubjectEntityId: onlySubject.subjectEntityId };

interface OlderTurnsLoaderProps {
  window: AgentInspectTurnWindow;
  includeTruncated: boolean;
  onLoaded: (window: AgentInspectTurnWindow, page: AgentInspectTurnPage) => void;
}

/** Reads one page of older turns and hands it up with its paging facts; draws a placeholder while it loads. */
const OlderTurnsLoader = ({ window, includeTruncated, onLoaded }: OlderTurnsLoaderProps) => {
  const { t } = useTranslate();
  const { api, conversationId, level, onlySubject } = useAgentInspectScope();
  const query = api.useTraceQuery({ conversationId, detailLevel: level, fromTurnNumber: window.fromTurnNumber, limit: window.limit, includeTruncated, ...subjectFilterArgOf(onlySubject) });
  const { currentData } = query;
  // Handed up once per answer: an api that answers an equal object on every render (a static one) must not loop.
  const answerKey = useMemo(() => (currentData === undefined ? null : JSON.stringify(currentData)), [currentData]);
  const answer = useRef(currentData);
  answer.current = currentData;
  const { fromTurnNumber, limit } = window;
  useEffect(() => {
    if (answerKey === null || answer.current === undefined) return;
    const page = mapAgentInspectTrace(answer.current);
    onLoaded({ fromTurnNumber, limit }, { turns: page.turns, firstTurnNumber: page.firstTurnNumber, hasOlderTurns: page.hasOlderTurns });
  }, [answerKey, onLoaded, fromTurnNumber, limit]);
  if (query.isError) return <p className="text-xs text-destructive">{normalizeDddError(query.error, t("The earlier turns could not be loaded.")).message}</p>;
  return currentData === undefined ? <Skeleton className="h-24 w-full rounded-2xl" /> : null;
};

export interface ConversationTurnsProps {
  viewMode: TraceViewMode;
  /** The switches of the debug bar; null while Debug is off. */
  debugSwitches: AgentInspectDebugSwitches | null;
  /** Grows on every "Refresh" of the screen: the turns are read again. */
  refreshCount?: number;
  includeTruncated: boolean;
  /** How the owner of the conversation is named beside its messages. */
  ownerLabel: string;
  /** Refetches a running conversation's newest turn every n ms (0 = off). */
  livePollingIntervalMs: number;
  turnPageSize?: number;
  /** Told the merged trace whenever it changes (the model calls of the loaded turns, the run state). */
  onTraceChange?: (trace: AgentInspectTrace | null) => void;
  /**
   * The message a link named (the message that started a turn, or one of its answers): its turn is marked and
   * scrolled into view. While it is in none of the loaded turns, earlier pages are read (a few, then it stops).
   */
  focusMessageId?: number | null;
  /** The step a link named (`?step=`): while none of the loaded turns holds it, earlier pages are read like for a message. */
  focusStepId?: string | null;
  /** Told whether earlier pages are still being read to reach the linked message or step. */
  onFocusSearchChange?: (isSearching: boolean) => void;
  /** The round a link named (`?round=`): marked and scrolled into view; earlier pages are read like for a message. */
  focusTurnNumber?: number | null;
  /** Shows this round alone (the round block of the chat view); earlier pages are read until it is loaded. */
  onlyTurnNumber?: number | null;
}

/** How many earlier pages are read on their own to reach a linked message or step. */
const MAX_WINDOWS_TO_FOCUS = 5;

const isTurnOfMessage = (turn: AgentInspectTurn, messageId: number): boolean =>
  turn.turnMessageId === messageId ||
  turn.answerMessageIds.includes(messageId) ||
  turn.answerMessages.some((message) => message.messageId === messageId) ||
  turn.steps.some((step) => step.messageId === messageId);

/**
 * The conversation turn by turn: the message that started a turn, its steps in the chosen view mode with the texts
 * the assistant wrote between them, and the answers — all from the trace read itself. It reads the page of the newest
 * turns first and earlier pages on "Load earlier turns" (the trace says whether older turns exist); while a turn runs
 * it follows the conversation with the read of the turns after the newest row it has seen and lays them over the
 * loaded ones (the live tail).
 */
export const ConversationTurns = ({
  viewMode,
  debugSwitches,
  refreshCount = 0,
  includeTruncated,
  ownerLabel,
  livePollingIntervalMs,
  turnPageSize = AGENT_INSPECT_TURN_PAGE_SIZE,
  onTraceChange,
  focusMessageId = null,
  focusStepId = null,
  onFocusSearchChange,
  focusTurnNumber = null,
  onlyTurnNumber = null,
}: ConversationTurnsProps) => {
  const { t } = useTranslate();
  const { api, conversationId, level, isDebug, onlySubject, transcriptClient, agentSpaceId, frameAttributes, chatThread, buildChatConversationHref, linkComponent, locale } = useAgentInspectScope();
  const wantedTurnNumber = onlyTurnNumber ?? focusTurnNumber;
  const subjectFilterArg = useMemo(() => subjectFilterArgOf(onlySubject), [onlySubject]);
  const [olderWindows, setOlderWindows] = useState<AgentInspectTurnWindow[]>([]);
  // The pages of older turns by what was read (level, truncated rows, window): a page of another level never mixes in.
  const [olderPageByKey, setOlderPageByKey] = useState<Readonly<Record<string, AgentInspectTurnPage>>>({});
  const subjectKey = onlySubject ? `${onlySubject.subjectEntityClass}#${onlySubject.subjectEntityId}` : "";
  const pageKeyOf = useCallback(
    (window: AgentInspectTurnWindow) => `${level}:${includeTruncated}:${subjectKey}:${window.fromTurnNumber}:${window.limit}`,
    [level, includeTruncated, subjectKey],
  );

  const newestQuery = api.useTraceQuery({ conversationId, detailLevel: level, limit: turnPageSize, includeTruncated, ...subjectFilterArg });
  const newestTrace = useMemo(() => (newestQuery.data ? mapAgentInspectTrace(newestQuery.data) : null), [newestQuery.data]);
  // "Refresh" of the screen: the newest turns are read again (the older pages stay as read).
  const { refetch: refetchNewest } = newestQuery;
  useEffect(() => {
    if (refreshCount > 0) void refetchNewest();
  }, [refreshCount, refetchNewest]);
  const afterMessageIndex = newestTrace ? followUpPositionOfAgentInspectTrace(newestTrace) : null;
  // The follow-up read is asked for while a turn runs; its last answer says when the run has ended.
  const [isFollowing, setIsFollowing] = useState(false);
  const followUpQuery = api.useTraceQuery(
    { conversationId, detailLevel: level, afterMessageIndex: afterMessageIndex ?? 0, includeTruncated, ...subjectFilterArg },
    { skip: afterMessageIndex === null || !(newestTrace?.isRunLive === true || isFollowing), pollingInterval: isFollowing ? livePollingIntervalMs : 0 },
  );
  const followUpTrace = useMemo(() => (followUpQuery.currentData ? mapAgentInspectTrace(followUpQuery.currentData) : null), [followUpQuery.currentData]);
  // a refresh (or a live signal) reads the live tail again too, so a stale tail never lies over the newest turns
  const { refetch: refetchFollowUp, isUninitialized: isFollowUpUninitialized } = followUpQuery as typeof followUpQuery & { isUninitialized?: boolean };
  useEffect(() => {
    if (refreshCount > 0 && isFollowUpUninitialized === false) void refetchFollowUp();
  }, [refreshCount, refetchFollowUp, isFollowUpUninitialized]);
  const isRunLive = followUpTrace ? followUpTrace.isRunLive : newestTrace?.isRunLive === true;
  useEffect(() => setIsFollowing(isRunLive && livePollingIntervalMs > 0), [isRunLive, livePollingIntervalMs]);

  const olderPages = useMemo(
    () => olderWindows.map((window) => olderPageByKey[pageKeyOf(window)]).filter((page): page is AgentInspectTurnPage => page !== undefined),
    [olderWindows, olderPageByKey, pageKeyOf],
  );
  const trace = useMemo(() => (newestTrace ? mergeAgentInspectTraces(newestTrace, olderPages, followUpTrace) : null), [newestTrace, olderPages, followUpTrace]);
  useEffect(() => onTraceChange?.(trace), [trace, onTraceChange]);

  const addOlderPage = useCallback(
    (window: AgentInspectTurnWindow, page: AgentInspectTurnPage) => setOlderPageByKey((pages) => ({ ...pages, [pageKeyOf(window)]: page })),
    [pageKeyOf],
  );
  const previousWindow = trace ? previousAgentInspectTurnWindow(trace, turnPageSize) : null;
  const isLoadingOlder = olderWindows.some((window) => olderPageByKey[pageKeyOf(window)] === undefined);

  const focusedTurnNumber =
    focusMessageId !== null
      ? (trace?.turns.find((turn) => isTurnOfMessage(turn, focusMessageId))?.turnNumber ?? null)
      : focusTurnNumber !== null && onlyTurnNumber === null && trace?.turns.some((turn) => turn.turnNumber === focusTurnNumber)
        ? focusTurnNumber
        : null;
  const isFocusMissing =
    trace !== null &&
    ((focusMessageId !== null && focusedTurnNumber === null) ||
      (focusStepId !== null && findAgentInspectStep(trace.turns, focusStepId) === null) ||
      (wantedTurnNumber !== null && wantedTurnNumber <= (trace.lastTurnNumber ?? 0) && !trace.turns.some((turn) => turn.turnNumber === wantedTurnNumber)));
  const windowToFocus = isFocusMissing && !isLoadingOlder && olderWindows.length < MAX_WINDOWS_TO_FOCUS ? previousWindow : null;
  const windowToFocusFrom = windowToFocus?.fromTurnNumber ?? null;
  const windowToFocusLimit = windowToFocus?.limit ?? null;
  useEffect(() => {
    if (windowToFocusFrom === null || windowToFocusLimit === null) return;
    setOlderWindows((windows) =>
      windows.some((window) => window.fromTurnNumber === windowToFocusFrom) ? windows : [...windows, { fromTurnNumber: windowToFocusFrom, limit: windowToFocusLimit }],
    );
  }, [windowToFocusFrom, windowToFocusLimit]);
  const isSearchingFocus = isFocusMissing && (isLoadingOlder || windowToFocus !== null);
  useEffect(() => onFocusSearchChange?.(isSearchingFocus), [isSearchingFocus, onFocusSearchChange]);

  /** The skills loaded at each turn: those of its newest model call that names a set, else the set carried from before. */
  const loadedSkillsByTurnNumber = useMemo(() => {
    const skillsByTurnNumber = new Map<number, TraceLoadedSkill[] | null>();
    let carriedSkills: TraceLoadedSkill[] | null = null;
    for (const turn of trace?.turns ?? []) {
      for (const step of turn.steps) if (step.loadedSkills !== null && step.loadedSkills.length > 0) carriedSkills = step.loadedSkills;
      skillsByTurnNumber.set(turn.turnNumber, carriedSkills);
    }
    return skillsByTurnNumber;
  }, [trace]);

  if (newestQuery.isError) {
    return <StatusCallout tone="destructive" title={t("The trace could not be loaded")} description={normalizeDddError(newestQuery.error, t("The trace could not be loaded.")).message} />;
  }
  if (trace === null) {
    return (
      <div className="space-y-3" data-testid="agent-inspect-turns-loading">
        <Skeleton className="h-32 w-full rounded-2xl" />
        <Skeleton className="h-32 w-full rounded-2xl" />
      </div>
    );
  }
  if (trace.turns.length === 0 && onlySubject !== null) {
    // the filter reads the stamp of the writing calls: a run from before the worked records carries none
    return (
      <StatusCallout
        tone="info"
        title={t("No step on this record", { context: "agent-worked-records" })}
        description={t("No step of this conversation carries the record. Runs from before the worked records carry no mark on their steps.", { context: "agent-worked-records" })}
      />
    );
  }
  if (trace.turns.length === 0) return <StatusCallout tone="info" title={t("No turn yet")} description={t("The conversation holds no message that started a turn.")} />;
  const shownTurns = onlyTurnNumber === null ? trace.turns : trace.turns.filter((turn) => turn.turnNumber === onlyTurnNumber);

  return (
    <ConversationTranscriptScope client={transcriptClient} conversationId={conversationId} agentSpaceKey={agentSpaceId} frameAttributes={frameAttributes}>
    <div className="flex flex-col gap-3" data-testid="agent-inspect-turns" data-level={level} data-has-older-turns={trace.hasOlderTurns ? "true" : "false"}>
      {olderWindows.map((window) => (
        <OlderTurnsLoader key={pageKeyOf(window)} window={window} includeTruncated={includeTruncated} onLoaded={addOlderPage} />
      ))}
      {previousWindow !== null && onlyTurnNumber === null ? (
        <div className="flex items-center justify-center gap-3">
          <Button
            type="button"
            variant="outline"
            size="sm"
            data-testid="agent-inspect-load-earlier"
            disabled={isLoadingOlder}
            onClick={() => setOlderWindows((windows) => [...windows, previousWindow])}
          >
            <ChevronsUp />
            {t("Load earlier turns")}
          </Button>
          <span className="text-xs text-muted-foreground tabular-nums">
            {t("Turns %from%–%to% of %total%", {
              replacements: { from: trace.firstTurnNumber ?? trace.turns[0].turnNumber, to: trace.lastTurnNumber ?? trace.turns[trace.turns.length - 1].turnNumber, total: trace.totalTurnCount },
            })}
          </span>
        </div>
      ) : null}
      {onlyTurnNumber !== null && !shownTurns.some((turn) => turn.turnNumber === onlyTurnNumber) ? (
        isSearchingFocus ? (
          <Skeleton className="h-32 w-full rounded-2xl" />
        ) : (
          <StatusCallout tone="info" title={t("Round %number% is not in the conversation", { context: "agent-round", replacements: { number: onlyTurnNumber } })} />
        )
      ) : null}
      {shownTurns.map((turn, position) => {
        const readAlong = onlyTurnNumber === null ? (turn.summary?.readAlongAfter ?? null) : null;
        return (
          <Fragment key={turn.turnNumber}>
            <TurnCard
              isNewest={position === shownTurns.length - 1}
              liveVersion={refreshCount}
              turn={turn}
              viewMode={viewMode}
              debugSwitches={isDebug ? debugSwitches : null}
              loadedSkills={loadedSkillsByTurnNumber.get(turn.turnNumber) ?? null}
              ownerLabel={ownerLabel}
              isFocused={turn.turnNumber === focusedTurnNumber}
              focusStepId={focusStepId}
            />
            {readAlong !== null && chatThread ? (
              <ChatReadAlongLine
                messageCount={readAlong.messageCount}
                firstAuthorName={readAlong.firstAuthorName}
                firstPostedAt={readAlong.firstPostedAt}
                chatViewHref={
                  buildChatConversationHref?.({ agentConnectionId: chatThread.agentConnectionId, agentConnectionThreadId: chatThread.agentConnectionThreadId, turnNumber: turn.turnNumber }) ?? null
                }
                linkComponent={linkComponent}
                locale={locale}
              />
            ) : null}
          </Fragment>
        );
      })}
      {trace.isRunLive ? (
        <p className="flex items-center justify-center gap-2 py-1 text-xs text-muted-foreground" data-testid="agent-inspect-live-tail" aria-live="polite">
          <LiveDot label={t("A turn runs right now")} />
          {t("Live: new steps and answers appear here while the turn runs.")}
        </p>
      ) : null}
    </div>
    </ConversationTranscriptScope>
  );
};
