import { extensionOf, type FileFamily, fileFamilyOfContentType, fileFamilyOfExtension } from "@mgamadeus/ddd-admin-ui/files";
import type { FileSearchHitData } from "@mgamadeus/ddd-admin-ui/search-hit";
import { parseDddDateTime } from "@mgamadeus/ddd-web/contract";
import {
  type ConversationFileSearch,
  type ConversationFileSearchHit,
  type ConversationFileSearchResultSet,
  fileSearchResultSetsOf,
} from "../contract/conversation-file-search";
import type { AttachedFile } from "../widgets/AttachedFilesConversationWidget/attached-files";

/** The wire name the backend writes (`FileSearchResultsConversationWidget::WIDGET_TYPE`). */
export const FILE_SEARCH_RESULTS_WIDGET_TYPE = "FileSearchResults";

/** The canvas the whole list opens in (a registered canvas kind, anchored on the block's message). */
export const FILE_SEARCH_RESULTS_CANVAS_ID = "fileSearchResults";

/** Up to this many hits are rows with their passage in the chat (2–5 hits: the hits widget). */
export const FILE_SEARCH_INLINE_ROWS_LIMIT = 5;

/** More hits than the inline limit: this many best rows (without passage) and "All n in the view". */
export const FILE_SEARCH_TOP_ROWS = 3;

/** Mostly pictures: up to this many tiles, the rest as "+N". */
export const FILE_SEARCH_PICTURE_TILES = 11;

/** A read that answers nothing within this time shows a clear failure (with "Try again") instead of loading for ever. */
export const FILE_SEARCH_READ_TIMEOUT_MS = 15000;

/** The fields of a `FileSearchResults` block. */
export interface FileSearchResultsPayload {
  query: string;
  title: string | null;
  display: "inline" | "canvas" | null;
  hitsFromToolCallId: string | null;
}

/**
 * The form the widget takes for a search (board SU-W8): nothing found → `empty`; one file → `single` (the row with
 * its reason); 2–5 → `list` (rows with reason, place and passage); more → `top` (the best three without passage and
 * "All n in the view"); mostly pictures → `grid` (up to 11 tiles, the rest as "+N").
 */
export type FileSearchResultsForm = "empty" | "single" | "list" | "top" | "grid";

const PICTURE_NAME_PATTERN = /\.(?:jpe?g|png|gif|webp|heic|heif|avif|bmp|tiff?)$/i;

/** The payload of a block, or null when it does not decode as an object. */
export const parseFileSearchResultsPayload = (payload: string | undefined): FileSearchResultsPayload | null => {
  if (typeof payload !== "string") return null;
  let parsed: unknown;
  try {
    parsed = JSON.parse(payload);
  } catch {
    return null;
  }
  if (typeof parsed !== "object" || parsed === null || Array.isArray(parsed)) return null;
  const fields = parsed as Record<string, unknown>;
  const text = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);
  const display = fields.display === "inline" || fields.display === "canvas" ? fields.display : null;
  return {
    query: text(fields.query) ?? "",
    title: text(fields.title),
    display,
    hitsFromToolCallId: text(fields.hitsFromToolCallId),
  };
};

/** The hit is a picture: an image type, or a picture's name when the type is not known. */
export const isPictureHit = (hit: ConversationFileSearchHit): boolean =>
  !hit.isFolder && (hit.contentType?.startsWith("image/") ?? PICTURE_NAME_PATTERN.test(hit.name));

/** The family the icon of a hit is drawn by: `FOLDER` for a folder, else by its type, else by its name's extension. */
export const fileFamilyOfHit = (hit: ConversationFileSearchHit): FileFamily | "FOLDER" =>
  hit.isFolder ? "FOLDER" : (fileFamilyOfContentType(hit.contentType) ?? fileFamilyOfExtension(extensionOf(hit.name)));

/** The form of a search (see {@link FileSearchResultsForm}). */
export const fileSearchResultsFormOf = (search: ConversationFileSearch): FileSearchResultsForm => {
  const hitCount = search.hits.length;
  if (hitCount === 0) return "empty";
  if (hitCount === 1) return "single";
  const pictureCount = search.hits.filter(isPictureHit).length;
  if (pictureCount * 2 > hitCount) return "grid";
  return hitCount <= FILE_SEARCH_INLINE_ROWS_LIMIT ? "list" : "top";
};

