// The stored search of a `findFiles` call as the viewer may see it (`GET …/{id}/fileSearches/{toolCallId}`,
// `AgentFileSearchResult` of the backend): what the `FileSearchResults` widget draws, one result set per place. Plain
// data and pure helpers, no imports.

/** A marked part of a hit's name or passage, in UTF-16 code units (`text.slice(start, start + length)`). */
export interface ConversationFileSearchTextRange {
  start: number;
  length: number;
}

/** One hit, best first. Only files the viewer may open are hits; the others are counted in `hiddenHitCount`. */
export interface ConversationFileSearchHit {
  /** `<source>/<id>`, never a URL. */
  reference: string;
  storeName: string;
  name: string;
  /** Where the file lies, with its name (`Team/cards/assets/logo.png`). */
  path: string;
  isFolder: boolean;
  sizeBytes: number | null;
  contentType: string | null;
  /** When the file last changed (as the server wrote it). */
  modifiedAt: string | null;
  /** An application path that opens the file, when the store has one. */
  openLink: string | null;
  /** The service's rank class (`EXACT_NAME`, `NAME_PREFIX`, `PHRASE`, `ALL_WORDS`, `MEANING`, `SOME_WORDS`). */
  rankClass: string | null;
  searchScore: number | null;
  /** How an older store found the file (`NAME`, `WORDS`, `MEANING`). */
  matchedBy: string | null;
  /** `PASSAGE` or `DESCRIPTION`. */
  matchedPart: string | null;
  /** The text around the hit (foreign text: shown as text, never as markup). */
  passage: string | null;
  page: number | null;
  /** `PAGE`, `SLIDE` or `SHEET`. */
  pageKind: string | null;
  line: number | null;
  nameHighlights: ConversationFileSearchTextRange[];
  passageHighlights: ConversationFileSearchTextRange[];
  isBelowCut: boolean;
  meaningMatchText: string | null;
}

/** A place the search looked in. */
export interface ConversationFileSearchPlace {
  name: string;
  hitCount: number;
  /** The mount path (`drivespaces/<name>`); empty for the own drive. Absent from an older server. */
  mountPath?: string;
  /** The result set its hits are in (`own`, or a connected root's mount path). Absent from an older server. */
  placeKey?: string;
}

/** A place the search left out, with the reason as a sentence. */
export interface ConversationFileSearchSkippedPlace {
  name: string;
  reason: string;
  /** `NOT_MOUNTED`, `CONNECTION_REFUSED`, `NOT_SEARCHABLE`, `REFUSED`, `TIMED_OUT` (no answer within the deadline of a search over several places). */
  reasonKind: string;
}

/**
 * The hits of ONE place of the search: our drive (every space of ours) or one connected root. Places are independent:
 * each set has its own heading, count, "more" and continuation, which pages that place only (never another set).
 */
export interface ConversationFileSearchResultSet {
  /** `own` for our drive, else the connected root's mount path (`drivespaces/<name>`). */
  placeKey: string;
  /** The heading: the place as people read it. */
  name: string;
  /** The mount path; empty for our drive. */
  mountPath: string;
  isConnectedDrive: boolean;
  /** `SEARCHED`, or `TIMED_OUT` (not searched within the deadline: no hits, its continuation searches it again). */
  status: string;
  /** Best first; only hits the viewer may open. */
  hits: ConversationFileSearchHit[];
  hitCount: number;
  /** More hits of this place exist: `continuation` reads the next page of this place. */
  hasMore: boolean;
  continuation: string | null;
  /** The place was not searched completely in time (its hits are what was found until then). */
  isCutByDeadline: boolean;
  /**
   * What the place's hits lack because it answered slowly: `PASSAGES_NOT_LOADED` (the matched passages did not come in
   * time) or `NAMES_ONLY` (the content was not searched in time, the hits were found by name); null: complete. The same
   * search again does not help, so no "search again" is offered for it. Absent from a server before 2.26.1.
   */
  partialReason?: string | null;
  /** Hits of this place the viewer may not open (counted, never shown). */
  hiddenHitCount: number;
}

/** The search of one `findFiles` call. */
export interface ConversationFileSearch {
  query: string;
  /** The place the call searched in (`in`), null for every place. */
  searchedIn: string | null;
  /** When the search ran (ISO or `Y-m-d H:i:s` with an offset), null when not known. */
  searchedAt: string | null;
  durationMilliseconds: number;
  hitCount: number;
  belowCutCount: number;
  /** More hits exist than the call returned. */
  isCut: boolean;
  searchedPlaces: ConversationFileSearchPlace[];
  skippedPlaces: ConversationFileSearchSkippedPlace[];
  hits: ConversationFileSearchHit[];
  /** Hits the viewer may not open (counted, never shown). */
  hiddenHitCount: number;
  /** Hits left out of the stored search to keep it small. */
  hitsOmittedForSize: number;
  /**
   * One set per place (our drive first, then each connected root), no merged list: read them with
   * `fileSearchResultSetsOf()`, which also groups a search without sets (an older server) by each hit's place.
   * `hits` stays the hits of every set, set after set.
   */
  resultSets?: ConversationFileSearchResultSet[];
}

/** The place key of our drive (the own drive and every space of ours as one place). */
export const CONVERSATION_FILE_SEARCH_OWN_PLACE_KEY = "own";

/**
 * The result sets of a search: its `resultSets`, or, for a search without them (an older server), its hits grouped
 * by the place each lies in (the searched place whose mount path starts the hit's path, else our drive), in the order
 * of the searched places.
 */
export const fileSearchResultSetsOf = (search: ConversationFileSearch): ConversationFileSearchResultSet[] => {
  if (search.resultSets && search.resultSets.length > 0) return search.resultSets;
  if (search.hits.length === 0) return [];
  const setsByKey = new Map<string, ConversationFileSearchResultSet>();
  const placesWithPath = search.searchedPlaces.filter((place) => (place.mountPath ?? "") !== "");
  for (const place of search.searchedPlaces) {
    const placeKey = place.placeKey ?? ((place.mountPath ?? "") !== "" ? (place.mountPath as string) : CONVERSATION_FILE_SEARCH_OWN_PLACE_KEY);
    if (!setsByKey.has(placeKey)) setsByKey.set(placeKey, emptyResultSet(placeKey, place.name, place.mountPath ?? ""));
  }
  for (const hit of search.hits) {
    const place = placesWithPath.find((candidate) => hit.path.startsWith(`${candidate.mountPath}/`));
    const placeKey = place ? (place.placeKey ?? (place.mountPath as string)) : CONVERSATION_FILE_SEARCH_OWN_PLACE_KEY;
    const resultSet = setsByKey.get(placeKey) ?? emptyResultSet(placeKey, place?.name ?? "own drive", place?.mountPath ?? "");
    setsByKey.set(placeKey, resultSet);
    resultSet.hits.push(hit);
    resultSet.hitCount = resultSet.hits.length;
  }
  return [...setsByKey.values()].filter((resultSet) => resultSet.hits.length > 0);
};

const emptyResultSet = (placeKey: string, name: string, mountPath: string): ConversationFileSearchResultSet => ({
  placeKey,
  name,
  mountPath,
  isConnectedDrive: false,
  status: "SEARCHED",
  hits: [],
  hitCount: 0,
  hasMore: false,
  continuation: null,
  isCutByDeadline: false,
  partialReason: null,
  hiddenHitCount: 0,
});
