import { useCallback, useEffect, useRef, useState } from "react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type {
  AgentsConversation,
  ConversationAgentSpaceCount,
  ConversationHistoryKind,
  ConversationHistoryKindCounts,
} from "../../contract/conversation";

export interface UseConversationHistoryOptions {
  /** The conversation client; default the one of the chat around. */
  client?: AgentsConversationClient | null;
  /** The history kind the list shows (the chip the owner picked); undefined = no kind filter. */
  agentSpaceKind?: ConversationHistoryKind;
  /**
   * One space the list keeps to, by its id (`agentSpaceId` of the conversations; a host without anchored spaces
   * filters with it); default 0 = every space.
   */
  agentSpaceKey?: number;
  /** The page size; default 50. Each `loadOlder()` reads one more page of it. */
  top?: number;
  /** Also the conversations without a title yet; default false. */
  includeUnsummarized?: boolean;
  /**
   * Also read the counts per space (`countsByAgentSpace`); default false. They are the counts of the whole history:
   * with a space filter the hook reads them in a second request without it.
   */
  includeCountsByAgentSpace?: boolean;
  /** Also read the counts of the history chips (`countsByAgentSpaceKind`); default true. */
  includeCountsByAgentSpaceKind?: boolean;
  /** Also list and count the eval-run conversations; default false (the server leaves them out). */
  includeEvalRunConversations?: boolean;
}

export interface UseConversationHistoryResult {
  /**
   * The pages read so far of the CURRENT filter, newest first (the first page, then every page `loadOlder()`
   * appended); empty before the first answer of the filter — after a change of `agentSpaceKey` or `agentSpaceKind` the
   * rows of the earlier filter are never shown as the new filter's.
   */
  conversations: AgentsConversation[];
  /**
   * Whether the first page of the current filter has answered: false before it (and again right after a change of the
   * filter), so an empty `conversations` with `hasAnswered` true is an empty history, not one still loading.
   */
  hasAnswered: boolean;
  /** All conversations of the filter before the page; null before the first answer of the filter and from a server without it. */
  totalCount: number | null;
  /** The counts of the chips SHARED, PERSONAL and ALL (each the total of its kind); null without them. */
  countsByAgentSpaceKind: ConversationHistoryKindCounts | null;
  /** The counts per space of the whole history (not only of the space filter), with `includeCountsByAgentSpace`; null otherwise. */
  countsByAgentSpace: ConversationAgentSpaceCount[] | null;
  /** Whether the client reads pages with totals (`listConversationsPage`); without it the hook reads nothing. */
  isAvailable: boolean;
  isLoading: boolean;
  hasFailed: boolean;
  /** Whether older conversations of the filter remain to be read ("show older"). */
  hasOlder: boolean;
  /** Whether `loadOlder()` reads a page now. */
  isLoadingOlder: boolean;
  /** Reads the next older page of the filter and appends it; nothing while a read runs or none remains. */
  loadOlder: () => void;
  /** Reads the list (its first page) and its counts again (after a start, a move, a delete). */
  reload: () => void;
  /**
   * Changes one listed conversation in place (a rename, a new run state) without a read; nothing when it is not
   * listed. The fields of `patch` replace the conversation's.
   */
  updateConversation: (conversationId: number, patch: Partial<AgentsConversation>) => void;
  /**
   * Takes listed conversations out in place (deleted, or moved out of the filter) without a read: the total and the
   * position of the next older page follow. The chip counts stay until the next `reload()`.
   */
  removeConversations: (conversationIds: number[]) => void;
}

/**
 * The history of conversations for a list with kind chips ("All spaces", the shared space, the personal space) or,
 * on a host without anchored spaces, with a filter by space id: one page of the filter with its `totalCount` and the
 * counts of every chip, read in one request (`listConversationsPage` with `includeCountsByAgentSpaceKind`); "show
 * older" appends the next pages (`loadOlder()`). The counts and the lists agree: each chip's count is the total of the
 * list of its kind, root conversations only, under the same host filter. The counts per space are those of the whole
 * history: the server counts them under the request's filters, so with a space filter they come from a second read
 * without it.
 */
