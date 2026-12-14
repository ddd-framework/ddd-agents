import type { AgentsConversationClient, AgentsConversationOperation } from "../AgentsConversationClient";
import {
  AgentsClientError,
  type AgentsConversation,
  type AgentsConversationMessage,
  type ChangedConversationMessages,
  type ChangedMessagesRequest,
  type ConversationActivity,
  type ConversationAttachmentReference,
  type ConversationBackgroundJobStop,
  type ConversationStepConfirmation,
  type ConversationConnectionStatus,
  type ConversationChangeSignal,
  type ConversationListQueryOptions,
  type ConversationsListPage,
  type ConversationHistoryKind,
  type ConversationAgentSpaceCount,
  type ConversationMessageSearchHit,
  type ConversationMessageSentPayload,
  type ConversationMessagesPage,
  type ConversationRunStatus,
  CONVERSATION_RUN_STATES_THAT_END_THE_CONVERSATION,
  type ConversationSearchGroup,
  type ConversationSearchOptions,
  type ConversationSignal,
  type ConversationSubscriptionEndReason,
  type PostedMessage,
  readConversationRunStatusOfRunState,
  type SelectableModel,
  type ConversationModelChange,
  type AgentSpacesQuery,
  type ConversationAgentSpaceMove,
  type ListedAgentSpacesPage,
  type StartedConversation,
} from "../../contract/conversation";
import { composeAttachmentMessageText } from "../compose-attachment-message-text";
import type { ConversationFileSearch } from "../../contract/conversation-file-search";

/** One recorded conversation handed to the in-memory client: plain data, as a fixture file holds it. */
export interface RecordedConversation {
  conversation: AgentsConversation;
  messages: AgentsConversationMessage[];
  /** What `getConversationActivity` answers for this conversation; an empty, finished turn when omitted. */
  activity?: ConversationActivity;
  /** The stored steps that wait for the owner's click (`getStepConfirmation`, `executeStepConfirmation`, `discardStepConfirmation`). */
  stepConfirmations?: ConversationStepConfirmation[];
  /** The connections the viewer reaches in this conversation (`getConversationConnections`), as the live read answers them. */
  connections?: ConversationConnectionStatus[];
  /**
   * The stored searches of `findFiles` calls by tool call id (`getConversationFileSearch`); the next page of a place
   * under `<toolCallId>#more:<continuation>` (`findMoreConversationFileSearchHitsOfPlace`); a second entry under
   * `<toolCallId>#again` is what `searchConversationFilesAgain` answers (else the stored one again).
   */
  fileSearches?: Record<string, ConversationFileSearch>;
}

export interface InMemoryAgentsConversationClientData {
  conversations: RecordedConversation[];
  /**
   * The assistant's answers to a post, an injected signal, a start or a retry, used in order; the last one repeats.
   * Default: one answer, "Done.".
   */
  scriptedAssistantAnswers?: string[];
  /** What `getSelectableModels` answers; the client has no `getSelectableModels` when omitted. */
  selectableModels?: SelectableModel[];
  /**
   * The client offers `changeConversationModel` (needs `selectableModels`): a name off the list is refused, a pick is
   * stored as the conversation's `modelName`. Default false.
   */
  changesConversationModel?: boolean;
  /**
   * The spaces `listAgentSpaces` answers (searched by label, paged by top/skip); the client offers `listAgentSpaces`
   * and `moveConversationToAgentSpace` only when given. A move to a key off the list, or into a shared space without
   * `confirmSharing` from a personal one, is refused like the server does.
   */
  agentSpaces?: ListedAgentSpacesPage;
  /** The page size of `getChangedMessages` when the request names none. Default 50. */
  defaultPageSize?: number;
  /** What `getMessageSentPayload` answers, by message id; the client has no `getMessageSentPayload` when omitted. */
  sentPayloadsByMessageId?: Record<number, ConversationMessageSentPayload>;
  /**
   * The assistant answers this many milliseconds after the send, like a server's turn: the run state is RUNNING
   * meanwhile, then the answer is stored and the run state goes back to IDLE — no `emit()` involved, so a poller sees it.
   * Default 0: the answer is stored together with the send.
   */
  assistantAnswerDelayMs?: number;
  /**
   * The client has no `subscribeToConversationChanges` — a backend without push. The chat then follows the
   * conversation through the polling default (`withPollingChangeSubscription`). Default false.
   */
  withoutChangeSubscription?: boolean;
}

/** A subscriber of one conversation's live updates. */
interface ConversationChangeSubscriber {
  onChange: (signal: ConversationChangeSignal) => void;
  onEnded: (reason: ConversationSubscriptionEndReason) => void;
}

/** The live-update state of one conversation. */
interface ConversationSignalState {
  changeCounter: number;
  summaryUpdatedAt: number | null;
}

const DEFAULT_SCRIPTED_ASSISTANT_ANSWER = "Done.";
const DEFAULT_PAGE_SIZE = 50;

/** A deep copy, so a caller can never change the client's records through a returned object. */
const copyOf = <T>(value: T): T => JSON.parse(JSON.stringify(value)) as T;

const sortByIndexAscending = (messages: AgentsConversationMessage[]): AgentsConversationMessage[] =>
  [...messages].sort((first, second) => (first.indexInConversation ?? 0) - (second.indexInConversation ?? 0));

const textContains = (text: string | null | undefined, searchText: string): boolean =>
  (text ?? "").toLowerCase().includes(searchText.trim().toLowerCase());

