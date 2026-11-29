import type { ReactNode } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { useTraceFormat } from "./trace-format";
import type { TraceTaskPlanStepItem } from "./trace-types";
import styles from "./trace-pane.module.scss";

export interface TaskPlanPaneProps {
  /** The plan's own title ("Support.Ticket"); it follows the word "Plan". */
  title?: string | null;
  /** The items in the plan's order; without them the pane shows the counts alone. */
  items: TraceTaskPlanStepItem[];
  /** Items of the plan, and how many of them are done or do not apply. Default: counted from `items`. */
  itemCount?: number | null;
  doneCount?: number | null;
  /** A quiet line under the head (the turn that last updated the plan). */
  note?: ReactNode;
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
 * with a meter, and every item with its number, its text and its state (done, does not apply, blocked, up next —
 * the first open item — or not started). Nested items are indented by their depth.
 */
export const TaskPlanPane = (props: TaskPlanPaneProps) => {
  const { title, items, note, className } = props;
  const format = useTraceFormat();
  const itemCount = props.itemCount ?? items.length;
  const doneCount = Math.min(
    props.doneCount ?? items.filter((item) => item.status === "done" || item.status === "not_applicable").length,
    itemCount,
  );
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
            {translateText("%done% of %total% done", { done: format.number(doneCount), total: format.number(itemCount) })}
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
          aria-label={translateText("%done% of %total% done", { done: format.number(doneCount), total: format.number(itemCount) })}
        >
          <span className={styles.meterFill} style={{ width: `${(doneCount / itemCount) * 100}%` }} />
        </div>
      ) : null}
      {note ? <div className={styles.quiet}>{note}</div> : null}
      {items.length > 0 ? (
        <ol className={styles.items}>
          {items.map((item, index) => {
            const state = readItemState(item.status, index === firstOpenIndex);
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
                <span className={styles.itemText}>{item.title}</span>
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
