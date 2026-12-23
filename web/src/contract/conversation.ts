import type { ConversationTraceViewPolicy } from "./conversation-trace";
/**
 * The conversation contract of the package: plain TypeScript types the conversation client port
 * (`client/AgentsConversationClient.ts`) returns and the chat reads. Every field is derived from what the chat files and
 * the chat controller read from the server today (the host application's generated `AIConversation`, `AIConversationMessage`,
 * `AgentActivityLine`, `SemanticSearchHit`, `AIConversationSearchGroup`, `AgentCustomerSelectableModel`); nothing the
 * chat does not read is here.
 *
 * Naming: a field keeps the wire name where the name is neutral (`message`, `indexInConversation`, `role`, `status`,
 * `toolCall`); a name that carries an app's vocabulary is renamed (`aiConversationId` → `conversationId`,
 * the app's own key of the thing the agent works for → `agentSpaceKey`, `summary.title` → `title`). Each field carries a
 * one-line note:
 * - `generic` — every app that runs the agent conversation backend has it;
 * - `app extension` — read by the chat today but specific to one app's backend or debug surface; optional, and a
 *   binding may leave it out.
 *
 * Client-side state is NOT part of the contract: the `fresh` tag of a live-arrived message, the optimistic user
 * message without an id and the `isNewConversation` / `isReopenedConversation` flags belong to the package store.
 */

// ── Vocabulary ───────────────────────────────────────────────────────────────────────────────────────────────────

/** The run state of a conversation as the server stores it (`AIConversationRunState`). */
export type ConversationRunState =
  | "IDLE"
  | "QUEUED"
  | "RUNNING"
  | "AWAITING_DELEGATES"
  | "FAILED"
  | "COMPLETED"
  | "CANCELLED";

/** The three-value run status the live-update signal speaks; the chat keys its indicator and error card off it. */
export type ConversationRunStatus = "running" | "idle" | "failed";

export type ConversationMessageRole = "SYSTEM" | "USER" | "ASSISTANT";

export type ConversationMessageType = "TEXT" | "TOOL_CALL" | "CHECKPOINT" | "ERROR" | "SIGNAL" | "TOOL_MESSAGE";

export type ConversationMessageStatus =
  | "PENDING"
  | "RUNNING"
  | "CANCEL_REQUESTED"
  | "CANCELLED"
  | "COMPLETED"
  | "FAILED";

export type ConversationMessageAuthorType = "USER" | "ASSISTANT" | "AGENT" | "TOOL";

/** Run states after which nothing runs any more and the server refuses further customer input. */
export const CONVERSATION_RUN_STATES_THAT_END_THE_CONVERSATION: readonly ConversationRunState[] = [
  "COMPLETED",
  "CANCELLED",
];

/** Maps a stored run state onto the signal's three-value status (`runStateToSignalStatus` of the live-update hook). */
export const readConversationRunStatusOfRunState = (
  runState: string | null | undefined,
): ConversationRunStatus | null => {
  if (!runState) return null;
  if (runState === "FAILED") return "failed";
  if (runState === "RUNNING" || runState === "AWAITING_DELEGATES" || runState === "QUEUED") return "running";
  return "idle";
};

// ── Conversation ─────────────────────────────────────────────────────────────────────────────────────────────────

/** One step of the progress stepper a purposed conversation declares (`CustomerProgressStep`). */
export interface ConversationProgressStep {
  /** generic */
  key: string;
  /** generic — already in the owner's language */
  label: string;
  /** generic */
  status: "done" | "active" | "upcoming";
}

/** A conversation as the chat, the conversation list and the window around the chat read it. */
export interface AgentsConversation {
  /** generic */
  id: number;
  /** generic — the key of the agent space the conversation belongs to */
  agentSpaceKey: number | null;
  /**
   * generic — the WORKING CONTEXT of a conversation of the owner's personal space: the id of the application's space
   * the owner is looking at (tools default to it; memories, files and connections stay personal); null or absent
   * without one
   */
  workingContextAgentSpaceId?: number | null;
  /** generic */
  runState: ConversationRunState | null;
  /**
   * generic — set while the server owes a turn on an IDLE conversation (a failed hand-over the recovery re-drives);
   * an IDLE conversation with this set counts as running (`effectiveRunState`)
   */
  agentTurnOwedAt: string | null;
  /** generic — the display title (`summary.title`); null until the first title was generated */
  title: string | null;
  /** generic — the owner set the title by hand; the generated title never replaces it then */
  titleManuallyEdited: boolean;
  /** generic — the generated summary of what the conversation is about (`summary.text`); null until generated */
  summary: string | null;
  /** generic — when the conversation was created, in the server's date-time format */
  created: string | null;
  /** generic — when the conversation was last modified, in the server's date-time format */
  updated: string | null;
  /** generic — the purpose of a purposed conversation (e.g. `Example.Build`, a first-run setup purpose); null otherwise */
  purposeName: string | null;
  /** generic — who started the conversation (`SCHEDULE` for a run of a scheduled task) */
  initiatorType: string | null;
  /** generic — the scheduled task a `SCHEDULE` conversation is a run of */
  scheduleId: number | null;
  /** generic — the entry point a start came from; a start from the same entry point reopens this conversation */
  entryPointKey: string | null;
  /** generic — empty unless the purpose declares a progress stepper */
  progressSteps: ConversationProgressStep[];
  /**
   * generic — the id of the newest stored message; null before the first. The polling default of the live updates
   * (`client/polling/`) reads it to see a new message while the run status stays the same, and hands it to the rules as
   * the signal's `lastMessageId`. Optional: a binding with a push transport may leave it out (the host application's metadata
   * read does not carry it); without it the poller treats every poll of a running turn as a change.
   */
  lastMessageId?: number | null;
  /**
   * generic — which trace levels the reader may see in this conversation (`ConversationTraceViewPolicy`): the Short /
   * Normal / Verbose switch offers only those. Absent when the read does not carry it (a binding or an older server).
   */
  traceViewPolicy?: ConversationTraceViewPolicy | null;
  /**
   * generic — the model the conversation runs on when it was picked (`aiModelNameOverride`); null = the agent's default.
   * Absent when the read does not carry it.
   */
  modelName?: string | null;
  /**
   * generic — the decision layer as an operator sees it for this conversation (`AgentDecisionLayerStatus`): the read
   * carries it only while a validated admin operates the session. Absent for everybody else and from an older server.
   */
  decisionLayer?: ConversationDecisionLayerStatus | null;
  /**
   * generic — whether the signed-in reader may write into the conversation (the rule of the server's write routes):
   * false for a reader who only reads it (a colleague's conversation in a space both can see), whose writes the server
   * answers with 404 — the chat then shows it read-only (`AgentChatController`'s `isReadOnlyForReader`). Absent when the
   * read does not carry it (a binding or an older server): the chat stays writable.
   */
  isWritableByReader?: boolean | null;
  /** app extension — the prompt extension of the host application's older AI-Extensions chat */
  promptExtensionId?: number | null;
  /** app extension — the category of that prompt extension (its colour and product name in the conversation list) */
  promptExtensionCategory?: { alias: string | null; name: string | null } | null;
}

