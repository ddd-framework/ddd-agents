import {
  type KeyboardEvent,
  type PointerEvent as ReactPointerEvent,
  type RefObject,
  useCallback,
  useEffect,
  useRef,
  useState,
} from "react";

/** How far one arrow key moves the edge, in px. */
export const RESIZABLE_SPLIT_KEY_STEP_PX = 24;

/** A limit as a number, or read when it is needed (it depends on a width measured at that moment). */
export type ResizableSplitLimit = number | (() => number);

export interface UseResizableSplitOptions {
  /** The width the host keeps (px), null = its default; leave it out and the hook keeps the width itself. */
  width?: number | null;
  /** Every new width (a drag move, a key, the reset with null). */
  onWidthChange?: (width: number | null) => void;
  /** The width of the default layout in px, the value the separator reports while no width is set; null = not known. */
  defaultWidth?: number | null;
  /** The narrowest the resized part gets (px). */
  minWidth: ResizableSplitLimit;
  /** The widest the resized part gets (px); below `minWidth` it counts as `minWidth`. */
  maxWidth: ResizableSplitLimit;
  /**
   * Where the handle sits on the resized part: `end` (default: its right edge, a column at the start that grows to the
   * right) or `start` (its left edge, a pane at the end that grows to the left, like the canvas). Arrows move the edge
   * the way they point; Home moves it to the start side, End to the end side.
   */
  edge?: "start" | "end";
  /** One arrow key's step in px. Default `RESIZABLE_SPLIT_KEY_STEP_PX`. */
  keyStepPx?: number;
  /** The shown width while no width is set and `defaultWidth` is not known (measured from the page), e.g. at a key press. */
  measureWidth?: () => number | null;
  /**
   * Remembers the width under this key in the browser (localStorage, every access guarded) while the hook keeps the
   * width itself (no `width` option): read when the key is first used, written on every change, removed on the reset.
   * The key may change with the layout (one key per layout state, e.g. a pane without and with a canvas): the hook then
   * shows the width kept under the new key (none: the default, `defaultWidth` of that state) and from then on writes
   * there; each key keeps its own width, also for this page when the browser has no storage.
   */
  storageKey?: string;
  /** No drag, no keys, no reset (the separator stays, `aria-disabled`). */
  disabled?: boolean;
}

/** The props of the separator element (`ResizableSplitHandle` spreads them; a host's own element can too). */
export interface ResizableSplitSeparatorProps {
  ref: RefObject<HTMLDivElement | null>;
  role: "separator";
  "aria-orientation": "vertical";
  "aria-valuemin": number;
  "aria-valuemax": number;
  "aria-valuenow": number | undefined;
  "aria-disabled": boolean | undefined;
  tabIndex: number;
  onPointerDown: (event: ReactPointerEvent<HTMLElement>) => void;
  onKeyDown: (event: KeyboardEvent<HTMLElement>) => void;
  onDoubleClick: () => void;
}

export interface ResizableSplit {
  /** The width set (px), null = the default layout. */
  width: number | null;
  /**
   * The width shown: the set one, else `defaultWidth`, else null — clamped to the limits of this render (a width
   * remembered on a wider window shows at the widest the window allows now). `width` keeps the set value itself.
   */
  shownWidth: number | null;
  /** Sets a width (clamped to the limits) or null for the default. */
  setWidth: (width: number | null) => void;
  /** Back to the default (what a double click does). */
  resetWidth: () => void;
  /** The limits now. */
  readLimits: () => { min: number; max: number };
  /** A pointer drags the edge right now. */
  isDragging: boolean;
  separatorProps: ResizableSplitSeparatorProps;
}

const resolveLimit = (limit: ResizableSplitLimit): number => (typeof limit === "function" ? limit() : limit);

/** A width clamped to the limits and rounded; `max` below `min` counts as `min`. */
export const clampResizableSplitWidth = (width: number, min: number, max: number): number =>
  Math.round(Math.min(Math.max(min, max), Math.max(min, width)));

const readStoredWidth = (storageKey: string | undefined): number | null => {
  if (!storageKey) return null;
  try {
    const raw = typeof window !== "undefined" ? window.localStorage.getItem(storageKey) : null;
    const width = raw === null ? Number.NaN : Number(raw);
    return Number.isFinite(width) && width > 0 ? width : null;
  } catch {
    return null;
  }
};

const writeStoredWidth = (storageKey: string | undefined, width: number | null): void => {
  if (!storageKey) return;
  try {
    if (width === null) window.localStorage.removeItem(storageKey);
    else window.localStorage.setItem(storageKey, String(width));
  } catch {
    // no storage (private window, blocked site data): the width lives for this page only
  }
};

/**
 * The width of one part of a split, driven by a separator: drag it (pointer), move it with the arrows, Home and End,
 * double-click it for the default. Any width the host passes in (with or without a canvas); the package's canvas edge
 * uses it too. The width is committed per move; the host sets it on the resized part.
 */
