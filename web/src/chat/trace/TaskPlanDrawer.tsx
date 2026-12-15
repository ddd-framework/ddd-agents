import type { CSSProperties, ReactNode } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import type { TaskPlanNodeState, TaskPlanTree, TaskPlanTreeNode } from "./task-plan-tree";
import { readNeighbours } from "./task-plan-tree";
import type { TraceTaskPlanItemSource, TraceTaskPlanRejection } from "./trace-collect";
import { readTraceMoment, useTraceFormat } from "./trace-format";
import styles from "./task-plan.module.scss";

/** What the detail view shows: the plan, or one item by its key. */
export type TaskPlanDetailTarget = { kind: "plan" } | { kind: "item"; key: string };

export interface TaskPlanDrawerProps {
  target: TaskPlanDetailTarget;
  tree: TaskPlanTree;
  /** The plan's title: the request it was made for. */
  title?: string | null;
  /** Per item key, the plan update that last changed it and the one it first appeared in. */
  itemSources?: Readonly<Record<string, TraceTaskPlanItemSource>>;
  itemFirstSources?: Readonly<Record<string, TraceTaskPlanItemSource>>;
  /** Debug level: what refused plan calls told the agent. */
  rejections?: readonly TraceTaskPlanRejection[];
  /** When the plan was last updated (a server date-time). */
  updatedAt?: string | null;
  onNavigate: (target: TaskPlanDetailTarget) => void;
  onClose: () => void;
  /** Leads to the plan update in the trace; without it the times are plain text. */
  onShowSource?: (node: TaskPlanTreeNode, source: TraceTaskPlanItemSource) => void;
}

const STATE_LABELS: Readonly<Record<TaskPlanNodeState, () => string>> = {
  done: () => translateText("Done"),
  skipped: () => translateText("Does not apply", undefined, "plan-item-state"),
  blocked: () => translateText("Blocked", undefined, "plan-item-state"),
  running: () => translateText("In progress"),
  open: () => translateText("Not started"),
};

/** The state mark of an item: a ring, filled to the closed share for an open container. */
export const TaskPlanMark = ({ node }: { node: TaskPlanTreeNode }) => {
  const { state } = node;
  const isPart = node.children.length > 0 && state === "open" && node.closedLeafCount > 0;
  const style = isPart ? ({ "--agents-task-plan-part": `${Math.round((node.closedLeafCount / node.leafCount) * 100)}%` } as CSSProperties) : undefined;
  return (
    <span
      className={classNames(
        styles.mark,
        state === "done" && styles.markDone,
        state === "skipped" && styles.markSkipped,
        state === "blocked" && styles.markBlocked,
        state === "running" && styles.markRunning,
        isPart && styles.markPart,
      )}
      style={style}
      role="img"
      aria-label={STATE_LABELS[state]()}
    >
      {state === "done" ? <Icon name="stepDone" pixelSize={11} /> : null}
      {state === "skipped" ? <Icon name="dash" pixelSize={11} /> : null}
      {state === "blocked" ? <Icon name="exclamation" pixelSize={11} /> : null}
    </span>
  );
};

/** The leaves of nodes as small segments, one per leaf, coloured by its state. */
export const TaskPlanSegments = ({ nodes, isSmall }: { nodes: readonly TaskPlanTreeNode[]; isSmall?: boolean }) => {
  const leaves: TaskPlanTreeNode[] = [];
  const collect = (level: readonly TaskPlanTreeNode[]) => level.forEach((node) => (node.children.length > 0 ? collect(node.children) : leaves.push(node)));
  collect(nodes);
  return (
    <span className={classNames(styles.segments, isSmall && styles.segmentsSmall)} aria-hidden="true">
      {leaves.map((leaf) => (
        <span
          key={leaf.key}
          className={classNames(
            styles.segment,
            leaf.state === "done" && styles.segmentDone,
            leaf.state === "skipped" && styles.segmentSkipped,
            leaf.state === "blocked" && styles.segmentBlocked,
            leaf.state === "running" && styles.segmentRunning,
          )}
        />
      ))}
    </span>
  );
};

