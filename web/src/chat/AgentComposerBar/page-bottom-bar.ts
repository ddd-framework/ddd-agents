import { type RefObject, useEffect } from "react";

/**
 * The attribute a page's own bottom bar (a save bar, a bulk-action footer) puts on itself, or on any element while it
 * is shown, to move the agent composer bar out of its way: `face` (or no value) shows the mascot alone in the bottom end
 * corner, `hidden` hides the bar. The bar finds it with `body:has(…)`; no React needed.
 */
export const AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE = "data-agents-page-bottom-bar";

/** The custom property on `<body>` that lifts the composer bar above a page's own bottom bar, in px. */
export const AGENTS_COMPOSER_BAR_PAGE_LIFT_PROPERTY = "--agents-composer-bar-page-lift";

/** What a page's own bottom bar asks of the composer bar. `lift`: stay, standing on top of the page's bar. */
export type AgentComposerBarPageBottomBarMode = "face" | "hidden" | "lift";

/**
 * For a page that pins a bar of its own to the bottom edge, while the component calling it is mounted and `isShown`:
 * `face` and `hidden` set `data-agents-page-bottom-bar` on the element of `pageBarRef` (or on `<body>` without one);
 * `lift` measures that element and publishes its height as `--agents-composer-bar-page-lift` on `<body>`, so the composer
 * bar stands on it. Everything is taken back on unmount.
 */
export const useAgentComposerBarPageBottomBar = (
  mode: AgentComposerBarPageBottomBarMode,
  options: { pageBarRef?: RefObject<HTMLElement | null>; isShown?: boolean } = {},
): void => {
  const { pageBarRef, isShown = true } = options;
  useEffect(() => {
    if (!isShown || typeof document === "undefined") return undefined;
    const pageBar = pageBarRef?.current ?? null;
    if (mode !== "lift") {
      const marked = pageBar ?? document.body;
      marked.setAttribute(AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE, mode);
      return () => marked.removeAttribute(AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE);
    }
    if (pageBar === null) return undefined;
    const publishLift = () =>
      document.body.style.setProperty(AGENTS_COMPOSER_BAR_PAGE_LIFT_PROPERTY, `${Math.ceil(pageBar.getBoundingClientRect().height)}px`);
    publishLift();
    const resizeObserver = typeof ResizeObserver === "undefined" ? null : new ResizeObserver(publishLift);
    resizeObserver?.observe(pageBar);
    return () => {
      resizeObserver?.disconnect();
      document.body.style.removeProperty(AGENTS_COMPOSER_BAR_PAGE_LIFT_PROPERTY);
    };
  }, [mode, pageBarRef, isShown]);
};