/**
 * The decision layer of one conversation as the admin settings show it (`AgentDecisionLayerStatus`, read-only): per
 * row the resolved line (`site: on · row: off · resolved: off · set by 7 at …`) and whether the environment switched
 * the site off (the row cannot lift it then). A field the server does not send is null / false.
 */
export interface ConversationDecisionLayerStatus {
  /** generic — the global mode of the committed config (`off`, `shadow`, `on`, `cohort`) */
  globalMode: string | null;
  /** generic — the kill switch of the conversation is set (every decision site off) */
  decisionModelOff: boolean;
  /** generic */
  skillPreloadResolvedLine: string | null;
  /** generic */
  skillPreloadToggleDisabled: boolean;
  /** generic */
  turnClosingResolvedLine: string | null;
  /** generic */
  turnClosingToggleDisabled: boolean;
  /** generic */
  reasoningEffortResolvedLine: string | null;
  /** generic — the effort a turn is sent with when nothing turn-specific raises it, in one line */
  reasoningEffortBaselineLine: string | null;
  /** generic */
  reasoningEffortToggleDisabled: boolean;
  /** generic */
  stallRecoveryResolvedLine: string | null;
  /** generic */
  stallRecoveryToggleDisabled: boolean;
  /** generic */
  replyLanguageResolvedLine: string | null;
  /** generic */
  replyLanguageToggleDisabled: boolean;
  /** generic */
  planDynamicsResolvedLine: string | null;
  /** generic */
  planDynamicsToggleDisabled: boolean;
  /** generic — resolved: the decision model is asked the plan question (the "model receives the verdict" row is inert without it) */
  planDynamicsAskDecisionModel: boolean;
}

/**
 * The admin overrides a drive (a start or a posted message) carries as query parameters of the module's routes
 * (`AIConversationStartWithMessagePostRequestDto`, `AIConversationPostMessagePostRequestDto`). The server honours them
 * only while a validated admin operates the session and ignores them for everybody else. A field left out keeps what
 * the conversation has (`inherit`).
 */
export interface ConversationAdminDriveOverrides {
  /** generic — the model of the turn; an admin may name any agent-eligible model, it wins over the request's `model` */
  aiModelName?: string;
  /** generic — lifts the account's budget for the conversation (only `true` is sent) */
  budgetBypass?: boolean;
  /** generic */
  decisionModelSkillPreload?: "on" | "off";
  /** generic */
  decisionModelTurnClosing?: "off" | "deterministicCounter" | "decisionModel" | "counterThenDecisionModel";
  /** generic — the kill switch: every decision site off for the conversation (only `true` is sent) */
  decisionModelOff?: boolean;
  /** generic — a pinned effort floor; `off` = the model's configured effort without a decision */
  decisionModelReasoningEffort?: "off" | "low" | "medium" | "high";
  /** generic */
  decisionModelStallRecovery?: "on" | "off";
  /** generic */
  decisionModelReplyLanguage?: "on" | "off";
  /** generic */
  planDynamicsAskDecisionModel?: "yes" | "no";
  /** generic */
  planDynamicsModelReceivesVerdict?: "yes" | "no";
}

/**
 * What the server's run-state read answers (`GET …/{id}/runState`): the lean subset of a conversation the live updates
 * poll. Every `AgentsConversation` is one, so a binding without the read may answer it with the metadata read.
 */
export type ConversationRunStateRead = Pick<
  AgentsConversation,
  "id" | "runState" | "agentTurnOwedAt" | "title" | "titleManuallyEdited" | "summary" | "updated"
> & {
  /** generic — the id of the newest stored message; null before the first */
  lastMessageId?: number | null;
};

// ── Messages ─────────────────────────────────────────────────────────────────────────────────────────────────────

/** A sub-agent conversation a delegation started, as far as the chat reads it (`delegatedConversations(select=id,runState)`). */
export interface ConversationDelegatedConversation {
  /** generic */
  id: number;
  /** generic */
  runState: ConversationRunState | null;
}

/** One run of a sub-agent, as the activity derivation reads it (`DelegationSubAgentRun`). */
export interface ConversationSubAgentRun {
  /** generic */
  runNumber: number | null;
  /** generic */
  status: string | null;
}

/** The sub-agent record a newer `delegate` call row carries instead of expanded children (`DelegationSubAgentRecord`). */
export interface ConversationSubAgent {
  /** generic */
  currentRunNumber: number | null;
  /** generic */
  runs: ConversationSubAgentRun[];
}