const Section = (props: { icon?: Parameters<typeof Icon>[0]["name"]; title: string; isDebug?: boolean; tone?: "running" | "blocked" | "done" | "criterion"; extra?: ReactNode; children: ReactNode }) => (
  <section
    className={classNames(
      styles.section,
      props.tone === "running" && styles.sectionRunning,
      props.tone === "blocked" && styles.sectionBlocked,
      props.tone === "done" && styles.sectionDone,
      props.tone === "criterion" && styles.sectionCriterion,
    )}
  >
    <h4 className={styles.sectionHead}>
      {props.icon ? <Icon name={props.icon} pixelSize={13} /> : null}
      {props.title}
      {props.isDebug ? <span className={classNames(styles.chip, styles.chipDebug)}>{translateText("Debug")}</span> : null}
      {props.extra}
    </h4>
    {props.children}
  </section>
);

/** "Turn 3 · 10:06" for a plan update. */
const useDescribeSource = () => {
  const format = useTraceFormat();
  return (source: TraceTaskPlanItemSource): string => {
    const moment = readTraceMoment(source.startedAt ?? null);
    return moment === null
      ? translateText("Turn %number%", { number: format.number(source.turnNumber) })
      : translateText("Turn %number% · %time%", { number: format.number(source.turnNumber), time: format.time(moment) });
  };
};

/** The note of an item's state; a container that has none names the step that runs or blocks below it. */
const readStateNote = (node: TaskPlanTreeNode): string | null => {
  const note = node.item.statusNote ?? null;
  if (note) return note;
  if (node.children.length > 0) {
    const leaf = findLeafInState(node, "blocked") ?? findLeafInState(node, "running");
    if (leaf) return `${leaf.item.numberPath ?? leaf.key} ${leaf.item.title}${leaf.item.statusNote ? `: ${leaf.item.statusNote}` : ""}`;
  }
  if (node.state === "running") return translateText("The agent works on this step now.");
  if (node.state === "open") return translateText("Not started yet.");
  return null;
};

const findLeafInState = (node: TaskPlanTreeNode, state: TaskPlanNodeState): TaskPlanTreeNode | null => {
  if (node.children.length === 0) return node.state === state ? node : null;
  for (const child of node.children) {
    const leaf = findLeafInState(child, state);
    if (leaf) return leaf;
  }
  return null;
};

const STATE_NOTE_TITLES: Readonly<Record<TaskPlanNodeState, () => string>> = {
  done: () => translateText("Result"),
  skipped: () => translateText("Why it does not apply"),
  blocked: () => translateText("Reason"),
  running: () => translateText("Now"),
  open: () => translateText("Status"),
};

