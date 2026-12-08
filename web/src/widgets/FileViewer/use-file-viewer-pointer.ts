import { type PointerEvent as ReactPointerEvent, useRef } from "react";
import type { FileViewerPoint } from "./file-viewer-zoom";

export interface FileViewerPointerOptions {
  isZoomed: boolean;
  /** The stage point (centre = 0, 0) of a pointer position on the page. */
  toStagePoint: (clientX: number, clientY: number) => FileViewerPoint;
  /** A zoomed picture is dragged by this many px. */
  onPan: (deltaX: number, deltaY: number) => void;
  /** Two fingers moved apart or together: the scale changes by `ratio` around `center`. */
  onPinch: (ratio: number, center: FileViewerPoint) => void;
  /** A swipe sideways on a picture that is not zoomed. */
  onSwipe: (direction: "previous" | "next") => void;
  /** A swipe down on a picture that is not zoomed (a phone's way to close). */
  onSwipeDown: () => void;
  /** Two taps or clicks in a row: between "Fit" and 100 %. */
  onDoubleTap: (point: FileViewerPoint) => void;
  /** One tap or click beside the picture, on the veil. */
  onVeilTap: () => void;
}

/** The pointer handlers the stage spreads on its element. */
export interface FileViewerPointerHandlers {
  onPointerDown: (event: ReactPointerEvent<HTMLElement>) => void;
  onPointerMove: (event: ReactPointerEvent<HTMLElement>) => void;
  onPointerUp: (event: ReactPointerEvent<HTMLElement>) => void;
  onPointerCancel: (event: ReactPointerEvent<HTMLElement>) => void;
}

interface TrackedPointer {
  x: number;
  y: number;
  startX: number;
  startY: number;
  /** The pointer went down on the veil beside the picture, not on the picture or a control. */
  startedOnVeil: boolean;
}

/** The most a pointer may travel and still be a tap, in px. */
const TAP_TRAVEL_MAX_PX = 6;
/** The least sideways travel of a swipe to the next or previous picture, in px. */
const SWIPE_TRAVEL_MIN_PX = 48;
/** The least downward travel of a swipe that closes, in px. */
const SWIPE_DOWN_TRAVEL_MIN_PX = 80;
/** The longest pause between the two taps of a double tap, in ms. */
const DOUBLE_TAP_DELAY_MAX_MS = 300;

const distanceOf = (first: TrackedPointer, second: TrackedPointer): number =>
  Math.hypot(first.x - second.x, first.y - second.y);

/**
 * The stage's pointer gestures: drag a zoomed picture, pinch with two fingers, swipe sideways for the next picture,
 * swipe down to close, double tap between "Fit" and 100 %, tap the veil to close. Mouse, pen and touch take one path.
 */
export const useFileViewerPointer = (options: FileViewerPointerOptions): FileViewerPointerHandlers => {
  const optionsRef = useRef(options);
  optionsRef.current = options;
  const pointersRef = useRef(new Map<number, TrackedPointer>());
  const hasPinchedRef = useRef(false);
  const lastTapRef = useRef<{ time: number; x: number; y: number } | null>(null);

  const onPointerDown = (event: ReactPointerEvent<HTMLElement>) => {
    if (event.button !== 0 && event.pointerType === "mouse") return;
    // A control on the stage (an arrow, "Try again") keeps its own click: capturing its pointer would take it away.
    if (event.target instanceof Element && event.target.closest("button") !== null) return;
    event.currentTarget.setPointerCapture?.(event.pointerId);
    pointersRef.current.set(event.pointerId, {
      x: event.clientX,
      y: event.clientY,
      startX: event.clientX,
      startY: event.clientY,
      startedOnVeil: event.target === event.currentTarget,
    });
    if (pointersRef.current.size === 1) hasPinchedRef.current = false;
  };

  const onPointerMove = (event: ReactPointerEvent<HTMLElement>) => {
    const pointers = pointersRef.current;
    const pointer = pointers.get(event.pointerId);
    if (!pointer) return;
    if (pointers.size >= 2) {
      const [first, second] = [...pointers.values()];
      if (!first || !second) return;
      const distanceBefore = distanceOf(first, second);
      pointer.x = event.clientX;
      pointer.y = event.clientY;
      const distanceAfter = distanceOf(first, second);
      if (distanceBefore > 0 && distanceAfter > 0) {
        hasPinchedRef.current = true;
        const center = optionsRef.current.toStagePoint((first.x + second.x) / 2, (first.y + second.y) / 2);
        optionsRef.current.onPinch(distanceAfter / distanceBefore, center);
      }
      return;
    }
    const deltaX = event.clientX - pointer.x;
    const deltaY = event.clientY - pointer.y;
    pointer.x = event.clientX;
    pointer.y = event.clientY;
    if (optionsRef.current.isZoomed) optionsRef.current.onPan(deltaX, deltaY);
  };

  const onPointerUp = (event: ReactPointerEvent<HTMLElement>) => {
    const pointers = pointersRef.current;
    const pointer = pointers.get(event.pointerId);
    if (!pointer) return;
    pointers.delete(event.pointerId);
    if (pointers.size > 0 || hasPinchedRef.current) return;
    const travelX = event.clientX - pointer.startX;
    const travelY = event.clientY - pointer.startY;
    const { isZoomed, onSwipe, onSwipeDown, onDoubleTap, onVeilTap, toStagePoint } = optionsRef.current;
    if (Math.hypot(travelX, travelY) <= TAP_TRAVEL_MAX_PX) {
      const lastTap = lastTapRef.current;
      const now = event.timeStamp;
      if (
        lastTap !== null &&
        now - lastTap.time <= DOUBLE_TAP_DELAY_MAX_MS &&
        Math.hypot(event.clientX - lastTap.x, event.clientY - lastTap.y) <= TAP_TRAVEL_MAX_PX * 4
      ) {
        lastTapRef.current = null;
        onDoubleTap(toStagePoint(event.clientX, event.clientY));
        return;
      }
      lastTapRef.current = { time: now, x: event.clientX, y: event.clientY };
      if (pointer.startedOnVeil) onVeilTap();
      return;
    }
    if (isZoomed) return;
    if (Math.abs(travelX) >= SWIPE_TRAVEL_MIN_PX && Math.abs(travelX) > Math.abs(travelY)) {
      onSwipe(travelX < 0 ? "next" : "previous");
    } else if (travelY >= SWIPE_DOWN_TRAVEL_MIN_PX && travelY > Math.abs(travelX)) {
      onSwipeDown();
    }
  };

  const onPointerCancel = (event: ReactPointerEvent<HTMLElement>) => {
    pointersRef.current.delete(event.pointerId);
  };

  return { onPointerDown, onPointerMove, onPointerUp, onPointerCancel };
};
