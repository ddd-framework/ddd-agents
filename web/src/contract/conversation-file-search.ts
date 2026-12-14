// The stored search of a `findFiles` call as the viewer may see it (`GET …/{id}/fileSearches/{toolCallId}`,
// `AgentFileSearchResult` of the backend): what the `FileSearchResults` widget draws. Plain data, no imports.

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
}

/** A place the search left out, with the reason as a sentence. */
export interface ConversationFileSearchSkippedPlace {
  name: string;
  reason: string;
  /** `NOT_MOUNTED`, `CONNECTION_REFUSED`, `NOT_SEARCHABLE`, `REFUSED`, `TIMED_OUT` (no answer within the deadline of a search over several places). */
  reasonKind: string;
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
}
