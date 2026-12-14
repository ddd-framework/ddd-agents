import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useOptionalAgentsConversationClient } from "../client/AgentsConversationClientContext";
import { type ConversationFileSearch, fileSearchResultSetsOf } from "../contract/conversation-file-search";
import { FILE_SEARCH_READ_TIMEOUT_MS, withNextPageOfPlace } from "./file-search-results";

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
  /** The client reads the next page of a place (`findMoreConversationFileSearchHitsOfPlace`). */
  canLoadMoreOfPlace: boolean;
  /** The places whose next page is loading. */
  loadingPlaceKeys: ReadonlySet<string>;
  /** The places whose last "More" failed (their hits stay). */
  failedPlaceKeys: ReadonlySet<string>;
  /** Reads the next page of ONE place (its set's continuation) and adds it to that set; no other set changes. */
  loadMoreOfPlace: (placeKey: string) => void;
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
  const readMoreOfPlace = useMemo(() => client?.findMoreConversationFileSearchHitsOfPlace?.bind(client) ?? null, [client]);
  const [loadingPlaceKeys, setLoadingPlaceKeys] = useState<ReadonlySet<string>>(new Set());
  const [failedPlaceKeys, setFailedPlaceKeys] = useState<ReadonlySet<string>>(new Set());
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

  const loadMoreOfPlace = useCallback(
    (placeKey: string) => {
      if (readMoreOfPlace === null || conversationId === undefined || toolCallId === null || search === null) return;
      const resultSet = fileSearchResultSetsOf(search).find((candidate) => candidate.placeKey === placeKey);
      if (!resultSet?.continuation || loadingPlaceKeys.has(placeKey)) return;
      const withKey = (keys: ReadonlySet<string>, isIn: boolean) => {
        const next = new Set(keys);
        if (isIn) next.add(placeKey);
        else next.delete(placeKey);
        return next;
      };
      setLoadingPlaceKeys((keys) => withKey(keys, true));
      setFailedPlaceKeys((keys) => withKey(keys, false));
      withTimeout(readMoreOfPlace(conversationId, toolCallId, resultSet.continuation), timeoutMs * 4).then(
        (nextPage) => {
          if (!isMountedRef.current) return;
          setSearch((current) => (current === null ? current : withNextPageOfPlace(current, placeKey, nextPage)));
          setLoadingPlaceKeys((keys) => withKey(keys, false));
        },
        () => {
          if (!isMountedRef.current) return;
          setFailedPlaceKeys((keys) => withKey(keys, true));
          setLoadingPlaceKeys((keys) => withKey(keys, false));
        },
      );
    },
    [readMoreOfPlace, conversationId, toolCallId, search, loadingPlaceKeys, timeoutMs],
  );

  return {
    status: isUnavailable ? "unavailable" : status,
    search,
    isSearchingAgain,
    hasSearchAgainFailed,
    canSearchAgain: runSearchAgain !== null && !isUnavailable,
    reload,
    searchAgain,
    canLoadMoreOfPlace: readMoreOfPlace !== null && !isUnavailable,
    loadingPlaceKeys,
    failedPlaceKeys,
    loadMoreOfPlace,
  };
};
