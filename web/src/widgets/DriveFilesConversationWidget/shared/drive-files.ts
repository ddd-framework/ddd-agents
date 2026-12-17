/**
 * The file card widget `DriveFiles` (`DriveFilesConversationWidget` of the backend): the block the agent writes with
 * `showFiles` names a drive store and file references only (`drive/812`, at most 100) plus an optional headline.
 * The renderer reads the cards through the host's `DriveFileCardsSource` under the viewer's rights, so the block never
 * carries a URL and a viewer without the right sees no file. Pure (no React), so the logic tests cover it.
 */

/** The wire name of the widget (`DriveFilesConversationWidget::WIDGET_TYPE`). */
export const DRIVE_FILES_WIDGET_TYPE = "DriveFiles";

/**
 * The most files of one card (`DriveFilesConversationWidget::MAX_FILES`): the ceiling of the host setting
 * `AI.drives.showFiles.maxFilesPerCard` (default 50).
 */
export const DRIVE_FILES_MAX_FILES = 100;

/** The longest headline the block may carry. */
const DRIVE_FILES_TITLE_MAX_LENGTH = 160;

/** What a `DriveFiles` block asks the store for. */
export interface DriveFilesRequest {
  store: string;
  /** Distinct references in the block's order, at most {@link DRIVE_FILES_MAX_FILES}. */
  references: string[];
  /** The headline above the cards, or `null` for the default one. */
  title: string | null;
  /** The block's self-hydration key (the agent space the card was written in); `null` when the block names none. */
  widgetSelfHydrationKey: number | null;
}

/**
 * One file or folder as the widget draws it: the facts a store's cards read answers, plus short-lived URLs. Date-times
 * are offsetless UTC strings (`Y-m-d H:i:s`) or ISO strings.
 */
export interface DriveFileCard {
  /** The store's reference (`drive/812`). */
  reference: string;
  name: string;
  /** The path inside its store (`out/deck.pptx`); the PDF twin of an office file is found by it. */
  path?: string | null;
  isFolder?: boolean;
  sizeBytes?: number | null;
  contentType?: string | null;
  modifiedAt?: string | null;
  /** A folder's number of entries. */
  childCount?: number | null;
  /** A state the store reports (still being checked, blocked …), shown as a chip; `null` for a readable file. */
  state?: string | null;
  /** A short-lived thumbnail URL (images only). */
  thumbnailUrl?: string | null;
  /** The store's 960 px picture of a picture or of a document's first page (also HEIC, SVG, PDF and Office files). */
  tileUrl?: string | null;
  /** The store's 2048 px picture of a picture (also of one a browser cannot show itself, HEIC or SVG). */
  previewUrl?: string | null;
  /**
   * The first lines of a text, code, CSV or Markdown file as plain text (at most 8 lines and 600 characters, lines
   * joined with `\n`): a card without a picture shows them in its tile as text, never as markup or Markdown.
   */
  previewExcerpt?: string | null;
  /** When the card's URLs expire; a card without one counts as expired. */
  urlsExpireAt?: string | null;
  /** The store's link to the file's place in the host's drive screen (relative path or same-origin URL). */
  openLink?: string | null;
  /** The store's space of the file, for a host href builder. */
  driveSpaceId?: number | null;
  /**
   * Where the file should open (a hit of a file search: its page, slide, sheet or line, 1-based). Read by a store's
   * canvas opener that can open a file at a place (`registerDriveFileCanvasOpener`); absent or null: the start.
   */
  openAtLocation?: DriveFileLocation | null;
  /**
   * A connected drive's file (`external/412`): where it lies for people (the connection, the released folder). Foreign
   * text: shown as text. Absent for a file of the store's own drive.
   */
  placeLabel?: string | null;
  /** A connected drive's file: the provider's drive (`Google Drive`), for "Open in Google Drive". */
  providerName?: string | null;
  /**
   * A connected drive's file: the provider's own https link. Opened in a new tab without opener
   * ({@link safeProviderOpenLink}); never a content URL of the store.
   */
  providerOpenLink?: string | null;
}

/** A place in a file: a page, a slide, a sheet or a line (1-based). */
export interface DriveFileLocation {
  kind: "page" | "slide" | "sheet" | "line";
  number: number;
}

/** A short-lived URL of a card's content. */
export interface DriveFileContent {
  url: string;
  /** The file name a download is saved under; the card's name when omitted. */
  fileName?: string | null;
}

