import { type ReactNode, useEffect, useMemo, useState } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { describeTaskPlanProgress, readTaskPlanCounts } from "./task-plan-counts";
import { type TaskPlanTreeNode, buildTaskPlanTree, readDefaultExpandedKeys, readVisibleNodes } from "./task-plan-tree";
import { type TaskPlanDetailTarget, TaskPlanDrawer, TaskPlanMark, TaskPlanSegments } from "./TaskPlanDrawer";
import { useTraceFormat } from "./trace-format";
import type { TraceTaskPlanItemSource, TraceTaskPlanRejection } from "./trace-collect";
import type { TraceTaskPlanStepItem } from "./trace-types";
import styles from "./task-plan.module.scss";

export interface TaskPlanPaneProps {
  /** The plan's own title (the request it was made for); it heads the pane. */
  title?: string | null;
  /** The items in the plan's order, each with its `depth`; without them the pane shows the counts alone. */
  items: TraceTaskPlanStepItem[];
  /**
   * Top-level items of the plan, how many of them are done or do not apply, and how many are blocked: the counts of a
   * plan whose items the reader does not have. With items the pane counts their leaves.
   */
  itemCount?: number | null;
  doneCount?: number | null;
  blockedCount?: number | null;
  /** A quiet line under the title (the turn that last updated the plan). */
  note?: ReactNode;
  /**
   * Per item key, the plan update that last changed the item (`TraceTaskPlanSnapshot.itemSources`) and the one it first
   * appeared in: the times of the detail view. With `onSelectItem` the detail view leads to that step in the trace.
   */
  itemSources?: Readonly<Record<string, TraceTaskPlanItemSource>>;
  itemFirstSources?: Readonly<Record<string, TraceTaskPlanItemSource>>;
  onSelectItem?: (item: TraceTaskPlanStepItem, source: TraceTaskPlanItemSource) => void;
  /** Debug level: what refused plan calls told the agent (`TraceTaskPlanSnapshot.rejections`). */
  rejections?: readonly TraceTaskPlanRejection[];
  /** The detail view a host opens the pane on (a deep link); default none. */
  defaultDetail?: TaskPlanDetailTarget | null;
  className?: string;
}

/** The state of a row as `data-plan-item-state` names it (the running step is `next`, a skipped one `skipped`). */
const ROW_STATE_ATTRIBUTES = { done: "done", skipped: "skipped", blocked: "blocked", running: "next", open: "open" } as const;