/** The folders a hit lies in, outermost first (`Team/cards/logo.png` → `["Team", "cards"]`). */
export const placePathOfHit = (hit: ConversationFileSearchHit): string[] => {
  const parts = hit.path.split("/").filter((part) => part !== "");
  if (parts.length > 0 && parts[parts.length - 1] === hit.name) parts.pop();
  if (parts[0] === "drivespaces") parts.shift();
  return parts;
};

/** A hit as the rows and tiles of `@mgamadeus/ddd-admin-ui/search-hit` draw it; `withPassage: false` drops the passage. */
export const toFileSearchHitData = (
  hit: ConversationFileSearchHit,
  options: { withPassage: boolean; thumbnailUrl?: string | null },
): FileSearchHitData => ({
  name: hit.name,
  placePath: placePathOfHit(hit),
  thumbnailUrl: options.thumbnailUrl ?? null,
  isPicture: isPictureHit(hit),
  isBelowCut: hit.isBelowCut,
  rankClass: hit.rankClass,
  matchedBy: hit.matchedBy,
  nameHighlights: hit.nameHighlights,
  passage: options.withPassage ? hit.passage : null,
  passageHighlights: options.withPassage ? hit.passageHighlights : null,
  page: hit.page,
  pageKind: hit.pageKind,
  line: hit.line,
  meaningMatchText: hit.meaningMatchText,
});

/**
 * The moment a stored time names, or null. A DDD date-time comes offsetless in UTC (`2026-12-14 09:04:53`) and is read
 * as UTC; a value with an offset or `Z` is read as given.
 */
export const parseSearchedAt = (searchedAt: string | null): Date | null => parseDddDateTime(searchedAt);

/** The snapshot's time as `HH:MM` in the viewer's zone, or null when the search names none. */
export const formatSnapshotTime = (searchedAt: string | null, locale?: string): string | null => {
  const moment = parseSearchedAt(searchedAt);
  if (moment === null) return null;
  return new Intl.DateTimeFormat(locale, { hour: "2-digit", minute: "2-digit", hour12: false }).format(moment);
};

/**
 * The files of the composer's `AttachedFiles` block after adding the chosen hits: the files already there first, each
 * reference once, at most `maxFiles`.
 */
export const mergeHitsIntoAttachedFiles = (
  attachedFiles: readonly AttachedFile[],
  hits: readonly ConversationFileSearchHit[],
  maxFiles: number,
): AttachedFile[] => {
  const merged: AttachedFile[] = [...attachedFiles];
  for (const hit of hits) {
    if (merged.some((file) => file.reference === hit.reference)) continue;
    const attachedFile: AttachedFile = { reference: hit.reference, name: hit.name, isImage: isPictureHit(hit) };
    if (hit.isFolder) attachedFile.isFolder = true;
    if (hit.sizeBytes !== null && hit.sizeBytes >= 0) attachedFile.size = hit.sizeBytes;
    if (hit.modifiedAt !== null) attachedFile.modifiedAt = hit.modifiedAt;
    merged.push(attachedFile);
  }
  return merged.slice(0, maxFiles);
};

/**
 * The search with the next page of ONE place added to that place's set (hits once each, its count, "more" and
 * continuation of the page); every other set stays as it was. The flat `hits` follow the sets.
 */
export const withNextPageOfPlace = (search: ConversationFileSearch, placeKey: string, nextPage: ConversationFileSearch): ConversationFileSearch => {
  const pageSet = fileSearchResultSetsOf(nextPage).find((resultSet) => resultSet.placeKey === placeKey);
  const resultSets: ConversationFileSearchResultSet[] = fileSearchResultSetsOf(search).map((resultSet) => {
    if (resultSet.placeKey !== placeKey) return resultSet;
    if (!pageSet) return { ...resultSet, hasMore: false, continuation: null };
    const knownReferences = new Set(resultSet.hits.map((hit) => hit.reference));
    const hits = [...resultSet.hits, ...pageSet.hits.filter((hit) => !knownReferences.has(hit.reference))];
    return {
      ...resultSet,
      status: pageSet.status,
      hits,
      hitCount: hits.length,
      hasMore: pageSet.hasMore,
      continuation: pageSet.continuation,
      isCutByDeadline: pageSet.isCutByDeadline,
      partialReason: pageSet.partialReason ?? null,
      hiddenHitCount: resultSet.hiddenHitCount + pageSet.hiddenHitCount,
    };
  });
  return { ...search, resultSets, hits: resultSets.flatMap((resultSet) => resultSet.hits) };
};
