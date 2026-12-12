import { useCallback, useEffect, useState } from "react";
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
  /** One space (its id) the list keeps to; default 0 = every space. */
  agentSpaceKey?: number;
  /** The page size; default 50. */
  top?: number;
  /** Also the conversations without a title yet; default false. */
  includeUnsummarized?: boolean;
  /** Also read the counts per space (`countsByAgentSpace`); default false. */
  includeCountsByAgentSpace?: boolean;
}

export interface UseConversationHistoryResult {
  /** The newest page of the list; empty before the first answer. */
  conversations: AgentsConversation[];
  /** All conversations of the filter before the page; null before the first answer and from a server without it. */
  totalCount: number | null;
  /** The counts of the chips SHARED, PERSONAL and ALL (each the total of its kind); null without them. */
  countsByAgentSpaceKind: ConversationHistoryKindCounts | null;
  /** The counts per space, with `includeCountsByAgentSpace`; null otherwise. */
  countsByAgentSpace: ConversationAgentSpaceCount[] | null;
  /** Whether the client reads pages with totals (`listConversationsPage`); without it the hook reads nothing. */
  isAvailable: boolean;
  isLoading: boolean;
  hasFailed: boolean;
  /** Reads the list and its counts again (after a start, a move, a delete). */
  reload: () => void;
}

/**
 * The history of conversations for a list with kind chips ("All spaces", the shared space, the personal space): one
 * page of the chosen kind with its `totalCount` and the counts of every chip, read in one request
 * (`listConversationsPage` with `includeCountsByAgentSpaceKind`). The counts and the lists agree: each chip's count is
 * the total of the list of its kind, root conversations only, under the same host filter.
 */
export const useConversationHistory = (options: UseConversationHistoryOptions = {}): UseConversationHistoryResult => {
  const contextClient = useOptionalAgentsConversationClient();
  const client = options.client ?? contextClient;
  const { agentSpaceKind, agentSpaceKey = 0, top = 50, includeUnsummarized = false, includeCountsByAgentSpace = false } = options;
  const listConversationsPage = client?.listConversationsPage;
  const [conversations, setConversations] = useState<AgentsConversation[]>([]);
  const [totalCount, setTotalCount] = useState<number | null>(null);
  const [countsByAgentSpaceKind, setCountsByAgentSpaceKind] = useState<ConversationHistoryKindCounts | null>(null);
  const [countsByAgentSpace, setCountsByAgentSpace] = useState<ConversationAgentSpaceCount[] | null>(null);
  const [readCount, setReadCount] = useState(0);
  const [isLoading, setLoading] = useState(false);
  const [hasFailed, setFailed] = useState(false);

  // biome-ignore lint/correctness/useExhaustiveDependencies: a reload reads again
  useEffect(() => {
    if (!listConversationsPage) return undefined;
    let isCurrent = true;
    setLoading(true);
    listConversationsPage(agentSpaceKey, {
      agentSpaceKind,
      includeUnsummarized,
      paging: { top },
      includeCountsByAgentSpace,
      includeCountsByAgentSpaceKind: true,
    })
      .then((page) => {
        if (!isCurrent) return;
        setConversations(page.conversations);
        setTotalCount(page.totalCount);
        setCountsByAgentSpaceKind(page.countsByAgentSpaceKind);
        setCountsByAgentSpace(page.countsByAgentSpace);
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
  }, [listConversationsPage, agentSpaceKey, agentSpaceKind, top, includeUnsummarized, includeCountsByAgentSpace, readCount]);

  const reload = useCallback(() => setReadCount((count) => count + 1), []);
  return {
    conversations,
    totalCount,
    countsByAgentSpaceKind,
    countsByAgentSpace,
    isAvailable: listConversationsPage !== undefined,
    isLoading,
    hasFailed,
    reload,
  };
};
