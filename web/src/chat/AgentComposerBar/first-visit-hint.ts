import { useCallback, useState } from "react";

/** The localStorage key of the first-visit bubble when the host names none (`AgentComposerBarFirstVisitHint.storageKey`). */
export const AGENT_COMPOSER_BAR_FIRST_VISIT_HINT_STORAGE_KEY = "agents.composerBar.firstVisitHintSeen";

const readHintSeen = (storageKey: string): boolean => {
  try {
    return typeof window !== "undefined" && window.localStorage.getItem(storageKey) !== null;
  } catch {
    // storage blocked (private mode, a sandboxed frame): the bubble shows, and its dismissal lasts for this page only
    return false;
  }
};

const writeHintSeen = (storageKey: string): void => {
  try {
    window.localStorage.setItem(storageKey, "1");
  } catch {
    // storage blocked: see readHintSeen
  }
};

/**
 * The first-visit bubble beside the mascot: shown while the browser has not seen it (`storageKey` in localStorage) and
 * `isEnabled`; `dismiss()` hides it and remembers it for the browser. Answers `[isShown, dismiss]`.
 */
export const useAgentComposerBarFirstVisitHint = (storageKey: string, isEnabled: boolean): [boolean, () => void] => {
  const [isSeen, setSeen] = useState(() => readHintSeen(storageKey));
  const dismiss = useCallback(() => {
    writeHintSeen(storageKey);
    setSeen(true);
  }, [storageKey]);
  return [isEnabled && !isSeen, dismiss];
};
