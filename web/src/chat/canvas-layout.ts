import type { AgentsCanvasLayout } from "../provider/environment";
import { useAgentsEnvironment } from "../provider/AgentsProvider";
import { CANVAS_BOXED_INSET_PX, CHAT_COLUMN_MIN_WIDTH_PX } from "../renderer/canvas/canvas-behaviours";

/** `AgentsCanvasLayout` with every member set: the host's value, else the package's own chrome. */
export interface ResolvedCanvasLayout {
  readonly showsCloseButton: boolean;
  readonly showsDividerToggle: boolean;
  readonly showsNarrowReopenControl: boolean;
  readonly showsResizeHandle: boolean;
  readonly chatColumnMinWidthPx: number;
  readonly boxedInsetPx: number;
  readonly paneSurface: "card" | "none";
}

export const resolveCanvasLayout = (layout: AgentsCanvasLayout | undefined): ResolvedCanvasLayout => ({
  showsCloseButton: layout?.showsCloseButton ?? true,
  showsDividerToggle: layout?.showsDividerToggle ?? true,
  showsNarrowReopenControl: layout?.showsNarrowReopenControl ?? true,
  showsResizeHandle: layout?.showsResizeHandle ?? true,
  chatColumnMinWidthPx: Math.max(0, layout?.chatColumnMinWidthPx ?? CHAT_COLUMN_MIN_WIDTH_PX),
  boxedInsetPx: Math.max(0, layout?.boxedInsetPx ?? CANVAS_BOXED_INSET_PX),
  paneSurface: layout?.paneSurface ?? "card",
});

/** The canvas layout of this subtree's environment (`AgentsEnvironment.canvasLayout`). */
export const useCanvasLayout = (): ResolvedCanvasLayout => resolveCanvasLayout(useAgentsEnvironment().canvasLayout);