const ItemDetail = (props: TaskPlanDrawerProps & { node: TaskPlanTreeNode }) => {
  const { node, onNavigate, itemSources, itemFirstSources, rejections, onShowSource } = props;
  const describeSource = useDescribeSource();
  const { item } = node;
  const note = readStateNote(node);
  const tone = node.state === "running" ? "running" : node.state === "blocked" ? "blocked" : node.state === "done" ? "done" : undefined;
  const firstSource = itemFirstSources?.[node.key];
  const lastSource = itemSources?.[node.key];
  const itemRejections = (rejections ?? []).filter((rejection) => rejection.itemKey === node.key || rejection.itemKey === item.numberPath);
  const isDebugShown = item.instruction != null || (item.declarations?.length ?? 0) > 0 || (item.skillNames?.length ?? 0) > 0 || itemRejections.length > 0;
  const subtaskCount = node.children.length;
  return (
    <>
      <div className={styles.detailHead}>
        <span className={styles.eyebrow}>
          {translateText("Step %number%", { number: item.numberPath ?? node.key })}
          {node.parent ? (
            <>
              <span aria-hidden="true">·</span>
              <span>{translateText("part of")}</span>
              <button type="button" className={styles.eyebrowLink} onClick={() => onNavigate({ kind: "item", key: node.parent!.key })}>
                {`${node.parent.item.numberPath ?? node.parent.key} ${node.parent.item.title}`}
              </button>
            </>
          ) : null}
          {subtaskCount > 0 ? (
            <>
              <span aria-hidden="true">·</span>
              <span>
                {subtaskCount === 1
                  ? translateText("%count% subtasks", { count: subtaskCount }, "plan-subtasks-one")
                  : translateText("%count% subtasks", { count: subtaskCount }, "plan-subtasks-other")}
              </span>
            </>
          ) : null}
        </span>
        <h3 className={styles.detailTitle} data-testid="trace-task-plan-detail-title">
          {item.title}
        </h3>
      </div>

      <Section title={`${STATE_LABELS[node.state]()} · ${STATE_NOTE_TITLES[node.state]()}`} tone={tone}>
        {note ? <p className={styles.text}>{note}</p> : null}
        {item.requiresUserAction || item.retryable || item.isPreResolvedAtSeed ? (
          <div className={styles.flags}>
            {item.requiresUserAction ? <span className={classNames(styles.chip, styles.chipOwner)}>{translateText("Waits for you")}</span> : null}
            {item.retryable ? <span className={styles.chip}>{translateText("Can be tried again")}</span> : null}
            {item.isPreResolvedAtSeed ? <span className={styles.chip}>{translateText("Already done at the start")}</span> : null}
          </div>
        ) : null}
      </Section>

      {subtaskCount > 0 ? (
        <Section
          icon="steps"
          title={translateText("Subtasks")}
          extra={<span className={styles.chip}>{`${node.closedLeafCount}/${node.leafCount}`}</span>}
        >
          <TaskPlanSegments nodes={node.children} />
          <ul className={styles.miniList}>
            {node.children.map((child) => (
              <li key={child.key}>
                <button type="button" className={styles.miniRow} onClick={() => onNavigate({ kind: "item", key: child.key })}>
                  <TaskPlanMark node={child} />
                  <span className={styles.number}>{child.item.numberPath ?? child.key}</span>
                  <span className={styles.miniTitle}>{child.item.title}</span>
                  <span className={styles.miniState}>
                    {child.children.length > 0 ? `${child.closedLeafCount}/${child.leafCount}` : STATE_LABELS[child.state]()}
                  </span>
                </button>
              </li>
            ))}
          </ul>
        </Section>
      ) : null}

      <Section
        icon="check"
        title={translateText("Done when")}
        tone="criterion"
        extra={
          node.children.length === 0 && item.closesItself ? (
            <span className={classNames(styles.chip, styles.chipRunning)}>{translateText("Closes itself")}</span>
          ) : null
        }
      >
        <p className={styles.text}>
          {node.children.length > 0
            ? translateText("every subtask is done or does not apply. The step then closes itself.")
            : item.closesItself
              ? translateText("the record shows it: a completed call, a widget or a delivered answer. The platform ticks it off, not the agent.")
              : translateText("the agent ticks it off with what it produced.")}
        </p>
        {item.doneCriterion ? (
          <dl className={styles.facts}>
            <dt>{translateText("Criterion")}</dt>
            <dd className={styles.mono}>{item.doneCriterion}</dd>
          </dl>
        ) : null}
      </Section>

      <Section icon="clock" title={translateText("Origin and times")}>
        <dl className={styles.facts}>
          <dt>{translateText("Origin", undefined, "task-plan-origin")}</dt>
          <dd>{item.isSeeded ? translateText("Seeded from the purpose") : translateText("Added by the agent")}</dd>
          {item.customerProgressStepKey ? (
            <>
              <dt>{translateText("Customer step")}</dt>
              <dd className={styles.mono}>{item.customerProgressStepKey}</dd>
            </>
          ) : null}
          {firstSource ? (
            <>
              <dt>{translateText("Created")}</dt>
              <dd>{describeSource(firstSource)}</dd>
            </>
          ) : null}
          {lastSource ? (
            <>
              <dt>{translateText("Last changed")}</dt>
              <dd>
                {describeSource(lastSource)}
                {onShowSource ? (
                  <>
                    {" · "}
                    <button
                      type="button"
                      className={styles.link}
                      data-testid="trace-task-plan-item-link"
                      title={translateText("Show the step that last changed this item")}
                      onClick={() => onShowSource(node, lastSource)}
                    >
                      {translateText("in the trace")}
                    </button>
                  </>
                ) : null}
              </dd>
            </>
          ) : null}
          {item.wasClosedByPlatform ? (
            <>
              <dt>{translateText("Closed by")}</dt>
              <dd>{translateText("the platform")}</dd>
            </>
          ) : null}
        </dl>
      </Section>

      {isDebugShown ? (
        <>
          {item.instruction ? (
            <Section icon="ai" title={translateText("Instruction to the agent")} isDebug>
              <p className={classNames(styles.text, styles.mono)}>{item.instruction}</p>
            </Section>
          ) : null}
          {(item.declarations?.length ?? 0) > 0 || (item.skillNames?.length ?? 0) > 0 || item.evidenceMessageIndex != null || item.platformResolvedAtMessageIndex != null ? (
            <Section icon="code" title={translateText("Fields")} isDebug>
              <dl className={styles.facts}>
                {(item.declarations ?? []).map((declaration) => (
                  <FactRow key={declaration.name} name={declaration.name} value={declaration.value} />
                ))}
                {(item.skillNames?.length ?? 0) > 0 ? <FactRow name="skillNames" value={(item.skillNames ?? []).join(", ")} /> : null}
                {item.evidenceMessageIndex != null ? <FactRow name="evidenceMessageIndex" value={String(item.evidenceMessageIndex)} /> : null}
                {item.platformResolvedAtMessageIndex != null ? (
                  <FactRow name="platformResolvedAtMessageIndex" value={String(item.platformResolvedAtMessageIndex)} />
                ) : null}
              </dl>
            </Section>
          ) : null}
          {itemRejections.length > 0 ? <RejectionsSection rejections={itemRejections} /> : null}
        </>
      ) : null}
    </>
  );
};

