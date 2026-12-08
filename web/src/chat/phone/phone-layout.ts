import { useEffect, useState } from "react";
import type { AgentsPhoneLayout } from "../../provider/environment";
import { useAgentsEnvironment } from "../../provider/AgentsProvider";

/** The widest window that gets the chat's phone layout by default, in px (`AgentsPhoneLayout.maxWidthPx`). */
export const AGENTS_PHONE_MAX_WIDTH_PX = 767;

/** How much shorter than the layout window the visible window must be before the chat counts the keyboard as up, in px. */
export const AGENTS_KEYBOARD_UP_THRESHOLD_PX = 120;

/** The widest window of the phone layout: the host's `maxWidthPx`, else `AGENTS_PHONE_MAX_WIDTH_PX`; null while the layout is off. */
export const resolveAgentsPhoneMaxWidthPx = (layout: AgentsPhoneLayout | undefined): number | null => {
  if (layout === undefined) return null;
  const maxWidthPx = layout.maxWidthPx;
  return typeof maxWidthPx === "number" && Number.isFinite(maxWidthPx) && maxWidthPx > 0 ? Math.floor(maxWidthPx) : AGENTS_PHONE_MAX_WIDTH_PX;
};

/** The media query of the phone layout for a widest window (`(max-width: 767px)`). */
export const agentsPhoneMediaQueryOf = (maxWidthPx: number): string => `(max-width: ${maxWidthPx}px)`;

/** Whether a window of this width gets the phone layout; never while the layout is off (`maxWidthPx` null). */
export const isAgentsPhoneWidth = (windowWidthPx: number, maxWidthPx: number | null): boolean =>
  maxWidthPx !== null && windowWidthPx <= maxWidthPx;

const readsPhoneMediaQuery = (query: string): boolean =>
  typeof window !== "undefined" && typeof window.matchMedia === "function" && window.matchMedia(query).matches;

/**
 * Whether the chat shows its phone layout now: the environment's `phoneLayout` is set and the window is at most its
 * `maxWidthPx` wide. Follows the window (a rotation, a resized window). False on the server and without the setting.
 */
export const useAgentsPhoneLayout = (): boolean => {
  const maxWidthPx = resolveAgentsPhoneMaxWidthPx(useAgentsEnvironment().phoneLayout);
  const query = maxWidthPx === null ? null : agentsPhoneMediaQueryOf(maxWidthPx);
  const [isPhone, setPhone] = useState(() => (query === null ? false : readsPhoneMediaQuery(query)));
  useEffect(() => {
    if (query === null || typeof window === "undefined" || typeof window.matchMedia !== "function") {
      setPhone(false);
      return undefined;
    }
    const mediaQueryList = window.matchMedia(query);
    const update = () => setPhone(mediaQueryList.matches);
    update();
    mediaQueryList.addEventListener?.("change", update);
    return () => mediaQueryList.removeEventListener?.("change", update);
  }, [query]);
  return isPhone;
};

/**
 * The height the on-screen keyboard takes from the bottom of the layout window, in px: the layout window's height less
 * the visible window's height and its offset from the top. 0 while the difference is at most
 * `AGENTS_KEYBOARD_UP_THRESHOLD_PX` (a browser bar that hides, a zoom), so only a keyboard counts.
 */
export const agentsKeyboardInsetOf = (layoutHeightPx: number, visualHeightPx: number, visualOffsetTopPx: number): number => {
  const coveredPx = Math.round(layoutHeightPx - visualHeightPx - Math.max(0, visualOffsetTopPx));
  return layoutHeightPx - visualHeightPx > AGENTS_KEYBOARD_UP_THRESHOLD_PX ? Math.max(0, coveredPx) : 0;
};

/**
 * The keyboard's inset while `isEnabled` (`agentsKeyboardInsetOf` over `window.visualViewport`, read on every resize and
 * scroll of the visible window, so the composer follows it frame by frame). 0 without a visual viewport.
 */
export const useAgentsKeyboardInset = (isEnabled: boolean): number => {
  const [keyboardInsetPx, setKeyboardInsetPx] = useState(0);
  useEffect(() => {
    const visualViewport = typeof window === "undefined" ? undefined : window.visualViewport;
    if (!isEnabled || !visualViewport) {
      setKeyboardInsetPx(0);
      return undefined;
    }
    const update = () =>
      setKeyboardInsetPx(agentsKeyboardInsetOf(window.innerHeight, visualViewport.height, visualViewport.offsetTop));
    update();
    visualViewport.addEventListener("resize", update);
    visualViewport.addEventListener("scroll", update);
    return () => {
      visualViewport.removeEventListener("resize", update);
      visualViewport.removeEventListener("scroll", update);
    };
  }, [isEnabled]);
  return keyboardInsetPx;
};