/** The message text a send stores: the typed text plus one reference line per attachment (as the host application's chat sends it). */
const buildStoredMessageText = composeAttachmentMessageText;

/**
 * The conversation client over recorded conversations, for specs, stories and the reference app
 * (`./testing`). Behaves like the server where the chat can see it: a post stores the owner's message and, at once,
 * the next scripted assistant answer — but live updates are driven by hand: `emit()` sends the conversation's next
 * signal to its subscribers (counter advanced, newest message id, the run status), `end()` ends the subscriptions.
 * With `assistantAnswerDelayMs` the answer is stored later, as a server turn would (RUNNING meanwhile); with
 * `withoutChangeSubscription` the client has no subscription at all and the chat polls it.
 */
export class InMemoryAgentsConversationClient implements AgentsConversationClient {
  protected readonly recordsByConversationId = new Map<number, RecordedConversation>();
  protected readonly subscribersByConversationId = new Map<number, Set<ConversationChangeSubscriber>>();
  protected readonly signalStateByConversationId = new Map<number, ConversationSignalState>();
  protected readonly scriptedAssistantAnswers: string[];
  protected readonly defaultPageSize: number;
  protected readonly selectableModels: SelectableModel[] | undefined;
  protected readonly sentPayloadsByMessageId: Record<number, ConversationMessageSentPayload> | undefined;
  protected readonly assistantAnswerDelayMs: number;
  protected readonly requestCountsByOperation = new Map<AgentsConversationOperation, number>();
  protected scriptedAssistantAnswersUsed = 0;
  protected nextMessageId: number;
  protected nextConversationId: number;

  /** Present only when the data names selectable models (the port function is optional). */
  readonly getSelectableModels?: () => Promise<SelectableModel[]>;
  /** Present only when the data asks for it (`changesConversationModel`). */
  readonly changeConversationModel?: (conversationId: number, modelName: string) => Promise<ConversationModelChange>;
  /** Present only when the data names spaces (`agentSpaces`). */
  readonly listAgentSpaces?: (query?: AgentSpacesQuery) => Promise<ListedAgentSpacesPage>;
  /** Present only when the data names spaces (`agentSpaces`). */
  readonly moveConversationToAgentSpace?: (
    conversationId: number,
    agentSpaceKey: string,
    options?: { confirmSharing?: boolean },
  ) => Promise<ConversationAgentSpaceMove>;
  protected readonly agentSpacesPage: ListedAgentSpacesPage | undefined;
  protected readonly agentSpaceKeysByConversationId = new Map<number, string>();
  /** Present only when the data names sent payloads (the port function is optional). */
  readonly getMessageSentPayload?: (conversationId: number, messageId: number) => Promise<ConversationMessageSentPayload>;
  /** Present unless the data asks for a client without push (`withoutChangeSubscription`). */
  readonly subscribeToConversationChanges?: (
    conversationId: number,
    onChange: (signal: ConversationChangeSignal) => void,
    onEnded: (reason: ConversationSubscriptionEndReason) => void,
  ) => () => void;

  constructor(data: InMemoryAgentsConversationClientData) {
    for (const recordedConversation of copyOf(data.conversations)) {
      this.recordsByConversationId.set(recordedConversation.conversation.id, recordedConversation);
    }
    const scriptedAssistantAnswers = data.scriptedAssistantAnswers ?? [];
    this.scriptedAssistantAnswers =
      scriptedAssistantAnswers.length > 0 ? [...scriptedAssistantAnswers] : [DEFAULT_SCRIPTED_ASSISTANT_ANSWER];
    this.defaultPageSize = data.defaultPageSize ?? DEFAULT_PAGE_SIZE;
    this.selectableModels = data.selectableModels ? copyOf(data.selectableModels) : undefined;
    if (this.selectableModels) {
      this.getSelectableModels = this.readSelectableModels;
      if (data.changesConversationModel) this.changeConversationModel = this.writeConversationModel;
    }
    this.agentSpacesPage = data.agentSpaces ? copyOf(data.agentSpaces) : undefined;
    if (this.agentSpacesPage) {
      this.listAgentSpaces = this.readAgentSpaces;
      this.moveConversationToAgentSpace = this.writeConversationAgentSpace;
    }
    this.sentPayloadsByMessageId = data.sentPayloadsByMessageId ? copyOf(data.sentPayloadsByMessageId) : undefined;
    if (this.sentPayloadsByMessageId) {
      this.getMessageSentPayload = this.readMessageSentPayload;
    }
    this.assistantAnswerDelayMs = data.assistantAnswerDelayMs ?? 0;
    if (!data.withoutChangeSubscription) {
      this.subscribeToConversationChanges = this.subscribeToRecordedConversationChanges;
    }
    const allMessageIds = data.conversations.flatMap((recorded) => recorded.messages.map((message) => message.id));
    const allConversationIds = data.conversations.map((recorded) => recorded.conversation.id);
    this.nextMessageId = Math.max(0, ...allMessageIds) + 1;
    this.nextConversationId = Math.max(0, ...allConversationIds) + 1;
  }

  // ── Port ──────────────────────────────────────────────────────────────────────────────────────────────────────

  listConversations = async (agentSpaceKey: number, options: ConversationListQueryOptions = {}): Promise<AgentsConversation[]> => {
    this.countRequest("listConversations");
    return this.readConversationsPage(agentSpaceKey, options).conversations;
  };