/** The tool call a `TOOL_CALL` row carries, as far as the chat reads it. */
export interface ConversationToolCall {
  /** generic */
  toolCallId: string | null;
  /** generic */
  name: string | null;
  /** generic — the call's arguments as the model wrote them (the `delegate` call's `tasks` is read) */
  arguments: unknown;
  /** generic — the call's own progress; a row's `status` says nothing about it */
  status: string | null;
}

/** The admin debug numbers of one message (the message forensics panel). */
export interface ConversationMessageForensics {
  /** app extension */
  inputTokens: number | null;
  /** app extension */
  outputTokens: number | null;
  /** app extension */
  costInUSD: number | null;
  /** app extension — the stored request snapshot of the model call (model name, reasoning effort, sent at) */
  requestSnapshot: unknown;
}

/** One stored message of a conversation. */
export interface AgentsConversationMessage {
  /** generic */
  id: number;
  /** generic */
  conversationId: number | null;
  /** generic — the position in the conversation; the merge key of every page */
  indexInConversation: number | null;
  /** generic */
  role: ConversationMessageRole | null;
  /** generic */
  messageType: ConversationMessageType | null;
  /** generic — non-final only on a waiting signal row */
  status: ConversationMessageStatus | null;
  /** generic */
  authorType: ConversationMessageAuthorType | null;
  /** generic — the source of a SIGNAL or ERROR row (`AI_BUDGET_REACHED`, `FRONTEND_WIDGET_CLICK`, …) */
  signalSource: string | null;
  /** generic — the text in markdown, widget blocks included */
  message: string;
  /** generic */
  createdDate: string | null;
  /**
   * generic — when the message was written, in the server's date-time format (`ChangeHistory.createdTime`, UTC); the
   * chat's day separators, time heads and exact times read it. Absent from a client that does not send it: no times.
   */
  createdAt?: string | null;
  /** generic */
  toolCall: ConversationToolCall | null;
  /** generic — the sub-agent conversations a `delegate` call started (older rows) */
  delegatedConversations: ConversationDelegatedConversation[];
  /** generic — the sub-agent record of a `delegate` call (newer rows) */
  subAgent: ConversationSubAgent | null;
  /** app extension — admin debug numbers; absent outside the admin surfaces */
  forensics?: ConversationMessageForensics;
}

/** A file from the app's media library that rides along with a message. */
export interface ConversationAttachmentReference {
  /** generic — the app's id of the file (host application: the media manager file id) */
  fileId: string | number | null;
  /** generic */
  fileName: string | null;
  /** generic — a URL the model and the tools can fetch */
  publicUrl: string | null;
}

// ── Pages and results of the port ────────────────────────────────────────────────────────────────────────────────

/** A page of messages read newest first (the newest page on open, an older page on scroll-up). */
export interface ConversationMessagesPage {
  /** generic — in any order; the store merges by `indexInConversation` */
  messages: AgentsConversationMessage[];
  /** generic — an older page exists */
  hasMoreOlder: boolean;
}

/**
 * What a live update reads: every message written since the newest known id, plus every message from the lowest
 * loaded index that can still change (`build-live-refetch-query.ts`). The package computes both values.
 */
export interface ChangedMessagesRequest {
  /** generic — the highest message id loaded */
  highestKnownId: number;
  /** generic — the lowest index that can still change, never below the newest page */
  fromIndex: number;
  /** generic — the page size of the read; the binding's default (host application: 50, as the chat sends) when omitted */
  pageSize?: number;
}

/** The answer of a changed-messages read; it says nothing about older pages (the store keeps `hasMoreOlder`). */
export interface ChangedConversationMessages {
  /** generic */
  messages: AgentsConversationMessage[];
}

/** The answer of a start: the new conversation with what it holds so far, or the reopened one of the entry point. */
export interface StartedConversation {
  /** generic */
  conversation: AgentsConversation;
  /** generic — the stored messages of a new conversation; empty for a reopened one (the chat reads its newest page) */
  messages: AgentsConversationMessage[];
  /** generic — the start returned the recent conversation of its entry point; nothing was appended, no turn started */
  reopenedExisting: boolean;
}

/**
 * The record a conversation is about: the entity class as the record's `objectType` and its id. The server checks
 * both (a class the application does not allow and a record the user cannot read answer 404).
 */
export interface ConversationSubject {
  /** generic — the record's entity class, e.g. `App\\Domain\\Support\\Entities\\Tickets\\SupportTicket` */
  entityClass: string;
  /** generic */
  entityId: number;
}

/** The record a purposed conversation works on ({@link ConversationSubject}); the name of before free conversations had subjects. */
export type PurposeSubject = ConversationSubject;

/**
 * The record one conversation is bound to, with what the application said about it when the conversation started:
 * its display name and where the owner opens it. `purposeId` is null for a free conversation about the record.
 */
export interface BoundConversationSubject extends ConversationSubject {
  /** generic — the conversation that is bound to the record; null for a record named without a conversation */
  conversationId: number | null;
  /** generic — the record's display name when the conversation started; data, never markup */
  name: string | null;
  /** generic — an absolute URL or a path of the application */
  link: string | null;
  /** generic — the purpose of a purposed conversation for the record */
  purposeId: string | null;
}

/**
 * The user's conversations about one record (`listConversationsOfSubject`) and the record itself as the application
 * names it now: `subject` carries its name and link (no purpose), also when no conversation about it exists yet;
 * null when the answer named no record.
 */
export interface ConversationsOfSubject {
  subject: BoundConversationSubject | null;
  /** generic — root conversations, newest first */
  conversations: AgentsConversation[];
}

/** The start of a purposed conversation (`startPurpose`). */
export interface PurposeStartRequest {
  /** generic — the purpose's name, e.g. `Support.AnswerTicket` */
  purposeId: string;
  /** generic — the space the purpose runs in; omitted when the application's route answers its own space */
  agentSpaceKey?: number;
  /** generic — with a subject the open conversation of the same space, purpose and record is reopened */
  subject?: PurposeSubject;
  /** generic — text added to the kickoff of a NEW conversation (at most 4,000 characters) */
  prefill?: string;
}

