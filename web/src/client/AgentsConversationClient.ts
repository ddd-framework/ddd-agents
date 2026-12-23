import type { AccountRealtimeRead } from "../ui/account-realtime";
import type { ClientToolAnswer } from "../ui/client-tools";
import type {
  AgentsConversation,
  ConversationAdminDriveOverrides,
  ChangedConversationMessages,
  ChangedMessagesRequest,
  ConversationActivity,
  ConversationAttachmentReference,
  ConversationBackgroundJobStop,
  ConversationChangeSignal,
  ConversationListQueryOptions,
  ConversationsListPage,
  ConversationMessageSearchHit,
  ConversationMessageSentPayload,
  ConversationMessagesPage,
  ConversationRunStateRead,
  ConversationSearchGroup,
  ConversationSearchOptions,
  ConversationSignal,
  ConversationStepConfirmation,
  ConversationConnectionStatus,
  ConversationSubscriptionEndReason,
  PostedMessage,
  BoundConversationSubject,
  ConversationsOfSubject,
  ConversationSubject,
  PurposeStartRequest,
  SelectableModel,
  ConversationModelChange,
  AgentSpacesQuery,
  ConversationAgentSpaceMove,
  ConversationWorkingContextChange,
  ConversationApplicationAgentSpaceMove,
  ConversationAgentSpaceMovePreview,
  AgentSpaceMoveTarget,
  ListedAgentSpacesPage,
  StartedConversation,
  StartedPurposeConversation,
} from "../contract/conversation";
import type {
  ConversationContextComposition,
  ConversationFileChangeDiff,
  ConversationTurnStop,
  ConversationTurnTraces,
  ConversationTurnTracesOptions,
} from "../contract/conversation-trace";
import type { ConversationFileSearch } from "../contract/conversation-file-search";

/**
 * The conversation client port (one function per row of the table, derived from the chat
 * controller's requests). The package calls only this; an app binds it over its own request layer; the package
 * ships an in-memory binding for specs, stories and the reference app (`client/testing/`).
 *
 * Rules every binding keeps:
 * - ids are numbers; the agent space key is passed where the endpoint needs it;
 * - every function rejects with `AgentsClientError` (`contract/conversation.ts`), never with a transport error;
 * - a send returns once the server stored it — the agent's reply arrives through `subscribeToConversationChanges`;
 * - the package adds the optimistic owner message before it calls a send and pairs request and answer itself;
 * - a purposed start is not part of the port (it stays an app call).
 */
export interface AgentsConversationClient {
  /** The conversation without messages: title, run state, the owed-turn mark, purpose, initiator. */
  getConversationMetadata: (conversationId: number) => Promise<AgentsConversation>;

  /**
   * The server's lean run-state read: run state, owed turn, newest message id, title and summary. Optional: the
   * polling default of the live updates (`withPollingChangeSubscription`) reads it instead of `getConversationMetadata`
   * when the binding has it.
   */
  getConversationRunState?: (conversationId: number) => Promise<ConversationRunStateRead>;

  /**
   * The answer of the UI client to a client tool request of `Agent.UI` (delivered with the run-state read). Optional:
   * a binding without it runs no UI tools.
   */
  answerClientToolRequest?: (conversationId: number, requestId: number, answer: ClientToolAnswer) => Promise<void>;

  /**
   * The account-level realtime read of the signed-in account: the open realtime messages addressed to the account
   * (not to a conversation; for every client of the account or this one) and the listener credential without a
   * conversation. Optional: `createAccountRealtimePoll` (`/ui`) polls it for a client that shows no conversation.
   * The read states a client id, by which the server knows a client that only polls: `clientId` when the caller
   * hands one in (the `clientId` option of the poll), else the binding's own (the HTTP binding: its `uiClient`'s,
   * else one it creates once and keeps while it lives).
   */
  getAccountRealtimeMessages?: (clientId?: string) => Promise<AccountRealtimeRead>;

