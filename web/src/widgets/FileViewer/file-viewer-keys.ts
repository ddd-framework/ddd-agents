/**
 * The file viewer's keys: ← → previous / next, + − zoom, 0 fit, 1 100 %, Home End first / last, PageUp PageDown
 * previous / next, Esc close. While the picture is zoomed the arrow keys move it.
 */
export const FILE_VIEWER_KEY_ACTIONS = {
  close: "close",
  previous: "previous",
  next: "next",
  first: "first",
  last: "last",
  zoomIn: "zoomIn",
  zoomOut: "zoomOut",
  fit: "fit",
  actualSize: "actualSize",
  panLeft: "panLeft",
  panRight: "panRight",
  panUp: "panUp",
  panDown: "panDown",
} as const;

export type FileViewerKeyAction = (typeof FILE_VIEWER_KEY_ACTIONS)[keyof typeof FILE_VIEWER_KEY_ACTIONS];

/** The action of a key (`KeyboardEvent.key`); null for a key the viewer leaves alone. */
export const fileViewerKeyActionOf = (key: string, isZoomed: boolean): FileViewerKeyAction | null => {
  switch (key) {
    case "Escape":
      return FILE_VIEWER_KEY_ACTIONS.close;
    case "ArrowLeft":
      return isZoomed ? FILE_VIEWER_KEY_ACTIONS.panLeft : FILE_VIEWER_KEY_ACTIONS.previous;
    case "ArrowRight":
      return isZoomed ? FILE_VIEWER_KEY_ACTIONS.panRight : FILE_VIEWER_KEY_ACTIONS.next;
    case "ArrowUp":
      return isZoomed ? FILE_VIEWER_KEY_ACTIONS.panUp : null;
    case "ArrowDown":
      return isZoomed ? FILE_VIEWER_KEY_ACTIONS.panDown : null;
    case "PageUp":
      return FILE_VIEWER_KEY_ACTIONS.previous;
    case "PageDown":
      return FILE_VIEWER_KEY_ACTIONS.next;
    case "Home":
      return FILE_VIEWER_KEY_ACTIONS.first;
    case "End":
      return FILE_VIEWER_KEY_ACTIONS.last;
    case "+":
    case "=":
      return FILE_VIEWER_KEY_ACTIONS.zoomIn;
    case "-":
    case "_":
      return FILE_VIEWER_KEY_ACTIONS.zoomOut;
    case "0":
      return FILE_VIEWER_KEY_ACTIONS.fit;
    case "1":
      return FILE_VIEWER_KEY_ACTIONS.actualSize;
    default:
      return null;
  }
};
