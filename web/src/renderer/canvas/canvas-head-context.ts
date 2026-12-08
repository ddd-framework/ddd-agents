import { createContext, type ReactNode, useContext, useEffect } from "react";

/** An action of a canvas body for the phone layout's action bar ("Download", "Show in files"). */
export interface CanvasAction {
  /** Identifies the action (its key and `data-canvas-action`). */
  id: string;
  /** The label as shown: the host's or the package's translated text. */
  label: string;
  icon?: ReactNode;
  onSelect: () => void;
  disabled?: boolean;
}

/** What a canvas body reports for the head and the action bar of the phone layout's whole-screen canvas. */
export interface CanvasHeadReport {
  setCaption: (caption: string | null) => void;
  setActions: (actions: readonly CanvasAction[]) => void;
}

/** Where a canvas body reports its caption and actions; null outside a canvas pane. */
export const CanvasHeadContext = createContext<CanvasHeadReport | null>(null);

/**
 * Reports the line under the canvas title on a phone (a file's kind and size: "PowerPoint · 2.4 MB"); null or
 * undefined reports none. Taken back when the body unmounts; outside a canvas pane it does nothing. Wider windows do not
 * show it (the body shows its own head there).
 */
export const useCanvasCaption = (caption: string | null | undefined): void => {
  const report = useContext(CanvasHeadContext);
  const shownCaption = caption ?? null;
  useEffect(() => {
    if (report === null) return undefined;
    report.setCaption(shownCaption);
    return () => report.setCaption(null);
  }, [report, shownCaption]);
};

/**
 * Reports the actions of the open canvas for the phone layout: the first two are 48 px buttons at the thumb, the rest
 * go to the "…" of the canvas's top row. Pass a stable array (`useMemo`); taken back when the body unmounts. Outside a
 * canvas pane it does nothing; wider windows do not show them (the body draws its own there).
 */
export const useCanvasActions = (actions: readonly CanvasAction[] | null | undefined): void => {
  const report = useContext(CanvasHeadContext);
  useEffect(() => {
    if (report === null) return undefined;
    report.setActions(actions ?? []);
    return () => report.setActions([]);
  }, [report, actions]);
};

/** How many actions the phone canvas shows as buttons; the further ones go to its "…". */
export const CANVAS_PHONE_SHOWN_ACTION_COUNT = 2;

/** The actions of the phone canvas split into its buttons and the "…" sheet. */
export const splitCanvasPhoneActions = (
  actions: readonly CanvasAction[],
): { shown: readonly CanvasAction[]; more: readonly CanvasAction[] } => ({
  shown: actions.slice(0, CANVAS_PHONE_SHOWN_ACTION_COUNT),
  more: actions.slice(CANVAS_PHONE_SHOWN_ACTION_COUNT),
});
