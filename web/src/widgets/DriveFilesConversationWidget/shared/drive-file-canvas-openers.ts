import { isCanvasId } from "../../../renderer/canvas/canvas-behaviours";
import { type CanvasAnchor, type CanvasIdentity, messageAnchor, pageAnchor } from "../../../renderer/canvas/canvas-state";
import type { DriveFileCard } from "./drive-files";

/**
 * Says which canvas shows a file or folder of one store: the canvas and its instance (`canvasInstanceIdForReference`),
 * or `null` when this entry has none (it then opens in a new tab or only downloads, as without an opener). Pure and
 * cheap: the widget asks on every render of a row.
 */
export type DriveFileCanvasOpener = (card: DriveFileCard) => CanvasIdentity | null;

const registeredOpeners = new Map<string, DriveFileCanvasOpener>();

/** The reference sources a store declared with its opener (`referenceSources`), by store. */
const referenceSourcesDeclaredByStore = new Map<string, readonly string[]>();

/** The host's own mapping of a reference source to a store (`registerDriveFileReferenceSource`), by source. */
const storesMappedByHost = new Map<string, string>();

/** What a store states with its opener besides the opener itself. */
export interface DriveFileCanvasOpenerOptions {
  /**
   * The sources of the references its files carry (`drive` of `drive/812`, `external` of `external/412`) when they
   * differ from the store's name. A file named only by its reference (the files of the owner's message,
   * `AttachedFiles`) finds the opener through them (`readDriveFileCanvasOpenerOfReference`).
   */
  referenceSources?: readonly string[];
}

/**
 * Registers the canvas opener of one drive store (the `store` a `DriveFiles` block names): the entries of that store
 * then open in the canvas beside the chat instead of a new tab. The canvas itself is a registered canvas kind
 * (`registerCanvasKind`, with `openedByWidgets: ["DriveFiles"]`). Call it once per store, outside React, before the
 * first chat; a second call for a store replaces the first (its `referenceSources` too). Stores without an opener keep
 * open-in-a-tab and download. A store whose references carry another source than its name (store `clouddrive`,
 * references `drive/812`) names those sources in `options.referenceSources`, so the files of the owner's message open
 * there as well.
 */
export const registerDriveFileCanvasOpener = (
  store: string,
  opener: DriveFileCanvasOpener,
  options: DriveFileCanvasOpenerOptions = {},
): void => {
  registeredOpeners.set(store, opener);
  if (options.referenceSources !== undefined && options.referenceSources.length > 0) {
    referenceSourcesDeclaredByStore.set(store, [...options.referenceSources]);
  } else {
    referenceSourcesDeclaredByStore.delete(store);
  }
};

/** The opener of a store, or `null` when the store registered none. */
export const readDriveFileCanvasOpener = (store: string): DriveFileCanvasOpener | null =>
  registeredOpeners.get(store) ?? null;

/** Takes a store's opener off again (tests, a host that disconnects its store), with the sources it declared. */
export const unregisterDriveFileCanvasOpener = (store: string): void => {
  registeredOpeners.delete(store);
  referenceSourcesDeclaredByStore.delete(store);
};

/**
 * The host's mapping of a reference source to the store whose opener shows its files: `registerDriveFileReferenceSource(
 * "drive", "clouddrive")` opens `drive/812` of the owner's message in the opener registered under `clouddrive`. For a
 * store whose registration does not declare its `referenceSources`; the host's mapping wins over a declaration. Call it
 * outside React, before the first chat; a second call for a source replaces the first.
 */
export const registerDriveFileReferenceSource = (referenceSource: string, store: string): void => {
  storesMappedByHost.set(referenceSource, store);
};

/** Takes the host's mapping of a reference source off again. */
export const unregisterDriveFileReferenceSource = (referenceSource: string): void => {
  storesMappedByHost.delete(referenceSource);
};

/** The source of a reference: `drive` of `drive/812`; an empty text for a reference without a slash. */
export const referenceSourceOf = (reference: string): string => reference.slice(0, Math.max(reference.indexOf("/"), 0));

/**
 * The store whose opener shows a file named only by its reference, in this order: the store registered under the
 * reference's source itself (`drive` for `drive/812`), the store the host mapped the source to
 * (`registerDriveFileReferenceSource`), the store that declared the source with its opener (`referenceSources`; the
 * first registered wins when two declare one source). `null` when none of them has an opener.
 */
