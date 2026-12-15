// `@mgamadeus/ddd-agents/trace` — the trace blocks alone, for a host that renders its own sessions (a command-line
// agent's run) with the package's look: the step rows and groups, file edits and changed files, thinking, sub-agents,
// the task plan, the terminal, the status line of a running turn, the host's step renderers and the theme. It registers
// no widget and loads no chart, Markdown or diagram library (`src/entries/_trace-entry-purity.spec.ts`, and the
// package check for the built entry). The look comes from the one stylesheet `@mgamadeus/ddd-agents/styles.css`.
export { ChangedFilesPane, type ChangedFilesPaneProps } from "../chat/trace/ChangedFilesPane";
export { FileEditBlock, type FileEditBlockProps, type FileEditDiffMode } from "../chat/trace/FileEditBlock";
export { RunStatusLine, type RunStatusLineProps } from "../chat/trace/RunStatusLine";
export {
  SubAgentStepGroup,
  type SubAgentStepGroupProps,
  type SubAgentWaiting,
} from "../chat/trace/SubAgentStepGroup";
export { TaskPlanPane, type TaskPlanPaneProps } from "../chat/trace/TaskPlanPane";
export { TerminalBlock, type TerminalBlockProps } from "../chat/trace/TerminalBlock";
export { ThinkingBlock, type ThinkingBlockProps } from "../chat/trace/ThinkingBlock";
export { ToolStepGroup, type ToolStepGroupProps } from "../chat/trace/ToolStepGroup";
export { ToolStepRow, type ToolStepRowProps } from "../chat/trace/ToolStepRow";
export {
  TraceStepRenderersProvider,
  type TraceStepRenderer,
  type TraceStepRendererMatch,
  type TraceStepRenderersOptions,
  type TraceStepRenderersProviderProps,
} from "../chat/trace/trace-step-renderers";
// The shapes the blocks read (a host maps its own steps onto them).
export type {
  TraceBackgroundJob,
  TraceDescribeMount,
  TraceEntityDescription,
  TraceEntityReference,
  TraceFileChange,
  TraceFileChangeType,
  TraceFileDiffState,
  TraceHostBindings,
  TraceLinkComponent,
  TraceModelCall,
  TraceMountDescription,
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
} from "../chat/trace/trace-types";
export type { TraceTaskPlanItemSource, TraceTaskPlanRejection, TraceTaskPlanSnapshot } from "../chat/trace/trace-collect";
// The theme: the package's colour scheme following the host's, and the base of every package size.
export { AGENTS_THEME_ATTRIBUTE_NAME, followHostColorScheme, type HostColorSchemeSource } from "../provider/host-color-scheme";
export { AGENTS_FONT_SIZE_BASE_PROPERTY, AGENTS_FONT_SIZE_BASE_DEFAULT } from "../styles/font-size-base";
