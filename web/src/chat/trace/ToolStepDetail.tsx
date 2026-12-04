import { type ReactNode, useMemo } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { LoadedSkillsDisclosure } from "./LoadedSkillsDisclosure";
import { describeTraceEffort, describeTraceModelName, prettyPrintTraceJson, useTraceFormat } from "./trace-format";
import { TraceCopyButton, TraceLink } from "./trace-parts";
import type { TraceLoadedSkill, TraceModelCall } from "./trace-types";
import styles from "./trace-steps.module.scss";
import { hasUntrustedContent } from "./untrusted-content";
import { UntrustedContentText } from "./UntrustedContentText";

export interface ToolStepDetailProps {
  /** The arguments of the call as JSON text. */
  argumentsJson?: string | null;
  isArgumentsCut?: boolean;
  /** The stored result of the call (its start when `isResultCut`). */
  result?: string | null;
  /** Characters of the whole stored result. */
  resultChars?: number | null;
  isResultCut?: boolean;
  /** The text of a failed step. */
  errorText?: string | null;
  /** The skills the call loaded, by name. */
  loadedSkillNames?: string[];
  /** The skills loaded at the model call, with their tools. */
  loadedSkills?: TraceLoadedSkill[] | null;
  /** The facts of the model call. */
  modelCall?: TraceModelCall | null;
  /** The model of the call in words, as the server words it; default: derived from the call's model name. */
  modelLabel?: string | null;
  durationMs?: number | null;
  /** A cost in the host's currency and format. Default: US dollars. */
  formatCost?: (costInUsd: number) => string;
  /** The loaded skills that brought the tool. */
  toolSkillNames?: string[];
  /** Opens what the model call was sent (its context, its payload) in a view of the host. */
  onOpenContext?: () => void;
  /** Further content of the host below the panels. */
  children?: ReactNode;
}

export interface TraceCodePanelProps {
  title: string;
  copyLabel?: string;
  text: string;
  /** Characters of the whole text (the shown text may be its start). Default: the text's length. */
  totalChars?: number;
  isCut?: boolean;
  testId?: string;
  /** Third-party passages in the server's untrusted marks are set apart (`UntrustedContentText`); the copy keeps the marks. */
  marksUntrustedContent?: boolean;
}

/** A text of a step in monospaced type (arguments, a result, a payload): its title, its size, a mark when it was shortened, a copy button. */
export const TraceCodePanel = (props: TraceCodePanelProps) => {
  const { title, copyLabel = translateText("Copy the text"), text, totalChars = text.length, isCut = false, testId, marksUntrustedContent = false } = props;
  const format = useTraceFormat();
  return (
    <section className={styles.panel} data-testid={testId}>
      <header className={styles.panelHead}>
        <span className={styles.panelTitle}>{title}</span>
        <span>{translateText("%count% characters", { count: format.count(totalChars) })}</span>
        {isCut ? <span className={styles.panelCut}>{translateText("shortened")}</span> : null}
        <span className={styles.panelGrow} />
        <TraceCopyButton text={text} label={copyLabel} />
      </header>
      <pre className={styles.code} tabIndex={0}>
        {marksUntrustedContent && hasUntrustedContent(text) ? <UntrustedContentText text={text} /> : text}
      </pre>
    </section>
  );
};

/**
 * The detail of an open step in the verbose view: the arguments (JSON, indented) and the result (as the tool wrote it)
 * side by side, stacked when the block is narrow, each with its size, a mark when it was shortened and a copy button;
 * below them the skills the call loaded, the facts of the model call and the duration. That a tool was reached
 * through `call_tool` is said once, in the step's row.
 */