/** The conversation a purposed start opened or reopened; the client opens it by its id. */
export interface StartedPurposeConversation {
  /** generic */
  conversationId: number;
  /** generic — the open conversation of the same space, purpose (and subject) was reopened */
  resumedExisting: boolean;
  /** generic — the prefill reached the kickoff (false on a reopen and without a prefill) */
  prefillDelivered: boolean;
}

/** The answer of a post: the conversation's messages so far (the reply arrives through live updates). */
export interface PostedMessage {
  /** generic */
  messages: AgentsConversationMessage[];
}

/** A model-visible, owner-invisible note into a conversation (a widget click, a render report, a correction). */
/**
 * What the owner's client shows while the owner writes: the route, its parameters, the record on screen and the tab.
 * Sent with a start, a posted message and an injected signal; the server stores it on that owner row and the agent reads
 * the newest one as one line beside the owner's newest message. Each field is optional and capped
 * ({@link AGENTS_CLIENT_CONTEXT_LIMITS}); the server refuses a request with a field over its cap (HTTP 400).
 */
export interface AgentsClientContext {
  /** The path of the route the client shows, e.g. `/tickets/42`. */
  routePath?: string | null;
  /** The parameters of that route by name, values as text. */
  routeParameters?: Record<string, string> | null;
  /** The kind of the record on screen, as the application names it, e.g. `ticket`. */
  recordKind?: string | null;
  /** The id of the record on screen. */
  recordId?: string | number | null;
  /** The tab the client shows. */
  tab?: string | null;
}

/** The caps of {@link AgentsClientContext} (characters; the route parameters as their `name=value&…` text). */
export const AGENTS_CLIENT_CONTEXT_LIMITS = {
  routePathChars: 512,
  routeParametersChars: 512,
  routeParameterCount: 20,
  recordKindChars: 64,
  recordIdChars: 128,
  tabChars: 64,
} as const;

export interface ConversationSignal {
  /** generic */
  text: string;
  /** generic — the signal source; the server's default applies when omitted (a widget click) */
  source?: string;
}

/**
 * generic — a history kind of the conversations list and the search (`agentSpaceKind`): `SHARED` the shared spaces of
 * the viewer's audiences (every member's conversations), `PERSONAL` the viewer's own conversations in its personal
 * space and without a space (the old conversations from before the spaces), `ALL` both. Without anchored spaces enabled
 * on the server a kind finds nothing: such a host filters by the space key.
 */
export type ConversationHistoryKind = "ALL" | "SHARED" | "PERSONAL";

/** generic — the counts of the history chips (`countsByAgentSpaceKind`): each is the `totalCount` of the list of its kind. */
export interface ConversationHistoryKindCounts {
  /** generic */
  shared: number;
  /** generic */
  personal: number;
  /** generic — `shared` and `personal` together (they never overlap) */
  all: number;
}

/** generic — how many root conversations of the history work in one space (`countsByAgentSpace`). */
export interface ConversationAgentSpaceCount {
  /** generic — the space; null = the conversations without a space (the viewer's own) */
  agentSpaceId: number | null;
  /** generic — the key of an anchored space; null otherwise */
  agentSpaceKey: string | null;
  /** generic — the kind of an anchored space */
  kind: AgentSpaceKind | null;
  /** generic */
  count: number;
}

/** How a list read pages and which conversations it includes. */
export interface ConversationListQueryOptions {
  /** generic — include conversations that have no summary (title) yet, e.g. a just-started one */
  includeUnsummarized?: boolean;
  /** generic — the host application's history reads the newest 50 */
  paging?: { top?: number; skip?: number };
  /** generic — only the conversations of this history kind (with the space key, of that space too) */
  agentSpaceKind?: ConversationHistoryKind;
  /** generic — also the sub-agents' (delegated) conversations; default root conversations only */
  includeDelegatedConversations?: boolean;
  /** generic — also the eval-run conversations (list, `totalCount` and counts); default left out */
  includeEvalRunConversations?: boolean;
  /** generic — the page also answers the counts per space (`countsByAgentSpace`) */
  includeCountsByAgentSpace?: boolean;
  /** generic — the page also answers the counts of the history chips (`countsByAgentSpaceKind`) */
  includeCountsByAgentSpaceKind?: boolean;
}

/** generic — one page of the conversations list with its totals (`listConversationsPage`). */
export interface ConversationsListPage {
  /** generic — the page's conversations (without the unsummarized ones unless `includeUnsummarized`) */
  conversations: AgentsConversation[];
  /**
   * generic — all conversations of the filter, before top/skip, as the server counts them (the unsummarized included);
   * null from a server before the total count
   */
  totalCount: number | null;
  /** generic — with `includeCountsByAgentSpace`; null otherwise */
  countsByAgentSpace: ConversationAgentSpaceCount[] | null;
  /** generic — with `includeCountsByAgentSpaceKind`; null otherwise */
  countsByAgentSpaceKind: ConversationHistoryKindCounts | null;
}

/** The size of a search answer. */
export interface ConversationSearchOptions {
  /** generic — the most groups (or hits) returned; the host application's chat asks for 10 */
  limit?: number;
  /** generic — the excerpt length in characters; the host application's chat asks for 420 */
  excerptLength?: number;
  /** generic — the search over all conversations only: the conversations of this space */
  agentSpaceKey?: number;
  /** generic — the search over all conversations only: the conversations of this history kind, as the list */
  agentSpaceKind?: ConversationHistoryKind;
  /** generic — the search over all conversations only: also the eval-run conversations, as the list; default left out */
  includeEvalRunConversations?: boolean;
}

