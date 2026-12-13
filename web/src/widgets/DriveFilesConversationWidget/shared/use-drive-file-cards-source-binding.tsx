import type { DriveFileCardsSource } from "./drive-file-cards-source";

const sourceKeys = new WeakMap<DriveFileCardsSource, number>();
let nextSourceKey = 1;

/** A key per source object: a view remounts the binding when the host registers another source. */
export const driveFileCardsSourceKeyOf = (source: DriveFileCardsSource): number => {
  let key = sourceKeys.get(source);
  if (key === undefined) {
    key = nextSourceKey++;
    sourceKeys.set(source, key);
  }
  return key;
};

const SourceBindingHook = ({ useSourceBinding }: { useSourceBinding: () => void }) => {
  useSourceBinding();
  return null;
};

/**
 * Calls the source's `useSourceBinding` while the view is mounted (nothing without a source or without the hook). Render
 * it beside every view that reads through the source — in the chat, a canvas and the read-only view of a conversation —
 * so a source that needs the page's store gets it wherever its cards show.
 */
export const DriveFileCardsSourceBinding = ({ source }: { source: DriveFileCardsSource | null }) =>
  source?.useSourceBinding ? <SourceBindingHook key={driveFileCardsSourceKeyOf(source)} useSourceBinding={source.useSourceBinding} /> : null;