  /** {@link listConversations} with the totals, counted like the server: before top/skip, the unsummarized included. */
  listConversationsPage = async (agentSpaceKey: number, options: ConversationListQueryOptions = {}): Promise<ConversationsListPage> => {
    this.countRequest("listConversations");
    return this.readConversationsPage(agentSpaceKey, options);
  };

  protected readConversationsPage(agentSpaceKey: number, options: ConversationListQueryOptions): ConversationsListPage {
    const { includeUnsummarized = false, paging = {}, agentSpaceKind } = options;
    const { top, skip = 0 } = paging;
    const allConversations = [...this.recordsByConversationId.values()].map((recorded) => recorded.conversation);
    // The space key narrows the list only when one is given (> 0), with or without a kind (as the HTTP binding).
    const conversationsOfSpaceFilter = allConversations.filter((conversation) => agentSpaceKey <= 0 || conversation.agentSpaceKey === agentSpaceKey);
    const matchingConversations = conversationsOfSpaceFilter
      .filter((conversation) => agentSpaceKind === undefined || this.isConversationOfHistoryKind(conversation, agentSpaceKind))
      .sort((first, second) => second.id - first.id);
    const end = top === undefined ? undefined : skip + top;
    const pageConversations = matchingConversations
      .slice(skip, end)
      .filter((conversation) => includeUnsummarized || conversation.title !== null);
    const countedConversations = allConversations.filter((conversation) => agentSpaceKey <= 0 || conversation.agentSpaceKey === agentSpaceKey);
    return copyOf({
      conversations: pageConversations,
      totalCount: matchingConversations.length,
      countsByAgentSpace: options.includeCountsByAgentSpace ? this.countConversationsByAgentSpace(countedConversations) : null,
      countsByAgentSpaceKind: options.includeCountsByAgentSpaceKind
        ? {
            shared: countedConversations.filter((conversation) => this.isConversationOfHistoryKind(conversation, "SHARED")).length,
            personal: countedConversations.filter((conversation) => this.isConversationOfHistoryKind(conversation, "PERSONAL")).length,
            all: countedConversations.filter((conversation) => this.isConversationOfHistoryKind(conversation, "ALL")).length,
          }
        : null,
    });
  }

  /**
   * The history kind of a recorded conversation, from the spaces of the data (`agentSpaces`; the viewer owns every
   * recorded conversation): SHARED a shared space, PERSONAL the personal space or none. Without spaces in the data (or
   * with `isAvailable` false) no kind matches, as the server without anchored spaces.
   */
  protected isConversationOfHistoryKind(conversation: AgentsConversation, historyKind: ConversationHistoryKind): boolean {
    if (this.agentSpacesPage?.isAvailable !== true) return false;
    const listedAgentSpace = this.agentSpacesPage.agentSpaces.find(
      (agentSpace) => agentSpace.agentSpaceId !== null && agentSpace.agentSpaceId === conversation.agentSpaceKey,
    );
    const isShared = listedAgentSpace?.kind === "SHARED";
    const isPersonal = conversation.agentSpaceKey === null || conversation.agentSpaceKey <= 0 || listedAgentSpace?.kind === "PERSONAL";
    if (historyKind === "SHARED") return isShared;
    if (historyKind === "PERSONAL") return isPersonal;
    return isShared || isPersonal;
  }

  protected countConversationsByAgentSpace(conversations: AgentsConversation[]): ConversationAgentSpaceCount[] {
    const countsByAgentSpaceId = new Map<number | null, number>();
    for (const conversation of conversations) {
      const agentSpaceId = conversation.agentSpaceKey !== null && conversation.agentSpaceKey > 0 ? conversation.agentSpaceKey : null;
      countsByAgentSpaceId.set(agentSpaceId, (countsByAgentSpaceId.get(agentSpaceId) ?? 0) + 1);
    }
    return [...countsByAgentSpaceId.entries()].map(([agentSpaceId, count]) => {
      const listedAgentSpace = this.agentSpacesPage?.agentSpaces.find((agentSpace) => agentSpaceId !== null && agentSpace.agentSpaceId === agentSpaceId);
      return { agentSpaceId, agentSpaceKey: listedAgentSpace?.agentSpaceKey ?? null, kind: listedAgentSpace?.kind ?? null, count };
    });
  }

  /** Account-wide, like the server: every recorded conversation is searched (of the space and history kind when given). */
  searchConversations = async (text: string, options: ConversationSearchOptions = {}): Promise<ConversationSearchGroup[]> => {
    this.countRequest("searchConversations");
    const searchGroups: ConversationSearchGroup[] = [];
    for (const recorded of this.recordsByConversationId.values()) {
      const { agentSpaceKey, agentSpaceKind } = options;
      if (agentSpaceKey !== undefined && agentSpaceKey > 0 && recorded.conversation.agentSpaceKey !== agentSpaceKey) continue;
      if (agentSpaceKind !== undefined && !this.isConversationOfHistoryKind(recorded.conversation, agentSpaceKind)) continue;
      const hits = this.findMessageSearchHits(recorded, text);
      if (hits.length === 0) continue;
      searchGroups.push({
        conversationId: recorded.conversation.id,
        title: recorded.conversation.title,
        summary: null,
        created: recorded.messages[0]?.createdDate ?? null,
        updated: recorded.messages[recorded.messages.length - 1]?.createdDate ?? null,
        relevance: 1,
        hits,
      });
    }
    return copyOf(searchGroups.slice(0, options.limit));
  };