const FactRow = ({ name, value }: { name: string; value: string }) => (
  <>
    <dt className={styles.mono}>{name}</dt>
    <dd className={styles.mono}>{value}</dd>
  </>
);

const RejectionsSection = ({ rejections }: { rejections: readonly TraceTaskPlanRejection[] }) => {
  const describeSource = useDescribeSource();
  return (
    <Section icon="exclamation" title={translateText("Rejected plan changes")} isDebug>
      {rejections.map((rejection, position) => (
        <div key={`${rejection.source.stepKey}:${position}`} className={styles.rejection}>
          <span className={styles.quiet}>{[describeSource(rejection.source), rejection.toolName].filter(Boolean).join(" · ")}</span>
          <span className={classNames(styles.text, styles.mono)}>{rejection.line}</span>
        </div>
      ))}
    </Section>
  );
};

const PlanDetail = (props: TaskPlanDrawerProps) => {
  const { tree, title, onNavigate, itemFirstSources, itemSources, rejections } = props;
  const format = useTraceFormat();
  const describeSource = useDescribeSource();
  const isFinished = tree.leafCount > 0 && tree.closedLeafCount + tree.blockedLeafCount === tree.leafCount && tree.blockedLeafCount === 0;
  const openCount = tree.leafCount - tree.closedLeafCount - tree.blockedLeafCount;
  const doneCount = tree.closedLeafCount - tree.skippedLeafCount;
  const sources = Object.values(itemFirstSources ?? {});
  const firstSource = sources.reduce<TraceTaskPlanItemSource | null>(
    (earliest, source) => (earliest === null || source.turnNumber < earliest.turnNumber ? source : earliest),
    null,
  );
  const lastSource = Object.values(itemSources ?? {}).reduce<TraceTaskPlanItemSource | null>(
    (latest, source) => (latest === null || source.turnNumber >= latest.turnNumber ? source : latest),
    null,
  );
  const seededCount = tree.nodes.filter((node) => node.item.isSeeded).length;
  const addedNodes = seededCount > 0 ? tree.nodes.filter((node) => !node.item.isSeeded) : [];
  const leaves = tree.nodes.filter((node) => node.children.length === 0);
  const share = tree.leafCount > 0 ? Math.round((tree.closedLeafCount / tree.leafCount) * 100) : 0;
  return (
    <>
      <div className={styles.detailHead}>
        <span className={styles.eyebrow}>{translateText("Work plan")}</span>
        <h3 className={styles.detailTitle} data-testid="trace-task-plan-detail-title">
          {title || translateText("Plan")}
        </h3>
      </div>
      <section className={styles.section}>
        <div className={styles.head}>
          <span className={styles.ring} style={{ "--agents-task-plan-part": `${share}%` } as CSSProperties}>
            <b>{`${tree.closedLeafCount}/${tree.leafCount}`}</b>
          </span>
          <div className={styles.headText} style={{ gap: "calc(0.375 * var(--agents-font-size-base, 16px))" }}>
            <b>{translateText("%done% of %total% steps", { done: format.number(tree.closedLeafCount), total: format.number(tree.leafCount) })}</b>
            <div className={styles.flags}>
              <span className={classNames(styles.chip, isFinished ? styles.chipDone : tree.blockedLeafCount > 0 ? styles.chipBlocked : styles.chipRunning)}>
                {isFinished ? translateText("Finished") : tree.blockedLeafCount > 0 ? STATE_LABELS.blocked() : STATE_LABELS.running()}
              </span>
              {doneCount > 0 ? <span className={styles.chip}>{translateText("%count% done", { count: format.number(doneCount) })}</span> : null}
              {tree.skippedLeafCount > 0 ? (
                <span className={styles.chip}>{translateText("%count% do not apply", { count: format.number(tree.skippedLeafCount) })}</span>
              ) : null}
              {openCount > 0 ? <span className={styles.chip}>{translateText("%count% open", { count: format.number(openCount) })}</span> : null}
            </div>
          </div>
        </div>
        <TaskPlanSegments nodes={tree.roots} />
      </section>
      {isFinished ? (
        <Section icon="check" title={translateText("Result")}>
          {leaves.map((leaf) => (
            <div key={leaf.key} className={styles.outcome}>
              <TaskPlanMark node={leaf} />
              <span>
                <b>{leaf.item.title}</b>
                {leaf.item.statusNote ? <span className={styles.quiet}>{` · ${leaf.item.statusNote}`}</span> : null}
              </span>
            </div>
          ))}
        </Section>
      ) : (
        <Section icon="steps" title={translateText("Steps")}>
          <ul className={styles.miniList}>
            {tree.roots.map((root) => (
              <li key={root.key}>
                <button type="button" className={styles.miniRow} onClick={() => onNavigate({ kind: "item", key: root.key })}>
                  <TaskPlanMark node={root} />
                  <span className={styles.number}>{root.item.numberPath ?? root.key}</span>
                  <span className={styles.miniTitle}>{root.item.title}</span>
                  <span className={styles.miniState}>
                    {root.children.length > 0 ? `${root.closedLeafCount}/${root.leafCount}` : STATE_LABELS[root.state]()}
                  </span>
                </button>
              </li>
            ))}
          </ul>
        </Section>
      )}
      <Section icon="clock" title={translateText("Times and origin")}>
        <dl className={styles.facts}>
          {firstSource ? (
            <>
              <dt>{translateText("Created")}</dt>
              <dd>{describeSource(firstSource)}</dd>
            </>
          ) : null}
          {lastSource ? (
            <>
              <dt>{translateText("Last changed")}</dt>
              <dd>{describeSource(lastSource)}</dd>
            </>
          ) : null}
          <dt>{translateText("Origin", undefined, "task-plan-origin")}</dt>
          <dd>
            {seededCount > 0
              ? translateText("Seeded from the purpose: %seeded% of %total% items", { seeded: format.number(seededCount), total: format.number(tree.nodes.length) })
              : translateText("Made by the agent")}
          </dd>
          {addedNodes.length > 0 ? (
            <>
              <dt>{translateText("Added by the agent")}</dt>
              <dd>{addedNodes.map((node) => `${node.item.numberPath ?? node.key} ${node.item.title}`).join(", ")}</dd>
            </>
          ) : null}
        </dl>
      </Section>
      {(rejections?.length ?? 0) > 0 ? <RejectionsSection rejections={rejections ?? []} /> : null}
    </>
  );
};

