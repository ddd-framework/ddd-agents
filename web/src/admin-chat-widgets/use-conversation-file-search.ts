import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useOptionalAgentsConversationClient } from "../client/AgentsConversationClientContext";
import type { ConversationFileSearch } from "../contract/conversation-file-search";
import { FILE_SEARCH_READ_TIMEOUT_MS } from "./file-search-results";

/** The stored search of a call as the viewer may see it, and how to read it again or search anew. */
export interface ConversationFileSearchState {
  /** `unavailable`: no client that reads searches, no conversation or no call id — nothing to wait for. */
  status: "loading" | "loaded" | "failed" | "unavailable";
  search: ConversationFileSearch | null;
  /** A "Search again" is running (the last search stays shown meanwhile). */
  isSearchingAgain: boolean;
  /** The last "Search again" failed (the last search stays shown). */
  hasSearchAgainFailed: boolean;
  /** The client can run the search again (`searchConversationFilesAgain`). */
  canSearchAgain: boolean;
  /** Reads the stored search again (after a failure). */
  reload: () => void;
  /** Runs the search again under the viewer, without a new message. */
  searchAgain: () => void;
}

const withTimeout = <Value,>(promise: Promise<Value>, timeoutMs: number): Promise<Value> =>
  new Promise<Value>((resolve, reject) => {
    const timer = setTimeout(() => reject(new Error("The file search did not answer in time.")), timeoutMs);
    promise.then(
      (value) => {
        clearTimeout(timer);
        resolve(value);
      },
      (error: unknown) => {
        clearTimeout(timer);
        reject(error);
      },
    );
  });

/**
 * Reads the search of one `findFiles` call through the conversation client (`getConversationFileSearch`, the viewer's
 * rights) and runs it again on request (`searchConversationFilesAgain`). A read that does not answer within
 * {@link FILE_SEARCH_READ_TIMEOUT_MS} fails, so a view without a working reader never loads for ever.
 */
export const useConversationFileSearch = (
  conversationId: number | undefined,
  toolCallId: string | null,
  timeoutMs: number = FILE_SEARCH_READ_TIMEOUT_MS,
): ConversationFileSearchState => {
  const client = useOptionalAgentsConversationClient();
  const readSearch = useMemo(() => client?.getConversationFileSearch?.bind(client) ?? null, [client]);
  const runSearchAgain = useMemo(() => client?.searchConversationFilesAgain?.bind(client) ?? null, [client]);
  const isUnavailable = readSearch === null || conversationId === undefined || toolCallId === null;
  const [search, setSearch] = useState<ConversationFileSearch | null>(null);
  const [status, setStatus] = useState<ConversationFileSearchState["status"]>(isUnavailable ? "unavailable" : "loading");
  const [isSearchingAgain, setIsSearchingAgain] = useState(false);
  const [hasSearchAgainFailed, setHasSearchAgainFailed] = useState(false);
  const [readRound, setReadRound] = useState(0);
  const isMountedRef = useRef(true);

  useEffect(() => {
    isMountedRef.current = true;
    return () => {
      isMountedRef.current = false;
    };
  }, []);

  useEffect(() => {
    if (readSearch === null || conversationId === undefined || toolCallId === null) {
      setStatus("unavailable");
      return undefined;
    }
    let isCurrent = true;
    setStatus("loading");
    withTimeout(readSearch(conversationId, toolCallId), timeoutMs).then(
      (readFileSearch) => {
        if (!isCurrent) return;
        setSearch(readFileSearch);
        setStatus("loaded");
      },
      () => {
        if (isCurrent) setStatus("failed");
      },
    );
    return () => {
      isCurrent = false;
    };
  }, [readSearch, conversationId, toolCallId, timeoutMs, readRound]);

  const reload = useCallback(() => setReadRound((round) => round + 1), []);

  const searchAgain = useCallback(() => {
    if (runSearchAgain === null || conversationId === undefined || toolCallId === null) return;
    setIsSearchingAgain(true);
    setHasSearchAgainFailed(false);
    withTimeout(runSearchAgain(conversationId, toolCallId), timeoutMs * 4).then(
      (freshSearch) => {
        if (!isMountedRef.current) return;
        setSearch(freshSearch);
        setStatus("loaded");
        setIsSearchingAgain(false);
      },
      () => {
        if (!isMountedRef.current) return;
        setHasSearchAgainFailed(true);
        setIsSearchingAgain(false);
      },
    );
  }, [runSearchAgain, conversationId, toolCallId, timeoutMs]);

  return {
    status: isUnavailable ? "unavailable" : status,
    search,
    isSearchingAgain,
    hasSearchAgainFailed,
    canSearchAgain: runSearchAgain !== null && !isUnavailable,
    reload,
    searchAgain,
  };
};