  /** The stored conversation with `lastMessageId` (the newest stored message), as a backend without push answers it. */
  getConversationMetadata = async (conversationId: number): Promise<AgentsConversation> => {
    this.countRequest("getConversationMetadata");
    const recorded = this.readRecord(conversationId);
    return copyOf({ ...recorded.conversation, lastMessageId: sortByIndexAscending(recorded.messages).pop()?.id ?? null });
  };

  getNewestMessagesPage = async (conversationId: number, pageSize: number): Promise<ConversationMessagesPage> => {
    this.countRequest("getNewestMessagesPage");
    const newestFirst = this.readMessagesNewestFirst(conversationId);
    return copyOf({ messages: newestFirst.slice(0, pageSize), hasMoreOlder: newestFirst.length > pageSize });
  };

  getOlderMessagesPage = async (
    conversationId: number,
    beforeIndex: number,
    pageSize: number,
  ): Promise<ConversationMessagesPage> => {
    this.countRequest("getOlderMessagesPage");
    const olderMessages = this.readMessagesNewestFirst(conversationId).filter(
      (message) => (message.indexInConversation ?? Number.MAX_SAFE_INTEGER) < beforeIndex,
    );
    return copyOf({ messages: olderMessages.slice(0, pageSize), hasMoreOlder: olderMessages.length > pageSize });
  };

  getChangedMessages = async (
    conversationId: number,
    request: ChangedMessagesRequest,
  ): Promise<ChangedConversationMessages> => {
    this.countRequest("getChangedMessages");
    const changedMessages = this.readMessagesNewestFirst(conversationId).filter(
      (message) => message.id > request.highestKnownId || (message.indexInConversation ?? -1) >= request.fromIndex,
    );
    return copyOf({ messages: changedMessages.slice(0, request.pageSize ?? this.defaultPageSize) });
  };

  searchConversationMessages = async (
    conversationId: number,
    text: string,
    options: ConversationSearchOptions = {},
  ): Promise<ConversationMessageSearchHit[]> => {
    this.countRequest("searchConversationMessages");
    return copyOf(this.findMessageSearchHits(this.readRecord(conversationId), text).slice(0, options.limit));
  };

  getConversationActivity = async (conversationId: number): Promise<ConversationActivity> => {
    this.countRequest("getConversationActivity");
    const activity = this.readRecord(conversationId).activity;
    // a recorded fixture written before the field names no background job: it has none
    return copyOf(
      activity ? { ...activity, runningBackgroundJobs: activity.runningBackgroundJobs ?? [] } : { turnMessageId: null, turnRunning: false, elements: [], runningBackgroundJobs: [] },
    );
  };

  /**
   * Stops a running job of the recorded activity like the server: it ends CANCELLED and leaves the running jobs (its
   * end is reported). A job that is not RUNNING answers `isStopped` false with its state; an unknown one is `notFound`.
   */
  stopBackgroundJob = async (conversationId: number, backgroundJobId: number): Promise<ConversationBackgroundJobStop> => {
    this.countRequest("stopBackgroundJob");
    const recorded = this.readRecord(conversationId);
    const runningBackgroundJobs = recorded.activity?.runningBackgroundJobs ?? [];
    const backgroundJob = runningBackgroundJobs.find((runningBackgroundJob) => runningBackgroundJob.id === backgroundJobId);
    if (!backgroundJob || !recorded.activity) {
      throw new AgentsClientError("notFound", { httpStatus: 404, message: `No background job ${backgroundJobId} in conversation ${conversationId}.` });
    }
    if (backgroundJob.state !== "RUNNING") {
      return { isStopped: false, state: backgroundJob.state };
    }
    recorded.activity = {
      ...recorded.activity,
      runningBackgroundJobs: runningBackgroundJobs.filter((runningBackgroundJob) => runningBackgroundJob.id !== backgroundJobId),
    };
    return { isStopped: true, state: "CANCELLED" };
  };

  /** The recorded connections the read names, in the order named; one the record does not hold is left out. */
  getConversationConnections = async (conversationId: number, connectionIds: readonly number[]): Promise<ConversationConnectionStatus[]> => {
    this.countRequest("getConversationConnections");
    const recordedConnections = this.readRecord(conversationId).connections ?? [];
    const namedConnections: ConversationConnectionStatus[] = [];
    for (const connectionId of connectionIds) {
      const recordedConnection = recordedConnections.find((connection) => connection.connectionId === connectionId);
      if (recordedConnection && !namedConnections.includes(recordedConnection)) namedConnections.push(recordedConnection);
    }
    return copyOf(namedConnections);
  };

  /** The recorded search of a `findFiles` call, or `notFound` like the server. */
  getConversationFileSearch = async (conversationId: number, toolCallId: string): Promise<ConversationFileSearch> => {
    this.countRequest("getConversationFileSearch");
    return copyOf(this.readFileSearch(conversationId, toolCallId));
  };

  /** The recorded search again: `<toolCallId>#again` when recorded, else the same search. */
  searchConversationFilesAgain = async (conversationId: number, toolCallId: string): Promise<ConversationFileSearch> => {
    this.countRequest("searchConversationFilesAgain");
    const searchedAgain = this.readRecord(conversationId).fileSearches?.[`${toolCallId}#again`];
    return copyOf(searchedAgain ?? this.readFileSearch(conversationId, toolCallId));
  };

