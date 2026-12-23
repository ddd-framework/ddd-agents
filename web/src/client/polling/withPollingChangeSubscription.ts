import type { ConversationFileSearch } from "../../contract/conversation-file-search";
import type { AgentsConversationClient } from "../AgentsConversationClient";
import type { AccountRealtimeRead } from "../../ui/account-realtime";
import type {
  AgentsConversation,
  ChangedConversationMessages,
  ChangedMessagesRequest,
  ConversationActivity,
  ConversationAttachmentReference,
  ConversationBackgroundJobStop,
  ConversationStepConfirmation,
  ConversationConnectionStatus,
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
  ConversationSubscriptionEndReason,
  BoundConversationSubject,
  ConversationsOfSubject,
  ConversationSubject,
  PostedMessage,
  SelectableModel,
  ConversationModelChange,
  AgentSpacesQuery,
  ConversationAgentSpaceMove,
  ConversationWorkingContextChange,
  ConversationApplicationAgentSpaceMove,
  ConversationAgentSpaceMovePreview,
  AgentSpaceMoveTarget,
  ListedAgentSpacesPage,
  PurposeStartRequest,
  StartedConversation,
  StartedPurposeConversation,
} from "../../contract/conversation";
import type {
  ConversationContextComposition,
  ConversationFileChangeDiff,
  ConversationTurnStop,
  ConversationTurnTraces,
  ConversationTurnTracesOptions,
} from "../../contract/conversation-trace";
import {
  createPollingConversationChangeSubscription,
  type PollingConversationChangeSubscription,
  type PollingConversationChangeSubscriptionOptions,
} from "./createPollingConversationChangeSubscription";

/** A conversation client whose `subscribeToConversationChanges` is present. */
export type AgentsConversationClientWithChangeSubscription = AgentsConversationClient &
  Required<Pick<AgentsConversationClient, "subscribeToConversationChanges">>;

/**
 * A binding without push, with the polling default as its subscription. Every port function goes to the binding; the
 * three that make the server start a turn on an existing conversation (post, signal, retry) tell the poller once the
 * server accepted them, so the first read does not wait for the idle interval. A start needs no notice: the chat
 * subscribes to the new conversation afterwards, and a subscription reads at once.
 */
class PollingAgentsConversationClient implements AgentsConversationClientWithChangeSubscription {
  readonly getSelectableModels?: () => Promise<SelectableModel[]>;
  readonly changeConversationModel?: (conversationId: number, modelName: string) => Promise<ConversationModelChange>;
  readonly listAgentSpaces?: (query?: AgentSpacesQuery) => Promise<ListedAgentSpacesPage>;
  readonly moveConversationToAgentSpace?: (
    conversationId: number,
    agentSpaceKey: string,
    options?: { confirmSharing?: boolean },
  ) => Promise<ConversationAgentSpaceMove>;
  readonly changeConversationWorkingContext?: (conversationId: number, workingContextAgentSpaceId: number | null) => Promise<ConversationWorkingContextChange>;
  readonly moveConversationToApplicationAgentSpace?: (
    conversationId: number,
    agentSpaceId: number,
    options?: { confirmSharing?: boolean },
  ) => Promise<ConversationApplicationAgentSpaceMove>;
  readonly previewConversationAgentSpaceMove?: (conversationId: number, target: AgentSpaceMoveTarget) => Promise<ConversationAgentSpaceMovePreview>;
  readonly composeSentMessageText?: (text: string, attachments: ConversationAttachmentReference[] | undefined) => string;
  readonly getMessageSentPayload?: (conversationId: number, messageId: number) => Promise<ConversationMessageSentPayload>;
  readonly getConversationRunState?: (conversationId: number) => Promise<ConversationRunStateRead>;
  readonly getAccountRealtimeMessages?: (clientId?: string) => Promise<AccountRealtimeRead>;
  readonly startPurpose?: (request: PurposeStartRequest) => Promise<StartedPurposeConversation>;
  readonly listConversationsPage?: (agentSpaceKey: number, options?: ConversationListQueryOptions) => Promise<ConversationsListPage>;
  readonly listConversationsOfSubject?: (subject: ConversationSubject, options?: ConversationListQueryOptions) => Promise<ConversationsOfSubject>;
  readonly getConversationSubject?: (conversationId: number) => Promise<BoundConversationSubject | null>;
  readonly listSubjectsOfConversations?: (agentSpaceKey: number, options?: ConversationListQueryOptions) => Promise<BoundConversationSubject[]>;
  readonly stopTurn?: (conversationId: number) => Promise<ConversationTurnStop>;
  readonly stopBackgroundJob?: (conversationId: number, backgroundJobId: number) => Promise<ConversationBackgroundJobStop>;
  readonly getStepConfirmation?: (conversationId: number, stepConfirmationId: number) => Promise<ConversationStepConfirmation>;
  readonly executeStepConfirmation?: (conversationId: number, stepConfirmationId: number, contentHash: string) => Promise<ConversationStepConfirmation>;
  readonly discardStepConfirmation?: (conversationId: number, stepConfirmationId: number) => Promise<ConversationStepConfirmation>;
  readonly getConversationConnections?: (conversationId: number, connectionIds: readonly number[]) => Promise<ConversationConnectionStatus[]>;
  readonly getConversationFileSearch?: (conversationId: number, toolCallId: string) => Promise<ConversationFileSearch>;
  readonly searchConversationFilesAgain?: (conversationId: number, toolCallId: string) => Promise<ConversationFileSearch>;
  readonly findMoreConversationFileSearchHitsOfPlace?: (conversationId: number, toolCallId: string, continuation: string) => Promise<ConversationFileSearch>;
  readonly getTurnTraces?: (conversationId: number, options?: ConversationTurnTracesOptions) => Promise<ConversationTurnTraces>;
  readonly getMessageContextComposition?: (conversationId: number, messageId: number) => Promise<ConversationContextComposition>;
  readonly getFileChangeDiff?: (fileChangeId: number) => Promise<ConversationFileChangeDiff>;