export const ToolStepDetail = (props: ToolStepDetailProps) => {
  const {
    argumentsJson,
    isArgumentsCut = false,
    result,
    resultChars,
    isResultCut = false,
    errorText,
    loadedSkillNames = [],
    loadedSkills,
    modelCall,
    modelLabel: modelLabelOfStep,
    durationMs,
    formatCost,
    toolSkillNames = [],
    onOpenContext,
    children,
  } = props;
  const format = useTraceFormat();
  const shownArguments = useMemo(() => (argumentsJson ? prettyPrintTraceJson(argumentsJson) : null), [argumentsJson]);
  const hasResult = result !== null && result !== undefined && result !== "";
  const panelCount = (shownArguments !== null ? 1 : 0) + (hasResult ? 1 : 0);

  const tokens =
    modelCall && (modelCall.inputTokens != null || modelCall.outputTokens != null)
      ? translateText("%input% in · %output% out", {
          input: format.count(modelCall.inputTokens ?? 0),
          output: format.count(modelCall.outputTokens ?? 0),
        })
      : null;
  // The model in words; its stored name stays readable as the pill's title.
  const modelLabel = modelLabelOfStep ?? describeTraceModelName(modelCall?.modelName);
  const model = modelLabel ? [modelLabel, describeTraceEffort(modelCall?.effort)].filter(Boolean).join(" · ") : null;
  const hasFacts =
    model !== null ||
    tokens !== null ||
    modelCall?.cachePercent != null ||
    modelCall?.reasoningTokens != null ||
    modelCall?.costInUsd != null ||
    durationMs != null ||
    loadedSkillNames.length > 0 ||
    toolSkillNames.length > 0 ||
    onOpenContext !== undefined;
  const stopReasonWords: Readonly<Record<string, () => string>> = {
    toolCalls: () => translateText("called tools", undefined, "model-call-end"),
    answer: () => translateText("answered", undefined, "model-call-end"),
    empty: () => translateText("empty answer", undefined, "model-call-end"),
  };
  const calledToolNames = modelCall?.toolNames ?? [];

  return (
    <div className={styles.detail} data-testid="trace-step-detail">
      {errorText ? (
        <div className={classNames(styles.pill, styles.pillDanger)} style={{ height: "auto", whiteSpace: "normal", padding: "4px 10px" }}>
          {errorText}
        </div>
      ) : null}
      {panelCount > 0 ? (
        <div className={classNames(styles.detailPanels, panelCount === 1 && styles.detailPanelsSingle)}>
          {shownArguments !== null ? (
            <TraceCodePanel
              title={translateText("Arguments")}
              copyLabel={translateText("Copy arguments")}
              text={shownArguments}
              totalChars={(argumentsJson ?? "").length}
              isCut={isArgumentsCut}
              testId="trace-step-arguments"
            />
          ) : null}
          {hasResult ? (
            <TraceCodePanel
              title={translateText("Result")}
              copyLabel={translateText("Copy result")}
              text={result}
              totalChars={resultChars ?? result.length}
              isCut={isResultCut}
              testId="trace-step-result"
              marksUntrustedContent
            />
          ) : null}
        </div>
      ) : null}
      {hasFacts ? (
        <div className={styles.facts}>
          {model !== null ? (
            <span className={classNames(styles.pill, styles.pillModel)} title={modelCall?.modelName ?? undefined}>
              <Icon name="model" pixelSize={12} className={styles.pillIcon} />
              {model}
            </span>
          ) : null}
          {tokens !== null ? <span className={styles.pill}>{tokens}</span> : null}
          {modelCall?.cachePercent != null ? (
            <span className={styles.pill}>{translateText("%percent% % cached", { percent: format.number(Math.round(modelCall.cachePercent)) })}</span>
          ) : null}
          {modelCall?.reasoningTokens != null && modelCall.reasoningTokens > 0 ? (
            <span className={styles.pill}>
              {translateText("%count% reasoning tokens", { count: format.count(modelCall.reasoningTokens) })}
            </span>
          ) : null}
          {modelCall?.costInUsd != null ? (
            <span className={styles.pill}>
              <Icon name="cost" pixelSize={12} className={styles.pillIcon} />
              {(formatCost ?? format.cost)(modelCall.costInUsd)}
            </span>
          ) : null}
          {durationMs != null ? (
            <span className={styles.pill}>
              <Icon name="stepWaiting" pixelSize={12} className={styles.pillIcon} />
              {format.duration(durationMs)}
            </span>
          ) : null}
          {loadedSkillNames.map((skillName) => (
            <span key={skillName} className={styles.pill}>
              <Icon name="skill" pixelSize={12} className={styles.pillIcon} />
              {skillName}
            </span>
          ))}
          {modelCall?.callNumberInTurn != null ? (
            <span className={styles.pill}>{translateText("Call %number% of the turn", { number: format.number(modelCall.callNumberInTurn) })}</span>
          ) : null}
          {modelCall?.stopReason ? <span className={styles.pill}>{stopReasonWords[modelCall.stopReason]?.() ?? modelCall.stopReason}</span> : null}
          {modelCall?.cacheWriteTokens != null && modelCall.cacheWriteTokens > 0 ? (
            <span className={styles.pill}>{translateText("%count% written to the cache", { count: format.count(modelCall.cacheWriteTokens) })}</span>
          ) : null}
          {modelCall?.providerCallMs != null ? (
            <span className={styles.pill} title={translateText("Time the provider took, and time the loop spent around the call")}>
              {modelCall.loopOverheadMs != null
                ? translateText("%provider% provider · %loop% loop", {
                    provider: format.duration(modelCall.providerCallMs),
                    loop: format.duration(modelCall.loopOverheadMs),
                  })
                : format.duration(modelCall.providerCallMs)}
            </span>
          ) : null}
          {modelCall?.retryCount != null && modelCall.retryCount > 0 ? (
            <span className={classNames(styles.pill, styles.pillWarning)}>{translateText("%count% retried", { count: format.number(modelCall.retryCount) })}</span>
          ) : null}
          {modelCall?.forcedToolChoice ? (
            <span className={classNames(styles.pill, styles.pillCode)}>{translateText("forced: %tool%", { tool: modelCall.forcedToolChoice })}</span>
          ) : null}
          {modelCall?.wireApi ? <span className={classNames(styles.pill, styles.pillCode)}>{modelCall.wireApi}</span> : null}
          {calledToolNames.length > 0 ? <span className={classNames(styles.pill, styles.pillCode)}>→ {calledToolNames.join(", ")}</span> : null}
          {toolSkillNames.map((skillName) => (
            <span key={`tool-skill:${skillName}`} className={styles.pill} title={translateText("The skill that brought this tool")}>
              <Icon name="skill" pixelSize={12} className={styles.pillIcon} />
              {skillName}
            </span>
          ))}
          {onOpenContext ? (
            <TraceLink onClick={onOpenContext}>
              <Icon name="code" pixelSize={13} />
              {translateText("Context of this call")}
            </TraceLink>
          ) : null}
        </div>
      ) : null}
      {loadedSkills && loadedSkills.length > 0 ? <LoadedSkillsDisclosure skills={loadedSkills} /> : null}
      {children}
    </div>
  );
};