export const useResizableSplit = (options: UseResizableSplitOptions): ResizableSplit => {
  const { edge = "end", keyStepPx = RESIZABLE_SPLIT_KEY_STEP_PX, storageKey, disabled = false } = options;
  const isControlled = options.width !== undefined;
  // the widths the hook kept on this page, per storage key: switching back to a key shows its width without a new read
  const keptWidthsRef = useRef<Map<string | undefined, number | null>>(new Map());
  const readKeptWidth = (key: string | undefined): number | null => {
    const keptWidths = keptWidthsRef.current;
    if (!keptWidths.has(key)) keptWidths.set(key, readStoredWidth(key));
    return keptWidths.get(key) ?? null;
  };
  const [ownWidth, setOwnWidth] = useState<{ storageKey: string | undefined; width: number | null }>(() => ({
    storageKey,
    width: isControlled ? null : readKeptWidth(storageKey),
  }));
  // a new key (the layout changed): the width kept under it, set during the render so no frame shows the old one
  let ownWidthOfKey = ownWidth.width;
  if (!isControlled && ownWidth.storageKey !== storageKey) {
    ownWidthOfKey = readKeptWidth(storageKey);
    setOwnWidth({ storageKey, width: ownWidthOfKey });
  }
  const width = isControlled ? (options.width ?? null) : ownWidthOfKey;
  const separatorRef = useRef<HTMLDivElement | null>(null);
  const [isDragging, setIsDragging] = useState(false);
  const latest = useRef(options);
  latest.current = options;

  const readLimits = useCallback(() => {
    const min = resolveLimit(latest.current.minWidth);
    return { min, max: Math.max(min, resolveLimit(latest.current.maxWidth)) };
  }, []);

  const setWidth = useCallback(
    (next: number | null) => {
      const { min, max } = readLimits();
      const clamped = next === null ? null : clampResizableSplitWidth(next, min, max);
      if (!isControlled) {
        // the key of the latest render (a drag ends when the key changes, see below)
        const currentStorageKey = latest.current.storageKey;
        keptWidthsRef.current.set(currentStorageKey, clamped);
        setOwnWidth({ storageKey: currentStorageKey, width: clamped });
        writeStoredWidth(currentStorageKey, clamped);
      }
      latest.current.onWidthChange?.(clamped);
    },
    [isControlled, readLimits],
  );
  const resetWidth = useCallback(() => setWidth(null), [setWidth]);

  // What is shown is clamped to the limits now, on every read: a width remembered on a wider window (or a default wider
  // than the window) shows, reports and starts a drag at the widest the window allows. The kept value stays as it was
  // until the reader changes the width, so it returns when the window grows again.
  const { min: renderMin, max: renderMax } = readLimits();
  const unclampedShownWidth = width ?? options.defaultWidth ?? null;
  const shownWidth = unclampedShownWidth === null ? null : clampResizableSplitWidth(unclampedShownWidth, renderMin, renderMax);
  const readShownWidthNow = (): number => {
    const { min, max } = readLimits();
    const unclamped = width ?? latest.current.defaultWidth ?? latest.current.measureWidth?.() ?? null;
    return unclamped === null ? min : clampResizableSplitWidth(unclamped, min, max);
  };

  // a drag that is cut off (unmount) leaves no listener behind
  const stopDragRef = useRef<(() => void) | null>(null);
  useEffect(() => () => stopDragRef.current?.(), []);
  // a new key (the layout changed) ends a running drag: its start width belongs to the old key, so its further moves
  // would overwrite the width kept under the new one
  useEffect(() => {
    if (!isControlled) stopDragRef.current?.();
  }, [isControlled, storageKey]);

  const onPointerDown = (event: ReactPointerEvent<HTMLElement>) => {
    if (disabled || event.button !== 0) return;
    event.preventDefault();
    const handle = event.currentTarget;
    try {
      handle.setPointerCapture(event.pointerId);
    } catch {
      // a pointer the browser does not know (synthetic): the handle still gets the moves over it
    }
    const startX = event.clientX;
    const startWidth = readShownWidthNow();
    const dragStorageKey = latest.current.storageKey;
    setIsDragging(true);
    const move = (moveEvent: PointerEvent) => {
      if (!isControlled && latest.current.storageKey !== dragStorageKey) {
        finish();
        return;
      }
      const moved = moveEvent.clientX - startX;
      setWidth(edge === "start" ? startWidth - moved : startWidth + moved);
    };
    const finish = () => {
      handle.removeEventListener("pointermove", move);
      handle.removeEventListener("pointerup", finish);
      handle.removeEventListener("pointercancel", finish);
      stopDragRef.current = null;
      setIsDragging(false);
    };
    handle.addEventListener("pointermove", move);
    handle.addEventListener("pointerup", finish);
    handle.addEventListener("pointercancel", finish);
    stopDragRef.current = finish;
  };

  const onKeyDown = (event: KeyboardEvent<HTMLElement>) => {
    if (disabled) return;
    const { min, max } = readLimits();
    // the edge moves the way the arrow points: on a start edge left widens, on an end edge right widens
    const grows = edge === "start" ? -1 : 1;
    let next: number | null = null;
    if (event.key === "ArrowLeft") next = readShownWidthNow() - grows * keyStepPx;
    else if (event.key === "ArrowRight") next = readShownWidthNow() + grows * keyStepPx;
    else if (event.key === "Home") next = edge === "start" ? max : min;
    else if (event.key === "End") next = edge === "start" ? min : max;
    if (next === null) return;
    event.preventDefault();
    setWidth(next);
  };

  return {
    width,
    shownWidth,
    setWidth,
    resetWidth,
    readLimits,
    isDragging,
    separatorProps: {
      ref: separatorRef,
      role: "separator",
      "aria-orientation": "vertical",
      "aria-valuemin": Math.round(renderMin),
      "aria-valuemax": Math.round(renderMax),
      "aria-valuenow": shownWidth === null ? undefined : Math.round(shownWidth),
      "aria-disabled": disabled || undefined,
      tabIndex: disabled ? -1 : 0,
      onPointerDown,
      onKeyDown,
      onDoubleClick: () => {
        if (!disabled) resetWidth();
      },
    },
  };
};
