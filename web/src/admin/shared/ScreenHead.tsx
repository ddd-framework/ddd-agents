import type { ReactNode } from "react";

/** The slot under a screen's page head: the geometry of admin-ui's `PageFrame` `belowHeader` (12 px under the head). */
export const SCREEN_BELOW_HEADER_CLASS = "-mt-3";

/**
 * A screen's page head and, when given, the host's block under it, placed like `PageFrame`'s `belowHeader`: 12 px under
 * the head (the head's own 24 px margin, pulled up by 12) and 24 px over the screen's first block, whatever spacing the
 * screen's container uses. Without a block it is the head alone, unchanged.
 */
export const ScreenHead = ({ header, belowHeader }: { header: ReactNode; belowHeader?: ReactNode }) => {
  if (belowHeader == null) return <>{header}</>;
  return (
    <div data-slot="screen-head" className="mb-6 flex flex-col">
      {header}
      <div data-slot="screen-below-header" className={SCREEN_BELOW_HEADER_CLASS}>
        {belowHeader}
      </div>
    </div>
  );
};
