import { type ReactNode, useMemo } from "react";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type { ConversationTraceLevel, ConversationTraceViewPolicy } from "../../contract/conversation-trace";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { BackgroundTasksList, type BackgroundTask } from "../trace/BackgroundTasksList";
import { ChangedFilesPane } from "../trace/ChangedFilesPane";
import { ChangedRecordsList } from "../trace/ChangedRecordsList";
import { ContextRing } from "../trace/ContextRing";
import type { ConversationTraceClient } from "../trace/conversation-trace-loader";
import { TaskPlanPane } from "../trace/TaskPlanPane";
import {
  collectTraceBackgroundTasks,
  collectTraceChangedRecords,
  collectTraceFileChangesByTurn,
  collectTraceTaskPlan,
  type TraceChangedRecord,
  type TraceTaskPlanItemSource,
  type TraceTaskPlanSnapshot,
  type TraceTurnFileChanges,
} from "../trace/trace-collect";
import { focusTraceStep } from "../trace/trace-step-focus";
import type { TraceFileChange, TraceHostBindings } from "../trace/trace-types";
import { useConversationTraces } from "../trace/use-conversation-trace";
import { resolveCanSeeAgentDebugParts } from "./agent-debug-parts";
import styles from "./chat-parts.module.scss";
import type { LatestContextFill } from "./use-latest-context-fill";

/** The tabs of the side pane, in their order. */
export type AgentSidePaneTab = "tasks" | "plan" | "changes" | "context";

/** What the side pane shows of the conversation, read from its trace. */
export interface AgentSidePaneContent {
  /** The turns that changed files, newest first. */
  changesByTurn: TraceTurnFileChanges[];
  /** How many file changes the turns hold. */
  changeCount: number;
  /** The tool calls that changed or deleted records, newest first (a failed or waiting one is marked). */
  changedRecords: TraceChangedRecord[];
  /** How many of those calls ran through: the records the conversation did change. */
  changedRecordCount: number;
  /** Sub-agents and background commands, newest first. */
  tasks: BackgroundTask[];
  runningTaskCount: number;
  /** The task plan as its newest update left it; null for a conversation without one. */
  plan: TraceTaskPlanSnapshot | null;
}

/**
 * What the side pane shows of the shown conversation, from the turns its trace loader holds (the newest window and
 * every turn the chat has scrolled to). `level` is the level the chat's turn traces read at, so the pane shares their
 * loader and costs no read of its own; a null conversation reads nothing.
 */
export const useAgentSidePaneContent = (
  client: ConversationTraceClient,
  conversationId: number | null,
  level: ConversationTraceLevel,
): AgentSidePaneContent => {
  const trace = useConversationTraces({ client, conversationId, level, followsWhileLive: true });
  return useMemo(() => {
    const changesByTurn = collectTraceFileChangesByTurn(trace.turns).reverse();
    const tasks = collectTraceBackgroundTasks(trace.turns);
    const changedRecords = collectTraceChangedRecords(trace.turns);
    return {
      changesByTurn,
      changeCount: changesByTurn.reduce((sum, turn) => sum + turn.fileChanges.length, 0),
      changedRecords,
      changedRecordCount: changedRecords.filter((record) => record.state === "done").length,
      tasks,
      runningTaskCount: tasks.filter((task) => task.state === "running").length,
      plan: collectTraceTaskPlan(trace.turns),
    };
  }, [trace.turns]);
};

/** The tabs that have something to show, in their order (tasks, plan, changes, context). */
export const agentSidePaneTabsOf = (content: AgentSidePaneContent, hasContext: boolean): AgentSidePaneTab[] => [
  ...(content.tasks.length > 0 ? (["tasks"] as const) : []),
  ...(content.plan !== null ? (["plan"] as const) : []),
  ...(content.changeCount > 0 || content.changedRecords.length > 0 ? (["changes"] as const) : []),
  ...(hasContext ? (["context"] as const) : []),
];

/** The numbers beside the tabs: the changes the conversation made, the background tasks still running. */
export const agentSidePaneCountsOf = (content: AgentSidePaneContent): Partial<Record<AgentSidePaneTab, number>> => {
  const changeTotal = content.changeCount + content.changedRecordCount;
  return {
    changes: changeTotal > 0 ? changeTotal : undefined,
    tasks: content.runningTaskCount > 0 ? content.runningTaskCount : undefined,
  };
};