  /** The newest page, each message with its delegated children's `{ id, runState }`. */
  getNewestMessagesPage: (conversationId: number, pageSize: number) => Promise<ConversationMessagesPage>;

  /** The page before `beforeIndex` (scroll-up). */
  getOlderMessagesPage: (conversationId: number, beforeIndex: number, pageSize: number) => Promise<ConversationMessagesPage>;

  /** New rows and rows that can still change (a live update); the package computes the request and keeps `hasMoreOlder`. */
  getChangedMessages: (conversationId: number, request: ChangedMessagesRequest) => Promise<ChangedConversationMessages>;

  /**
   * Start a conversation with its first message. `text` may be empty only together with `startSignalText` (the agent
   * speaks first); `entryPointKey` reopens the recent conversation of that entry point instead of starting an
   * identical one; `model` is a name from `getSelectableModels`; `subject` binds the NEW conversation to a record
   * (the agent then reads what the record is in every call; a reopened conversation keeps its own subject).
   * `adminDriveOverrides` are the admin settings of the side pane (`ConversationAdminDriveOverrides`); the server
   * honours them only for an operating admin. A binding that cannot send them leaves them out.
   */
  startConversation: (request: {
    agentSpaceKey: number;
    text: string;
    startSignalText?: string;
    entryPointKey?: string;
    model?: string;
    attachments?: ConversationAttachmentReference[];
    subject?: ConversationSubject;
    adminDriveOverrides?: ConversationAdminDriveOverrides;
    /**
     * The WORKING CONTEXT of a new conversation of the owner's personal space: the id of the application's space the
     * owner is looking at (`workingContextAgentSpaceId` of the start; the server checks the owner's access and answers
     * 403 / 400 / 409 like the working-context route). A binding that cannot send it leaves it out.
     */
    workingContextAgentSpaceId?: number;
  }) => Promise<StartedConversation>;

  /**
   * The user's root conversations about one record, newest first (`GET …/listConversationsOfSubject`): the free ones
   * started about it and the purposed ones started for it, of every agent space. Optional: a binding without it
   * offers no list per record.
   */
  listConversationsOfSubject?: (subject: ConversationSubject, options?: ConversationListQueryOptions) => Promise<ConversationsOfSubject>;

  /**
   * The record one conversation is bound to (`GET …/{conversationId}/subject`), or null for a conversation without
   * one. Optional like {@link listConversationsOfSubject}.
   */
  getConversationSubject?: (conversationId: number) => Promise<BoundConversationSubject | null>;

  /**
   * The records the conversations of a page of {@link listConversations} are bound to
   * (`GET …/listSubjectsOfConversations`, the same space and paging): one entry per bound conversation
   * (`conversationId`). Optional like {@link listConversationsOfSubject}.
   */
  listSubjectsOfConversations?: (agentSpaceKey: number, options?: ConversationListQueryOptions) => Promise<BoundConversationSubject[]>;

  /**
   * Start a purposed conversation (`POST …/startPurpose`), or reopen its open one; the chat then opens the answered
   * conversation by its id. Optional: a binding without it offers no purposed start.
   */
  startPurpose?: (request: PurposeStartRequest) => Promise<StartedPurposeConversation>;

  /**
   * Post the owner's message. Allowed while a turn runs: the server answers it in the next turn. `adminDriveOverrides`
   * as with {@link startConversation}.
   */
  postMessage: (
    conversationId: number,
    message: {
      text: string;
      model?: string;
      attachments?: ConversationAttachmentReference[];
      adminDriveOverrides?: ConversationAdminDriveOverrides;
    },
  ) => Promise<PostedMessage>;

  /** Inject a model-visible, owner-invisible signal (a widget click) and let the agent take a turn on it. */
  injectSignal: (conversationId: number, signal: ConversationSignal) => Promise<void>;

  /** Re-drive the failed run on the stored, still unanswered owner message. */
  retryConversation: (conversationId: number) => Promise<void>;

  /** Set the title by hand; returns the conversation with the stored title. */
  renameConversation: (conversationId: number, title: string) => Promise<AgentsConversation>;