/** The icon family of a card. */
export type DriveFileFamily =
  | "PDF"
  | "SPREADSHEET"
  | "DOCUMENT"
  | "PRESENTATION"
  | "TEXT"
  | "IMAGE"
  | "VECTOR"
  | "VIDEO"
  | "ARCHIVE";

const isRecord = (value: unknown): value is Record<string, unknown> =>
  typeof value === "object" && value !== null && !Array.isArray(value);

/** A positive integer key from a markdown attribute (string) or a block field (number); `null` otherwise. */
const toSelfHydrationKey = (value: unknown): number | null => {
  const key = typeof value === "string" && value.trim() !== "" ? Number(value) : value;
  return typeof key === "number" && Number.isInteger(key) && key > 0 ? key : null;
};

const readPayloadObject = (payload: string | undefined): Record<string, unknown> | null => {
  if (typeof payload !== "string" || payload.trim() === "") return null;
  try {
    const parsed: unknown = JSON.parse(payload);
    return isRecord(parsed) ? parsed : null;
  } catch {
    return null;
  }
};

const readReferences = (value: unknown): string[] => {
  if (!Array.isArray(value)) return [];
  const references: string[] = [];
  for (const candidate of value) {
    if (typeof candidate !== "string") continue;
    const reference = candidate.trim();
    if (reference === "" || references.includes(reference)) continue;
    references.push(reference);
    if (references.length === DRIVE_FILES_MAX_FILES) break;
  }
  return references;
};

/**
 * The request of one `DriveFiles` block, or `null` when it names no store or no reference. The self-hydration key is
 * the block's attribute (`selfHydrationKeyAttribute`), else the payload's field of that name.
 */
export const parseDriveFilesPayload = (
  payload: string | undefined,
  selfHydrationKeyFieldName: string,
  selfHydrationKeyAttribute?: string | number,
): DriveFilesRequest | null => {
  const fields = readPayloadObject(payload);
  if (fields === null) return null;
  const store = typeof fields.store === "string" ? fields.store.trim() : "";
  const references = readReferences(fields.references);
  if (store === "" || references.length === 0) return null;
  const title = typeof fields.title === "string" ? fields.title.trim().slice(0, DRIVE_FILES_TITLE_MAX_LENGTH) : "";
  return {
    store,
    references,
    title: title === "" ? null : title,
    widgetSelfHydrationKey: toSelfHydrationKey(selfHydrationKeyAttribute ?? fields[selfHydrationKeyFieldName]),
  };
};

/** One hydration memory per block content: the store, the space and the references in their order. */
export const buildDriveFilesHydrationKey = (type: string, request: DriveFilesRequest): string =>
  `${type}:${request.store}:${request.widgetSelfHydrationKey ?? ""}:${request.references.join(",")}`;

/** The node id inside a reference (`drive/812` → `812`), or `null` for a reference of another shape. */
export const nodeIdOfReference = (reference: string): string | null => {
  const match = /^[\w-]+\/([\w-]+)$/.exec(reference.trim());
  return match?.[1] ?? null;
};

/** A control character (C0 or DEL): the browser drops tab, line feed and carriage return before it parses a URL. */
const CONTROL_CHARACTER = /[\u0000-\u001f\u007f]/;

/**
 * A connected drive's link at its provider, when it is safe to open in a new tab: an absolute https URL without user
 * info, white space or control characters, at most 2048 characters. `null` otherwise.
 */
export const safeProviderOpenLink = (link: string | null | undefined): string | null => {
  const trimmed = (link ?? "").trim();
  if (trimmed === "" || trimmed.length > 2048 || !/^[\x21-\x7e]+$/.test(trimmed)) return null;
  try {
    const url = new URL(trimmed);
    return url.protocol === "https:" && url.hostname !== "" && url.username === "" && url.password === "" ? trimmed : null;
  } catch {
    return null;
  }
};

/**
 * The card's own link into the host's drive screen, when it is safe to follow inside the app: a path of this origin
 * (`/admin/drive?…`, never protocol-relative `//…`, and with a known `origin` one that resolves to it) or an absolute
 * http(s) URL of `origin`. A link with a control character is refused: `"/\t/evil.example"` reads as a path, but the
 * browser drops the tab and opens `//evil.example`. `null` otherwise.
 */
