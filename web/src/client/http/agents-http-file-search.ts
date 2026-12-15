import {
  type ConversationFileSearch,
  type ConversationFileSearchHit,
  type ConversationFileSearchPlace,
  type ConversationFileSearchResultSet,
  type ConversationFileSearchSkippedPlace,
  type ConversationFileSearchTextRange,
  fileSearchResultSetsOf,
} from "../../contract/conversation-file-search";
import { readWireSetElements } from "./agents-http-mappers";
import type { WireSet } from "./agents-http-wire";

/** `AgentDriveTextRange`. */
interface WireFileSearchTextRange {
  start?: number | null;
  length?: number | null;
}

/** `AgentDriveFile` as a hit of `AgentFileSearchResult`. */
interface WireFileSearchHit {
  storeName?: string | null;
  reference?: string | null;
  path?: string | null;
  name?: string | null;
  isFolder?: boolean | null;
  sizeBytes?: number | null;
  contentType?: string | null;
  modifiedAt?: string | null;
  openLink?: string | null;
  matchedPassage?: string | null;
  matchedPage?: number | null;
  matchedBy?: string | null;
  rankClass?: string | null;
  searchScore?: number | null;
  matchedPart?: string | null;
  matchedPageKind?: string | null;
  matchedLine?: number | null;
  nameHighlights?: WireSet<WireFileSearchTextRange> | null;
  passageHighlights?: WireSet<WireFileSearchTextRange> | null;
  isBelowCut?: boolean | null;
  meaningMatchText?: string | null;
}

/** `AgentDriveFindResultSet`: the hits of one place. */
export interface WireConversationFileSearchResultSet {
  placeKey?: string | null;
  name?: string | null;
  mountPath?: string | null;
  isConnectedDrive?: boolean | null;
  status?: string | null;
  hits?: WireSet<WireFileSearchHit> | null;
  hitCount?: number | null;
  hasMore?: boolean | null;
  continuation?: string | null;
  isCutByDeadline?: boolean | null;
  partialReason?: string | null;
  hiddenHitCount?: number | null;
}

/** `AgentFileSearchResult`. */
interface WireFileSearch {
  query?: string | null;
  searchArguments?: { in?: string | null } | null;
  searchedAt?: string | null;
  durationMilliseconds?: number | null;
  hitCount?: number | null;
  belowCutCount?: number | null;
  isCut?: boolean | null;
  hitsOmittedForSize?: number | null;
  hiddenHitCount?: number | null;
  searchedPlaces?: WireSet<{ name?: string | null; hitCount?: number | null; mountPath?: string | null; placeKey?: string | null }> | null;
  skippedPlaces?: WireSet<{ name?: string | null; reason?: string | null; reasonKind?: string | null }> | null;
  hits?: WireSet<WireFileSearchHit> | null;
  /** Since agents 2.26: one set per place; absent from an older server (the hits are grouped by their place then). */
  resultSets?: WireSet<WireConversationFileSearchResultSet> | null;
}

/** `AIConversationFileSearchGetResponseDto`. */
export interface WireConversationFileSearchResponse {
  fileSearch?: WireFileSearch | null;
}

const numberOrNull = (value: unknown): number | null => (typeof value === "number" && Number.isFinite(value) ? value : null);
const countOf = (value: unknown): number => Math.max(0, Math.floor(numberOrNull(value) ?? 0));
const stringOrNull = (value: unknown): string | null => (typeof value === "string" && value !== "" ? value : null);

const mapTextRanges = (wireRanges: WireSet<WireFileSearchTextRange> | null | undefined): ConversationFileSearchTextRange[] =>
  readWireSetElements(wireRanges).flatMap((wireRange) => {
    const start = numberOrNull(wireRange?.start);
    const length = numberOrNull(wireRange?.length);
    return start === null || length === null || start < 0 || length <= 0 ? [] : [{ start, length }];
  });

