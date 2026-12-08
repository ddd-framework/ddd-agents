import { type ReactNode, useMemo } from "react";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type { ConversationTraceLevel, ConversationTraceViewPolicy } from "../../contract/conversation-trace";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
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
import { countAgentAdminActiveOverrides, useAgentAdminSettings } from "./agent-admin-settings";
import { AgentAdminSettingsPane, type AgentAdminSettingsPaneProps } from "./AgentAdminSettingsPane";
import { resolveCanSeeAgentDebugParts } from "./agent-debug-parts";
import styles from "./chat-parts.module.scss";
import type { LatestContextFill } from "./use-latest-context-fill";

/**
 * The tabs of the side pane, in their order. `admin` ("Settings") holds the admin settings of the chat; it is offered
 * only when the host says the reader may see it.
 */
export type AgentSidePaneTab = "tasks" | "plan" | "changes" | "context" | "admin";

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

/**
 * The tabs that have something to show, in their order (tasks, plan, changes, context), and the `admin` tab last when
 * `canSeeAdminSettings` (the host's answer; default false: hidden).
 */
export const agentSidePaneTabsOf = (content: AgentSidePaneContent, hasContext: boolean, canSeeAdminSettings = false): AgentSidePaneTab[] => [
  ...(content.tasks.length > 0 ? (["tasks"] as const) : []),
  ...(content.plan !== null ? (["plan"] as const) : []),
  ...(content.changeCount > 0 || content.changedRecords.length > 0 ? (["changes"] as const) : []),
  ...(hasContext ? (["context"] as const) : []),
  ...(canSeeAdminSettings ? (["admin"] as const) : []),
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

/** The labels of the built-in tabs as text keys (translated through the host's texts unless `labels` names one). */
const TAB_LABELS: Readonly<Record<AgentSidePaneTab, () => string>> = {
  tasks: () => translateText("Background"),
  plan: () => translateText("Work plan"),
  changes: () => translateText("Changes"),
  context: () => translateText("Context"),
  admin: () => translateText("Settings"),
};

/** The host's labels of the built-in tabs, shown as they come (`tasks: "Aufgaben"`); a tab without one keeps its text key. */
export type AgentSidePaneTabLabels = Partial<Record<AgentSidePaneTab, string>>;

/** The label of a built-in tab: the host's (`labels`), else the package's text key through the host's texts. */
export const agentSidePaneTabLabelOf = (tab: AgentSidePaneTab, labels?: AgentSidePaneTabLabels): string => labels?.[tab] ?? TAB_LABELS[tab]();

/** A tab of the host beside the built-in ones (a canvas "View"); `AgentSidePaneBody` draws it with `renderTab(id)`. */
export interface AgentSidePaneHostTab<TTab extends string = string> {
  /** The tab's id: the value of `tab` and `onTabChange` while it is selected; never one of the built-in ids. */
  id: TTab;
  /** The label, shown as it comes (the host translates it). */
  label: string;
  /** An icon before the label. */
  icon?: ReactNode;
  /** The number beside the label. */
  count?: number;
  /** Where the tab sits among the tabs on offer (0 = first); default after them. */
  position?: number;
  /**
   * The tab's own X (a view the host shows in the tab, e.g. a canvas): closes what the tab shows; the side pane or its
   * sheet stays. Without it the tab has no X.
   */
  onClose?: () => void;
  /** The accessible name of the tab's X; default "Close %label%". */
  closeLabel?: string;
  /** `data-testid` of the tab's X (e.g. the host's `…-close-view`). */
  closeTestId?: string;
}

/**
 * The ids of the tabs on offer in their order: the built-in tabs (`agentSidePaneTabsOf`) with the host's tabs placed at
 * their `position` (in the order given, a missing position at the end). A host keeps its selection among these ids and
 * falls back to the first when the selected one is no longer offered.
 */
export const agentSidePaneTabIdsOf = <TTab extends string = never>(
  tabs: readonly AgentSidePaneTab[],
  extraTabs: readonly AgentSidePaneHostTab<TTab>[] = [],
): Array<AgentSidePaneTab | TTab> => {
  const ids: Array<AgentSidePaneTab | TTab> = [...tabs];
  for (const extraTab of extraTabs) {
    const position = extraTab.position === undefined ? ids.length : Math.min(Math.max(0, Math.trunc(extraTab.position)), ids.length);
    ids.splice(position, 0, extraTab.id);
  }
  return ids;
};

export interface AgentSidePaneTabsProps<TTab extends string = never> {
  /** The built-in tabs on offer (`agentSidePaneTabsOf`); with none and no host tab nothing is rendered. */
  tabs: readonly AgentSidePaneTab[];
  /** The selected tab: a built-in tab or the id of a host tab. */
  tab: AgentSidePaneTab | TTab;
  onTabChange: (tab: AgentSidePaneTab | TTab) => void;
  /** The numbers beside the tabs (`agentSidePaneCountsOf`). */
  counts?: Partial<Record<AgentSidePaneTab, number>>;
  /** The host's own tabs, placed by their `position` (`agentSidePaneTabIdsOf`); their bodies come from `AgentSidePaneBody` › `renderTab`. */
  extraTabs?: readonly AgentSidePaneHostTab<TTab>[];
  /** The host's labels of the built-in tabs (`tasks: "Tasks"`); default the package's text keys. */
  labels?: AgentSidePaneTabLabels;
  className?: string;
}

/**
 * The tab row of the side pane: work in the background, work plan, changes, for a debug reader the context, and the
 * host's own tabs.
 */
export const AgentSidePaneTabs = <TTab extends string = never>(props: AgentSidePaneTabsProps<TTab>) => {
  const { tabs, tab, onTabChange, counts, extraTabs = [], labels, className } = props;
  // the `admin` tab counts the active overrides unless the host gives a number
  const activeOverrideCount = countAgentAdminActiveOverrides(useAgentAdminSettings());
  const tabIds = agentSidePaneTabIdsOf(tabs, extraTabs);
  if (tabIds.length === 0) return null;
  const extraTabsById = new Map<string, AgentSidePaneHostTab<TTab>>(extraTabs.map((extraTab) => [extraTab.id, extraTab]));
  return (
    <div className={classNames(styles.tabs, className)} role="tablist" data-testid="agent-side-pane-tabs">
      {tabIds.map((offeredTab) => {
        const extraTab = extraTabsById.get(offeredTab);
        const count = extraTab
          ? extraTab.count
          : (counts?.[offeredTab as AgentSidePaneTab] ?? (offeredTab === "admin" && activeOverrideCount > 0 ? activeOverrideCount : undefined));
        const tabButton = (
          <button
            key={offeredTab}
            type="button"
            role="tab"
            aria-selected={offeredTab === tab}
            className={classNames(styles.tab, offeredTab === tab && styles.tabOn, extraTab?.onClose && styles.tabWithClose)}
            data-side-pane-tab={offeredTab}
            data-side-pane-host-tab={extraTab ? "" : undefined}
            onClick={() => onTabChange(offeredTab)}
          >
            {extraTab?.icon ?? null}
            {extraTab ? extraTab.label : agentSidePaneTabLabelOf(offeredTab as AgentSidePaneTab, labels)}
            {count !== undefined ? <span className={styles.tabCount}>{count}</span> : null}
          </button>
        );
        if (!extraTab?.onClose) return tabButton;
        const closeTab = extraTab.onClose;
        // the X is a button of its own beside the tab (a button holds no button), drawn inside the tab's pill
        return (
          <span key={offeredTab} className={classNames(styles.tabGroup, offeredTab === tab && styles.tabOn)} role="presentation">
            {tabButton}
            <button
              type="button"
              className={styles.tabClose}
              aria-label={extraTab.closeLabel ?? translateText("Close %label%", { label: extraTab.label })}
              title={extraTab.closeLabel ?? translateText("Close %label%", { label: extraTab.label })}
              data-testid={extraTab.closeTestId}
              onClick={closeTab}
            >
              <Icon name="close" pixelSize={12} />
            </button>
          </span>
        );
      })}
    </div>
  );
};

const BUILT_IN_TABS: ReadonlySet<string> = new Set<AgentSidePaneTab>(["tasks", "plan", "changes", "context", "admin"]);

export interface AgentSidePaneBodyProps {
  conversationId: number;
  content: AgentSidePaneContent;
  /** The tab to show: one of `agentSidePaneTabsOf`, or the id of a host tab (drawn by `renderTab`). */
  tab: AgentSidePaneTab | (string & {});
  /** The body of a host tab (`AgentSidePaneTabs` › `extraTabs`) by its id; without it a host tab shows nothing. */
  renderTab?: (tabId: string) => ReactNode;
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
   * The context breakdown of a model call: `AgentChatContextPanel` (this entry, the chat's look) or, in an admin host,
   * the admin entry's `AgentContextPanels`, each with `showCompactionThreshold`. Without it the context tab shows the
   * fill alone.
   */
  renderContext?: (conversationId: number, messageId: number) => ReactNode;
  /** The host's debug gate; default the rule of `traceViewPolicy`. Without it the context tab shows nothing. */
  canSeeAgentDebugParts?: boolean;
  traceViewPolicy?: ConversationTraceViewPolicy | null;
  /** The host's answer whether the reader may see the `admin` tab ("Settings"); default false: the tab shows nothing. */
  canSeeAdminSettings?: boolean;
  /**
   * The host's settings of the `admin` tab: `models` (the model override's list), `hiddenSettings`, `extraSections`,
   * `decisionLayer`, `refreshKey` (`AgentAdminSettingsPaneProps`).
   */
  adminSettings?: Omit<AgentAdminSettingsPaneProps, "conversationId">;
}

/**
 * One tab of the side pane beside the chat: what runs in the background (sub-agents, commands), the task plan as it
 * stands, what the conversation changed (records, and the files of each turn with the diff of the chosen one), for
 * a reader who may see the debug parts what fills the model's context at its newest call, and for a reader the host
 * lets see them the admin settings (`admin`, `AgentAdminSettingsPane`).
 */
export const AgentSidePaneBody = (props: AgentSidePaneBodyProps) => {
  const { conversationId, content, tab, host, describeRecord, buildStepHref, onOpenTask, onOpenFileInViewer, onSelectPlanItem } = props;
  const { contextMessageId = null, contextFill = null, renderContext } = props;
  const client = useOptionalAgentsConversationClient();
  const canSeeDebugParts = resolveCanSeeAgentDebugParts(props.canSeeAgentDebugParts, props.traceViewPolicy);
  const getFileChangeDiff = client?.getFileChangeDiff;
  if (!BUILT_IN_TABS.has(tab)) return <>{props.renderTab?.(tab) ?? null}</>;
  if (tab === "admin") {
    if (props.canSeeAdminSettings !== true) return null;
    return <AgentAdminSettingsPane conversationId={conversationId > 0 ? conversationId : null} {...props.adminSettings} />;
  }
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
