import { useEffect, useState } from "react";

/** How long the scroll must rest before the bar grows back, in ms (`AgentComposerBarProps.restDelayMs`). */
export const AGENT_COMPOSER_BAR_REST_DELAY_MS = 700;

/** A scroll smaller than this, in px, changes nothing (a trackpad's jitter, a focus scroll of a few px). */
export const AGENT_COMPOSER_BAR_SCROLL_THRESHOLD_PX = 8;

/** Within this distance of a scroller's top or end, in px, the bar is full. */
export const AGENT_COMPOSER_BAR_PAGE_EDGE_PX = 24;

/**
 * What the bar follows the scroll of: a host's scrolling element, or (null / absent, the default) every scroll of the
 * page — the window and any inner container, caught in the capture phase on `document`.
 */
export type AgentComposerBarScrollContainer = HTMLElement | null | undefined;

interface ScrollPosition {
  scrollTop: number;
  clientHeight: number;
  scrollHeight: number;
}

const scrollPositionOf = (scroller: HTMLElement | null): ScrollPosition =>
  scroller === null
    ? { scrollTop: window.scrollY, clientHeight: window.innerHeight, scrollHeight: document.documentElement.scrollHeight }
    : { scrollTop: scroller.scrollTop, clientHeight: scroller.clientHeight, scrollHeight: scroller.scrollHeight };

/**
 * Whether the bar shows its compact pill because the page scrolls: compact while a scroller moves down by at least
 * `AGENT_COMPOSER_BAR_SCROLL_THRESHOLD_PX`, full again on the way up, within `AGENT_COMPOSER_BAR_PAGE_EDGE_PX` of the
 * scroller's top or end, and once the scroll rested for `restDelayMs`. Each scroller keeps its own last position, so a
 * page that scrolls an inner container works without configuration. `isHeld` (focus, pointer) keeps it full;
 * `isEnabled` false: never compact.
 */
export const useAgentComposerBarScrollCompact = (options: {
  scrollContainer?: AgentComposerBarScrollContainer;
  restDelayMs?: number;
  isHeld: boolean;
  isEnabled: boolean;
}): boolean => {
  const { scrollContainer, restDelayMs = AGENT_COMPOSER_BAR_REST_DELAY_MS, isHeld, isEnabled } = options;
  const [isScrollingDown, setScrollingDown] = useState(false);

  useEffect(() => {
    if (!isEnabled || typeof window === "undefined" || typeof document === "undefined") {
      setScrollingDown(false);
      return undefined;
    }
    const lastScrollTops = new WeakMap<object, number>();
    // where the page stands when the bar mounts (a reload in the middle of a page): the first small scroll is no jump
    lastScrollTops.set(scrollContainer ?? window, scrollPositionOf(scrollContainer ?? null).scrollTop);
    let restTimer: number | undefined;
    const followScrollOf = (scroller: HTMLElement | null) => {
      const { scrollTop, clientHeight, scrollHeight } = scrollPositionOf(scroller);
      const key: object = scroller ?? window;
      const lastScrollTop = lastScrollTops.get(key) ?? 0;
      const isAtAnEdge =
        scrollTop <= AGENT_COMPOSER_BAR_PAGE_EDGE_PX || scrollTop + clientHeight >= scrollHeight - AGENT_COMPOSER_BAR_PAGE_EDGE_PX;
      if (isAtAnEdge) {
        lastScrollTops.set(key, scrollTop);
        window.clearTimeout(restTimer);
        setScrollingDown(false);
        return;
      }
      if (Math.abs(scrollTop - lastScrollTop) < AGENT_COMPOSER_BAR_SCROLL_THRESHOLD_PX) return;
      lastScrollTops.set(key, scrollTop);
      const isDown = scrollTop > lastScrollTop;
      setScrollingDown(isDown);
      window.clearTimeout(restTimer);
      if (isDown) restTimer = window.setTimeout(() => setScrollingDown(false), restDelayMs);
    };

    if (scrollContainer) {
      const onContainerScroll = () => followScrollOf(scrollContainer);
      scrollContainer.addEventListener("scroll", onContainerScroll, { passive: true });
      return () => {
        scrollContainer.removeEventListener("scroll", onContainerScroll);
        window.clearTimeout(restTimer);
      };
    }
    // A scroll event does not bubble: the capture phase on the document sees the window's and every inner scroller's.
    const onAnyScroll = (event: Event) => {
      const target = event.target;
      followScrollOf(target instanceof HTMLElement && target !== document.documentElement ? target : null);
    };
    document.addEventListener("scroll", onAnyScroll, { passive: true, capture: true });
    return () => {
      document.removeEventListener("scroll", onAnyScroll, { capture: true });
      window.clearTimeout(restTimer);
    };
  }, [scrollContainer, restDelayMs, isEnabled]);

  return isEnabled && isScrollingDown && !isHeld;
};
