import type {
  ConversationFileChange,
  ConversationTraceEntityReference,
  ConversationTraceRecordChange,
  ConversationTraceTaskPlanItem,
  ConversationTurnTrace,
} from "../../contract/conversation-trace";
import { translateText } from "../../provider/environment";
import type { BackgroundTask } from "./BackgroundTasksList";
import { readTaskPlanCounts } from "./task-plan-counts";
import { readTraceMoment, readTraceStepState, readTraceSubAgentState } from "./trace-format";
import { describeTraceBackgroundJob, isTraceBackgroundJobLabel } from "./trace-labels";
import type { TraceStepState } from "./trace-types";

// What a pane beside the chat reads out of a conversation's turn traces: the files each turn changed, what the
// conversation has running beside its turns (its sub-agents, its shell commands in the background), its task plan as
// it stands, and the tool calls that changed or deleted records.

/** The file changes of one turn. */
export interface TraceTurnFileChanges {
  turnNumber: number;
  turnMessageId: number | null;
  startedAt: string | null;
  /** The changes in the order the turn made them. */
  fileChanges: ConversationFileChange[];
  /** Distinct paths the turn changed. */
  fileCount: number;
  linesAdded: number;
  linesRemoved: number;
}

/** The turns that changed files, oldest first, each with its changes and their counts. */
export const collectTraceFileChangesByTurn = (turns: ConversationTurnTrace[]): TraceTurnFileChanges[] =>
  turns.flatMap((turn) => {
    const fileChanges = turn.steps.flatMap((step) => step.fileChanges);
    if (fileChanges.length === 0) return [];
    return [
      {
        turnNumber: turn.turnNumber,
        turnMessageId: turn.turnMessageId,
        startedAt: turn.startedAt,
        fileChanges,
        fileCount: new Set(fileChanges.map((fileChange) => `${fileChange.mountKind ?? ""}:${fileChange.mountName ?? ""}:${fileChange.path}`)).size,
        linesAdded: fileChanges.reduce((sum, fileChange) => sum + (fileChange.linesAdded ?? 0), 0),
        linesRemoved: fileChanges.reduce((sum, fileChange) => sum + (fileChange.linesRemoved ?? 0), 0),
      },
    ];
  });

/**
 * What the conversation has running beside its turns, newest first: every sub-agent (a sub-agent that ran again shows
 * once, at its newest state) and every shell command that runs in the background or still runs.
 */
export const collectTraceBackgroundTasks = (turns: ConversationTurnTrace[]): BackgroundTask[] => {
  const tasksByKey = new Map<string, BackgroundTask>();
  for (const turn of turns) {
    for (const step of turn.steps) {
      if (step.kind === "SUB_AGENT" && step.subAgent !== null) {
        const subAgent = step.subAgent;
        const newestRun = subAgent.runs[subAgent.runs.length - 1];
        const startedAt = readTraceMoment(newestRun?.startedAt);
        const finishedAt = readTraceMoment(newestRun?.finishedAt);
        const key = `subAgent:${subAgent.childConversationId ?? `${turn.turnNumber}:${step.key}`}`;
        // A later step of the same sub-agent (a continuation) replaces the earlier one and moves to the end.
        tasksByKey.delete(key);
        // A background job that runs one tool is no agent: it reads as a job and records no run time of its own.
        const isBackgroundJob = subAgent.taskKind === "toolRun" || isTraceBackgroundJobLabel(subAgent.taskText);
        const durationMs = startedAt !== null && finishedAt !== null ? Math.max(0, finishedAt - startedAt) : null;
        tasksByKey.set(key, {
          key,
          type: "subAgent",
          title: subAgent.number !== null ? `#${subAgent.number} ${subAgent.label}` : subAgent.label,
          detail: isBackgroundJob ? describeTraceBackgroundJob(subAgent.toolName ?? subAgent.taskText) : subAgent.taskText,
          state: readTraceSubAgentState(subAgent),
          startedAt: newestRun?.startedAt ?? step.startedAt,
          durationMs: durationMs === 0 ? null : durationMs,
          typeLabel: isBackgroundJob ? translateText("Background job") : null,
          childConversationId: subAgent.childConversationId,
        });
        continue;
      }
      if (step.terminal === null) continue;
      const state = readTraceStepState(step);
      if (!step.terminal.isBackground && state !== "running") continue;
      const key = `command:${turn.turnNumber}:${step.key}`;
      tasksByKey.set(key, {
        key,
        type: "command",
        title: step.terminal.command ?? step.line ?? step.toolNameInWords ?? "",
        detail: step.terminal.cwd,
        state,
        startedAt: step.startedAt,
        durationMs: step.terminal.durationMs ?? step.durationMs,
      });
    }
  }
  return [...tasksByKey.values()].reverse();
};