  constructor(
    protected readonly binding: AgentsConversationClient,
    protected readonly polling: PollingConversationChangeSubscription,
  ) {
    // The optional functions exist exactly when the binding has them (the chat reads their presence).
    this.getSelectableModels = binding.getSelectableModels?.bind(binding);
    this.changeConversationModel = binding.changeConversationModel?.bind(binding);
    this.listAgentSpaces = binding.listAgentSpaces?.bind(binding);
    this.moveConversationToAgentSpace = binding.moveConversationToAgentSpace?.bind(binding);
    this.changeConversationWorkingContext = binding.changeConversationWorkingContext?.bind(binding);
    this.moveConversationToApplicationAgentSpace = binding.moveConversationToApplicationAgentSpace?.bind(binding);
    this.previewConversationAgentSpaceMove = binding.previewConversationAgentSpaceMove?.bind(binding);
    this.composeSentMessageText = binding.composeSentMessageText?.bind(binding);
    this.getMessageSentPayload = binding.getMessageSentPayload?.bind(binding);
    this.getConversationRunState = binding.getConversationRunState?.bind(binding);
    this.getAccountRealtimeMessages = binding.getAccountRealtimeMessages?.bind(binding);
    this.startPurpose = binding.startPurpose?.bind(binding);
    this.listConversationsPage = binding.listConversationsPage?.bind(binding);
    this.listConversationsOfSubject = binding.listConversationsOfSubject?.bind(binding);
    this.getConversationSubject = binding.getConversationSubject?.bind(binding);
    this.listSubjectsOfConversations = binding.listSubjectsOfConversations?.bind(binding);
    this.getTurnTraces = binding.getTurnTraces?.bind(binding);
    this.getMessageContextComposition = binding.getMessageContextComposition?.bind(binding);
    this.getFileChangeDiff = binding.getFileChangeDiff?.bind(binding);
    this.getStepConfirmation = binding.getStepConfirmation?.bind(binding);
    this.getConversationConnections = binding.getConversationConnections?.bind(binding);
    this.getConversationFileSearch = binding.getConversationFileSearch?.bind(binding);
    this.searchConversationFilesAgain = binding.searchConversationFilesAgain?.bind(binding);
    this.findMoreConversationFileSearchHitsOfPlace = binding.findMoreConversationFileSearchHitsOfPlace?.bind(binding);
    // A step the owner ran or discarded signals the conversation: the poller reads at once instead of waiting.
    const executeStepConfirmation = binding.executeStepConfirmation?.bind(binding);
    if (executeStepConfirmation) {
      this.executeStepConfirmation = async (conversationId: number, stepConfirmationId: number, contentHash: string): Promise<ConversationStepConfirmation> => {
        const stepConfirmation = await executeStepConfirmation(conversationId, stepConfirmationId, contentHash);
        this.polling.notifyLocalActivity(conversationId);
        return stepConfirmation;
      };
    }
    const discardStepConfirmation = binding.discardStepConfirmation?.bind(binding);
    if (discardStepConfirmation) {
      this.discardStepConfirmation = async (conversationId: number, stepConfirmationId: number): Promise<ConversationStepConfirmation> => {
        const stepConfirmation = await discardStepConfirmation(conversationId, stepConfirmationId);
        this.polling.notifyLocalActivity(conversationId);
        return stepConfirmation;
      };
    }
    // A stop the server accepted ends the turn: the poller reads at once instead of waiting for its interval.
    const stopTurn = binding.stopTurn?.bind(binding);
    if (stopTurn) {
      this.stopTurn = async (conversationId: number): Promise<ConversationTurnStop> => {
        const turnStop = await stopTurn(conversationId);
        this.polling.notifyLocalActivity(conversationId);
        return turnStop;
      };
    }
    // A job stop the server accepted changes the conversation's work: the poller reads at once as well.
    const stopBackgroundJob = binding.stopBackgroundJob?.bind(binding);
    if (stopBackgroundJob) {
      this.stopBackgroundJob = async (conversationId: number, backgroundJobId: number): Promise<ConversationBackgroundJobStop> => {
        const backgroundJobStop = await stopBackgroundJob(conversationId, backgroundJobId);
        this.polling.notifyLocalActivity(conversationId);
        return backgroundJobStop;
      };
    }
  }