export const driveFileStoreOfReference = (reference: string): string | null => {
  const referenceSource = referenceSourceOf(reference);
  if (referenceSource === "") return null;
  if (registeredOpeners.has(referenceSource)) return referenceSource;
  const mappedStore = storesMappedByHost.get(referenceSource);
  if (mappedStore !== undefined && registeredOpeners.has(mappedStore)) return mappedStore;
  for (const [store, referenceSources] of referenceSourcesDeclaredByStore) {
    if (referenceSources.includes(referenceSource) && registeredOpeners.has(store)) return store;
  }
  return null;
};

/** The opener of a file named only by its reference ({@link driveFileStoreOfReference}), or `null`. */
export const readDriveFileCanvasOpenerOfReference = (reference: string): DriveFileCanvasOpener | null => {
  const store = driveFileStoreOfReference(reference);
  return store === null ? null : readDriveFileCanvasOpener(store);
};

/** The canvas one row of a `DriveFiles` block opens, with its anchor. */
export interface DriveFileCanvasTarget extends CanvasIdentity {
  readonly anchor: CanvasAnchor;
}

/**
 * The canvas a row opens: the store's opener's answer, anchored on the block's message. `store` is the store the
 * `DriveFiles` block names, its opener only; `null` for a file named only by its reference (the files of the owner's
 * message), whose opener is found by {@link driveFileStoreOfReference}. `null` when there is no opener, the opener has no
 * canvas for this entry, the canvas it names is not declared (its kind was never registered) or the block does not
 * know its message yet (a reply still streaming) — the row then keeps its former actions.
 *
 * `pageAnchorAgentSpaceKey` (optional) is the fallback for a message that is not stored yet (the owner's message right
 * after sending): without a message id the canvas is anchored on the page of that agent space instead (`pageAnchor`),
 * as a page-opened canvas — the body loads the file by the reference its instance id carries. Without it, or with a
 * key that is no positive integer, a missing message id still answers `null`.
 */
export const driveFileCanvasTargetOf = (
  store: string | null,
  card: DriveFileCard,
  messageId: string | number | undefined,
  pageAnchorAgentSpaceKey?: number,
): DriveFileCanvasTarget | null => {
  const opener = store === null ? readDriveFileCanvasOpenerOfReference(card.reference) : readDriveFileCanvasOpener(store);
  if (opener === null) return null;
  const numericMessageId = messageId === undefined ? Number.NaN : Number(messageId);
  const hasMessage = Number.isInteger(numericMessageId) && numericMessageId > 0;
  const hasPageFallback =
    pageAnchorAgentSpaceKey !== undefined && Number.isInteger(pageAnchorAgentSpaceKey) && pageAnchorAgentSpaceKey > 0;
  if (!hasMessage && !hasPageFallback) return null;
  const identity = opener(card);
  if (identity === null || !isCanvasId(identity.canvasId) || identity.instanceId === "") return null;
  const anchor = hasMessage ? messageAnchor(numericMessageId) : pageAnchor(pageAnchorAgentSpaceKey!);
  return { canvasId: identity.canvasId, instanceId: identity.instanceId, anchor };
};

/**
 * The widgets whose rows open a file through a store's opener: `DriveFiles` (a row) and `AttachedFiles` (a file of the
 * owner's message). A canvas kind that names one of them as its opener (`openedByWidgets`) is opened by both, so a
 * pointer of either restores while its anchor message still carries one of them.
 */
export const DRIVE_FILE_CANVAS_OPENER_WIDGET_NAMES: readonly string[] = ["DriveFiles", "AttachedFiles"];

/** The opener widget names with the file-opening widgets added when one of them is among them. */
export const withDriveFileCanvasOpenerWidgetNames = (widgetNames: Iterable<string>): Set<string> => {
  const openers = new Set(widgetNames);
  if (DRIVE_FILE_CANVAS_OPENER_WIDGET_NAMES.some((widgetName) => openers.has(widgetName))) {
    for (const widgetName of DRIVE_FILE_CANVAS_OPENER_WIDGET_NAMES) openers.add(widgetName);
  }
  return openers;
};