const TaskPlanRow = (props: {
  node: TaskPlanTreeNode;
  isExpanded: boolean;
  isSelected: boolean;
  waitsForOwner: boolean;
  onToggle: (key: string) => void;
  onOpen: (key: string) => void;
}) => {
  const { node, isExpanded, isSelected, waitsForOwner, onToggle, onOpen } = props;
  const { item, state } = node;
  const isContainer = node.children.length > 0;
  const indent = node.depth * 22;
  const note = !isContainer && (state === "running" || state === "blocked") ? item.statusNote : isContainer && !isExpanded ? item.statusNote : null;
  return (
    <li
      className={classNames(
        styles.row,
        !isContainer && state === "running" && styles.rowRunning,
        !isContainer && state === "blocked" && styles.rowBlocked,
        (state === "done" || state === "skipped") && styles.rowClosed,
        state === "skipped" && styles.rowSkipped,
        isSelected && styles.rowSelected,
      )}
      style={{ paddingLeft: `${indent}px` }}
      data-plan-item-state={ROW_STATE_ATTRIBUTES[state]}
      data-plan-item-key={node.key}
      aria-current={state === "running" && !isContainer ? "step" : undefined}
    >
      {Array.from({ length: node.depth }, (_, level) => (
        <span key={level} className={styles.guide} style={{ left: `${level * 22 + 11}px` }} aria-hidden="true" />
      ))}
      {isContainer ? (
        <button
          type="button"
          className={styles.toggle}
          aria-expanded={isExpanded}
          aria-label={isExpanded ? translateText("Fold the subtasks") : translateText("Show the subtasks")}
          onClick={() => onToggle(node.key)}
        >
          <Icon name={isExpanded ? "chevronDown" : "chevronRight"} pixelSize={13} />
        </button>
      ) : (
        <span className={styles.toggleSpacer} />
      )}
      <button type="button" className={styles.rowButton} onClick={() => onOpen(node.key)} data-testid="trace-task-plan-row">
        <TaskPlanMark node={node} />
        {item.numberPath ? <span className={styles.number}>{item.numberPath}</span> : null}
        <span className={styles.rowText}>
          <span className={styles.rowTitle}>{item.title}</span>
          {note ? <span className={styles.rowNote}>{note}</span> : null}
        </span>
        {isContainer ? (
          <>
            <span className={styles.part}>{`${node.closedLeafCount}/${node.leafCount}`}</span>
            <TaskPlanSegments nodes={node.children} isSmall />
          </>
        ) : null}
        {!isContainer && state === "running" ? (
          <span className={classNames(styles.chip, styles.chipRunning)}>
            {waitsForOwner ? translateText("Up next", undefined, "plan-item-state") : translateText("In progress")}
          </span>
        ) : null}
        {!isContainer && state === "blocked" && item.requiresUserAction ? (
          <span className={classNames(styles.chip, styles.chipOwner)}>{translateText("Waits for you")}</span>
        ) : null}
        {!isContainer && state === "blocked" && !item.requiresUserAction ? (
          <span className={classNames(styles.chip, styles.chipBlocked)}>{translateText("Blocked", undefined, "plan-item-state")}</span>
        ) : null}
        {!isContainer && state === "skipped" ? <span className={styles.chip}>{translateText("Does not apply", undefined, "plan-item-state")}</span> : null}
        <Icon name="chevronRight" pixelSize={12} className={styles.go} />
      </button>
    </li>
  );
};

/**
 * The task plan of a conversation as it stands, for a pane beside the chat. Its head names the plan and its progress
 * over all steps ("6 of 9 done · step 2 of 3", a segment per step), then the plan as a tree: every container shows its
 * part progress ("4/5") and folds; the path of the running step and of a blocked one is open, closed branches are
 * folded. Every item shows its state (done, does not apply, blocked — "waits for you" when only the owner can lift it —,
 * in progress or not started) and the note of a running or blocked step. A click on an item opens its detail view,
 * "Plan details" the plan's ({@link TaskPlanDrawer}): beside the tree in a wide pane, in its place in a narrow one.
 */
