import { vi } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";

/**
 * Turns the phone layout on for a spec: the environment's `phoneLayout` (with `maxWidthPx` when given) and a window whose
 * media queries say it is a phone (`(max-width: …)` matches; `prefers-reduced-motion` and the touch keyboard as given).
 * Answers the undo.
 */
export const installPhoneLayout = (
  options: { maxWidthPx?: number; isPhoneWidth?: boolean; prefersReducedMotion?: boolean; typesOnTouchKeyboard?: boolean } = {},
): (() => void) => {
  const environmentBefore: AgentsEnvironment = getAgentsEnvironment();
  const matchMediaBefore = window.matchMedia;
  setAgentsEnvironment({ ...environmentBefore, phoneLayout: options.maxWidthPx === undefined ? {} : { maxWidthPx: options.maxWidthPx } });
  window.matchMedia = vi.fn((query: string) => ({
    matches:
      (query.startsWith("(max-width:") && (options.isPhoneWidth ?? true)) ||
      (query === "(prefers-reduced-motion: reduce)" && (options.prefersReducedMotion ?? false)) ||
      (query === "(hover: none) and (pointer: coarse)" && (options.typesOnTouchKeyboard ?? false)),
    media: query,
    onchange: null,
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
    addListener: vi.fn(),
    removeListener: vi.fn(),
    dispatchEvent: vi.fn(),
  })) as unknown as typeof window.matchMedia;
  return () => {
    window.matchMedia = matchMediaBefore;
    setAgentsEnvironment(environmentBefore);
  };
};

/** Lets the sheet's frame and timers run (its slide up on the next frame, its unmount after the slide down). */
export const waitForSheetMotion = (milliseconds = 260): Promise<void> => new Promise((resolve) => setTimeout(resolve, milliseconds));