/** The task plan of a conversation as its newest plan update left it. */
export interface TraceTaskPlanSnapshot {
  /** The turn of the plan update, and the message that started it. */
  turnNumber: number;
  turnMessageId: number | null;
  /** The key of the plan update's step in its turn. */
  stepKey: string;
  title: string | null;
  /** The items in the plan's order; empty when the trace names only the counts. */
  items: ConversationTraceTaskPlanItem[];
  itemCount: number;
  /** Top-level items that are done or do not apply; a blocked item is never one. */
  doneCount: number;
  /** Top-level items that are blocked. */
  blockedCount: number;
  /** When the plan was last updated (a server date-time). */
  updatedAt: string | null;
  /**
   * Per item key: the plan update that last changed the item (it appeared, or its status or title changed). An item
   * whose change lies before the loaded turns has none.
   */
  itemSources: Readonly<Record<string, TraceTaskPlanItemSource>>;
  /** Per item key: the plan update the item first appeared in (as it stands now: same key and title). */
  itemFirstSources: Readonly<Record<string, TraceTaskPlanItemSource>>;
  /** Debug level: what refused plan calls told the agent, oldest first (empty at the steps level). */
  rejections: readonly TraceTaskPlanRejection[];
}

/** The plan update (a `TASK_PLAN` step) that last changed an item of the plan: where the trace shows it. */
export interface TraceTaskPlanItemSource {
  turnNumber: number;
  turnMessageId: number | null;
  /** The key of the step in its turn. */
  stepKey: string;
  /** The id the server gives the step (the anchor of its row); null when it sends none. */
  stepId: string | null;
  /** When the plan update ran (a server date-time); null when the trace names none. */
  startedAt?: string | null;
}

/** One line a refused plan call returned to the agent, with the plan update it belongs to. */
export interface TraceTaskPlanRejection {
  line: string;
  /** The first item key the line names; null when it names none. */
  itemKey: string | null;
  /** The plan tool of the call (`update_task_plan`, `set_task_status`). */
  toolName: string | null;
  source: TraceTaskPlanItemSource;
}

/**
 * Per item key, the plan update that last changed the item, read over the `TASK_PLAN` steps of the turns oldest
 * first: an item that appears, or whose status or title differs from the update before, is changed by that update.
 */
const collectTaskPlanItemSources = (
  turns: ConversationTurnTrace[],
): { sources: Record<string, TraceTaskPlanItemSource>; firstSources: Record<string, TraceTaskPlanItemSource>; rejections: TraceTaskPlanRejection[] } => {
  const sources: Record<string, TraceTaskPlanItemSource> = {};
  const firstSources: Record<string, TraceTaskPlanItemSource> = {};
  const rejections: TraceTaskPlanRejection[] = [];
  const previousStateByKey = new Map<string, string>();
  const titleByKey = new Map<string, string>();
  for (const turn of turns) {
    for (const step of turn.steps) {
      if (step.kind !== "TASK_PLAN") continue;
      const source: TraceTaskPlanItemSource = {
        turnNumber: turn.turnNumber,
        turnMessageId: turn.turnMessageId,
        stepKey: step.key,
        stepId: step.stepId ?? null,
        startedAt: step.startedAt ?? null,
      };
      for (const rejection of step.taskPlanRejections ?? []) {
        rejections.push({ line: rejection.line, itemKey: rejection.itemKey, toolName: step.toolName ?? null, source });
      }
      for (const item of step.taskPlanItems) {
        // a key whose title changed names another item (a plan made anew): it appears again
        if (titleByKey.get(item.key) !== item.title) firstSources[item.key] = source;
        titleByKey.set(item.key, item.title);
        const state = `${item.shownStatus ?? item.status ?? ""}\u0000${item.title}\u0000${item.statusNote ?? ""}`;
        if (previousStateByKey.get(item.key) === state) continue;
        previousStateByKey.set(item.key, state);
        sources[item.key] = source;
      }
    }
  }
  return { sources, firstSources, rejections };
};