  /** The recorded next page of a place: `<toolCallId>#more:<continuation>`, or `notFound` like the server. */
  findMoreConversationFileSearchHitsOfPlace = async (conversationId: number, toolCallId: string, continuation: string): Promise<ConversationFileSearch> => {
    this.countRequest("findMoreConversationFileSearchHitsOfPlace");
    return copyOf(this.readFileSearch(conversationId, `${toolCallId}#more:${continuation}`));
  };

  protected readFileSearch(conversationId: number, toolCallId: string): ConversationFileSearch {
    const fileSearch = this.readRecord(conversationId).fileSearches?.[toolCallId];
    if (!fileSearch) throw new AgentsClientError("notFound", { message: `No file search of the call ${toolCallId}.` });
    return fileSearch;
  }

  /** A recorded step of the conversation, or `notFound` like the server. */
  protected readStepConfirmation(conversationId: number, stepConfirmationId: number): ConversationStepConfirmation {
    const stepConfirmation = (this.readRecord(conversationId).stepConfirmations ?? []).find((recordedStep) => recordedStep.id === stepConfirmationId);
    if (!stepConfirmation) {
      throw new AgentsClientError("notFound", { httpStatus: 404, message: `No step ${stepConfirmationId} in conversation ${conversationId}.` });
    }
    return stepConfirmation;
  }

  /**
   * The recorded steps of a step's bundle, head first: the head (the step itself, or the head a member names) and every
   * recorded step whose `bundleStepConfirmationId` names it; a step outside a bundle alone.
   */
  protected readBundleStepsOf(conversationId: number, stepConfirmation: ConversationStepConfirmation): ConversationStepConfirmation[] {
    const headId = stepConfirmation.bundleStepConfirmationId ?? stepConfirmation.id;
    const recordedSteps = this.readRecord(conversationId).stepConfirmations ?? [];
    const headStep = recordedSteps.find((recordedStep) => recordedStep.id === headId) ?? stepConfirmation;
    return [headStep, ...recordedSteps.filter((recordedStep) => recordedStep.bundleStepConfirmationId === headId && recordedStep.id !== headId)];
  }

  /** The double's hash of a bundle's list: the ids and content hashes in order (the server hashes the line hashes). */
  static buildBundleHash(bundleSteps: readonly ConversationStepConfirmation[]): string {
    return bundleSteps.map((bundleStep) => `${bundleStep.id}:${bundleStep.contentHash ?? ""}`).join("|");
  }

  /** A recorded step as the routes answer it: with its bundle's steps (nested steps without their own list) and hash. */
  protected answerStepConfirmation(conversationId: number, stepConfirmation: ConversationStepConfirmation): ConversationStepConfirmation {
    const bundleSteps = this.readBundleStepsOf(conversationId, stepConfirmation);
    return copyOf({
      ...stepConfirmation,
      bundleSteps: bundleSteps.map((bundleStep) => ({ ...bundleStep, bundleSteps: [], bundleHash: null })),
      bundleHash: InMemoryAgentsConversationClient.buildBundleHash(bundleSteps),
    });
  }

  /** The bundle hash the last run sent (null: none), for tests. */
  lastExecutedBundleHash: string | null = null;

  getStepConfirmation = async (conversationId: number, stepConfirmationId: number): Promise<ConversationStepConfirmation> => {
    this.countRequest("getStepConfirmation");
    return this.answerStepConfirmation(conversationId, this.readStepConfirmation(conversationId, stepConfirmationId));
  };

  /**
   * Runs a recorded step like the server: refused with HTTP 400 when the hash differs, with 403 when the step is no
   * longer open, with 409 when its bundle has several steps and the bundle hash is missing or no longer the list's; else
   * every open step of the bundle ends EXECUTED with the excerpt "Done.".
   */
  executeStepConfirmation = async (
    conversationId: number,
    stepConfirmationId: number,
    contentHash: string,
    bundleHash?: string | null,
  ): Promise<ConversationStepConfirmation> => {
    this.countRequest("executeStepConfirmation");
    this.lastExecutedBundleHash = bundleHash ?? null;
    const stepConfirmation = this.readStepConfirmation(conversationId, stepConfirmationId);
    if (stepConfirmation.contentHash !== contentHash) {
      throw new AgentsClientError("other", { httpStatus: 400, message: "This step changed meanwhile; only the step shown in the chat can run." });
    }
    if (stepConfirmation.status !== "OPEN") {
      throw new AgentsClientError("forbidden", { httpStatus: 403, message: `This step is no longer open (${stepConfirmation.status ?? "unknown"}).` });
    }
    const bundleSteps = this.readBundleStepsOf(conversationId, stepConfirmation);
    const currentBundleHash = InMemoryAgentsConversationClient.buildBundleHash(bundleSteps);
    if ((bundleSteps.length > 1 && (bundleHash ?? null) === null) || ((bundleHash ?? null) !== null && bundleHash !== currentBundleHash)) {
      throw new AgentsClientError("other", { httpStatus: 409, message: "The list of steps changed meanwhile; review it again." });
    }
    for (const bundleStep of bundleSteps) {
      if (bundleStep.status !== "OPEN") continue;
      bundleStep.status = "EXECUTED";
      bundleStep.resultExcerpt = "Done.";
    }
    return this.answerStepConfirmation(conversationId, stepConfirmation);
  };