export const safeDriveFileOpenLink = (link: string | null | undefined, origin: string | null): string | null => {
  const trimmed = (link ?? "").trim();
  if (trimmed === "" || CONTROL_CHARACTER.test(trimmed)) return null;
  if (trimmed.startsWith("/")) {
    if (trimmed.startsWith("//") || trimmed.includes("\\")) return null;
    if (origin === null) return trimmed;
    try {
      return new URL(trimmed, origin).origin === origin ? trimmed : null;
    } catch {
      return null;
    }
  }
  if (origin === null) return null;
  try {
    const url = new URL(trimmed);
    return (url.protocol === "https:" || url.protocol === "http:") && url.origin === origin ? trimmed : null;
  } catch {
    return null;
  }
};

/** Milliseconds of an offsetless UTC `Y-m-d H:i:s` (or ISO) date-time, `null` for anything else. */
export const parseDriveDateTimeMs = (value: string | null | undefined): number | null => {
  const trimmed = (value ?? "").trim();
  if (trimmed === "") return null;
  const match = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/.exec(trimmed);
  if (match) {
    const [, year, month, day, hour, minute, second] = match;
    return Date.UTC(Number(year), Number(month) - 1, Number(day), Number(hour), Number(minute), Number(second ?? 0));
  }
  const parsed = Date.parse(trimmed);
  return Number.isNaN(parsed) ? null : parsed;
};

/** How long before `urlsExpireAt` a URL already counts as expired: the click, the redirect and the bucket's clock. */
const URL_EXPIRY_MARGIN_MS = 30_000;

/**
 * Whether the card's URLs (open, download, thumbnail) are expired at `nowMs`: `urlsExpireAt` is past or within
 * {@link URL_EXPIRY_MARGIN_MS}. A card without an expiry carries no URL to trust and counts as expired.
 */
export const isDriveFileCardExpired = (card: Pick<DriveFileCard, "urlsExpireAt">, nowMs: number): boolean => {
  const expiresAtMs = parseDriveDateTimeMs(card.urlsExpireAt);
  return expiresAtMs === null || expiresAtMs - URL_EXPIRY_MARGIN_MS <= nowMs;
};

const extensionOfName = (name: string): string => {
  const dot = name.lastIndexOf(".");
  return dot > 0 && dot < name.length - 1 ? name.slice(dot + 1).toLowerCase() : "";
};

const FAMILY_BY_EXTENSION: Readonly<Record<string, DriveFileFamily>> = {
  pdf: "PDF",
  xls: "SPREADSHEET",
  xlsx: "SPREADSHEET",
  ods: "SPREADSHEET",
  csv: "SPREADSHEET",
  doc: "DOCUMENT",
  docx: "DOCUMENT",
  odt: "DOCUMENT",
  rtf: "DOCUMENT",
  ppt: "PRESENTATION",
  pptx: "PRESENTATION",
  odp: "PRESENTATION",
  key: "PRESENTATION",
  svg: "VECTOR",
  ai: "VECTOR",
  eps: "VECTOR",
  zip: "ARCHIVE",
  gz: "ARCHIVE",
  tar: "ARCHIVE",
  "7z": "ARCHIVE",
  rar: "ARCHIVE",
};

/** The file family of a card (its icon and colour): by the content type, else by the extension; text otherwise. */
export const driveFileFamilyOf = (file: Pick<DriveFileCard, "name" | "contentType">): DriveFileFamily => {
  const contentType = (file.contentType ?? "").toLowerCase();
  if (contentType === "image/svg+xml") return "VECTOR";
  if (contentType.startsWith("image/")) return "IMAGE";
  if (contentType.startsWith("video/")) return "VIDEO";
  if (contentType === "application/pdf") return "PDF";
  const byExtension = FAMILY_BY_EXTENSION[extensionOfName(file.name ?? "")];
  if (byExtension) return byExtension;
  if (contentType.includes("spreadsheet") || contentType.includes("excel")) return "SPREADSHEET";
  if (contentType.includes("presentation") || contentType.includes("powerpoint")) return "PRESENTATION";
  if (contentType.includes("wordprocessing") || contentType.includes("msword")) return "DOCUMENT";
  if (contentType.includes("zip") || contentType.includes("compressed")) return "ARCHIVE";
  return "TEXT";
};

/** The type a card names: the extension in capitals (`XLSX`), or `null` when the name has none. */
export const driveFileTypeLabelOf = (file: Pick<DriveFileCard, "name">): string | null => {
  const extension = extensionOfName(file.name ?? "");
  return extension === "" ? null : extension.toUpperCase();
};

