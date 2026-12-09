import { useSyncExternalStore } from "react";

/** The width below which a screen counts as a phone (Tailwind's `sm`). */
export const NARROW_SCREEN_MAX_WIDTH_PX = 639;

const NARROW_SCREEN_QUERY = `(max-width: ${NARROW_SCREEN_MAX_WIDTH_PX}px)`;

const readMediaQueryList = (): MediaQueryList | null =>
  typeof window === "undefined" || typeof window.matchMedia !== "function" ? null : window.matchMedia(NARROW_SCREEN_QUERY);

const subscribe = (onChange: () => void): (() => void) => {
  const mediaQueryList = readMediaQueryList();
  if (mediaQueryList === null) return () => undefined;
  mediaQueryList.addEventListener("change", onChange);
  return () => mediaQueryList.removeEventListener("change", onChange);
};

/** The screen is narrower than 640 px (a phone); false on the server and where the browser cannot tell. */
export const useIsNarrowScreen = (): boolean =>
  useSyncExternalStore(
    subscribe,
    () => readMediaQueryList()?.matches ?? false,
    () => false,
  );
