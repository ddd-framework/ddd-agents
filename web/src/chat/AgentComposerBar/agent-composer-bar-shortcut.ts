/** The attribute on the editable text of every package composer (`ConversationMessageInput`): what a focus request finds. */
export const AGENTS_COMPOSER_INPUT_ATTRIBUTE = "data-agents-composer-input";

/** How long `focusAgentsComposerInput` waits for a composer to mount (a chat whose chunk still loads), in ms. */
export const AGENTS_COMPOSER_FOCUS_WAIT_MS = 4000;

/** ⌘J on a Mac, Ctrl+J elsewhere; by the physical key, so a keyboard layout does not move it. */
export const isAgentComposerBarShortcut = (event: KeyboardEvent): boolean =>
  (event.metaKey || event.ctrlKey) && !event.altKey && !event.shiftKey && event.code === "KeyJ";

/** The shortcut as a person reads it on this device: "⌘J" on Apple devices, else "Ctrl+J". */
export const agentComposerBarShortcutLabel = (): string =>
  typeof navigator !== "undefined" && /Mac|iPhone|iPad/.test(navigator.userAgent) ? "⌘J" : "Ctrl+J";

const findComposerInput = (scope: ParentNode): HTMLElement | null =>
  scope.querySelector<HTMLElement>(`[${AGENTS_COMPOSER_INPUT_ATTRIBUTE}][contenteditable="true"]`);

/**
 * Puts the caret into a package composer below `scope` (default the document; pass the host's chat window to prefer
 * it), now or as soon as one mounts, for at most `waitMs`. Answers the cancel (a later request or the window closing
 * drops the wait).
 */
export const focusAgentsComposerInput = (
  scope: ParentNode = document,
  waitMs: number = AGENTS_COMPOSER_FOCUS_WAIT_MS,
): (() => void) => {
  const focusNow = (): boolean => {
    const input = findComposerInput(scope);
    if (input === null) return false;
    input.focus();
    return true;
  };
  if (focusNow()) return () => undefined;
  let timer: number | undefined;
  const observer = new MutationObserver(() => {
    if (focusNow()) stop();
  });
  const stop = () => {
    observer.disconnect();
    window.clearTimeout(timer);
  };
  timer = window.setTimeout(stop, waitMs);
  observer.observe(scope instanceof Document ? scope.body : (scope as Node), { childList: true, subtree: true });
  return stop;
};