/** app extension — the reconstructed request a model call was sent with (the admin details panel); opaque data. */
export type ConversationMessageSentPayload = unknown[];

/** One matched message of a message search (`SemanticSearchHit`). */
export interface ConversationMessageSearchHit {
  /** generic */
  messageId: number | null;
  /** generic */
  conversationId: number | null;
  /** generic */
  indexInConversation: number | null;
  /** generic */
  role: string | null;
  /** generic */
  excerpt: string;
  /** generic */
  relevance: number;
  /** generic */
  created: string | null;
  /** generic */
  updated: string | null;
  /** generic — the conversation's title */
  title: string | null;
}

/** One conversation of a search across conversations, with its matched messages (`AIConversationSearchGroup`). */
export interface ConversationSearchGroup {
  /** generic */
  conversationId: number | null;
  /** generic */
  title: string | null;
  /** generic */
  summary: string | null;
  /** generic */
  created: string | null;
  /** generic */
  updated: string | null;
  /** generic */
  relevance: number;
  /** generic */
  hits: ConversationMessageSearchHit[];
}

/** One generated line of what the agent is doing (`AgentActivityLine`). */
export interface ConversationActivityElement {
  /** generic — the row the line narrates; the merge key */
  toolCallMessageId: number;
  /** generic */
  batchId: string | null;
  /** generic */
  state: "queued" | "running" | "finished" | "failed" | "skipped" | null;
  /** generic */
  kind: "tool" | "delegation" | "background" | "long" | "turnStart" | null;
  /** generic */
  childCount: number | null;
  /** generic — the 1-based delegation helper that ran the step; null for the assistant's own steps */
  helperIndex: number | null;
  /** generic — the sentence; null while the narrator has not answered */
  line: string | null;
  /**
   * generic — the step in words (`render slide`): carried by the read of a reader who only looks (an admin's
   * inspection, a chat connection's transcript), which never asks the narrator; absent from the owner's read
   */
  stepName?: string | null;
}

/** The states of a background job (`AgentBackgroundJob::STATES`). */
export const CONVERSATION_BACKGROUND_JOB_STATES = ["RUNNING", "SUCCEEDED", "FAILED", "TIMED_OUT", "CANCELLED", "LOST"] as const;

/** One state of a background job. */
export type ConversationBackgroundJobState = (typeof CONVERSATION_BACKGROUND_JOB_STATES)[number];

/** The last reading of a running background job (`AgentBackgroundJob::LIVE_STATUSES`). */
export const CONVERSATION_BACKGROUND_JOB_LIVE_STATUSES = ["RUNNING", "WAITING_FOR_HOST"] as const;

/** One live status of a background job. */
export type ConversationBackgroundJobLiveStatus = (typeof CONVERSATION_BACKGROUND_JOB_LIVE_STATUSES)[number];

/**
 * A background job of the conversation whose end is not reported yet (`AgentBackgroundJob`, as the activity answer
 * carries it): a command still running after the detach window, a wake-up the agent set. Its end arrives in the
 * conversation as a notification by itself.
 */
export interface ConversationBackgroundJob {
  /** generic — the job's number (`#12`), the key of its line and of its stop */
  id: number;
  /** generic — the provider's key (`sandbox.exec`, `timer`, …) */
  kind: string | null;
  /** generic — what runs, as the agent named it; data, never translated */
  label: string;
  /** generic — RUNNING while the work runs (or its outcome is still being collected) */
  state: ConversationBackgroundJobState | null;
  /** generic — the last reading; WAITING_FOR_HOST: the work waits for the host; null before the first reading */
  liveStatus: ConversationBackgroundJobLiveStatus | null;
  /** generic — the note of the last reading */
  liveNote: string | null;
  /** generic — a server date-time */
  startedAt: string | null;
  /** generic — after it the job ends TIMED_OUT */
  deadlineAt: string | null;
  /** generic — the known end of a wake-up; null for work without one */
  dueAt: string | null;
}

/** The answer of the owner's stop of one background job (`POST …/{id}/backgroundJobs/{jobId}/stop`). */
export interface ConversationBackgroundJobStop {
  /** generic — this call stopped the job; false when it had ended or was reported before */
  isStopped: boolean;
  /** generic — the state of the job after the call, as the server stores it; null when it names none */
  state: ConversationBackgroundJobState | null;
}

/** The states of a stored step that waits for the owner's click (`AgentStepConfirmation::STATUSES`). */
export const CONVERSATION_STEP_CONFIRMATION_STATUSES = ["OPEN", "RUNNING", "EXECUTED", "FAILED", "DISCARDED", "EXPIRED", "SUPERSEDED"] as const;

/**
 * generic — OPEN waits for the click, RUNNING runs after it, EXECUTED / FAILED ran, DISCARDED the owner said no,
 * EXPIRED not clicked in time, SUPERSEDED a later call of the same tool asked again
 */
export type ConversationStepConfirmationStatus = (typeof CONVERSATION_STEP_CONFIRMATION_STATUSES)[number];

/** One line of a step as a text key (`OwnerConsentLine`): the English template and the values of its `%placeholders%`. */
export interface ConversationStepConfirmationLine {
  /** generic — the English template, a server message key a host's text export lists */
  template: string;
  /** generic — the values of the placeholders; data, shown as they are */
  replacements: Record<string, string>;
}

/**
 * A stored step that waits for the owner's click (`AgentStepConfirmation`, as `GET …/{id}/stepConfirmations/{stepId}`
 * answers it): what it does, what follows, its state and, once run, the start of its result. The `OwnerStepConfirmation`
 * widget reads it and runs exactly this step.
 */
