import type { TraceTaskPlanStepItem } from "./trace-types";

/**
 * Where an item of the task plan stands, as the work plan draws it: done, does not apply (skipped), blocked, running
 * (the first open leaf: the step the agent works on now) or open.
 */
export type TaskPlanNodeState = "done" | "skipped" | "blocked" | "running" | "open";

/** One item of the plan in its tree: its children, its state and the part of its leaves that is closed. */
export interface TaskPlanTreeNode {
  item: TraceTaskPlanStepItem;
  key: string;
  depth: number;
  parent: TaskPlanTreeNode | null;
  children: TaskPlanTreeNode[];
  state: TaskPlanNodeState;
  /** Leaves below the node (the node itself for a leaf) that are done or do not apply, and all of them. */
  closedLeafCount: number;
  leafCount: number;
}

/** The plan as a tree, with the counts the work plan shows. */
export interface TaskPlanTree {
  roots: TaskPlanTreeNode[];
  /** Every node in plan order (depth first). */
  nodes: TaskPlanTreeNode[];
  byKey: ReadonlyMap<string, TaskPlanTreeNode>;
  /** The running leaf (the first open leaf), null when none is open. */
  running: TaskPlanTreeNode | null;
  /** All leaves, the closed ones (done or does not apply), the blocked and the skipped ones. */
  leafCount: number;
  closedLeafCount: number;
  blockedLeafCount: number;
  skippedLeafCount: number;
  /** The position of the top-level item the plan works on (1-based; the count of top-level items when all are closed). */
  currentTopLevelPosition: number;
}

const CLOSED_STATES: readonly TaskPlanNodeState[] = ["done", "skipped"];

/** The status the plan shows for an item: the server's derived status, else the item's own. */
export const readShownStatus = (item: Pick<TraceTaskPlanStepItem, "status" | "shownStatus">): string =>
  (item.shownStatus ?? item.status ?? "open").toLowerCase();

const readBaseState = (status: string): Exclude<TaskPlanNodeState, "running"> => {
  if (status === "done" || status === "completed") return "done";
  if (status === "not_applicable" || status === "skipped" || status === "cancelled") return "skipped";
  if (status === "blocked") return "blocked";
  return "open";
};

/**
 * Builds the tree of a plan's items (in plan order, each with its `depth`): a node's parent is the nearest item before
 * it with a smaller depth. A container whose server sends no derived status derives its state from its children
 * (blocked when a child is blocked and none open, done when all are closed). The first open leaf outside a closed
 * container is the running step.
 */
export const buildTaskPlanTree = (items: readonly TraceTaskPlanStepItem[]): TaskPlanTree => {
  const roots: TaskPlanTreeNode[] = [];
  const nodes: TaskPlanTreeNode[] = [];
  const byKey = new Map<string, TaskPlanTreeNode>();
  const stack: TaskPlanTreeNode[] = [];
  items.forEach((item, position) => {
    const depth = Math.max(0, item.depth ?? 0);
    while (stack.length > 0 && stack[stack.length - 1].depth >= depth) stack.pop();
    const parent = stack.length > 0 ? stack[stack.length - 1] : null;
    const key = item.key || item.numberPath || String(position);
    const node: TaskPlanTreeNode = {
      item,
      key,
      depth: parent ? parent.depth + 1 : 0,
      parent,
      children: [],
      state: readBaseState(readShownStatus(item)),
      closedLeafCount: 0,
      leafCount: 0,
    };
    (parent ? parent.children : roots).push(node);
    nodes.push(node);
    if (!byKey.has(key)) byKey.set(key, node);
    stack.push(node);
  });
  const settle = (node: TaskPlanTreeNode): void => {
    if (node.children.length === 0) {
      node.leafCount = 1;
      node.closedLeafCount = CLOSED_STATES.includes(node.state) ? 1 : 0;
      return;
    }
    node.children.forEach(settle);
    node.leafCount = node.children.reduce((sum, child) => sum + child.leafCount, 0);
    node.closedLeafCount = node.children.reduce((sum, child) => sum + child.closedLeafCount, 0);
    if (node.item.shownStatus != null || node.state !== "open") return;
    // an older server: derive the container from its children
    const childStates = node.children.map((child) => child.state);
    if (childStates.every((state) => CLOSED_STATES.includes(state))) {
      node.state = childStates.includes("done") ? "done" : "skipped";
    } else if (childStates.includes("blocked") && !childStates.includes("open")) {
      node.state = "blocked";
    }
  };
  // an open item below a blocked or not applicable container is covered by that container's verdict
  const cover = (node: TaskPlanTreeNode): void => {
    for (const child of node.children) {
      if ((node.state === "blocked" || node.state === "skipped") && child.state === "open" && child.item.shownStatus == null) child.state = node.state;
      cover(child);
    }
  };
  roots.forEach(cover);
  roots.forEach(settle);
  // the running step: the first open leaf; its open ancestors run too
  const running = nodes.find((node) => node.children.length === 0 && node.state === "open") ?? null;
  for (let node: TaskPlanTreeNode | null = running; node !== null; node = node.parent) {
    if (node.state === "open") node.state = "running";
  }
  const leaves = nodes.filter((node) => node.children.length === 0);
  const openTopLevelPosition = roots.findIndex((root) => !CLOSED_STATES.includes(root.state));
  return {
    roots,
    nodes,
    byKey,
    running,
    leafCount: leaves.length,
    closedLeafCount: leaves.filter((node) => CLOSED_STATES.includes(node.state)).length,
    blockedLeafCount: leaves.filter((node) => node.state === "blocked").length,
    skippedLeafCount: leaves.filter((node) => node.state === "skipped").length,
    currentTopLevelPosition: openTopLevelPosition === -1 ? roots.length : openTopLevelPosition + 1,
  };
};

/**
 * The containers the work plan opens at first: every container that is not closed (the path of the running and of a
 * blocked step among them); a done or skipped branch stays folded.
 */
export const readDefaultExpandedKeys = (tree: TaskPlanTree): Set<string> =>
  new Set(tree.nodes.filter((node) => node.children.length > 0 && !CLOSED_STATES.includes(node.state)).map((node) => node.key));

/** The nodes a reader sees with the given containers open, in plan order. */
export const readVisibleNodes = (tree: TaskPlanTree, expandedKeys: ReadonlySet<string>): TaskPlanTreeNode[] => {
  const visible: TaskPlanTreeNode[] = [];
  const walk = (level: TaskPlanTreeNode[]) => {
    for (const node of level) {
      visible.push(node);
      if (node.children.length > 0 && expandedKeys.has(node.key)) walk(node.children);
    }
  };
  walk(tree.roots);
  return visible;
};

/** The item before and after a node in plan order (any depth), for the arrows of the detail view. */
export const readNeighbours = (tree: TaskPlanTree, key: string): { previous: TaskPlanTreeNode | null; next: TaskPlanTreeNode | null } => {
  const position = tree.nodes.findIndex((node) => node.key === key);
  if (position === -1) return { previous: null, next: null };
  return { previous: tree.nodes[position - 1] ?? null, next: tree.nodes[position + 1] ?? null };
};