  deleteConversation: (conversationId: number) => Promise<void>;

  /**
   * The root conversations of an agent space (`agentSpaceKey` > 0; otherwise of every space), newest first; with
   * `agentSpaceKind` only those of that history kind.
   */
  listConversations: (agentSpaceKey: number, options?: ConversationListQueryOptions) => Promise<AgentsConversation[]>;

  /**
   * {@link listConversations} with the totals of the read: `totalCount` of the filter before top/skip and, on request,
   * the counts per space and of the history chips (`includeCountsByAgentSpace`, `includeCountsByAgentSpaceKind`).
   * Optional: a binding without it offers no totals.
   */
  listConversationsPage?: (agentSpaceKey: number, options?: ConversationListQueryOptions) => Promise<ConversationsListPage>;

  /**
   * Search across the account's conversations, grouped by conversation; `agentSpaceKey` / `agentSpaceKind` keep it to
   * the conversations of the history filter.
   */
  searchConversations: (text: string, options?: ConversationSearchOptions) => Promise<ConversationSearchGroup[]>;

  /** Search inside one conversation. */
  searchConversationMessages: (
    conversationId: number,
    text: string,
    options?: ConversationSearchOptions,
  ) => Promise<ConversationMessageSearchHit[]>;

  /** What the agent does in the current turn; `turnMessageId` pins the narrated turn once known. */
  getConversationActivity: (conversationId: number, turnMessageId?: number | null) => Promise<ConversationActivity>;

  /** The models the owner may pick. Optional: without it the chat shows no model picker. */
  getSelectableModels?: () => Promise<SelectableModel[]>;

  /**
   * Sets the model the next turns of an existing conversation run on (`POST …/{id}/model` of
   * `AgentConversationModelChangeTrait`); `modelName` is a name from `getSelectableModels`. Optional: without it the
   * model picker changes only the model of a new conversation.
   */
  changeConversationModel?: (conversationId: number, modelName: string) => Promise<ConversationModelChange>;

  /**
   * The anchored spaces the caller may choose (`GET …/agentSpaces` of `AgentConversationAgentSpacesTrait`), grouped,
   * with the default key and whether the feature is available. Optional: without it the chat shows no space list.
   */
  listAgentSpaces?: (query?: AgentSpacesQuery) => Promise<ListedAgentSpacesPage>;

  /**
   * Switches the caller's own conversation into another of its spaces (`POST …/{id}/moveToAgentSpace`); the server
   * drives one turn with the switch's note. A move from a personal into a shared space needs `confirmSharing`.
   * Rejects with the server's reason (400), 409 while work of the conversation runs. Optional.
   */
  moveConversationToAgentSpace?: (
    conversationId: number,
    agentSpaceKey: string,
    options?: { confirmSharing?: boolean },
  ) => Promise<ConversationAgentSpaceMove>;

  /**
   * Moves the caller's own conversation of its personal space or of a shared space into one of the application's own
   * spaces (`POST …/{id}/moveToApplicationAgentSpace`); needs `confirmSharing` (everyone of that space reads it then).
   * Rejects with the server's reason (400), 403 `feature_not_available`, 409 while work runs. Optional.
   */
  moveConversationToApplicationAgentSpace?: (
    conversationId: number,
    agentSpaceId: number,
    options?: { confirmSharing?: boolean },
  ) => Promise<ConversationApplicationAgentSpaceMove>;

  /**
   * What a move of the caller's own conversation into `target` would leave behind (`GET …/{id}/moveToAgentSpacePreview`):
   * whether it is possible, whether it needs `confirmSharing`, files staying behind, connections the target does not
   * reach, the source space's memories. Read-only. Optional.
   */
  previewConversationAgentSpaceMove?: (conversationId: number, target: AgentSpaceMoveTarget) => Promise<ConversationAgentSpaceMovePreview>;