/** Families a browser tab shows itself from the inline URL; an office file or an archive would only download there. */
const BROWSER_VIEWABLE_FAMILIES: readonly DriveFileFamily[] = ["PDF", "IMAGE", "VECTOR", "VIDEO", "TEXT"];

/** The path of a card without its extension (`out/deck.pptx` → `out/deck`), the name when the card has no path. */
const stemOfCard = (file: Pick<DriveFileCard, "name" | "path">): string => {
  const path = file.path ?? file.name ?? "";
  const extension = extensionOfName(path);
  return extension === "" ? path : path.slice(0, -(extension.length + 1));
};

/**
 * The card "open" shows in a new tab: the card itself when the browser can show it; for an office file (pptx, docx,
 * xlsx …) its PDF twin among the block's cards (same folder, same name, `.pdf`: an agent hands a deck over as pptx and
 * pdf); `null` when there is none, then the card only downloads (no blank tab that turns into a download).
 */
export const driveFileCardToOpen = <Card extends Pick<DriveFileCard, "name" | "path" | "contentType" | "isFolder">>(
  card: Card,
  cards: readonly Card[],
): Card | null => {
  if (card.isFolder) return null;
  if (BROWSER_VIEWABLE_FAMILIES.includes(driveFileFamilyOf(card))) return card;
  const stem = stemOfCard(card);
  return (
    cards.find(
      (other) => other !== card && !other.isFolder && driveFileFamilyOf(other) === "PDF" && stemOfCard(other) === stem,
    ) ?? null
  );
};

/** A file size for people: bytes, KB, MB, GB in the locale's number format, one decimal from KB on (no trailing `,0`). */
export const formatDriveFileSize = (sizeBytes: number, locale?: string | null): string => {
  const units = ["B", "KB", "MB", "GB", "TB"];
  let value = sizeBytes;
  let unitIndex = 0;
  while (value >= 1024 && unitIndex < units.length - 1) {
    value /= 1024;
    unitIndex++;
  }
  const formatted = new Intl.NumberFormat(locale ?? undefined, {
    maximumFractionDigits: unitIndex === 0 ? 0 : 1,
  }).format(value);
  return `${formatted} ${units[unitIndex]}`;
};

/** Picture types every browser shows itself; another picture (HEIC, TIFF) is shown through the store's pictures. */
const BROWSER_PICTURE_CONTENT_TYPES: readonly string[] = ["image/jpeg", "image/png", "image/gif", "image/webp"];

/** Whether a browser shows the card's original picture itself: decided by its type, never by the store's pictures. */
export const isDriveFileBrowserPicture = (file: Pick<DriveFileCard, "contentType">): boolean =>
  BROWSER_PICTURE_CONTENT_TYPES.includes((file.contentType ?? "").toLowerCase().split(";")[0]!.trim());

/** The small picture of a card: its thumbnail, else the store's tile picture (a HEIC or SVG picture has no thumbnail). */
export const driveFileThumbnailUrlOf = (file: Pick<DriveFileCard, "thumbnailUrl" | "tileUrl">): string | null =>
  file.thumbnailUrl || file.tileUrl || null;

/** The most lines of a card's excerpt a tile draws. */
export const DRIVE_FILE_EXCERPT_MAX_LINES = 8;

/** The most characters of a card's excerpt a tile draws. */
export const DRIVE_FILE_EXCERPT_MAX_CHARACTERS = 600;

/**
 * The text a card's tile draws instead of a picture ({@link DriveFileCard.previewExcerpt}): null for a folder, a card
 * with a picture (a picture wins) and an excerpt of white space only; else the excerpt without trailing blank lines,
 * cut to {@link DRIVE_FILE_EXCERPT_MAX_LINES} lines and {@link DRIVE_FILE_EXCERPT_MAX_CHARACTERS} characters. Plain
 * text: the tile puts it into a `<pre>` as a text node.
 */
export const driveFileExcerptOf = (file: Pick<DriveFileCard, "isFolder" | "thumbnailUrl" | "tileUrl" | "previewExcerpt">): string | null => {
  if (file.isFolder || driveFileThumbnailUrlOf(file) !== null || typeof file.previewExcerpt !== "string") return null;
  const lines = file.previewExcerpt.replace(/\r\n?/g, "\n").split("\n").slice(0, DRIVE_FILE_EXCERPT_MAX_LINES);
  const excerpt = Array.from(lines.join("\n").replace(/\s+$/u, "")).slice(0, DRIVE_FILE_EXCERPT_MAX_CHARACTERS).join("");
  return excerpt.trim() === "" ? null : excerpt;
};
