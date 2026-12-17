// The trace blocks of the chat: what the agent did in a turn, as calm rows that open to their details. The blocks are
// presentational (a host maps what it read onto the types of `trace-types.ts` and binds its records, links and mounts
// through `TraceHostBindings`); `ConversationTurnTrace` is the ready-made trace of one turn for `AgentChat`'s
// `TurnTrace` slot, fed from the client's `getTurnTraces` through the conversation's shared loader.
export { BackgroundTasksList, type BackgroundTask, type BackgroundTasksListProps, type BackgroundTaskType } from "./BackgroundTasksList";
export { ChangedFilesPane, type ChangedFilesPaneProps } from "./ChangedFilesPane";
export { ChangedRecordsList, describeChangedFieldName, describeChangedRecord, type ChangedRecordsListProps } from "./ChangedRecordsList";
export { ChangeSetCard, type ChangeSetCardProps, type ChangeSetChange } from "./ChangeSetCard";
export { readContentFromUnifiedDiff, type ContentFromUnifiedDiffOptions } from "./content-from-unified-diff";
export { ContextRing, type ContextRingProps } from "./ContextRing";
export { ConversationChildTrace, type ConversationChildTraceProps } from "./ConversationChildTrace";
export {
  ConversationTraceLoader,
  getConversationTraceLoader,
  releaseConversationTraceLoaders,
  type ConversationTraceClient,
  type ConversationTraceLoaderOptions,
  type ConversationTraceState,
} from "./conversation-trace-loader";
export {
  ConversationTurnTrace,
  type ConversationTurnTraceClient,
  type ConversationTurnTracePlan,
  type ConversationTurnTraceProps,
} from "./ConversationTurnTrace";
export { EntityChip, type EntityChipProps } from "./EntityChip";
export { FileChangesSummary, type FileChangesSummaryProps } from "./FileChangesSummary";
export { FileEditBlock, type FileEditBlockProps, type FileEditDiffMode } from "./FileEditBlock";
export { LoadedSkillsDisclosure, type LoadedSkillsDisclosureProps } from "./LoadedSkillsDisclosure";
export {
  buildSideBySideDiffRows,
  parseUnifiedDiff,
  type SideBySideDiffRow,
  type UnifiedDiff,
  type UnifiedDiffHunk,
  type UnifiedDiffLine,
} from "./parse-unified-diff";
export { QueuedMessageChip, type QueuedMessageChipProps } from "./QueuedMessageChip";
export { RunStatusLine, type RunStatusLineProps } from "./RunStatusLine";
export { RunningBackgroundJobLines, type RunningBackgroundJobLinesProps } from "./RunningBackgroundJobLines";
export {
  RunningBackgroundJobsContext,
  useRunningBackgroundJobs,
  type RunningBackgroundJobsContextValue,
} from "./running-background-jobs-context";
export {
  BackgroundJobFacts,
  buildTaskPlanItems,
  CompactionDetail,
  DecisionDetail,
  describeTraceCompaction,
  describeTraceDecision,
  describeTraceDecisionStatus,
  describeBackgroundJobState,
  SignalDetail,
  SkillLoadDetail,
  StepFactsLine,
  TaskPlanStepDetail,
  WidgetDetail,
  type BackgroundJobFactsProps,
  type CompactionDetailProps,
  type DecisionDetailProps,
  type SignalDetailProps,
  type SkillLoadDetailProps,
  type StepFactsLineProps,
  type TaskPlanStepDetailProps,
  type WidgetDetailProps,
} from "./StepKindDetails";
export {
  describeSubAgentCounts,
  SubAgentStepGroup,
  SubAgentStepRow,
  type SubAgentStepGroupProps,
  type SubAgentStepRowProps,
  type SubAgentWaiting,
} from "./SubAgentStepGroup";
export { TaskPlanPane, type TaskPlanPaneProps } from "./TaskPlanPane";
export { TaskPlanDrawer, TaskPlanMark, TaskPlanSegments, type TaskPlanDetailTarget, type TaskPlanDrawerProps } from "./TaskPlanDrawer";
export {
  buildTaskPlanTree,
  readDefaultExpandedKeys,
  readNeighbours,
  readShownStatus,
  readVisibleNodes,
  type TaskPlanNodeState,
  type TaskPlanTree,
  type TaskPlanTreeNode,
} from "./task-plan-tree";
export { focusTraceStep, TRACE_HIGHLIGHT_ATTRIBUTE, TRACE_STEP_ANCHOR_ATTRIBUTE, TRACE_TURN_ANCHOR_ATTRIBUTE } from "./trace-step-focus";
export { TaskPlanRow, type TaskPlanItem, type TaskPlanItemState, type TaskPlanRowProps } from "./TaskPlanRow";
export { TerminalBlock, type TerminalBlockProps } from "./TerminalBlock";
export { ThinkingBlock, type ThinkingBlockProps } from "./ThinkingBlock";
export { ToolStepDetail, TraceCodePanel, type ToolStepDetailProps, type TraceCodePanelProps } from "./ToolStepDetail";
export { selectVisibleTraceSteps, ToolStepGroup, TraceStepRow, type ToolStepGroupProps, type TraceStepRowProps } from "./ToolStepGroup";
// The host's renderers of trace steps: the first whose match names a step draws it (with the package's row in reach).
export {
  findTraceStepRenderer,
  matchesTraceStep,
  TraceStepRenderersProvider,
  useTraceStepRenderers,
  type TraceStepRenderer,
  type TraceStepRendererMatch,
  type TraceStepRenderersOptions,
  type TraceStepRenderersProviderProps,
} from "./trace-step-renderers";
export { ToolStepRow, type ToolStepRowProps } from "./ToolStepRow";
export {
  createTraceFormat,
  describeTraceModelName,
  readTraceRunResultText,
  describeTraceMount,
  describeTraceSkillCause,
  formatShortSha256,
  formatTraceClock,
  prettyPrintTraceJson,
  readTraceFileChangeIcon,
  readTraceFileChangeLetter,
  readTraceFileChangeWord,
  readTraceIdInWords,
  readTraceMoment,
  readTraceStateOfStatus,
  readTraceStepIcon,
  readTraceStepState,
  readTraceSubAgentState,
  useTraceFormat,
  type TraceFormat,
} from "./trace-format";
export {
  describeTraceBackgroundJob,
  describeTraceContextSegment,
  describeTraceDecisionSite,
  describeTraceSignal,
  describeTraceWakeCondition,
  isTraceBackgroundJobLabel,
  TRACE_CONTEXT_SEGMENT_LABELS,
  TRACE_DECISION_SITE_LABELS,
  TRACE_SIGNAL_SOURCE_LABELS,
  TRACE_SIGNAL_TAG_LABELS,
  TRACE_WAKE_CONDITION_LABELS,
  type TraceLabelTranslate,
} from "./trace-labels";
export {
  readTraceStateLabel,
  TraceCopyButton,
  TraceMountChip,
  TracePath,
  TraceStateIcon,
  type TraceCopyButtonProps,
  type TraceMountChipProps,
  type TracePathProps,
  type TraceStateIconProps,
} from "./trace-parts";
export type {
  TraceBackgroundJob,
  TraceCompaction,
  TraceDecision,
  TraceDescribeMount,
  TraceEntityDescription,
  TraceEntityReference,
  TraceFileChange,
  TraceFileChangeType,
  TraceFileDiffState,
  TraceHostBindings,
  TraceLinkComponent,
  TraceLoadedSkill,
  TraceLoadedSkillTool,
  TraceModelCall,
  TraceMountDescription,
  TraceSignal,
  TraceSkillLoad,
  TraceSkillLoadEntry,
  TraceStep,
  TraceStepKind,
  TraceStepState,
  TraceSubAgent,
  TraceSubAgentRun,
  TraceTaskPlanStepItem,
  TraceTerminal,
  TraceToolEffect,
  TraceTurnTotals,
  TraceViewMode,
  TraceWidget,
} from "./trace-types";
export {
  collectTraceBackgroundTasks,
  collectTraceChangedRecords,
  collectTraceFileChangesByTurn,
  collectTraceTaskPlan,
  type TraceChangedRecord,
  type TraceTaskPlanItemSource,
  type TraceTaskPlanRejection,
  type TraceTaskPlanSnapshot,
  type TraceTurnFileChanges,
} from "./trace-collect";
export {
  useConversationTraceRevision,
  useConversationTraces,
  useConversationTurnTrace,
  type ConversationTurnTraceRead,
  type UseConversationTracesOptions,
  type UseConversationTurnTraceOptions,
} from "./use-conversation-trace";
export { TraceViewModeSwitch, type TraceViewModeSwitchProps } from "./TraceViewModeSwitch";
export { TraceViewModeMenu, type TraceViewModeMenuProps } from "./TraceViewModeMenu";
export {
  clampTraceViewMode,
  defaultTraceViewModeOfPolicy,
  resolveAllowedTraceViewModes,
  TRACE_VIEW_MODE_OF_LEVEL,
  traceLevelOfViewMode,
  traceViewModesOfPolicy,
} from "./trace-view-policy";
export { TurnMetaLine, type TurnMetaLineProps } from "./TurnMetaLine";
export { TurnNotableLine, type TurnNotableLineProps, describeTurnNotableIssue, mergeTurnNotableIssues, NOTABLE_ISSUE_TEXT_CONTEXT } from "./TurnNotableLine";