  /** Discards a recorded open step like the server (403 when it is no longer open); the head discards its whole bundle. */
  discardStepConfirmation = async (conversationId: number, stepConfirmationId: number): Promise<ConversationStepConfirmation> => {
    this.countRequest("discardStepConfirmation");
    const stepConfirmation = this.readStepConfirmation(conversationId, stepConfirmationId);
    if (stepConfirmation.status !== "OPEN") {
      throw new AgentsClientError("forbidden", { httpStatus: 403, message: "This step was answered meanwhile." });
    }
    for (const bundleStep of this.readBundleStepsOf(conversationId, stepConfirmation)) {
      if (bundleStep.status === "OPEN") bundleStep.status = "DISCARDED";
    }
    return this.answerStepConfirmation(conversationId, stepConfirmation);
  };

  startConversation = async (request: {
    agentSpaceKey: number;
    text: string;
    startSignalText?: string;
    entryPointKey?: string;
    model?: string;
    attachments?: ConversationAttachmentReference[];
  }): Promise<StartedConversation> => {
    this.countRequest("startConversation");
    if (request.text === "" && !request.startSignalText) {
      throw new AgentsClientError("other", { httpStatus: 400, message: "A start needs a message or a signal." });
    }
    const reopenedConversation = request.entryPointKey
      ? [...this.recordsByConversationId.values()].find(
          (recorded) =>
            recorded.conversation.agentSpaceKey === request.agentSpaceKey &&
            recorded.conversation.entryPointKey === request.entryPointKey,
        )
      : undefined;
    if (reopenedConversation) {
      return { conversation: copyOf(reopenedConversation.conversation), messages: [], reopenedExisting: true };
    }
    const recorded: RecordedConversation = {
      conversation: {
        id: this.nextConversationId,
        agentSpaceKey: request.agentSpaceKey,
        runState: "IDLE",
        agentTurnOwedAt: null,
        title: null,
        titleManuallyEdited: false,
        summary: null,
        created: null,
        updated: null,
        purposeName: null,
        initiatorType: null,
        scheduleId: null,
        entryPointKey: request.entryPointKey ?? null,
        progressSteps: [],
      },
      messages: [],
    };
    this.nextConversationId += 1;
    this.recordsByConversationId.set(recorded.conversation.id, recorded);
    if (request.startSignalText) {
      this.appendMessage(recorded, { role: "USER", messageType: "SIGNAL", authorType: "USER", message: request.startSignalText });
    }
    if (request.text !== "") {
      this.appendMessage(recorded, {
        role: "USER",
        messageType: "TEXT",
        authorType: "USER",
        message: buildStoredMessageText(request.text, request.attachments),
      });
    }
    const messagesBeforeTheAnswer = copyOf(recorded.messages);
    this.appendScriptedAssistantAnswer(recorded);
    return { conversation: copyOf(recorded.conversation), messages: messagesBeforeTheAnswer, reopenedExisting: false };
  };

  postMessage = async (
    conversationId: number,
    message: { text: string; model?: string; attachments?: ConversationAttachmentReference[] },
  ): Promise<PostedMessage> => {
    this.countRequest("postMessage");
    const recorded = this.readOpenRecord(conversationId);
    this.appendMessage(recorded, {
      role: "USER",
      messageType: "TEXT",
      authorType: "USER",
      message: buildStoredMessageText(message.text, message.attachments),
    });
    const messagesBeforeTheAnswer = copyOf(recorded.messages);
    this.appendScriptedAssistantAnswer(recorded);
    return { messages: messagesBeforeTheAnswer };
  };

  injectSignal = async (conversationId: number, signal: ConversationSignal): Promise<void> => {
    this.countRequest("injectSignal");
    const recorded = this.readOpenRecord(conversationId);
    this.appendMessage(recorded, {
      role: "USER",
      messageType: "SIGNAL",
      authorType: "USER",
      message: signal.text,
      signalSource: signal.source ?? "FRONTEND_WIDGET_CLICK",
    });
    this.appendScriptedAssistantAnswer(recorded);
  };

  retryConversation = async (conversationId: number): Promise<void> => {
    this.countRequest("retryConversation");
    const recorded = this.readRecord(conversationId);
    const newestMessage = sortByIndexAscending(recorded.messages).pop();
    if (newestMessage === undefined || newestMessage.role === "ASSISTANT") {
      throw new AgentsClientError("other", { httpStatus: 400, message: "Nothing to retry." });
    }
    this.appendScriptedAssistantAnswer(recorded);
  };

  renameConversation = async (conversationId: number, title: string): Promise<AgentsConversation> => {
    this.countRequest("renameConversation");
    const recorded = this.readRecord(conversationId);
    recorded.conversation.title = title;
    recorded.conversation.titleManuallyEdited = true;
    return copyOf(recorded.conversation);
  };

  deleteConversation = async (conversationId: number): Promise<void> => {
    this.countRequest("deleteConversation");
    this.readRecord(conversationId);
    this.recordsByConversationId.delete(conversationId);
  };

  /** The port's `subscribeToConversationChanges` unless `withoutChangeSubscription`; signals come from `emit()`. */
  protected subscribeToRecordedConversationChanges = (
    conversationId: number,
    onChange: (signal: ConversationChangeSignal) => void,
    onEnded: (reason: ConversationSubscriptionEndReason) => void,
  ): (() => void) => {
    const subscriber: ConversationChangeSubscriber = { onChange, onEnded };
    const subscribers = this.subscribersByConversationId.get(conversationId) ?? new Set<ConversationChangeSubscriber>();
    subscribers.add(subscriber);
    this.subscribersByConversationId.set(conversationId, subscribers);
    // Like the realtime database: the current value arrives at once, before any change.
    const record = this.recordsByConversationId.get(conversationId);
    if (record) {
      onChange(this.buildSignal(record, this.readSignalState(conversationId), null));
    }
    return () => {
      subscribers.delete(subscriber);
    };
  };