  getConversationMetadata = (conversationId: number): Promise<AgentsConversation> =>
    this.binding.getConversationMetadata(conversationId);

  getNewestMessagesPage = (conversationId: number, pageSize: number): Promise<ConversationMessagesPage> =>
    this.binding.getNewestMessagesPage(conversationId, pageSize);

  getOlderMessagesPage = (conversationId: number, beforeIndex: number, pageSize: number): Promise<ConversationMessagesPage> =>
    this.binding.getOlderMessagesPage(conversationId, beforeIndex, pageSize);

  getChangedMessages = (conversationId: number, request: ChangedMessagesRequest): Promise<ChangedConversationMessages> =>
    this.binding.getChangedMessages(conversationId, request);

  startConversation = (request: Parameters<AgentsConversationClient["startConversation"]>[0]): Promise<StartedConversation> =>
    this.binding.startConversation(request);

  postMessage = async (
    conversationId: number,
    message: { text: string; model?: string; attachments?: ConversationAttachmentReference[] },
  ): Promise<PostedMessage> => {
    const postedMessage = await this.binding.postMessage(conversationId, message);
    this.polling.notifyLocalActivity(conversationId);
    return postedMessage;
  };

  injectSignal = async (conversationId: number, signal: ConversationSignal): Promise<void> => {
    await this.binding.injectSignal(conversationId, signal);
    this.polling.notifyLocalActivity(conversationId);
  };

  retryConversation = async (conversationId: number): Promise<void> => {
    await this.binding.retryConversation(conversationId);
    this.polling.notifyLocalActivity(conversationId);
  };

  renameConversation = (conversationId: number, title: string): Promise<AgentsConversation> =>
    this.binding.renameConversation(conversationId, title);

  deleteConversation = (conversationId: number): Promise<void> => this.binding.deleteConversation(conversationId);

  listConversations = (agentSpaceKey: number, options?: ConversationListQueryOptions): Promise<AgentsConversation[]> =>
    this.binding.listConversations(agentSpaceKey, options);

  searchConversations = (text: string, options?: ConversationSearchOptions): Promise<ConversationSearchGroup[]> =>
    this.binding.searchConversations(text, options);

  searchConversationMessages = (
    conversationId: number,
    text: string,
    options?: ConversationSearchOptions,
  ): Promise<ConversationMessageSearchHit[]> => this.binding.searchConversationMessages(conversationId, text, options);

  getConversationActivity = (conversationId: number, turnMessageId?: number | null): Promise<ConversationActivity> =>
    this.binding.getConversationActivity(conversationId, turnMessageId);

  subscribeToConversationChanges = (
    conversationId: number,
    onSignal: (signal: ConversationChangeSignal) => void,
    onEnded: (reason: ConversationSubscriptionEndReason) => void,
  ): (() => void) => this.polling.subscribeToConversationChanges(conversationId, onSignal, onEnded);
}

/**
 * The client with live updates: a client that brings its own `subscribeToConversationChanges` (a push
 * transport — the host application's Firebase binding) is returned as it is; any other gets the polling default over its
 * `getConversationRunState` when it has one, else over its `getConversationMetadata`
 * (`createPollingConversationChangeSubscription`, `options` tune the intervals). A post, a signal or a retry the server
 * accepted reads at once. The default `AgentChat` calls this by itself.
 */
export const withPollingChangeSubscription = (
  client: AgentsConversationClient,
  options?: PollingConversationChangeSubscriptionOptions,
): AgentsConversationClientWithChangeSubscription => {
  if (client.subscribeToConversationChanges) return client as AgentsConversationClientWithChangeSubscription;
  return new PollingAgentsConversationClient(
    client,
    createPollingConversationChangeSubscription(
      client.getConversationRunState ? client.getConversationRunState.bind(client) : client.getConversationMetadata.bind(client),
      options,
    ),
  );
};
