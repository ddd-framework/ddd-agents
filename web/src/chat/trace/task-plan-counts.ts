import { translateText } from "../../provider/environment";
import type { TraceFormat } from "./trace-format";

/** How many items of a task plan are done, blocked and open; the three add up to `total`. */
export interface TaskPlanCounts {
  total: number;
  /** Done or does not apply. */
  done: number;
  blocked: number;
  /** Neither done nor blocked. */
  open: number;
}

/** What a plan names about its counts: the server's (the trace step, the inspect header) and, where known, its items. */
export interface TaskPlanCountSource {
  itemCount?: number | null;
  openItemCount?: number | null;
  doneItemCount?: number | null;
  blockedItemCount?: number | null;
  /** The plan's items; nested items carry a `depth` above 0 and are not counted (the counts are of top-level items). */
  items?: readonly { status?: string | null; depth?: number | null }[] | null;
}

const DONE_STATUSES: readonly string[] = ["done", "not_applicable", "completed", "skipped", "cancelled"];

const clampCount = (count: number, total: number): number => Math.max(0, Math.min(total, Math.round(count)));

/**
 * The counts of a task plan. The server's done and blocked counts win; a server that names only the open items counts
 * blocked ones neither open nor done, so without its done count the items are counted (top-level ones by their
 * status), and without items the plan is read as "total minus open done".
 */
export const readTaskPlanCounts = (source: TaskPlanCountSource): TaskPlanCounts => {
  const topLevelItems = (source.items ?? []).filter((item) => (item.depth ?? 0) <= 0);
  const total = Math.max(0, source.itemCount ?? topLevelItems.length);
  let done: number;
  let blocked: number;
  if (source.doneItemCount != null) {
    done = clampCount(source.doneItemCount, total);
    blocked = clampCount(source.blockedItemCount ?? 0, total - done);
  } else if (topLevelItems.length > 0) {
    done = clampCount(topLevelItems.filter((item) => DONE_STATUSES.includes((item.status ?? "").toLowerCase())).length, total);
    blocked = clampCount(topLevelItems.filter((item) => (item.status ?? "").toLowerCase() === "blocked").length, total - done);
  } else {
    done = clampCount(total - (source.openItemCount ?? total), total);
    blocked = 0;
  }
  return { total, done, blocked, open: Math.max(0, total - done - blocked) };
};

/**
 * The progress of a plan in words: "4 of 5 done", with " · 1 blocked" when items are blocked. The count words ask the
 * plural category as their context (`one` / `other`), as the other counted texts of the trace do.
 */
export const describeTaskPlanProgress = (counts: TaskPlanCounts, format: Pick<TraceFormat, "number">): string => {
  const doneText = translateText("%done% of %total% done", { done: format.number(counts.done), total: format.number(counts.total) });
  if (counts.blocked <= 0) return doneText;
  const replacements = { count: format.number(counts.blocked) };
  const blockedText =
    counts.blocked === 1
      ? translateText("%count% blocked", replacements, "plan-progress-one")
      : translateText("%count% blocked", replacements, "plan-progress-other");
  return `${doneText} · ${blockedText}`;
};

/** The counts a `TASK_PLAN` step of the trace names (its server counts and its items). */
export const readTaskPlanCountsOfStep = (step: {
  taskPlanItemCount?: number | null;
  taskPlanOpenItemCount?: number | null;
  taskPlanDoneItemCount?: number | null;
  taskPlanBlockedItemCount?: number | null;
  taskPlanItems?: TaskPlanCountSource["items"];
}): TaskPlanCounts =>
  readTaskPlanCounts({
    itemCount: step.taskPlanItemCount,
    openItemCount: step.taskPlanOpenItemCount,
    doneItemCount: step.taskPlanDoneItemCount,
    blockedItemCount: step.taskPlanBlockedItemCount,
    items: step.taskPlanItems,
  });