/**
 * The detail view of the work plan, for the plan or for one item. The plan: its goal (the request it was made for),
 * its progress with the counts, its result once finished (every step with its note), when it was made and changed and
 * where its items came from. An item: its state with the note (what was produced, why it is blocked, why it does not
 * apply) and whether it waits for the owner, its subtasks with their part progress, when it is done (by its subtasks,
 * by the record, by the agent's tick), its origin and times; at the debug level the agent's instruction, the seeded
 * declarations and the rejected plan changes that name it. The head leads back to the plan, up to the parent and to the
 * item before and after it in the plan.
 */
export const TaskPlanDrawer = (props: TaskPlanDrawerProps) => {
  const { target, tree, onNavigate, onClose } = props;
  const node = target.kind === "item" ? tree.byKey.get(target.key) ?? null : null;
  const neighbours = node ? readNeighbours(tree, node.key) : { previous: null, next: null };
  return (
    <aside className={styles.detail} data-testid="trace-task-plan-detail" aria-label={translateText("Details")}>
      <div className={styles.detailNav}>
        {node ? (
          <button type="button" className={styles.pill} onClick={() => onNavigate({ kind: "plan" })}>
            <Icon name="arrowLeft" pixelSize={13} />
            {translateText("Plan")}
          </button>
        ) : null}
        <span className={styles.grow} />
        {node?.parent ? (
          <button
            type="button"
            className={styles.pill}
            title={translateText("Parent step")}
            onClick={() => onNavigate({ kind: "item", key: node.parent!.key })}
          >
            <Icon name="arrowUp" pixelSize={13} />
            {node.parent.item.numberPath ?? node.parent.key}
          </button>
        ) : null}
        {node ? (
          <>
            <button
              type="button"
              className={classNames(styles.pill, styles.pillSquare)}
              title={translateText("Previous step")}
              aria-label={translateText("Previous step")}
              disabled={neighbours.previous === null}
              onClick={() => neighbours.previous && onNavigate({ kind: "item", key: neighbours.previous.key })}
            >
              <Icon name="caretUp" pixelSize={13} />
            </button>
            <button
              type="button"
              className={classNames(styles.pill, styles.pillSquare)}
              title={translateText("Next step")}
              aria-label={translateText("Next step")}
              disabled={neighbours.next === null}
              onClick={() => neighbours.next && onNavigate({ kind: "item", key: neighbours.next.key })}
            >
              <Icon name="caretDown" pixelSize={13} />
            </button>
          </>
        ) : null}
        <button
          type="button"
          className={classNames(styles.pill, styles.pillSquare)}
          title={translateText("Close")}
          aria-label={translateText("Close")}
          onClick={onClose}
        >
          <Icon name="close" pixelSize={13} />
        </button>
      </div>
      {node ? <ItemDetail {...props} node={node} /> : <PlanDetail {...props} />}
    </aside>
  );
};