/** The change a turn's file pane opens on: the newest one of a file (a created folder has nothing to show). */
const newestFilePositionOf = (turn: TraceTurnFileChanges): number => {
  for (let position = turn.fileChanges.length - 1; position >= 0; position -= 1) {
    if (turn.fileChanges[position].changeType !== "DIRECTORY_CREATED") return position;
  }
  return 0;
};

const TAB_LABELS: Readonly<Record<AgentSidePaneTab, () => string>> = {
  tasks: () => translateText("Background"),
  plan: () => translateText("Work plan"),
  changes: () => translateText("Changes"),
  context: () => translateText("Context"),
};

export interface AgentSidePaneTabsProps {
  /** The tabs on offer (`agentSidePaneTabsOf`); with none nothing is rendered. */
  tabs: readonly AgentSidePaneTab[];
  tab: AgentSidePaneTab;
  onTabChange: (tab: AgentSidePaneTab) => void;
  /** The numbers beside the tabs (`agentSidePaneCountsOf`). */
  counts?: Partial<Record<AgentSidePaneTab, number>>;
  className?: string;
}

/** The tab row of the side pane: work in the background, work plan, changes and, for a debug reader, the context. */
export const AgentSidePaneTabs = ({ tabs, tab, onTabChange, counts, className }: AgentSidePaneTabsProps) => {
  if (tabs.length === 0) return null;
  return (
    <div className={classNames(styles.tabs, className)} role="tablist" data-testid="agent-side-pane-tabs">
      {tabs.map((offeredTab) => {
        const count = counts?.[offeredTab];
        return (
          <button
            key={offeredTab}
            type="button"
            role="tab"
            aria-selected={offeredTab === tab}
            className={classNames(styles.tab, offeredTab === tab && styles.tabOn)}
            data-side-pane-tab={offeredTab}
            onClick={() => onTabChange(offeredTab)}
          >
            {TAB_LABELS[offeredTab]()}
            {count !== undefined ? <span className={styles.tabCount}>{count}</span> : null}
          </button>
        );
      })}
    </div>
  );
};

export interface AgentSidePaneBodyProps {
  conversationId: number;
  content: AgentSidePaneContent;
  /** The tab to show (one of `agentSidePaneTabsOf`). */
  tab: AgentSidePaneTab;
  /** The records, links, mounts and the viewer of the host (the bindings the trace blocks take). */
  host?: TraceHostBindings;
  /** A changed record in the reader's words (`Ticket 41`) for the before → after card; null keeps table and id. */
  describeRecord?: (tableName: string, recordId: number | null) => string | null;
  /** The route of a changed record's step in the host's analysis view; with it a row offers "Open in analysis". */
  buildStepHref?: (record: TraceChangedRecord) => string | null;
  /** Opens a background task (its conversation); with it every task row is a button. */
  onOpenTask?: (task: BackgroundTask) => void;
  /** Opens a changed file in the host's viewer, with the turn that changed it. */
  onOpenFileInViewer?: (fileChange: TraceFileChange, turnMessageId: number) => void;
  /** Selects a plan item's step in the chat's trace; default: scrolls to it in this document. */
  onSelectPlanItem?: (source: TraceTaskPlanItemSource) => void;
  /** The message of the newest model call, for the context tab. */
  contextMessageId?: number | null;
  /** The fill at that call (`useLatestContextFill`). */
  contextFill?: LatestContextFill | null;
  /**
   * The context breakdown of a model call (the admin entry's `AgentContextPanels` with `showCompactionThreshold`). The
   * `./chat` entry carries no admin screen: without it the context tab shows the fill alone.
   */
  renderContext?: (conversationId: number, messageId: number) => ReactNode;
  /** The host's debug gate; default the rule of `traceViewPolicy`. Without it the context tab shows nothing. */
  canSeeAgentDebugParts?: boolean;
  traceViewPolicy?: ConversationTraceViewPolicy | null;
}

