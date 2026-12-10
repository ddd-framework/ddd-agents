import type { CodeHighlighterLoader } from "@mgamadeus/ddd-admin-ui/files";
import type { PageLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { createContext, type ReactNode, useContext } from "react";
import type { TraceDescribeMount, TraceFileChange, TraceHostBindings } from "../../chat/trace/trace-types";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import type { ConversationTraceChatThread, ConversationTraceLevel } from "../../contract/conversation-trace";
import type { AgentChatConversationHrefBuilder } from "./chat-links";
import type { AgentInspectApi } from "./agent-inspect-api";
import type { AgentInspectFileChange, AgentInspectStep } from "./agent-inspect-types";
import type { AgentTraceFrameAttributes } from "./inspect-parts";

/** What the admin may do to the open conversation; each function asks before it acts. */
export interface AgentInspectActions {
  /** False: the controls show, disabled (the environment locks writes). */
  writesAllowed: boolean;
  /**
   * Opens the dialog that writes a message as admin; `truncateFromIndex` branches from that position first and
   * `initialMessage` fills the message (running a turn again with the message that started it).
   */
  openDrive: (options?: { truncateFromIndex?: number; truncateLabel?: string; initialMessage?: string }) => void;
  /** Truncates from a position (`indexInConversation`) after a confirmation. */
  truncateFrom: (fromIndex: number, label: string) => void;
  /** Runs a reading tool call again after a confirmation and shows its answer. */
  replayToolCall: (step: AgentInspectStep) => void;
}

/** The file and the change of the sandbox and files tabs a link names (`?file=…&change=…`). */
export interface AgentInspectFileSelection {
  /** The path of the picked file in its mount; null for none. */
  filePath: string | null;
  /** The picked change of that file; null for its newest. */
  fileChangeId: number | null;
  select: (filePath: string | null, fileChangeId?: number | null) => void;
}

/** What the detail hands the host's file preview beside the change. */
export interface AgentInspectFilePreviewOptions {
  /**
   * The file's content as the recorded change wrote it (rebuilt from the change's diff, drawn by type, with a note
   * that says so), for the host to show in place of its own "cannot show this file" state: the stored file is gone,
   * the reader may not open it, its malware check has not released it. Null when the change's diff does not hold the
   * whole file (then the host shows its own state).
   */
  fallback: ReactNode | null;
}

/**
 * The host's preview of a changed file as it is stored (the rendered document, the picture, the highlighted code);
 * null for a change without a stored version (a temporary file, a deleted file): the detail then shows
 * `options.fallback` itself when there is one, else the diff alone.
 */
export type AgentInspectRenderFilePreview = (fileChange: AgentInspectFileChange, options?: AgentInspectFilePreviewOptions) => ReactNode;

/**
 * The host's thumbnail of a stored file, drawn to fill a tile of `pixelSize` (the tile clips it). `fallback` is what
 * the tile shows without a picture (the file's type): the host shows it while the thumbnail loads or when the drive has
 * none.
 */
export type AgentInspectRenderFileThumbnail = (fileChange: AgentInspectFileChange, pixelSize: number, fallback: ReactNode) => ReactNode;

/** What the parts of the conversation detail share. */
export interface AgentInspectScope {
  api: AgentInspectApi;
  conversationId: number;
  /** The level the trace is read at: `DEBUG` while the debug switch is on. */
  level: ConversationTraceLevel;
  isDebug: boolean;
  locale: string | undefined;
  formatCost: (costInUsd: number) => string;
  linkComponent: PageLinkComponent;
  /** The host's bindings of the trace blocks: links, records, mounts, money, the whole diff of a change. */
  host: TraceHostBindings;
  describeMount?: TraceDescribeMount;
  loadFullDiff: (fileChange: TraceFileChange) => Promise<string>;
  renderMarkdown?: (source: string) => ReactNode;
  frameAttributes?: AgentTraceFrameAttributes;
  /**
   * The read-only client of the conversation tab's transcript (`createAgentInspectReadClient`): the widgets of the
   * messages read through it (a stored step), never through the owner's routes.
   */
  transcriptClient: AgentsConversationClient;
  /** The agent space of the conversation (widgets that hydrate from it). */
  agentSpaceId?: number;
  /** How the agent is named beside its answers. */
  agentDisplayName: string;
  buildConversationHref?: (conversationId: number) => string | null;
  /** Null: the reader may not drive conversations. */
  actions: AgentInspectActions | null;
  /** The reader may read what a model call was sent (the composition and the payload); false hides those actions. */
  canReadModelContext: boolean;
  /** Opens what the model was sent at the call of a message. */
  openModelContext: (messageId: number, view?: "composition" | "payload") => void;
  /** Opens the detail of one step beside the conversation. */
  openStepDetail: (stepId: string) => void;
  /** Opens "Save as evaluation case" for the turn of a message; undefined when the host offers none. */
  openEvalCase?: (messageId: number) => void;
  fileSelection: AgentInspectFileSelection;
  /** The host's preview of a changed file as it is stored; see `AgentInspectRenderFilePreview`. */
  renderFilePreview?: AgentInspectRenderFilePreview;
  /**
   * The host's small picture of a stored file (a thumbnail from its file storage), for the tiles of the workspace;
   * asked only for a released file the reader may see. Null or absent: the tile shows the file's type.
   */
  renderFileThumbnail?: AgentInspectRenderFileThumbnail;
  /** The host's highlighter, for the source of a file rebuilt from a recorded change; without it the source stays plain. */
  loadCodeHighlighter?: CodeHighlighterLoader;
  /** The host's facts of the conversation's live workspace (state, usage, a link to its screen), above the sandbox tab. */
  renderSandboxFacts?: () => ReactNode;
  /** The host's display name of a model by its catalog name ("GPT-6 Luna"); null or absent: the name in words. */
  describeModelName?: (modelName: string) => string | null;
  /** The host's label of a record's kind by its class ("Order" for `…\\Order`); null or absent: the short class name. */
  describeSubjectKind?: (subjectEntityClass: string) => string | null;
  /** The record the conversation tab shows the steps of (`onlySubject` of the trace); null: every step. */
  onlySubject: AgentInspectSubjectFilter | null;
  /** Shows the steps of one record in the conversation tab; null clears the filter. */
  showStepsOfSubject: (subject: AgentInspectSubjectFilter | null) => void;
  /**
   * Opens a tab of the conversation with a filter set ("73 files" of a round opens "Workspace" on that round; "Show 2
   * files" of a step opens it on that step).
   */
  showInTab?: (tab: AgentInspectFilteredTab, filter?: AgentInspectTabFilter) => void;
  /** The round filter and the step or job filter of the tabs, as the URL keeps them. */
  tabFilter?: AgentInspectTabFilter;
  /**
   * The host's link of a file into its drive screen (the Dateispeicher); null or absent: the file shows no link.
   * Asked only for a file the reader may see in the drive.
   */
  buildDriveFileHref?: (file: AgentInspectDriveFileReference) => string | null;
  /** Where the conversation runs in a chat channel (from the trace); null outside one. */
  chatThread?: ConversationTraceChatThread | null;
  /** The host's route of the conversation in its chat connection's view (the Slack page), at a round. */
  buildChatConversationHref?: AgentChatConversationHrefBuilder;
  /** One round alone, narrow (the round block of the chat view): no Debug, no tabs, no links into the tabs. */
  isRoundOnly?: boolean;
}

/** The tabs a link of a round or a step opens with a filter. */
export type AgentInspectFilteredTab = "files" | "backgroundJobs" | "requests" | "conversation";

/** The filter a link sets on a tab: the round, the step, the job. */
export interface AgentInspectTabFilter {
  turnNumber?: number;
  stepId?: string;
  backgroundJobId?: number;
}

/** A file of the conversation as the host's drive link reads it. */
export interface AgentInspectDriveFileReference {
  /** The drive's node of the file; null when the record names none. */
  driveNodeId: number | null;
  driveSpaceId: number | null;
  mountName: string | null;
  path: string;
}

/** A record whose steps the trace shows: its class and id. */
export interface AgentInspectSubjectFilter {
  subjectEntityClass: string;
  subjectEntityId: number;
}

const AgentInspectScopeContext = createContext<AgentInspectScope | null>(null);

export const AgentInspectScopeProvider = AgentInspectScopeContext.Provider;

/** The scope of the conversation detail the part is drawn in. */
export const useAgentInspectScope = (): AgentInspectScope => {
  const scope = useContext(AgentInspectScopeContext);
  if (scope === null) throw new Error("This block is a part of AgentConversationDetailScreen and needs its scope.");
  return scope;
};