export interface ConversationStepConfirmation {
  /** generic — the stored step's id (the widget's `stepConfirmationId`) */
  id: number;
  /** generic — the tool that asked */
  toolName: string | null;
  /** generic — the hash of the stored call; the click sends the hash of the step as read and shown, a changed step is refused */
  contentHash: string | null;
  /** generic — what the step does, as the English line the tool wrote */
  targetLine: string;
  /** generic — what follows from it, as the English line the tool wrote; empty when the tool wrote none */
  consequenceLine: string;
  /** generic — the target line as a text key; null = a free line, shown as `targetLine` */
  targetText: ConversationStepConfirmationLine | null;
  /** generic — the consequence line as a text key; null = a free line, shown as `consequenceLine` */
  consequenceText: ConversationStepConfirmationLine | null;
  /** generic — the stored state; an unknown state the server names reads as null */
  status: ConversationStepConfirmationStatus | null;
  /** generic — a server date-time; after it an open step expires */
  expiresAt: string | null;
  /** generic — a server date-time; when the owner answered */
  answeredAt: string | null;
  /** generic — the first lines of the result or of the failure; data, never translated */
  resultExcerpt: string | null;
  /**
   * generic — a typed picture of what the step changes (`AgentStepPreview`), drawn beside the two lines by a body of
   * its kind; null or absent = the two lines alone (also for a kind the widget does not know; optional for a
   * binding of its own written before it)
   */
  preview?: ConversationStepPreview | null;
  /**
   * generic — the head step's id on a step that joined a bundle (it runs with the head's click); null on the head and on
   * a step outside a bundle (absent from a binding of its own written before bundles = null)
   */
  bundleStepConfirmationId?: number | null;
  /** generic — the key steps of one turn are bundled by (e.g. one drive space); null = not bundled */
  bundleKey?: string | null;
  /**
   * generic — the steps the click runs together, head first, each with its own lines, state and result; one step (this
   * one) outside a bundle and from a server before bundles; the nested steps carry an empty list
   */
  bundleSteps?: ConversationStepConfirmation[];
  /**
   * generic — the hash of the bundle's list as read; the click sends it back and the server refuses a list that changed
   * meanwhile (HTTP 409); null from a server before bundles
   */
  bundleHash?: string | null;
  /**
   * generic — who answered the step, by name; filled by a read-only reader (an admin's inspection, the transcript of a
   * chat connection) where the application names the account; absent / null in the owner's read
   */
  answeredByName?: string | null;
  /** generic — where the step was answered, as a display line of the reader (e.g. the chat channel and the button); absent / null when unknown */
  answeredVia?: string | null;
  /**
   * generic — how the step was confirmed: `TYPED` when the owner's own typed message in the chat confirmed it
   * (`AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`); absent / null for a click and from a server before it
   */
  confirmationChannel?: string | null;
}

/** A typed picture of what a stored step changes (`AgentStepPreview`): a kind and its fields, data only. */
export interface ConversationStepPreview {
  /** generic — the shape of `data`, e.g. DRIVE_ITEM_CHANGE */
  kind: string;
  /** generic — the fields of the kind; data, shown as data, never translated or rendered as markup */
  data: Record<string, unknown>;
}

/** One capability of a connection in a status view (`AgentConnectionCapabilityLevel`). */
export interface ConversationConnectionCapabilityLevel {
  /** generic — MAIL, CALENDAR, CONTACTS, FILES, CHAT or MESSAGING */
  capability: string;
  /** generic — the level the viewer may use here (OFF … SEND_BY_RULE) */
  level: string;
  /**
   * generic — the cap of the level here: the application's highest level for the capability, lowered to the ceiling
   * of the share that reaches the viewer; OFF where the viewer does not reach the connection
   */
  ceiling: string;
}

/**
 * One agent connection as the `ConnectionStatus` widget reads it live (`AgentConnectionStatusView`, as
 * `GET …/{id}/connections` answers it): facts for the viewer in the conversation's space, no secret.
 */
export interface ConversationConnectionStatus {
  /** generic */
  connectionId: number;
  /** generic — the connection's name as the owner knows it */
  name: string;
  /** generic — GOOGLE, MICROSOFT, IMAP, SLACK, FAKE … */
  provider: string;
  /** generic */
  externalAddress: string | null;
  /** generic — CONNECTED, EXPIRED, GRANT_REVOKED, PAUSED, ERROR or REVOKED */
  status: string;
  /** generic — OWNER_ONLY or AGENT_SPACE */
  visibility: string;
  /** generic — the default of its capabilities */
  isDefault: boolean;
  /** generic — a system identity of the agent */
  isAgentOwned: boolean;
  /** generic — the viewer is its owner: reconnect and settings */
  mayManage: boolean;
  /** generic — the level per capability, in the order of the connection's permissions */
  levels: ConversationConnectionCapabilityLevel[];
  /** generic — why a level is lower here, and what helps; English, data */
  lowerLevelNote: string | null;
  /** generic — the provider's last error (status ERROR); data */
  lastErrorText: string | null;
  /** generic — a server date-time */
  lastErrorAt: string | null;
  /** generic — a server date-time; when the agent last used it */
  lastUsedAt: string | null;
}

/** The activity of one turn (`GET …/activity`). */
export interface ConversationActivity {
  /** generic — the message that started the narrated turn */
  turnMessageId: number | null;
  /** generic */
  turnRunning: boolean;
  /** generic */
  elements: ConversationActivityElement[];
  /**
   * generic — the background jobs of the conversation whose end is not reported yet, oldest first, whatever the turn
   * (a job runs on after the turn that started it answered); empty without any
   */
  runningBackgroundJobs: ConversationBackgroundJob[];
  /**
   * generic — the phases of the running tool calls (what the agent does now, with its limit); empty without any or
   * from a read that does not send them (the owner's own read)
   */
  livePhases?: ConversationLivePhase[];
  /** generic — when the narrated turn started (server time); null when the read does not say */
  turnStartedAt?: string | null;
  /** generic — the steps of the turn so far */
  stepCount?: number | null;
  /** generic — files of the turn that wait for their malware scan; null when the read does not say */
  pendingScanFileCount?: number | null;
  /** generic — the task plan of the conversation: items, done items, the item being worked on */
  taskPlanItemCount?: number | null;
  taskPlanDoneItemCount?: number | null;
  taskPlanCurrentItemTitle?: string | null;
}