export const TaskPlanPane = (props: TaskPlanPaneProps) => {
  const { title, items, note, itemSources, itemFirstSources, onSelectItem, rejections, className } = props;
  const format = useTraceFormat();
  const tree = useMemo(() => buildTaskPlanTree(items), [items]);
  const defaultExpandedKeys = useMemo(() => readDefaultExpandedKeys(tree), [tree]);
  // the reader's own folding wins over the default per container
  const [toggledKeys, setToggledKeys] = useState<ReadonlySet<string>>(() => new Set());
  const [detail, setDetail] = useState<TaskPlanDetailTarget | null>(props.defaultDetail ?? null);
  const expandedKeys = useMemo(() => {
    const keys = new Set(defaultExpandedKeys);
    toggledKeys.forEach((key) => (keys.has(key) ? keys.delete(key) : keys.add(key)));
    return keys;
  }, [defaultExpandedKeys, toggledKeys]);
  // an item shown in the detail view that leaves the plan closes the view
  useEffect(() => {
    if (detail?.kind === "item" && !tree.byKey.has(detail.key)) setDetail(null);
  }, [detail, tree]);

  const counts =
    items.length > 0
      ? { total: tree.leafCount, done: tree.closedLeafCount, blocked: tree.blockedLeafCount, open: tree.leafCount - tree.closedLeafCount - tree.blockedLeafCount }
      : readTaskPlanCounts({ itemCount: props.itemCount, doneItemCount: props.doneCount, blockedItemCount: props.blockedCount, items });
  const progressText = describeTaskPlanProgress(counts, format);
  const visibleNodes = readVisibleNodes(tree, expandedKeys);
  const waitsForOwner = tree.nodes.some((node) => node.children.length === 0 && node.state === "blocked" && node.item.requiresUserAction);
  const selectedKey = detail?.kind === "item" ? detail.key : null;
  const isFinished = counts.total > 0 && counts.done === counts.total;
  const toggle = (key: string) =>
    setToggledKeys((previous) => {
      const next = new Set(previous);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });
  const openItem = (key: string) => {
    // the path of an item opened in the detail view is unfolded in the tree
    setDetail({ kind: "item", key });
    const node = tree.byKey.get(key);
    const foldedAncestors: string[] = [];
    for (let ancestor = node?.parent ?? null; ancestor !== null; ancestor = ancestor.parent) {
      if (!expandedKeys.has(ancestor.key)) foldedAncestors.push(ancestor.key);
    }
    if (foldedAncestors.length === 0) return;
    setToggledKeys((previous) => {
      const next = new Set(previous);
      // a folded ancestor is either one the reader folded (toggled) or one folded by default: flip it
      foldedAncestors.forEach((ancestorKey) => (next.has(ancestorKey) ? next.delete(ancestorKey) : next.add(ancestorKey)));
      return next;
    });
  };

  return (
    <div className={classNames(styles.pane, className)} data-testid="trace-task-plan-pane">
      <div className={classNames(styles.layout, detail !== null && styles.layoutWithDetail)}>
        <div className={styles.main}>
          <div className={styles.head}>
            <div className={styles.headText}>
              {/* A model that names its plan after the whole request gives a long title: two lines, the rest as tooltip. */}
              <span className={styles.title} title={title ?? undefined}>
                {title || translateText("Plan")}
              </span>
              {note ? <span className={styles.sub}>{note}</span> : null}
            </div>
            <button
              type="button"
              className={classNames(styles.pill, detail?.kind === "plan" && styles.pillOn)}
              aria-pressed={detail?.kind === "plan"}
              onClick={() => setDetail(detail?.kind === "plan" ? null : { kind: "plan" })}
              data-testid="trace-task-plan-details"
            >
              <Icon name="details" pixelSize={14} />
              {translateText("Plan details")}
            </button>
          </div>
          {counts.total > 0 ? (
            <div className={styles.progress}>
              <div className={styles.progressLine}>
                <span>{progressText}</span>
                {tree.roots.length > 1 ? (
                  <span className={styles.quiet}>
                    {"· "}
                    {isFinished
                      ? translateText("Finished")
                      : translateText("step %current% of %total%", {
                          current: format.number(Math.min(tree.currentTopLevelPosition, tree.roots.length)),
                          total: format.number(tree.roots.length),
                        })}
                  </span>
                ) : null}
                <span className={styles.grow} />
                {waitsForOwner ? <span className={classNames(styles.chip, styles.chipOwner)}>{translateText("Waits for you")}</span> : null}
              </div>
              {items.length > 0 ? (
                <div role="progressbar" aria-valuemin={0} aria-valuemax={counts.total} aria-valuenow={counts.done} aria-label={progressText}>
                  <TaskPlanSegments nodes={tree.roots} />
                </div>
              ) : null}
            </div>
          ) : null}
          {visibleNodes.length > 0 ? (
            <ol className={styles.tree}>
              {visibleNodes.map((node) => (
                <TaskPlanRow
                  key={node.key}
                  node={node}
                  isExpanded={expandedKeys.has(node.key)}
                  isSelected={node.key === selectedKey}
                  waitsForOwner={waitsForOwner}
                  onToggle={toggle}
                  onOpen={openItem}
                />
              ))}
            </ol>
          ) : null}
        </div>
        {detail !== null ? (
          <TaskPlanDrawer
            target={detail}
            tree={tree}
            title={title}
            itemSources={itemSources}
            itemFirstSources={itemFirstSources}
            rejections={rejections}
            onNavigate={(target) => (target.kind === "item" ? openItem(target.key) : setDetail(target))}
            onClose={() => setDetail(null)}
            onShowSource={onSelectItem ? (node, source) => onSelectItem(node.item, source) : undefined}
          />
        ) : null}
      </div>
    </div>
  );
};