  /**
   * Sets (a space id) or clears (null) the working context of the caller's own conversation of its personal space
   * (`POST …/{id}/workingContext` of `AgentConversationAgentSpacesTrait`): the application's space its tools default
   * to. The conversation never moves. Rejects with the server's reason (400, 403, 409). Optional.
   */
  changeConversationWorkingContext?: (conversationId: number, workingContextAgentSpaceId: number | null) => Promise<ConversationWorkingContextChange>;

  /**
   * The text the server stores for a message with attachments — the package shows the optimistic owner message with
   * it, so the bubble does not change when the stored message arrives. Optional: without it the text stays as typed
   * (a binding that sends attachments in a field of their own).
   */
  composeSentMessageText?: (text: string, attachments: ConversationAttachmentReference[] | undefined) => string;

  /** The reconstructed request of a model call (the admin details panel). Optional. */
  getMessageSentPayload?: (conversationId: number, messageId: number) => Promise<ConversationMessageSentPayload>;

  /**
   * Stops the turn that runs in the conversation (`POST …/{id}/stop`): the server ends it after the step in flight,
   * the conversation stays open for the owner's next message, and the run status turns idle through the live updates.
   * The answer says whether a turn was stopped (false: none ran). Optional: without it the chat offers no stop.
   */
  stopTurn?: (conversationId: number) => Promise<ConversationTurnStop>;

  /**
   * Stops one background job of the conversation (`POST …/{id}/backgroundJobs/{backgroundJobId}/stop`): the job ends
   * CANCELLED and the agent reads "stopped by the owner" in its next turn (the stop does not wake it). The answer says
   * whether this call stopped it (false: it had ended before). Optional: without it the job lines offer no Stop; the
   * turn's Stop stays the stop of everything.
   */
  stopBackgroundJob?: (conversationId: number, backgroundJobId: number) => Promise<ConversationBackgroundJobStop>;

  /**
   * One stored step that waits for the owner's click (`GET …/{id}/stepConfirmations/{stepConfirmationId}`,
   * `AgentConversationStepConfirmationsTrait`): what the `OwnerStepConfirmation` widget shows. Optional, like the two
   * below: a binding without it (the host does not mount the trait) shows the widget as a line that the step cannot be
   * confirmed here.
   */
  getStepConfirmation?: (conversationId: number, stepConfirmationId: number) => Promise<ConversationStepConfirmation>;

  /**
   * Runs the stored step once (`POST …/stepConfirmations/{stepConfirmationId}/execute` with the hash of the
   * step as read and shown). The server refuses a changed step (HTTP 400) and one that is no longer open (403); the outcome reaches
   * the conversation as a signal by itself — the widget sends no chat message. Answers the step as stored after the
   * call. Without it (or without `discardStepConfirmation`) the widget shows the step and offers no buttons.
   * `bundleHash` is the hash of the bundle's list as read (`ConversationStepConfirmation.bundleHash`): the click runs
   * every step of that list, and the server refuses a list that changed since the read (HTTP 409) — and a bundle of
   * several steps clicked without it. A binding written before bundles ignores the argument.
   */
  executeStepConfirmation?: (
    conversationId: number,
    stepConfirmationId: number,
    contentHash: string,
    bundleHash?: string | null,
  ) => Promise<ConversationStepConfirmation>;

  /**
   * Discards the stored step: it never runs (`POST …/stepConfirmations/{stepConfirmationId}/discard`). The head of a
   * bundle discards every step of it.
   */
  discardStepConfirmation?: (conversationId: number, stepConfirmationId: number) => Promise<ConversationStepConfirmation>;

  /**
   * The live state of agent connections a `ConnectionStatus` widget names (`GET …/{id}/connections?connectionIds=…`,
   * `AgentConversationConnectionsTrait`), as the viewer reaches them in the conversation's space: status, levels per
   * capability, the default flag, the last error, whether the viewer may manage them. A connection the viewer does not
   * reach is left out. Optional: without it the widget shows only that the state cannot be read here.
   */
  getConversationConnections?: (conversationId: number, connectionIds: readonly number[]) => Promise<ConversationConnectionStatus[]>;