  // ── Driving live updates by hand ──────────────────────────────────────────────────────────────────────────────

  /**
   * Sends the conversation's next signal to its subscribers: the counter advances, `lastMessageId` is the newest
   * stored message, the run status follows the stored run state unless `runStatus` is given. `summaryChanged` also
   * advances `summaryUpdatedAt`. Returns the sent signal.
   */
  emit = (
    conversationId: number,
    change: { runStatus?: ConversationRunStatus; summaryChanged?: boolean } = {},
  ): ConversationChangeSignal => {
    const record = this.readRecord(conversationId);
    const signalState = this.readSignalState(conversationId);
    signalState.changeCounter += 1;
    if (change.summaryChanged) {
      signalState.summaryUpdatedAt = (signalState.summaryUpdatedAt ?? 0) + 1;
    }
    const signal = this.buildSignal(record, signalState, change.runStatus ?? null);
    for (const subscriber of [...(this.subscribersByConversationId.get(conversationId) ?? [])]) {
      subscriber.onChange(copyOf(signal));
    }
    return signal;
  };

  /** Ends every subscription of the conversation with `reason`, as the server's deletion or a lost access would. */
  end = (conversationId: number, reason: ConversationSubscriptionEndReason): void => {
    const subscribers = [...(this.subscribersByConversationId.get(conversationId) ?? [])];
    this.subscribersByConversationId.delete(conversationId);
    for (const subscriber of subscribers) {
      subscriber.onEnded(reason);
    }
  };

  /** Sets a conversation's stored run state (a turn that runs, fails, or a conversation that closes). */
  setRunState = (conversationId: number, runState: AgentsConversation["runState"]): void => {
    this.readRecord(conversationId).conversation.runState = runState;
  };

  /**
   * How many requests the client answered — of one port function, or of all when `operation` is omitted (the
   * subscription is no request). For assertions such as "no read after the chat unmounted".
   */
  readRequestCount = (operation?: AgentsConversationOperation): number => {
    if (operation !== undefined) return this.requestCountsByOperation.get(operation) ?? 0;
    let requestCount = 0;
    for (const operationRequestCount of this.requestCountsByOperation.values()) requestCount += operationRequestCount;
    return requestCount;
  };

  /** Every stored message of a conversation in index order — for assertions. */
  readStoredMessages = (conversationId: number): AgentsConversationMessage[] =>
    copyOf(sortByIndexAscending(this.readRecord(conversationId).messages));

  // ── Internals ─────────────────────────────────────────────────────────────────────────────────────────────────

  protected countRequest(operation: AgentsConversationOperation): void {
    this.requestCountsByOperation.set(operation, (this.requestCountsByOperation.get(operation) ?? 0) + 1);
  }

  protected readSelectableModels = async (): Promise<SelectableModel[]> => {
    this.countRequest("getSelectableModels");
    return copyOf(this.selectableModels ?? []);
  };

  protected writeConversationModel = async (conversationId: number, modelName: string): Promise<ConversationModelChange> => {
    this.countRequest("changeConversationModel");
    const recorded = this.readRecord(conversationId);
    if (!(this.selectableModels ?? []).some((model) => model.name === modelName)) {
      throw new Error(`The model ${modelName} is not on the picker list.`);
    }
    recorded.conversation.modelName = modelName;
    return { conversationId, modelName };
  };

  protected readAgentSpaces = async (query?: AgentSpacesQuery): Promise<ListedAgentSpacesPage> => {
    this.countRequest("listAgentSpaces");
    const page = this.agentSpacesPage ?? { agentSpaces: [], totalCount: 0, defaultAgentSpaceKey: null, isAvailable: false };
    const searchText = (query?.search ?? "").trim().toLowerCase();
    const matching = page.agentSpaces.filter((agentSpace) => searchText === "" || agentSpace.label.toLowerCase().includes(searchText));
    const skip = query?.skip ?? 0;
    return copyOf({ ...page, agentSpaces: matching.slice(skip, skip + (query?.top ?? 50)), totalCount: matching.length });
  };

  protected writeConversationAgentSpace = async (
    conversationId: number,
    agentSpaceKey: string,
    options?: { confirmSharing?: boolean },
  ): Promise<ConversationAgentSpaceMove> => {
    this.countRequest("moveConversationToAgentSpace");
    this.readRecord(conversationId);
    const spaces = this.agentSpacesPage?.agentSpaces ?? [];
    const target = spaces.find((agentSpace) => agentSpace.agentSpaceKey === agentSpaceKey);
    if (!target) throw new AgentsClientError("other", { httpStatus: 400, message: "unknown_agent_space_key" });
    const currentKey = this.agentSpaceKeysByConversationId.get(conversationId) ?? this.agentSpacesPage?.defaultAgentSpaceKey ?? null;
    if (currentKey === agentSpaceKey) throw new AgentsClientError("other", { httpStatus: 400, message: "already_in_target_space" });
    const current = spaces.find((agentSpace) => agentSpace.agentSpaceKey === currentKey);
    if (target.kind === "SHARED" && current?.kind === "PERSONAL" && options?.confirmSharing !== true) {
      throw new AgentsClientError("other", { httpStatus: 400, message: "sharing_not_confirmed" });
    }
    this.agentSpaceKeysByConversationId.set(conversationId, agentSpaceKey);
    return copyOf({ conversationId, agentSpaceId: target.agentSpaceId ?? 0, agentSpaceKey, agentSpace: target });
  };

