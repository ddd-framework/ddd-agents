import type { TraceTaskPlanItemSource } from "./trace-collect";

/** The attribute a step row carries with the server's id of its step: the anchor a plan item scrolls to. */
export const TRACE_STEP_ANCHOR_ATTRIBUTE = "data-trace-step-anchor";
/** The attribute a turn's trace carries with its turn number: the fallback where the step's row is not drawn. */
export const TRACE_TURN_ANCHOR_ATTRIBUTE = "data-trace-turn-number";
/** Set for a moment on the row (or turn) a plan item pointed to. */
export const TRACE_HIGHLIGHT_ATTRIBUTE = "data-trace-highlighted";

const HIGHLIGHT_DURATION_MS = 2000;

const escapeAttributeValue = (value: string): string => value.replace(/["\\]/g, "\\$&");

/**
 * Scrolls to the row of the step that last changed a plan item and highlights it for a moment; where the view does not
 * draw the step (the summary view folds it away), to its turn. Answers whether anything was found.
 */
export const focusTraceStep = (root: ParentNode, source: TraceTaskPlanItemSource): boolean => {
  const stepElement =
    source.stepId !== null ? root.querySelector<HTMLElement>(`[${TRACE_STEP_ANCHOR_ATTRIBUTE}="${escapeAttributeValue(source.stepId)}"]`) : null;
  const element = stepElement ?? root.querySelector<HTMLElement>(`[${TRACE_TURN_ANCHOR_ATTRIBUTE}="${source.turnNumber}"]`);
  if (element === null) return false;
  element.scrollIntoView?.({ block: "center", behavior: "smooth" });
  element.setAttribute(TRACE_HIGHLIGHT_ATTRIBUTE, "true");
  setTimeout(() => element.removeAttribute(TRACE_HIGHLIGHT_ATTRIBUTE), HIGHLIGHT_DURATION_MS);
  return true;
};