/** The phase a running tool call is in, for the live strip of a reader (`AgentReaderLivePhase`). */
export interface ConversationLivePhase {
  /** generic */
  toolCallMessageId: number;
  /** generic */
  toolName: string | null;
  /** generic — the step id of the call in the trace (`m<id>.call`) */
  stepId: string | null;
  /** generic — the phase key of the tool's package (`capture`) */
  phaseKey: string | null;
  /** generic — server time (`Y-m-d H:i:s.v`, UTC) */
  phaseStartedAt: string | null;
  /** generic — the phase's limit in seconds */
  budgetSeconds: number | null;
  /** generic — the phase holds the turn */
  inForeground: boolean;
  /** generic — what follows the phase (in the background) */
  followedByKey: string | null;
  /** generic — the detach window of the call in milliseconds */
  detachWindowMs: number | null;
  /** generic — when the call started (server time) */
  callStartedAt: string | null;
  /** generic — what the call works on (an address as host and path, a path); null without one */
  targetLabel?: string | null;
}

/** A model the owner (host application: an impersonating admin) may pick for the next turns (`AgentCustomerSelectableModel`). */
export interface SelectableModel {
  /** generic — the name a send carries */
  name: string;
  /** generic */
  displayName: string;
  /** generic */
  description: string;
  /** generic */
  strengthLevel: number | null;
  /** generic */
  speedLevel: number | null;
  /** app extension — the host application's credit multiplier of the model */
  creditsMultiplier?: number | null;
  /** app extension — whether a conversation without a model pick runs on this model (the agent's default) */
  isAgentDefault?: boolean | null;
  /** app extension — list price in USD per 1M input tokens (an admin picker); null when the catalog names none */
  inputCostPer1MUsd?: number | null;
  /** app extension — list price in USD per 1M output tokens */
  outputCostPer1MUsd?: number | null;
  /** app extension — list price in USD per 1M input tokens read from the prompt cache */
  cachedInputCostPer1MUsd?: number | null;
  /** app extension — list price in USD per 1M input tokens written to the prompt cache */
  cacheWriteCostPer1MUsd?: number | null;
  /** app extension — prompt size in tokens above which the long-context prices apply */
  longContextThresholdTokens?: number | null;
  /** app extension — list price in USD per 1M input tokens above the long-context threshold */
  longContextInputCostPer1MUsd?: number | null;
  /** app extension — list price in USD per 1M output tokens above the long-context threshold */
  longContextOutputCostPer1MUsd?: number | null;
  /** app extension — the blended list price as a multiple of the default model's (1 for the default) */
  costRelativeToAgentDefault?: number | null;
}

/** generic — the model the next turns of a conversation run on, after a change (`POST …/{id}/model`). */
export interface ConversationModelChange {
  /** generic */
  conversationId: number;
  /** generic — the model name now stored on the conversation */
  modelName: string;
}

// ── Agent spaces (anchored) ───────────────────────────────────────────────────────────────────────────────────────

/** generic — the kind of an anchored space; `RECORD` is reserved (record spaces arrive in a later release, as rows). */
export type AgentSpaceKind = "SHARED" | "PERSONAL" | "RECORD";

/** generic — one space the caller may choose (`GET …/agentSpaces`, an `AgentSpaceChoice` of `AgentConversationAgentSpacesTrait`). */
export interface ListedAgentSpace {
  /** generic — the stable key (`shared:<audience>`, `personal`; `record:<kind>:<id>` reserved): start and move take it */
  agentSpaceKey: string;
  /** generic */
  kind: AgentSpaceKind;
  /** generic — the name as the host configured it ("Admin team") */
  label: string;
  /** generic — the host's icon name (`users`, `user`); null draws none */
  icon: string | null;
  /** generic — the group the list shows it under (`shared`, `personal`) */
  groupKey: string;
  /** generic — the group's heading */
  groupLabel: string;
  /** generic — the agent space; null while it is not created yet (a personal space before its first use) */
  agentSpaceId: number | null;
  /** generic — others than the owner read its conversations (a shared space) */
  isReadByOthers: boolean;
  /** generic — the space a start without a key works in */
  isDefault: boolean;
  /** generic — RESERVED for record spaces */
  recordKind: string | null;
  /** generic — RESERVED for record spaces */
  recordId: number | null;
}

/** generic — one page of the caller's spaces. */
export interface ListedAgentSpacesPage {
  /** generic */
  agentSpaces: ListedAgentSpace[];
  /** generic — all matching spaces, before top/skip */
  totalCount: number;
  /** generic — the key a start without a key works in; null = account level */
  defaultAgentSpaceKey: string | null;
  /** generic — false: the feature is off (or its table missing) — show no chip */
  isAvailable: boolean;
}

/** generic — the query of `listAgentSpaces`. */
export interface AgentSpacesQuery {
  /** generic — a text the name must contain */
  search?: string;
  /** generic — page size, 1–200 (default 50) */
  top?: number;
  /** generic */
  skip?: number;
}

/** generic — a conversation switched into another space (`POST …/{id}/moveToAgentSpace`). */
export interface ConversationAgentSpaceMove {
  /** generic */
  conversationId: number;
  /** generic */
  agentSpaceId: number;
  /** generic */
  agentSpaceKey: string;
  /** generic — the space it works in now */
  agentSpace: ListedAgentSpace;
  /** generic — its working context after the move (the application's space it came from); null or absent without one */
  workingContextAgentSpaceId?: number | null;
}