  protected readMessageSentPayload = async (
    conversationId: number,
    messageId: number,
  ): Promise<ConversationMessageSentPayload> => {
    this.countRequest("getMessageSentPayload");
    this.readRecord(conversationId);
    const sentPayload = this.sentPayloadsByMessageId?.[messageId];
    if (sentPayload === undefined) {
      throw new AgentsClientError("notFound", { httpStatus: 404, message: `No sent payload for message ${messageId}.` });
    }
    return copyOf(sentPayload);
  };

  protected readMessagesNewestFirst(conversationId: number): AgentsConversationMessage[] {
    return sortByIndexAscending(this.readRecord(conversationId).messages).reverse();
  }

  protected readRecord(conversationId: number): RecordedConversation {
    const recorded = this.recordsByConversationId.get(conversationId);
    if (!recorded) {
      throw new AgentsClientError("notFound", { httpStatus: 404, message: `Conversation ${conversationId} not found.` });
    }
    return recorded;
  }

  /** The record of a conversation that still takes input; a completed or cancelled one refuses like the server. */
  protected readOpenRecord(conversationId: number): RecordedConversation {
    const recorded = this.readRecord(conversationId);
    const runState = recorded.conversation.runState;
    if (runState !== null && CONVERSATION_RUN_STATES_THAT_END_THE_CONVERSATION.includes(runState)) {
      throw new AgentsClientError("closed", { httpStatus: 400, code: "CONVERSATION_CLOSED" });
    }
    return recorded;
  }

  protected readSignalState(conversationId: number): ConversationSignalState {
    const existingSignalState = this.signalStateByConversationId.get(conversationId);
    if (existingSignalState) return existingSignalState;
    const signalState: ConversationSignalState = { changeCounter: 0, summaryUpdatedAt: null };
    this.signalStateByConversationId.set(conversationId, signalState);
    return signalState;
  }

  protected buildSignal(
    recorded: RecordedConversation,
    signalState: ConversationSignalState,
    runStatus: ConversationRunStatus | null,
  ): ConversationChangeSignal {
    const newestMessage = sortByIndexAscending(recorded.messages).pop();
    return {
      changeCounter: signalState.changeCounter,
      lastMessageId: newestMessage?.id ?? null,
      runStatus: runStatus ?? readConversationRunStatusOfRunState(recorded.conversation.runState),
      summaryUpdatedAt: signalState.summaryUpdatedAt,
    };
  }

  protected appendMessage(
    recorded: RecordedConversation,
    fields: Pick<AgentsConversationMessage, "role" | "messageType" | "authorType" | "message"> &
      Partial<Pick<AgentsConversationMessage, "signalSource">>,
  ): AgentsConversationMessage {
    const highestIndex = Math.max(-1, ...recorded.messages.map((message) => message.indexInConversation ?? -1));
    const storedMessage: AgentsConversationMessage = {
      id: this.nextMessageId,
      conversationId: recorded.conversation.id,
      indexInConversation: highestIndex + 1,
      status: "COMPLETED",
      signalSource: null,
      createdDate: null,
      toolCall: null,
      delegatedConversations: [],
      subAgent: null,
      ...fields,
    };
    this.nextMessageId += 1;
    recorded.messages.push(storedMessage);
    return storedMessage;
  }

  /** The next scripted answer: stored at once, or after `assistantAnswerDelayMs` with the run state RUNNING meanwhile. */
  protected appendScriptedAssistantAnswer(recorded: RecordedConversation): void {
    const answerIndex = Math.min(this.scriptedAssistantAnswersUsed, this.scriptedAssistantAnswers.length - 1);
    this.scriptedAssistantAnswersUsed += 1;
    const answerText = this.scriptedAssistantAnswers[answerIndex];
    if (this.assistantAnswerDelayMs <= 0) {
      this.storeAssistantAnswer(recorded, answerText);
      return;
    }
    recorded.conversation.runState = "RUNNING";
    setTimeout(this.storeAssistantAnswer, this.assistantAnswerDelayMs, recorded, answerText);
  }

  protected storeAssistantAnswer = (recorded: RecordedConversation, answerText: string): void => {
    this.appendMessage(recorded, {
      role: "ASSISTANT",
      messageType: "TEXT",
      authorType: "ASSISTANT",
      message: answerText,
    });
    recorded.conversation.runState = "IDLE";
  };

  protected findMessageSearchHits(recorded: RecordedConversation, text: string): ConversationMessageSearchHit[] {
    if (text.trim() === "") return [];
    return sortByIndexAscending(recorded.messages)
      .filter((message) => message.messageType === "TEXT" && textContains(message.message, text))
      .map((message) => ({
        messageId: message.id,
        conversationId: recorded.conversation.id,
        indexInConversation: message.indexInConversation,
        role: message.role,
        excerpt: message.message,
        relevance: 1,
        created: message.createdDate,
        updated: null,
        title: recorded.conversation.title,
      }));
  }
}

/** The in-memory conversation client over recorded conversations (plain data). */
export const createInMemoryAgentsConversationClient = (
  data: InMemoryAgentsConversationClientData,
): InMemoryAgentsConversationClient => new InMemoryAgentsConversationClient(data);
