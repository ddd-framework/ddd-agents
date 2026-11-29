import { useId } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { TraceChevron, useTraceDisclosure } from "./trace-parts";
import styles from "./trace-steps.module.scss";

export type TaskPlanItemState = "done" | "current" | "open";

export interface TaskPlanItem {
  /** A stable key; default: the item's position. */
  key?: string;
  text: string;
  state: TaskPlanItemState;
}

export interface TaskPlanRowProps {
  /** The plan's title. Default: "Plan". */
  title?: string | null;
  items: TaskPlanItem[];
  /**
   * The counts of a plan whose items the reader does not have (the trace names how many items a plan holds and how
   * many are done, not their texts): with no items the row is the head alone, "Plan · 3 of 5".
   */
  doneCount?: number | null;
  totalCount?: number | null;
  /** Controls the list; without it the row keeps its own state, starting at `defaultOpen` (open). */
  isOpen?: boolean;
  defaultOpen?: boolean;
  onOpenChange?: (isOpen: boolean) => void;
  className?: string;
}

const ITEM_STATE_LABELS: Readonly<Record<TaskPlanItemState, () => string>> = {
  done: () => translateText("Done"),
  current: () => translateText("In progress"),
  open: () => translateText("Not started"),
};

/**
 * The agent's task plan as a checklist: a head "Plan · 2 of 5" that folds the items, each done (checked, quiet),
 * current (ringed, strong) or open.
 */
export const TaskPlanRow = (props: TaskPlanRowProps) => {
  const { title, items, isOpen, defaultOpen = true, onOpenChange, className } = props;
  const [shownIsOpen, toggle] = useTraceDisclosure(isOpen, defaultOpen, onOpenChange);
  const listId = useId();
  if (items.length === 0) {
    // The head alone: nothing to open.
    if (props.totalCount == null || props.totalCount <= 0) return null;
    return (
      <div className={classNames(styles.plan, className)} data-testid="trace-task-plan">
        <div className={classNames(styles.planHead, styles.planHeadStatic)}>
          <Icon name="steps" pixelSize={14} className={styles.rowIcon} />
          <span className={styles.planTitle}>{title || translateText("Plan")}</span>
          <span className={styles.planProgress}>
            {translateText("%done% of %total%", { done: Math.min(props.doneCount ?? 0, props.totalCount), total: props.totalCount })}
          </span>
        </div>
      </div>
    );
  }
  const doneCount = items.filter((item) => item.state === "done").length;
  return (
    <div className={classNames(styles.plan, className)} data-testid="trace-task-plan">
      <button type="button" className={styles.planHead} aria-expanded={shownIsOpen} aria-controls={listId} onClick={toggle}>
        <Icon name="steps" pixelSize={14} className={styles.rowIcon} />
        <span className={styles.planTitle}>{title || translateText("Plan")}</span>
        <span className={styles.planProgress}>{translateText("%done% of %total%", { done: doneCount, total: items.length })}</span>
        <span className={styles.metaGrow} />
        <TraceChevron isOpen={shownIsOpen} />
      </button>
      {shownIsOpen ? (
        <ul id={listId} className={styles.planItems}>
          {items.map((item, index) => (
            <li
              key={item.key ?? index}
              className={classNames(
                styles.planItem,
                item.state === "done" && styles.planItemDone,
                item.state === "current" && styles.planItemCurrent,
              )}
              data-plan-item-state={item.state}
              aria-current={item.state === "current" ? "step" : undefined}
            >
              <span className={styles.planBox} role="img" aria-label={ITEM_STATE_LABELS[item.state]()}>
                {item.state === "done" ? <Icon name="stepDone" pixelSize={11} /> : null}
              </span>
              <span>{item.text}</span>
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
};