/**
 * The conversation's task plan after its newest plan update (the last `TASK_PLAN` step of the turns that names a plan);
 * null for a conversation without a plan among the turns. The counts are the server's where it sends them, else those
 * of the items (`readTaskPlanCounts`).
 */
export const collectTraceTaskPlan = (turns: ConversationTurnTrace[]): TraceTaskPlanSnapshot | null => {
  for (let turnPosition = turns.length - 1; turnPosition >= 0; turnPosition -= 1) {
    const turn = turns[turnPosition];
    for (let stepPosition = turn.steps.length - 1; stepPosition >= 0; stepPosition -= 1) {
      const step = turn.steps[stepPosition];
      if (step.kind !== "TASK_PLAN") continue;
      const items = step.taskPlanItems;
      if (items.length === 0 && (step.taskPlanItemCount === null || step.taskPlanItemCount <= 0)) continue;
      const itemHistory = collectTaskPlanItemSources(turns);
      const counts = readTaskPlanCounts({
        itemCount: step.taskPlanItemCount,
        openItemCount: step.taskPlanOpenItemCount,
        doneItemCount: step.taskPlanDoneItemCount,
        blockedItemCount: step.taskPlanBlockedItemCount,
        items,
      });
      return {
        turnNumber: turn.turnNumber,
        turnMessageId: turn.turnMessageId,
        stepKey: step.key,
        title: step.taskPlanTitle,
        items,
        itemCount: counts.total,
        doneCount: counts.done,
        blockedCount: counts.blocked,
        updatedAt: step.startedAt,
        itemSources: itemHistory.sources,
        itemFirstSources: itemHistory.firstSources,
        rejections: itemHistory.rejections,
      };
    }
  }
  return null;
};

/** A tool call that changed or deleted records. */
export interface TraceChangedRecord {
  /** Unique among the records of the turns: the turn's number and the step's key. */
  key: string;
  turnNumber: number;
  turnMessageId: number | null;
  /** The id the server gives the step; null when it sends none. */
  stepId: string | null;
  messageId: number | null;
  toolName: string | null;
  toolNameInWords: string | null;
  /** The narrated line of the step, as the owner read it. */
  line: string | null;
  effect: "WRITE" | "DELETE";
  /** Where the call stands: `done`, `running`, `failed` (nothing was changed), or `waiting` for the owner's approval. */
  state: TraceStepState;
  startedAt: string | null;
  /** The records the call's arguments name by id. */
  entityReferences: ConversationTraceEntityReference[];
  /** The records the call created, changed or deleted, each field before and after (captured at its writes). */
  recordChanges: ConversationTraceRecordChange[];
  /** Changed records left out beyond the server's cap. */
  omittedRecordChangeCount: number;
}

/**
 * The tool calls of the turns that changed or deleted records (the effect the tool declares: `WRITE`, `DELETE`),
 * newest first. A call a gate refused never ran and is left out; a call that failed or waits for the owner's approval
 * stays, with its state. What a call changed comes with it: each record with its fields before and after the call,
 * as the server captured them at the call's own write statements (empty for a call stored before the capture).
 */
export const collectTraceChangedRecords = (turns: ConversationTurnTrace[]): TraceChangedRecord[] => {
  const records: TraceChangedRecord[] = [];
  for (const turn of turns) {
    for (const step of turn.steps) {
      if (step.kind !== "TOOL_CALL" || (step.effect !== "WRITE" && step.effect !== "DELETE") || step.isRefused) continue;
      records.push({
        key: `${turn.turnNumber}:${step.key}`,
        turnNumber: turn.turnNumber,
        turnMessageId: turn.turnMessageId,
        stepId: step.stepId,
        messageId: step.messageId,
        toolName: step.toolName,
        toolNameInWords: step.toolNameInWords,
        line: step.line,
        effect: step.effect,
        state: readTraceStepState(step),
        startedAt: step.startedAt,
        entityReferences: step.entityReferences,
        recordChanges: step.recordChanges ?? [],
        omittedRecordChangeCount: step.omittedRecordChangeCount ?? 0,
      });
    }
  }
  return records.reverse();
};
