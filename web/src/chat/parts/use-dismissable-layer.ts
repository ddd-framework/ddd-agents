import { type RefObject, useEffect } from "react";

/**
 * Closes an open layer (a menu, a list that drops down) on a pointer down outside `containerRef` and on Escape.
 * Inactive while `isOpen` is false.
 */
export const useDismissableLayer = (containerRef: RefObject<HTMLElement | null>, isOpen: boolean, onDismiss: () => void): void => {
  useEffect(() => {
    if (!isOpen) return undefined;
    const ownerDocument = containerRef.current?.ownerDocument ?? document;
    const onPointerDown = (event: Event) => {
      const container = containerRef.current;
      if (container && event.target instanceof Node && container.contains(event.target)) return;
      onDismiss();
    };
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") onDismiss();
    };
    ownerDocument.addEventListener("pointerdown", onPointerDown);
    ownerDocument.addEventListener("keydown", onKeyDown);
    return () => {
      ownerDocument.removeEventListener("pointerdown", onPointerDown);
      ownerDocument.removeEventListener("keydown", onKeyDown);
    };
  }, [containerRef, isOpen, onDismiss]);
};
