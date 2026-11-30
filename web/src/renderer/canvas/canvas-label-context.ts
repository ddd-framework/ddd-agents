import { createContext, useContext, useEffect } from "react";

/**
 * Where a canvas body reports its short name (a file's name, a list's title): the chat hands it to the `SplitView`
 * as `sideLabel`, so a host that frames the canvas (a tab, a card head) can name it. Null outside a canvas pane.
 */
export const CanvasLabelContext = createContext<((label: string | null) => void) | null>(null);

/**
 * Reports the open canvas's short name while the body is mounted; `null` or `undefined` (still loading) reports none.
 * The name is taken back when the body unmounts. Outside a canvas pane it does nothing.
 */
export const useCanvasLabel = (label: string | null | undefined): void => {
  const reportLabel = useContext(CanvasLabelContext);
  const shownLabel = label ?? null;
  useEffect(() => {
    if (reportLabel === null) return undefined;
    reportLabel(shownLabel);
    return () => reportLabel(null);
  }, [reportLabel, shownLabel]);
};