/**
 * One tab of the side pane beside the chat: what runs in the background (sub-agents, commands), the task plan as it
 * stands, what the conversation changed (records, and the files of each turn with the diff of the chosen one) and, for
 * a reader who may see the debug parts, what fills the model's context at its newest call.
 */
export const AgentSidePaneBody = (props: AgentSidePaneBodyProps) => {
  const { conversationId, content, tab, host, describeRecord, buildStepHref, onOpenTask, onOpenFileInViewer, onSelectPlanItem } = props;
  const { contextMessageId = null, contextFill = null, renderContext } = props;
  const client = useOptionalAgentsConversationClient();
  const canSeeDebugParts = resolveCanSeeAgentDebugParts(props.canSeeAgentDebugParts, props.traceViewPolicy);
  const getFileChangeDiff = client?.getFileChangeDiff;
  const loadFullDiff =
    host?.loadFullDiff ??
    (getFileChangeDiff
      ? async (fileChange: TraceFileChange): Promise<string> => {
          if (fileChange.id == null) throw new Error("This file change has no stored diff");
          return (await getFileChangeDiff(fileChange.id)).diff;
        }
      : undefined);

  if (tab === "plan") {
    if (content.plan === null) return null;
    return (
      <TaskPlanPane
        title={content.plan.title}
        items={content.plan.items}
        itemCount={content.plan.itemCount}
        doneCount={content.plan.doneCount}
        blockedCount={content.plan.blockedCount}
        itemSources={content.plan.itemSources}
        itemFirstSources={content.plan.itemFirstSources}
        rejections={content.plan.rejections}
        onSelectItem={(_item, source) => (onSelectPlanItem ? onSelectPlanItem(source) : focusTraceStep(document, source))}
        note={translateText("Last updated in turn %number%", { number: content.plan.turnNumber })}
      />
    );
  }
  if (tab === "changes") {
    return (
      <div className={styles.paneBody} data-testid="agent-side-pane-changes">
        <ChangedRecordsList
          records={content.changedRecords}
          describeEntity={host?.describeEntity}
          buildEntityHref={host?.buildEntityHref}
          buildStepHref={buildStepHref}
          linkComponent={host?.linkComponent}
          describeRecord={describeRecord}
          note={translateText("Tool calls that change or delete data, with each changed field before and after.")}
        />
        {content.changesByTurn.map((turn) => (
          <ChangedFilesPane
            key={turn.turnNumber}
            title={translateText("Turn %number%", { number: turn.turnNumber })}
            fileChanges={turn.fileChanges}
            defaultSelectedIndex={newestFilePositionOf(turn)}
            describeMount={host?.describeMount}
            onLoadFullDiff={loadFullDiff}
            canOpenInViewer={host?.canOpenFileInViewer}
            buildSandboxHref={(fileChange) =>
              host?.buildSandboxHref?.(conversationId, { path: fileChange.path, fileChangeId: fileChange.id ?? undefined }) ?? null
            }
            linkComponent={host?.linkComponent}
            onOpenInViewer={
              turn.turnMessageId !== null && onOpenFileInViewer
                ? (fileChange) => onOpenFileInViewer(fileChange, turn.turnMessageId as number)
                : host?.openFileInViewer
            }
            isNarrow
            diffModesBelowHead
            maxLines={24}
          />
        ))}
      </div>
    );
  }
  if (tab === "tasks") {
    return <BackgroundTasksList tasks={content.tasks} onOpenTask={onOpenTask} />;
  }
  if (!canSeeDebugParts) return null;
  return (
    <div className={styles.paneBody} data-testid="agent-side-pane-context">
      {contextFill !== null ? (
        <div className={styles.contextFill}>
          <ContextRing percent={contextFill.percent} usedTokens={contextFill.usedTokens} contextWindowTokens={contextFill.contextWindowTokens} size={36} />
          <span className={styles.quiet}>{translateText("of the context is in use at the newest model call.")}</span>
        </div>
      ) : null}
      {contextMessageId === null ? (
        <span className={styles.quiet}>{translateText("No model call in this conversation so far.")}</span>
      ) : (
        renderContext?.(conversationId, contextMessageId)
      )}
    </div>
  );
};