/** generic — a conversation moved into an application space (`POST …/{id}/moveToApplicationAgentSpace`). */
export interface ConversationApplicationAgentSpaceMove {
  /** generic */
  conversationId: number;
  /** generic — the application space it works in now (it carries no working context there) */
  agentSpaceId: number;
}

/** generic — the target of a move preview: an anchored space by its key, or an application space by its id. */
export interface AgentSpaceMoveTarget {
  /** generic — `personal`, `shared:<audience>` */
  agentSpaceKey?: string;
  /** generic — the id of an application space (a space without an anchor) */
  agentSpaceId?: number;
}

/** generic — what a move would leave behind, read before it (`GET …/{id}/moveToAgentSpacePreview`); changes nothing. */
export interface ConversationAgentSpaceMovePreview {
  /** generic */
  conversationId: number;
  /** generic — the key of an anchored target; null for an application space */
  targetAgentSpaceKey: string | null;
  /** generic — the target's id; null while an anchored target is not created yet */
  targetAgentSpaceId: number | null;
  /** generic — why the move is not possible (the server's text); null = possible */
  reasonAgainstMove: string | null;
  /** generic — the move needs `confirmSharing`: others will read the whole conversation */
  isSharingConfirmationRequired: boolean;
  /** generic — others than the owner read the conversation in the target */
  isTargetReadByOthers: boolean;
  /** generic — files the conversation names that the target does not show (they stay behind) */
  fileReferencesStayingBehindCount: number;
  /** generic — false: a file store did not answer, its files are counted as staying behind */
  isFileCountComplete: boolean;
  /** generic — connections the conversation can use now that the target does not reach */
  connectionNamesNotUsableInTarget: string[];
  /** generic — the memories of the source space stay there (memories never move) */
  sourceSpaceMemoriesStayBehind: boolean;
}

/** generic — the working context of a conversation after it was set or cleared (`POST …/{id}/workingContext`). */
export interface ConversationWorkingContextChange {
  /** generic */
  conversationId: number;
  /** generic — the application's space the conversation now names as its working context; null = none */
  workingContextAgentSpaceId: number | null;
  /** generic — whether the caller may use it now (tools default to it) */
  isWorkingContextAvailable: boolean;
}

// ── Live updates ─────────────────────────────────────────────────────────────────────────────────────────────────

/**
 * What a live update carries: a claim check, never content. The chat reads the conversation again when
 * `changeCounter` advances, at once on a terminal status, and until `lastMessageId` is loaded.
 */
export interface ConversationChangeSignal {
  /** generic — advances on every change of the conversation */
  changeCounter: number;
  /** generic — the newest message the server wrote; null before the first */
  lastMessageId: number | null;
  /** generic */
  runStatus: ConversationRunStatus | null;
  /** generic — advances when the title or summary was generated again (a light metadata read is enough then) */
  summaryUpdatedAt: number | null;
  /**
   * generic — the binding produced this emission from a run-state read, not from a pushed change (a binding without
   * push, or a push transport whose path is not proven readable, or a check that corrects a stale status). It carries
   * only `runStatus` as news: `changeCounter`, `lastMessageId` and `summaryUpdatedAt` repeat the last pushed values
   * (before any push: a counter that counts down from -1, never equal to a pushed one). The package sets the status
   * from it and reads the conversation again on a status change while the push path is not alive (`isPushPathAlive`).
   */
  isStatusCheck?: boolean;
  /**
   * generic, on a status-check emission — the binding's push path delivers: a pushed change arrived and the path was not
   * denied since. False after a denied read until a push arrives again; then the status checks are the live path and a
   * status change reads the conversation again. A binding without push leaves it out: the package then counts the
   * pushed changes it saw itself.
   */
  isPushPathAlive?: boolean;
}

/** Why a subscription ended for good: the conversation was deleted or is no longer readable, or the account lost access. */
export type ConversationSubscriptionEndReason = "gone" | "forbidden";

// ── Errors ───────────────────────────────────────────────────────────────────────────────────────────────────────

/**
 * What went wrong, as the chat tells the owner. The codes the chat's error handling reads today map
 * onto it: `AI_BUDGET_REACHED` → `budget`, HTTP 429 / `RATE_LIMIT_EXCEEDED` → `rateLimit`, `CONVERSATION_CLOSED` →
 * `closed`, the not-found and no-access answers → `notFound` / `forbidden` (`conversation-not-found.ts`), no answer or a
 * server failure → `network`, everything else (a refused retry, a cancelled request) → `other` with its `code`.
 */
export type AgentsClientErrorKind = "budget" | "rateLimit" | "closed" | "notFound" | "forbidden" | "network" | "other";

/** The code `other` carries for a request the client cancelled; the chat shows no error card for it. */
export const AGENTS_CLIENT_ERROR_CODE_REQUEST_ABORTED = "REQUEST_ABORTED";

/** The one error shape every port function rejects with. */
export class AgentsClientError extends Error {
  readonly kind: AgentsClientErrorKind;
  /** The server's stable error code, or the client's own code (`REQUEST_ABORTED`); null when none arrived. */
  readonly code: string | null;
  /** Seconds until a quota frees up again; set only for `rateLimit`. */
  readonly retryAfterSeconds: number | null;
  /** The HTTP status when one arrived (not part of the contract's shape; kept for diagnostics). */
  readonly httpStatus: number | null;

  constructor(
    kind: AgentsClientErrorKind,
    details: { message?: string; code?: string | null; retryAfterSeconds?: number | null; httpStatus?: number | null } = {},
  ) {
    super(details.message ?? kind);
    this.name = "AgentsClientError";
    this.kind = kind;
    this.code = details.code ?? null;
    this.retryAfterSeconds = kind === "rateLimit" ? (details.retryAfterSeconds ?? null) : null;
    this.httpStatus = details.httpStatus ?? null;
  }
}

export const isAgentsClientError = (value: unknown): value is AgentsClientError => value instanceof AgentsClientError;
