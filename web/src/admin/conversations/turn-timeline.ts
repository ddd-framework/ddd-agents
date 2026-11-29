import { describeTraceModelName, readTraceMoment, readTraceStepState } from "../../chat/trace/trace-format";
import type { AgentInspectTurn } from "./agent-inspect-types";

// Where the time of a turn went: its model calls, tool calls and sub-agents as segments on the turn's own time axis.

export type TurnTimelineSegmentKind = "modelCall" | "toolCall" | "subAgent" | "failed";

export interface TurnTimelineSegment {
  key: string;
  /** The step behind the segment (the id its detail opens by). */
  stepId: string;
  kind: TurnTimelineSegmentKind;
  /** The step's name: its model or its tool. */
  label: string;
  durationMs: number;
  leftPercent: number;
  widthPercent: number;
}

export interface TurnTimeline {
  durationMs: number;
  segments: TurnTimelineSegment[];
}

/** The smallest width of a segment, so a step of a few milliseconds stays visible. */
const MINIMUM_SEGMENT_PERCENT = 0.6;

/**
 * The timeline of a turn: one segment per step that has a start and a duration, placed between the turn's start and
 * its end (the later of its recorded duration and the end of its last step). Null without a readable start.
 */
export const buildTurnTimeline = (turn: AgentInspectTurn): TurnTimeline | null => {
  const turnStartedAt = readTraceMoment(turn.startedAt);
  if (turnStartedAt === null) return null;
  const timedSteps = turn.steps.flatMap((step) => {
    const startedAt = readTraceMoment(step.startedAt);
    if (startedAt === null || step.durationMs === null || step.durationMs <= 0) return [];
    if (step.kind !== "MODEL_CALL" && step.kind !== "TOOL_CALL" && step.kind !== "SUB_AGENT" && step.kind !== "SKILL_LOAD") return [];
    return [{ step, startedAt: Math.max(startedAt, turnStartedAt), durationMs: step.durationMs }];
  });
  const lastStepEndedAt = timedSteps.reduce((latest, timedStep) => Math.max(latest, timedStep.startedAt + timedStep.durationMs), turnStartedAt);
  const durationMs = Math.max(turn.totals.durationMs ?? 0, lastStepEndedAt - turnStartedAt);
  if (durationMs <= 0) return { durationMs: 0, segments: [] };
  return {
    durationMs,
    segments: timedSteps.map(({ step, startedAt, durationMs: stepDurationMs }) => {
      const widthPercent = Math.max(MINIMUM_SEGMENT_PERCENT, (stepDurationMs / durationMs) * 100);
      const kind: TurnTimelineSegmentKind =
        readTraceStepState(step) === "failed" ? "failed" : step.kind === "MODEL_CALL" ? "modelCall" : step.kind === "SUB_AGENT" ? "subAgent" : "toolCall";
      return {
        key: step.key,
        stepId: step.stepId,
        kind,
        label: step.kind === "MODEL_CALL" ? (step.modelLabel ?? describeTraceModelName(step.modelCall?.modelName) ?? "model") : step.kind === "SUB_AGENT" ? (step.subAgent?.label ?? "sub-agent") : (step.toolName ?? "tool"),
        durationMs: stepDurationMs,
        leftPercent: Math.max(0, Math.min(((startedAt - turnStartedAt) / durationMs) * 100, 100 - widthPercent)),
        widthPercent,
      };
    }),
  };
};