export const useConversationHistory = (options: UseConversationHistoryOptions = {}): UseConversationHistoryResult => {
  const contextClient = useOptionalAgentsConversationClient();
  const client = options.client ?? contextClient;
  const {
    agentSpaceKind,
    agentSpaceKey = 0,
    top = 50,
    includeUnsummarized = false,
    includeCountsByAgentSpace = false,
    includeCountsByAgentSpaceKind = true,
    includeEvalRunConversations = false,
  } = options;
  const listConversationsPage = client?.listConversationsPage;
  /** The filter the rows belong to: rows of another filter are not shown. */
  const filterKey = `${agentSpaceKey}|${agentSpaceKind ?? ""}|${includeUnsummarized}|${includeEvalRunConversations}|${top}`;
  /** The filter whose first page answered last; null before any answer. */
  const [answeredFilterKey, setAnsweredFilterKey] = useState<string | null>(null);
  const [conversations, setConversations] = useState<AgentsConversation[]>([]);
  const [totalCount, setTotalCount] = useState<number | null>(null);
  const [countsByAgentSpaceKind, setCountsByAgentSpaceKind] = useState<ConversationHistoryKindCounts | null>(null);
  const [countsByAgentSpace, setCountsByAgentSpace] = useState<ConversationAgentSpaceCount[] | null>(null);
  const [readCount, setReadCount] = useState(0);
  const [isLoading, setLoading] = useState(false);
  const [hasFailed, setFailed] = useState(false);
  const [isLoadingOlder, setLoadingOlder] = useState(false);
  /** The rows of the filter read so far (the server skips rows; the page leaves the untitled ones out). */
  const [readRowCount, setReadRowCount] = useState(0);
  /** Whether the last page read was full: without a `totalCount` it says whether more may follow. */
  const [lastPageWasFull, setLastPageWasFull] = useState(false);
  /** Bumped by every first-page read: an older page of an earlier filter is dropped. */
  const listGenerationRef = useRef(0);
  const answeredFilterKeyRef = useRef<string | null>(null);
  answeredFilterKeyRef.current = answeredFilterKey;
  const isLoadingOlderRef = useRef(false);

  // biome-ignore lint/correctness/useExhaustiveDependencies: a reload reads again
  useEffect(() => {
    if (!listConversationsPage) return undefined;
    let isCurrent = true;
    if (answeredFilterKeyRef.current !== filterKey) {
      // another filter: its rows start empty (a reload of the same filter keeps them until the answer)
      setConversations([]);
      setTotalCount(null);
      setReadRowCount(0);
      setLastPageWasFull(false);
    }
    listGenerationRef.current += 1;
    isLoadingOlderRef.current = false;
    setLoadingOlder(false);
    setLoading(true);
    // the server counts per space (and per kind) under the request's filters: with a space filter both come from a
    // read of the whole history
    const readsCountsSeparately = agentSpaceKey > 0 && (includeCountsByAgentSpace || includeCountsByAgentSpaceKind);
    const pageRead = listConversationsPage(agentSpaceKey, {
      agentSpaceKind,
      includeUnsummarized,
      includeEvalRunConversations,
      paging: { top, skip: 0 },
      includeCountsByAgentSpace: readsCountsSeparately ? false : includeCountsByAgentSpace,
      includeCountsByAgentSpaceKind: readsCountsSeparately ? false : includeCountsByAgentSpaceKind,
    });
    const countsRead = readsCountsSeparately
      ? listConversationsPage(0, {
          includeUnsummarized,
          includeEvalRunConversations,
          paging: { top: 1, skip: 0 },
          includeCountsByAgentSpace,
          includeCountsByAgentSpaceKind,
        })
      : pageRead;
    Promise.all([pageRead, countsRead])
      .then(([page, countsPage]) => {
        if (!isCurrent) return;
        setAnsweredFilterKey(filterKey);
        setConversations(page.conversations);
        setTotalCount(page.totalCount);
        setCountsByAgentSpaceKind(countsPage.countsByAgentSpaceKind);
        setCountsByAgentSpace(countsPage.countsByAgentSpace);
        setReadRowCount(top);
        setLastPageWasFull(page.totalCount === null ? page.conversations.length >= top : page.totalCount > top);
        setFailed(false);
      })
      .catch(() => {
        if (isCurrent) setFailed(true);
      })
      .finally(() => {
        if (isCurrent) setLoading(false);
      });
    return () => {
      isCurrent = false;
    };
  }, [
    listConversationsPage,
    agentSpaceKey,
    agentSpaceKind,
    top,
    includeUnsummarized,
    includeCountsByAgentSpace,
    includeCountsByAgentSpaceKind,
    includeEvalRunConversations,
    readCount,
  ]);

  const hasAnswered = answeredFilterKey === filterKey;
  const hasOlder = !hasAnswered ? false : totalCount !== null ? readRowCount < totalCount : lastPageWasFull;

  const loadOlder = useCallback(() => {
    if (!listConversationsPage || isLoadingOlderRef.current || !hasOlder || isLoading) return;
    const listGeneration = listGenerationRef.current;
    isLoadingOlderRef.current = true;
    setLoadingOlder(true);
    listConversationsPage(agentSpaceKey, {
      agentSpaceKind,
      includeUnsummarized,
      includeEvalRunConversations,
      paging: { top, skip: readRowCount },
    })
      .then((page) => {
        if (listGeneration !== listGenerationRef.current) return;
        setConversations((readConversations) => {
          const readConversationIds = new Set(readConversations.map((conversation) => conversation.id));
          return [...readConversations, ...page.conversations.filter((conversation) => !readConversationIds.has(conversation.id))];
        });
        if (page.totalCount !== null) setTotalCount(page.totalCount);
        setReadRowCount(readRowCount + top);
        setLastPageWasFull(page.conversations.length >= top);
        setFailed(false);
      })
      .catch(() => {
        if (listGeneration === listGenerationRef.current) setFailed(true);
      })
      .finally(() => {
        if (listGeneration !== listGenerationRef.current) return;
        isLoadingOlderRef.current = false;
        setLoadingOlder(false);
      });
  }, [listConversationsPage, agentSpaceKey, agentSpaceKind, includeUnsummarized, includeEvalRunConversations, top, readRowCount, hasOlder, isLoading]);

  const reload = useCallback(() => setReadCount((count) => count + 1), []);
  const updateConversation = useCallback((conversationId: number, patch: Partial<AgentsConversation>) => {
    setConversations((listedConversations) =>
      listedConversations.some((listedConversation) => listedConversation.id === conversationId)
        ? listedConversations.map((listedConversation) => (listedConversation.id === conversationId ? { ...listedConversation, ...patch, id: conversationId } : listedConversation))
        : listedConversations,
    );
  }, []);
  const removeConversations = useCallback(
    (conversationIds: number[]) => {
      const removedIds = new Set(conversationIds);
      const removedCount = conversations.filter((listedConversation) => removedIds.has(listedConversation.id)).length;
      if (removedCount === 0) return;
      setConversations((listedConversations) => listedConversations.filter((listedConversation) => !removedIds.has(listedConversation.id)));
      setTotalCount((count) => (count === null ? null : Math.max(0, count - removedCount)));
      setReadRowCount((count) => Math.max(0, count - removedCount));
    },
    [conversations],
  );
  return {
    conversations: hasAnswered ? conversations : [],
    hasAnswered,
    totalCount: hasAnswered ? totalCount : null,
    countsByAgentSpaceKind,
    countsByAgentSpace,
    isAvailable: listConversationsPage !== undefined,
    isLoading,
    hasFailed,
    hasOlder,
    isLoadingOlder,
    loadOlder,
    reload,
    updateConversation,
    removeConversations,
  };
};
