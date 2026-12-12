// The bottom-bar contract between a host shell (the phone bottom bar with its menu button, e.g. the one of
// `@mgamadeus/ddd-admin-ui`) and the agent composer bar. Neither package imports the other: both read and write the same
// documented names on `<body>`. The literal strings are pinned by `_ddd-bottom-bar-contract.spec.ts`; renaming one breaks
// every shell that writes it.

/** The attribute on `<body>` the shell keeps while it shows a bottom bar: `rest`, `composer` or `other`. Absent: no bottom bar. */
export const DDD_BOTTOM_BAR_ATTRIBUTE = "data-ddd-bottom-bar";

/** At rest: the menu button and the composer pill share the bottom row. */
export const DDD_BOTTOM_BAR_STATE_REST = "rest";
/** The composer has the focus: the menu button steps aside and the composer takes the row above the keyboard. */
export const DDD_BOTTOM_BAR_STATE_COMPOSER = "composer";
/** Another field or layer owns the bottom edge: the bar and the composer hide. */
export const DDD_BOTTOM_BAR_STATE_OTHER = "other";

export type DddBottomBarState =
  | typeof DDD_BOTTOM_BAR_STATE_REST
  | typeof DDD_BOTTOM_BAR_STATE_COMPOSER
  | typeof DDD_BOTTOM_BAR_STATE_OTHER;

/** The width of the shell's menu button, in px, published on `<body>`; the composer ends before it on a phone. */
export const DDD_BOTTOM_BAR_MENU_WIDTH_PROPERTY = "--ddd-bottom-bar-menu-width";
/** Where the content area starts on a wide window (the side menu's or its rail's width); the composer centres after it. */
export const DDD_CONTENT_INSET_LEFT_PROPERTY = "--ddd-content-inset-left";
/** The height the on-screen keyboard covers at the bottom of the layout window, in px. */
export const DDD_KEYBOARD_INSET_PROPERTY = "--ddd-keyboard-inset";
/** How far a bar the host pins to the bottom edge (an action bar) lifts the bottom row, in px; set by the host, read by the shell and the composer. */
export const DDD_BOTTOM_BAR_LIFT_PROPERTY = "--ddd-bottom-bar-lift";

/**
 * Written by the composer on `<body>`: how much of the window's bottom its band takes, in px — the band's height with its
 * offset from the bottom edge (the pill and the mascot, or the face alone in its form); `0px` while it is hidden.
 * Frozen while the phone band rides on the keyboard. A shell pads its content by it, so the last row stays above the
 * band. Removed when the composer unmounts.
 */
export const DDD_COMPOSER_BAND_HEIGHT_PROPERTY = "--ddd-composer-band-height";

/**
 * The event the composer dispatches on `document` whenever its focus changes (`detail.focused`). A shell that keeps
 * the attribute from its own state (e.g. the bottom bar of `@mgamadeus/ddd-admin-ui`) listens to it, so its next write
 * says `composer` too instead of `other` once the keyboard is up.
 */
export const DDD_BOTTOM_BAR_COMPOSER_FOCUS_EVENT = "ddd-bottom-bar-composer-focus";

/** The `detail` of `DDD_BOTTOM_BAR_COMPOSER_FOCUS_EVENT`. */
export interface DddBottomBarComposerFocusDetail {
  focused: boolean;
}

/**
 * The shell's layer for its fixed chrome (top bar, side menu, bottom bar), a `z-index`. The composer band sits one above
 * it, `calc(var(--layer-chrome, 30) + 1)`, so overlays of the shell (sheets, dialogs, popovers) stay above the band.
 */
export const DDD_SHELL_CHROME_LAYER_PROPERTY = "--layer-chrome";

/** The class on `<body>` while an agent window or modal is open: the composer bar and the bottom bar hide. */
export const AGENT_MODAL_OPEN_CLASS_NAME = "agent-modal-open";

/** The custom properties of the contract, in the order the documentation lists them (the layer is apart). */
export const DDD_BOTTOM_BAR_CONTRACT_PROPERTIES = [
  DDD_BOTTOM_BAR_MENU_WIDTH_PROPERTY,
  DDD_CONTENT_INSET_LEFT_PROPERTY,
  DDD_KEYBOARD_INSET_PROPERTY,
  DDD_BOTTOM_BAR_LIFT_PROPERTY,
] as const;

const bodyOrNull = (): HTMLElement | null => (typeof document === "undefined" ? null : document.body);

/** The shell's bottom-bar state now; null while no shell keeps the attribute (no bottom bar) or an unknown value. */
export const readDddBottomBarState = (): DddBottomBarState | null => {
  const value = bodyOrNull()?.getAttribute(DDD_BOTTOM_BAR_ATTRIBUTE);
  return value === DDD_BOTTOM_BAR_STATE_REST || value === DDD_BOTTOM_BAR_STATE_COMPOSER || value === DDD_BOTTOM_BAR_STATE_OTHER
    ? value
    : null;
};

/**
 * The composer's half of the contract: it dispatches `DDD_BOTTOM_BAR_COMPOSER_FOCUS_EVENT` (always, also without a bottom
 * bar), and with the focus it sets the attribute to `composer`, without it back to `rest`.
 * Only while the attribute is present (a shell shows a bottom bar): without it nothing is written. Leaving the focus
 * restores `rest` only from `composer`, so a shell that moved on to `other` meanwhile keeps its state. Answers whether it
 * wrote.
 */
export const markDddBottomBarComposerFocus = (hasFocus: boolean): boolean => {
  const body = bodyOrNull();
  if (body === null) return false;
  // first the event: a shell that keeps the attribute from its own state learns of the focus before anything is written
  const detail: DddBottomBarComposerFocusDetail = { focused: hasFocus };
  document.dispatchEvent(new CustomEvent(DDD_BOTTOM_BAR_COMPOSER_FOCUS_EVENT, { detail }));
  if (!body.hasAttribute(DDD_BOTTOM_BAR_ATTRIBUTE)) return false;
  const current = body.getAttribute(DDD_BOTTOM_BAR_ATTRIBUTE);
  if (hasFocus) {
    if (current === DDD_BOTTOM_BAR_STATE_OTHER || current === DDD_BOTTOM_BAR_STATE_COMPOSER) return false;
    body.setAttribute(DDD_BOTTOM_BAR_ATTRIBUTE, DDD_BOTTOM_BAR_STATE_COMPOSER);
    return true;
  }
  if (current !== DDD_BOTTOM_BAR_STATE_COMPOSER) return false;
  body.setAttribute(DDD_BOTTOM_BAR_ATTRIBUTE, DDD_BOTTOM_BAR_STATE_REST);
  return true;
};
