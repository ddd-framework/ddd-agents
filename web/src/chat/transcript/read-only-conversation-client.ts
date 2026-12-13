import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { AgentsClientError } from "../../contract/conversation";

/** The reads a read-only transcript may offer its widgets: each one optional, each one a read of the reader's own route. */
export type ReadOnlyConversationReads = Partial<
  Pick<
    AgentsConversationClient,
    | "getStepConfirmation"
    | "getConversationConnections"
    | "getConversationFileSearch"
    | "getTurnTraces"
    | "getMessageContextComposition"
    | "getFileChangeDiff"
    | "getConversationActivity"
    | "subscribeToConversationChanges"
  >
>;

const refuse = (operation: string): Promise<never> =>
  Promise.reject(new AgentsClientError("forbidden", { message: `${operation} is not available in a read-only transcript.`, code: "READ_ONLY_TRANSCRIPT" }));

/**
 * A conversation client for a reader who only looks (an admin's inspection, the transcript of a chat connection): the
 * widgets of the transcript read through it, never through the owner's routes. Every write refuses (`forbidden`,
 * code `READ_ONLY_TRANSCRIPT`) and every write-only member is absent, so no widget offers an action; the reads are the
 * ones given (`getStepConfirmation` of the inspection route, the change signal of the reader's grant). A read it is
 * not given refuses as well.
 */
export const createReadOnlyConversationClient = (reads: ReadOnlyConversationReads): AgentsConversationClient => ({
  getConversationMetadata: () => refuse("getConversationMetadata"),
  getNewestMessagesPage: () => refuse("getNewestMessagesPage"),
  getOlderMessagesPage: () => refuse("getOlderMessagesPage"),
  getChangedMessages: () => refuse("getChangedMessages"),
  startConversation: () => refuse("startConversation"),
  postMessage: () => refuse("postMessage"),
  injectSignal: () => refuse("injectSignal"),
  retryConversation: () => refuse("retryConversation"),
  renameConversation: () => refuse("renameConversation"),
  deleteConversation: () => refuse("deleteConversation"),
  listConversations: () => refuse("listConversations"),
  searchConversations: () => refuse("searchConversations"),
  searchConversationMessages: () => refuse("searchConversationMessages"),
  getConversationActivity: reads.getConversationActivity ?? (() => refuse("getConversationActivity")),
  ...(reads.getStepConfirmation ? { getStepConfirmation: reads.getStepConfirmation } : {}),
  ...(reads.getConversationConnections ? { getConversationConnections: reads.getConversationConnections } : {}),
  ...(reads.getConversationFileSearch ? { getConversationFileSearch: reads.getConversationFileSearch } : {}),
  ...(reads.getTurnTraces ? { getTurnTraces: reads.getTurnTraces } : {}),
  ...(reads.getMessageContextComposition ? { getMessageContextComposition: reads.getMessageContextComposition } : {}),
  ...(reads.getFileChangeDiff ? { getFileChangeDiff: reads.getFileChangeDiff } : {}),
  ...(reads.subscribeToConversationChanges ? { subscribeToConversationChanges: reads.subscribeToConversationChanges } : {}),
});