const mapHit = (wireHit: WireFileSearchHit | null | undefined): ConversationFileSearchHit[] => {
  const reference = stringOrNull(wireHit?.reference);
  if (!wireHit || reference === null) return [];
  return [
    {
      reference,
      storeName: stringOrNull(wireHit.storeName) ?? "",
      name: stringOrNull(wireHit.name) ?? reference,
      path: stringOrNull(wireHit.path) ?? "",
      isFolder: wireHit.isFolder === true,
      sizeBytes: numberOrNull(wireHit.sizeBytes),
      contentType: stringOrNull(wireHit.contentType),
      modifiedAt: stringOrNull(wireHit.modifiedAt),
      openLink: stringOrNull(wireHit.openLink),
      rankClass: stringOrNull(wireHit.rankClass),
      searchScore: numberOrNull(wireHit.searchScore),
      matchedBy: stringOrNull(wireHit.matchedBy),
      matchedPart: stringOrNull(wireHit.matchedPart),
      passage: stringOrNull(wireHit.matchedPassage),
      page: numberOrNull(wireHit.matchedPage),
      pageKind: stringOrNull(wireHit.matchedPageKind),
      line: numberOrNull(wireHit.matchedLine),
      nameHighlights: mapTextRanges(wireHit.nameHighlights),
      passageHighlights: mapTextRanges(wireHit.passageHighlights),
      isBelowCut: wireHit.isBelowCut === true,
      meaningMatchText: stringOrNull(wireHit.meaningMatchText),
    },
  ];
};

/** The stored search of a `findFiles` call as the viewer may see it; an empty search for an answer without one. */
export const mapWireConversationFileSearch = (response: WireConversationFileSearchResponse | null | undefined): ConversationFileSearch => {
  const wireSearch = response?.fileSearch ?? {};
  const searchedPlaces: ConversationFileSearchPlace[] = readWireSetElements(wireSearch.searchedPlaces).flatMap((wirePlace) => {
    const name = stringOrNull(wirePlace?.name);
    if (name === null) return [];
    const searchedPlace: ConversationFileSearchPlace = { name, hitCount: countOf(wirePlace?.hitCount) };
    if (typeof wirePlace?.mountPath === "string") searchedPlace.mountPath = wirePlace.mountPath;
    const placeKey = stringOrNull(wirePlace?.placeKey);
    if (placeKey !== null) searchedPlace.placeKey = placeKey;
    return [searchedPlace];
  });
  const skippedPlaces: ConversationFileSearchSkippedPlace[] = readWireSetElements(wireSearch.skippedPlaces).flatMap((wirePlace) => {
    const name = stringOrNull(wirePlace?.name);
    return name === null
      ? []
      : [{ name, reason: stringOrNull(wirePlace?.reason) ?? "", reasonKind: stringOrNull(wirePlace?.reasonKind) ?? "REFUSED" }];
  });
  const wireResultSets: ConversationFileSearchResultSet[] = readWireSetElements(wireSearch.resultSets).flatMap(mapResultSet);
  const flatHits = readWireSetElements(wireSearch.hits).flatMap(mapHit);
  const hits = flatHits.length > 0 || wireResultSets.length === 0 ? flatHits : wireResultSets.flatMap((resultSet) => resultSet.hits);
  const search: ConversationFileSearch = {
    query: stringOrNull(wireSearch.query) ?? "",
    searchedIn: stringOrNull(wireSearch.searchArguments?.in),
    searchedAt: stringOrNull(wireSearch.searchedAt),
    durationMilliseconds: countOf(wireSearch.durationMilliseconds),
    hitCount: Math.max(countOf(wireSearch.hitCount), hits.length),
    belowCutCount: countOf(wireSearch.belowCutCount),
    isCut: wireSearch.isCut === true,
    searchedPlaces,
    skippedPlaces,
    hits,
    hiddenHitCount: countOf(wireSearch.hiddenHitCount),
    hitsOmittedForSize: countOf(wireSearch.hitsOmittedForSize),
  };
  search.resultSets = wireResultSets.length > 0 ? wireResultSets : fileSearchResultSetsOf(search);
  return search;
};

/** One place's set; a set without a place key is dropped. */
const mapResultSet = (wireResultSet: WireConversationFileSearchResultSet | null | undefined): ConversationFileSearchResultSet[] => {
  const placeKey = stringOrNull(wireResultSet?.placeKey);
  if (!wireResultSet || placeKey === null) return [];
  const hits = readWireSetElements(wireResultSet.hits).flatMap(mapHit);
  return [
    {
      placeKey,
      name: stringOrNull(wireResultSet.name) ?? placeKey,
      mountPath: stringOrNull(wireResultSet.mountPath) ?? "",
      isConnectedDrive: wireResultSet.isConnectedDrive === true,
      status: stringOrNull(wireResultSet.status) ?? "SEARCHED",
      hits,
      hitCount: Math.max(countOf(wireResultSet.hitCount), hits.length),
      hasMore: wireResultSet.hasMore === true,
      continuation: stringOrNull(wireResultSet.continuation),
      isCutByDeadline: wireResultSet.isCutByDeadline === true,
      partialReason: stringOrNull(wireResultSet.partialReason),
      hiddenHitCount: countOf(wireResultSet.hiddenHitCount),
    },
  ];
};