  /**
   * The stored search of a `findFiles` call as the viewer may see it (`GET …/{id}/fileSearches/{toolCallId}`,
   * `AgentConversationReadsTrait`): the hits the viewer may open, the others counted, the places searched and left out,
   * when it ran. What the `FileSearchResults` widget draws. Optional: without it the widget says the hits cannot be
   * read here.
   */
  getConversationFileSearch?: (conversationId: number, toolCallId: string) => Promise<ConversationFileSearch>;

  /**
   * Runs the search of a `findFiles` call again under the viewer (`POST …/{id}/fileSearches/{toolCallId}/searchAgain`):
   * the widget's "Search again", no new message, nothing stored. Optional: without it the widget offers no "Search again".
   */
  searchConversationFilesAgain?: (conversationId: number, toolCallId: string) => Promise<ConversationFileSearch>;

  /**
   * The next page of ONE place of a `findFiles` call's search under the viewer
   * (`POST …/{id}/fileSearches/{toolCallId}/moreOfPlace` with the continuation of that place's set): the widget's
   * "More" of a set. The answer holds that place's set only; another set never changes. Optional: without it a set
   * offers no "More".
   */
  findMoreConversationFileSearchHitsOfPlace?: (conversationId: number, toolCallId: string, continuation: string) => Promise<ConversationFileSearch>;

  /**
   * What the agent did, turn by turn (`GET …/{id}/trace`): the newest turns without options, a window of turns, or the
   * turns that changed after a message position (the read that follows a running turn). The server decides the level
   * of detail the reader gets. Optional: without it a host shows no step rows.
   */
  getTurnTraces?: (conversationId: number, options?: ConversationTurnTracesOptions) => Promise<ConversationTurnTraces>;

  /**
   * What one model call was sent, by segment (`GET …/{id}/messages/{messageId}/contextComposition`; a debug read).
   * Optional.
   */
  getMessageContextComposition?: (conversationId: number, messageId: number) => Promise<ConversationContextComposition>;

  /** The whole stored diff of one file change (`GET …/fileChanges/{fileChangeId}/diff`). Optional. */
  getFileChangeDiff?: (fileChangeId: number) => Promise<ConversationFileChangeDiff>;

  /**
   * Live updates: `onSignal` receives the conversation's signal as data, the first one right after the
   * subscription is up; `onEnded` reports that the conversation is gone or no longer accessible (`gone`, `forbidden`) —
   * the binding stops its own reads for it then (run-state checks), the package clears the status; a push transport may
   * keep delivering until the unsubscribe. Returns the unsubscribe. The rules on top (throttle, terminal re-read,
   * convergence on `lastMessageId`) are the package's; transport health (connection watchdog, token cache) is the
   * binding's.
   *
   * Optional: a binding without a push transport leaves it out, and `withPollingChangeSubscription`
   * (`client/polling/`) fills it with the polling default over `getConversationMetadata`; the default `AgentChat` does
   * that by itself. `AgentChatController` and `useAgentsConversationRunStatus` follow nothing for a client without it.
   */
  subscribeToConversationChanges?: (
    conversationId: number,
    onSignal: (signal: ConversationChangeSignal) => void,
    onEnded: (reason: ConversationSubscriptionEndReason) => void,
  ) => () => void;
}

/** The port functions by name — the `operation` that `extraRequestParameters` receives. */
export type AgentsConversationOperation = Exclude<keyof AgentsConversationClient, "subscribeToConversationChanges">;

/** Extra query parameters a binding stamps onto a request: an app's own routing tags, admin overrides. */
export type AgentsExtraRequestParameters = Record<string, string | number | boolean | undefined>;

/** Options every binding that issues HTTP requests takes. */
export interface AgentsConversationClientBindingOptions {
  /**
   * App-only request parameters per operation, merged over the binding's own (the host application's own
   * overrides and its chat partition tag). Read on every request, so it may read
   * state that changes at runtime. The package never names these parameters.
   */
  extraRequestParameters?: (operation: AgentsConversationOperation) => AgentsExtraRequestParameters;
}
