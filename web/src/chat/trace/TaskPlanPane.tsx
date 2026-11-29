import type { ReactNode } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { describeTaskPlanProgress, readTaskPlanCounts } from "./task-plan-counts";
import { useTraceFormat } from "./trace-format";
import type { TraceTaskPlanItemSource } from "./trace-collect";
import type { TraceTaskPlanStepItem } from "./trace-types";
import styles from "./trace-pane.module.scss";

export interface TaskPlanPaneProps {
  /** The plan's own title ("Support.Ticket"); it follows the word "Plan". */
  title?: string | null;
  /** The items in the plan's order; without them the pane shows the counts alone. */
  items: TraceTaskPlanStepItem[];
  /**
   * Top-level items of the plan, how many of them are done or do not apply, and how many are blocked (never counted
   * done). Default: counted from the top-level `items`.
   */
  itemCount?: number | null;
  doneCount?: number | null;
  blockedCount?: number | null;
  /** A quiet line under the head (the turn that last updated the plan). */
  note?: ReactNode;
  /**
   * Per item key, the plan update that last changed the item (`TraceTaskPlanSnapshot.itemSources`). With
   * `onSelectItem` an item that has one is a button: it leads to that step in the trace (`focusTraceStep`).
   */
  itemSources?: Readonly<Record<string, TraceTaskPlanItemSource>>;
  onSelectItem?: (item: TraceTaskPlanStepItem, source: TraceTaskPlanItemSource) => void;
  className?: string;
}

/** Where an item of the plan stands, as the pane draws it. */
type PlanItemState = "done" | "skipped" | "blocked" | "next" | "open";

const readItemState = (status: string | null | undefined, isFirstOpen: boolean): PlanItemState => {
  if (status === "done") return "done";
  if (status === "not_applicable") return "skipped";
  if (status === "blocked") return "blocked";
  return isFirstOpen ? "next" : "open";
};

const ITEM_STATE_LABELS: Readonly<Record<PlanItemState, () => string>> = {
  done: () => translateText("Done"),
  skipped: () => translateText("Does not apply", undefined, "plan-item-state"),
  blocked: () => translateText("Blocked", undefined, "plan-item-state"),
  next: () => translateText("Up next", undefined, "plan-item-state"),
  open: () => translateText("Not started"),
};

const ITEM_CLASS_NAMES: Readonly<Record<PlanItemState, string | undefined>> = {
  done: styles.itemDone,
  skipped: classNames(styles.itemDone, styles.itemSkipped),
  blocked: styles.itemBlocked,
  next: styles.itemNext,
  open: undefined,
};

/**
 * The task plan of a conversation as it stands, for a pane beside the chat: "Plan · title", how many items are done
 * and blocked ("4 of 5 done · 1 blocked") with a meter of the done ones, and every item with its number, its text and its state (done, does not apply, blocked, up next —
 * the first open item — or not started). Nested items are indented by their depth.
 */
export const TaskPlanPane = (props: TaskPlanPaneProps) => {
  const { title, items, note, itemSources, onSelectItem, className } = props;
  const format = useTraceFormat();
  const counts = readTaskPlanCounts({ itemCount: props.itemCount, doneItemCount: props.doneCount, blockedItemCount: props.blockedCount, items });
  const itemCount = counts.total;
  const doneCount = counts.done;
  const progressText = describeTaskPlanProgress(counts, format);
  const firstOpenIndex = items.findIndex((item) => item.status !== "done" && item.status !== "not_applicable" && item.status !== "blocked");
  return (
    <div className={classNames(styles.plan, className)} data-testid="trace-task-plan-pane">
      <div className={styles.head}>
        {/* A model that names its plan after the whole request gives a long title: two lines, the rest as tooltip. */}
        <span className={classNames(styles.title, styles.titleClamped)} title={title ?? undefined}>
          {title ? `${translateText("Plan")} · ${title}` : translateText("Plan")}
        </span>
        <span className={styles.grow} />
        {itemCount > 0 ? (
          <span className={styles.quiet}>
            {progressText}
          </span>
        ) : null}
      </div>
      {itemCount > 0 ? (
        <div
          className={styles.meter}
          role="progressbar"
          aria-valuemin={0}
          aria-valuemax={itemCount}
          aria-valuenow={doneCount}
          aria-label={progressText}
        >
          <span className={styles.meterFill} style={{ width: `${(doneCount / itemCount) * 100}%` }} />
        </div>
      ) : null}
      {note ? <div className={styles.quiet}>{note}</div> : null}
      {items.length > 0 ? (
        <ol className={styles.items}>
          {items.map((item, index) => {
            const state = readItemState(item.status, index === firstOpenIndex);
            const source = item.key ? itemSources?.[item.key] : undefined;
            return (
              <li
                key={item.key || index}
                className={classNames(styles.item, ITEM_CLASS_NAMES[state])}
                style={{ paddingLeft: `${Math.max(0, item.depth ?? 0) * 18}px` }}
                data-plan-item-state={state}
                aria-current={state === "next" ? "step" : undefined}
              >
                <span className={styles.box} role="img" aria-label={ITEM_STATE_LABELS[state]()}>
                  {state === "done" ? <Icon name="stepDone" pixelSize={11} /> : null}
                  {state === "skipped" ? <Icon name="dash" pixelSize={11} /> : null}
                  {state === "blocked" ? <Icon name="exclamation" pixelSize={11} /> : null}
                </span>
                {item.numberPath ? <span className={styles.number}>{item.numberPath}</span> : null}
                {source !== undefined && onSelectItem !== undefined ? (
                  <button
                    type="button"
                    className={classNames(styles.itemText, styles.itemLink)}
                    title={translateText("Show the step that last changed this item")}
                    data-testid="trace-task-plan-item-link"
                    onClick={() => onSelectItem(item, source)}
                  >
                    {item.title}
                  </button>
                ) : (
                  <span className={styles.itemText}>{item.title}</span>
                )}
                {state === "blocked" ? <span className={classNames(styles.mark, styles.markWarning)}>{ITEM_STATE_LABELS.blocked()}</span> : null}
                {state === "skipped" ? <span className={styles.mark}>{ITEM_STATE_LABELS.skipped()}</span> : null}
              </li>
            );
          })}
        </ol>
      ) : null}
    </div>
  );
};
