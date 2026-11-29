import { readTaskPlanCounts, readTaskPlanCountsOfStep } from "../../chat/trace/task-plan-counts";
import { describeTraceModelName } from "../../chat/trace/trace-format";
import { mapWireTraceTaskPlanItems } from "../../client/http/agents-http-trace-mappers";
import type { AgentInspectConversationHeader, AgentInspectTurn } from "./agent-inspect-types";

/** The task plan of a conversation as the progress card shows it. */
export interface AgentInspectPlanProgress {
  title: string | null;
  itemCount: number;
  /** Top-level items done or not applying; a blocked item is never counted done. */
  doneCount: number;
  blockedCount: number;
  /** The first item that is neither done nor blocked, from the newest plan the loaded turns show; null when none is known. */
  nextItemTitle: string | null;
}

/** The statuses of a plan item that is not worked on next: done, not applying, or blocked. */
const NOT_NEXT_ITEM_STATUSES: readonly string[] = ["done", "not_applicable", "blocked", "completed", "skipped", "cancelled"];

/**
 * The progress of the conversation's task plan: the counts of the header (done and blocked apart), the next step from
 * the newest `TASK_PLAN` step of the loaded turns (its first item that is neither done nor blocked). The plan step's own counts stand in when the header
 * names none. Null without a plan.
 */
export const readAgentInspectPlanProgress = (header: AgentInspectConversationHeader, turns: readonly AgentInspectTurn[]): AgentInspectPlanProgress | null => {
  let newestPlanStep: AgentInspectTurn["steps"][number] | null = null;
  for (const turn of turns) {
    for (const step of turn.steps) if (step.kind === "TASK_PLAN" && (step.taskPlanItems.length > 0 || step.taskPlanItemCount !== null)) newestPlanStep = step;
  }
  const stepCounts = newestPlanStep !== null ? readTaskPlanCountsOfStep(newestPlanStep) : null;
  const itemCount = header.taskPlanItemCount ?? stepCounts?.total ?? 0;
  if (itemCount <= 0) return null;
  // The header's counts are the plan as it stands; a header without its done count (an older server) leaves the
  // counts to the newest plan step, which can tell blocked items apart.
  const counts =
    header.taskPlanDoneItemCount != null || stepCounts === null
      ? readTaskPlanCounts({
          itemCount,
          openItemCount: header.taskPlanOpenItemCount,
          doneItemCount: header.taskPlanDoneItemCount,
          blockedItemCount: header.taskPlanBlockedItemCount,
        })
      : readTaskPlanCounts({ itemCount, doneItemCount: stepCounts.done, blockedItemCount: stepCounts.blocked });
  // the header names the plan's items itself (also of a closed plan); the newest plan step stands in for an older server
  const headerItems = header.taskPlanItems ? mapWireTraceTaskPlanItems(header.taskPlanItems) : [];
  const planItems = headerItems.length > 0 ? headerItems : (newestPlanStep?.taskPlanItems ?? []);
  const nextItem = planItems.find((item) => !NOT_NEXT_ITEM_STATUSES.includes((item.status ?? "").toLowerCase())) ?? null;
  return {
    title: header.taskPlanTitle ?? newestPlanStep?.taskPlanTitle ?? null,
    itemCount,
    doneCount: counts.done,
    blockedCount: counts.blocked,
    nextItemTitle: nextItem?.title ?? null,
  };
};

/** A model name reduced to its letters and digits, lower case: "OPENAI.GPT6_LUNA" and "GPT-6 Luna" both read "gpt6luna". */
const modelNameKey = (name: string): string => name.toLowerCase().replace(/[^a-z0-9]/g, "");

/**
 * A stored model name as the model catalog names it ("GPT-6 Luna"): the label an answer of the loaded turns carries
 * for that model (the server writes the catalog's display name there), else the name in words
 * (`describeTraceModelName`). Null without a name.
 */
export const readAgentInspectModelLabel = (modelName: string | null | undefined, turns: readonly AgentInspectTurn[]): string | null => {
  const words = describeTraceModelName(modelName);
  if (!modelName || words === null) return words;
  const wantedKey = modelNameKey(words);
  for (let turnPosition = turns.length - 1; turnPosition >= 0; turnPosition--) {
    for (const message of turns[turnPosition].answerMessages) {
      const label = message.modelLabel;
      if (label && (message.modelName === modelName || modelNameKey(label) === wantedKey)) return label;
    }
    // A running turn has no answer yet: its model calls carry the same catalog name.
    for (const step of turns[turnPosition].steps) {
      const label = step.modelLabel;
      if (label && step.kind === "MODEL_CALL" && (step.modelCall?.modelName === modelName || modelNameKey(label) === wantedKey)) return label;
    }
  }
  return words;
};
