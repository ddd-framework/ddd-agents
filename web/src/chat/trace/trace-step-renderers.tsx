import { createContext, useContext, useMemo, type ReactNode } from "react";
import type { TraceStep } from "./trace-types";

/**
 * Which steps a renderer of the host takes: `kind` compares the step's kind (`TOOL_CALL`, `THINKING`, …), `toolName`
 * the name of the tool it called (a string exactly, a regular expression by `test`). Both given: both must match;
 * neither: every step.
 */
export interface TraceStepRendererMatch {
  kind?: string;
  toolName?: string | RegExp;
}

/**
 * A renderer of the host for the steps its `match` names. `render` gets the step and `renderDefault`, which draws the
 * package's own row of that step, so a renderer may wrap the default or replace it.
 */
export interface TraceStepRenderer {
  match: TraceStepRendererMatch;
  render: (step: TraceStep, renderDefault: () => ReactNode) => ReactNode;
}

/** What `TraceStepRenderersProvider` puts in reach of the trace blocks below it. */
export interface TraceStepRenderersOptions {
  /** The host's renderers, asked in order; the first match wins, no match keeps the default row. */
  renderers: readonly TraceStepRenderer[];
  /** The texts the assistant wrote between the steps of a turn, at their place (`ToolStepGroup`). Default false. */
  showIntermediateText?: boolean;
  /** The words of the chip of a step that changes data (default: the text key "changes data"). */
  changedFilesLabel?: string;
}

export interface TraceStepRenderersProviderProps extends Partial<TraceStepRenderersOptions> {
  children?: ReactNode;
}

const NO_RENDERERS: readonly TraceStepRenderer[] = [];

const TraceStepRenderersContext = createContext<TraceStepRenderersOptions>({ renderers: NO_RENDERERS });

/**
 * The host's renderers of trace steps (and the trace options) for every trace block below it: `ToolStepGroup` asks
 * them before it draws a step's own row. A provider inside another one replaces the outer renderers and keeps the
 * outer options it does not set.
 */
export const TraceStepRenderersProvider = (props: TraceStepRenderersProviderProps) => {
  const { children, renderers, showIntermediateText, changedFilesLabel } = props;
  const outer = useContext(TraceStepRenderersContext);
  const value = useMemo<TraceStepRenderersOptions>(
    () => ({
      renderers: renderers ?? outer.renderers,
      showIntermediateText: showIntermediateText ?? outer.showIntermediateText,
      changedFilesLabel: changedFilesLabel ?? outer.changedFilesLabel,
    }),
    [renderers, showIntermediateText, changedFilesLabel, outer],
  );
  return <TraceStepRenderersContext.Provider value={value}>{children}</TraceStepRenderersContext.Provider>;
};

/** The renderers and options of the nearest `TraceStepRenderersProvider` (none outside one). */
export const useTraceStepRenderers = (): TraceStepRenderersOptions => useContext(TraceStepRenderersContext);

/** Whether a step is one the match names. */
export const matchesTraceStep = (match: TraceStepRendererMatch, step: TraceStep): boolean => {
  if (match.kind !== undefined && match.kind !== step.kind) return false;
  if (match.toolName !== undefined) {
    const toolName = step.toolName ?? null;
    if (toolName === null) return false;
    if (typeof match.toolName === "string") return match.toolName === toolName;
    // a global or sticky expression keeps its position between calls: every test starts at the beginning
    match.toolName.lastIndex = 0;
    return match.toolName.test(toolName);
  }
  return true;
};

/** The first renderer whose match names the step, or null. */
export const findTraceStepRenderer = (renderers: readonly TraceStepRenderer[], step: TraceStep): TraceStepRenderer | null =>
  renderers.find((renderer) => matchesTraceStep(renderer.match, step)) ?? null;
