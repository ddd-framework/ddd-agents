import {
  type KeyboardEvent as ReactKeyboardEvent,
  type PointerEvent as ReactPointerEvent,
  type ReactNode,
  type RefObject,
  useCallback,
  useEffect,
  useId,
  useLayoutEffect,
  useRef,
  useState,
} from "react";
import { createPortal } from "react-dom";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { claimAgentPhoneLayer } from "./phone-layers";
import { useAgentsKeyboardInset } from "./phone-layout";
import styles from "./agent-sheet.module.scss";

/** How long the sheet slides up (ms); it slides down in `AGENT_SHEET_CLOSE_MS`, a reduced motion fades in `AGENT_SHEET_FADE_MS`. */
export const AGENT_SHEET_OPEN_MS = 240;
export const AGENT_SHEET_CLOSE_MS = 180;
export const AGENT_SHEET_FADE_MS = 120;

/** The share of its height a dragged sheet must still show when let go; below it the sheet closes. */
export const AGENT_SHEET_KEEP_OPEN_SHARE = 0.6;

/** Whether a sheet dragged down by `dragDistancePx` closes when let go: it then shows less than 60 % of its height. */
export const shouldAgentSheetCloseAfterDrag = (dragDistancePx: number, sheetHeightPx: number): boolean =>
  sheetHeightPx > 0 && sheetHeightPx - Math.max(0, dragDistancePx) < sheetHeightPx * AGENT_SHEET_KEEP_OPEN_SHARE;

/** The elements of a sheet the focus moves through with Tab (the trap keeps it inside). */
const FOCUSABLE_SELECTOR =
  'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"]), [contenteditable="true"]';

const prefersReducedMotion = (): boolean =>
  typeof window !== "undefined" && typeof window.matchMedia === "function" && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

export interface AgentSheetProps {
  /** Open or closed; a change slides the sheet up or down (a fade under reduced motion). */
  isOpen: boolean;
  /** The round X, a tap on the veil, a swipe down, Escape (and the system's back, where the host maps it to Escape). */
  onClose: () => void;
  /** The sheet's title (18/24 700): its accessible name too (`aria-labelledby`). */
  title: string;
  /** The title for screen readers only, e.g. where the first line is a tab rail. Default false. */
  isTitleHidden?: boolean;
  /** `data-sheet` on the frame: `history`, `search`, `details`, `team`, `attach` or the host's own word. */
  kind: string;
  /** The whole height: from `env(safe-area-inset-top) + 10px` down; the chat stays a strip above it. Default false: as tall as its content. */
  isFullHeight?: boolean;
  /** A line before the body, after the title (a search field, a tab rail). */
  header?: ReactNode;
  /** The foot's content at the start (e.g. "New chat"); the round X stands at the end. Hidden while the keyboard is up. */
  foot?: ReactNode;
  /** Where the focus goes on open: `title` (default), `first` (the first control of the body) or an element of the host. */
  initialFocus?: "title" | "first" | RefObject<HTMLElement | null>;
  /** The accessible name of the round X; default the text key "Close". */
  closeLabel?: string;
  /** Renders the sheet into this element (`createPortal`) instead of in place, e.g. `document.body` under a transformed ancestor. */
  container?: Element | null;
  className?: string;
  /** `data-testid` of the frame; default `agent-sheet`. */
  testId?: string;
  children?: ReactNode;
}

type SheetPhase = "closed" | "entering" | "open" | "leaving";

/**
 * The bottom sheet of the phone chat: a veil, a surface with 28 px top corners, a grabber, the title, the body and a
 * foot with the round X. One sheet is open at a time (`claimAgentPhoneLayer`); the focus stays inside while it is open
 * and returns to the control that opened it; ↑ and ↓ move between its rows (`AgentSheetRow`, or any element with
 * `data-agents-sheet-row`). It renders in place as a fixed layer, so the `--agents-*` roles of the chat around apply.
 */
export const AgentSheet = (props: AgentSheetProps) => {
  const { isOpen, onClose, title, isTitleHidden = false, kind, isFullHeight = false, header, foot, initialFocus = "title" } = props;
  const { closeLabel, container, className, testId = "agent-sheet", children } = props;
  const [phase, setPhase] = useState<SheetPhase>(isOpen ? "entering" : "closed");
  const [dragDistancePx, setDragDistancePx] = useState(0);
  const dragStartRef = useRef<{ pointerId: number; startY: number } | null>(null);
  const sheetRef = useRef<HTMLDivElement>(null);
  const titleRef = useRef<HTMLHeadingElement>(null);
  const returnFocusRef = useRef<HTMLElement | null>(null);
  const onCloseRef = useRef(onClose);
  onCloseRef.current = onClose;
  const titleId = useId();
  const keyboardInsetPx = useAgentsKeyboardInset(phase !== "closed");

  // Open: mount below the screen, then slide up on the next frame. Closed: slide down, then unmount.
  useLayoutEffect(() => {
    if (isOpen) {
      if (phase === "closed" || phase === "leaving") {
        if (phase === "closed" && typeof document !== "undefined") {
          returnFocusRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        }
        setDragDistancePx(0);
        setPhase("entering");
      }
      return undefined;
    }
    if (phase === "closed" || phase === "leaving") return undefined;
    setPhase("leaving");
    return undefined;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isOpen]);

  useEffect(() => {
    if (phase === "entering") {
      const frame = requestAnimationFrame(() => setPhase("open"));
      return () => cancelAnimationFrame(frame);
    }
    if (phase === "leaving") {
      const timer = window.setTimeout(() => setPhase("closed"), prefersReducedMotion() ? AGENT_SHEET_FADE_MS : AGENT_SHEET_CLOSE_MS);
      return () => window.clearTimeout(timer);
    }
    return undefined;
  }, [phase]);

  // One layer at a time: another sheet that opens closes this one.
  useEffect(() => {
    if (!isOpen) return undefined;
    return claimAgentPhoneLayer(() => onCloseRef.current());
  }, [isOpen]);

  // The focus: into the sheet on open, back to the opener once it is gone.
  useEffect(() => {
    if (phase !== "entering") return;
    const sheet = sheetRef.current;
    if (!sheet) return;
    const target =
      typeof initialFocus === "object"
        ? initialFocus.current
        : initialFocus === "first"
          ? sheet.querySelector<HTMLElement>(`.${styles.body} ${FOCUSABLE_SELECTOR}`)
          : titleRef.current;
    (target ?? titleRef.current)?.focus({ preventScroll: true });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [phase]);
  useEffect(() => {
    if (phase !== "closed") return;
    const opener = returnFocusRef.current;
    returnFocusRef.current = null;
    if (opener && opener.isConnected) opener.focus({ preventScroll: true });
  }, [phase]);

  const handleKeyDown = useCallback((event: ReactKeyboardEvent<HTMLDivElement>) => {
    const sheet = sheetRef.current;
    if (!sheet) return;
    if (event.key === "Escape") {
      // the top layer only: the chat or a dialog behind the sheet does not hear it
      event.stopPropagation();
      event.preventDefault();
      onCloseRef.current();
      return;
    }
    if (event.key === "Tab") {
      const focusables = Array.from(sheet.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR));
      if (focusables.length === 0) {
        event.preventDefault();
        return;
      }
      const first = focusables[0];
      const last = focusables[focusables.length - 1];
      const active = document.activeElement;
      if (event.shiftKey && (active === first || active === titleRef.current || !sheet.contains(active))) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (active === last || !sheet.contains(active))) {
        event.preventDefault();
        first.focus();
      }
      return;
    }
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
      const rows = Array.from(sheet.querySelectorAll<HTMLElement>("[data-agents-sheet-row]")).filter(
        (row) => !(row as HTMLButtonElement).disabled,
      );
      if (rows.length === 0) return;
      const position = rows.findIndex((row) => row === document.activeElement || row.contains(document.activeElement));
      // a field keeps its own arrows unless the focus is on a row already
      if (position === -1 && event.target instanceof HTMLInputElement) {
        if (event.key !== "ArrowDown") return;
      }
      event.preventDefault();
      const next =
        position === -1
          ? event.key === "ArrowDown"
            ? 0
            : rows.length - 1
          : Math.min(rows.length - 1, Math.max(0, position + (event.key === "ArrowDown" ? 1 : -1)));
      rows[next].focus();
    }
  }, []);

  // A swipe down on the grabber band or the title: the sheet follows the finger; let go below 60 % shown, it closes.
  const handleDragStart = (event: ReactPointerEvent<HTMLDivElement>) => {
    if (event.button !== 0) return;
    dragStartRef.current = { pointerId: event.pointerId, startY: event.clientY };
    event.currentTarget.setPointerCapture?.(event.pointerId);
  };
  const handleDragMove = (event: ReactPointerEvent<HTMLDivElement>) => {
    const dragStart = dragStartRef.current;
    if (!dragStart || dragStart.pointerId !== event.pointerId) return;
    setDragDistancePx(Math.max(0, event.clientY - dragStart.startY));
  };
  const handleDragEnd = (event: ReactPointerEvent<HTMLDivElement>) => {
    const dragStart = dragStartRef.current;
    if (!dragStart || dragStart.pointerId !== event.pointerId) return;
    dragStartRef.current = null;
    const distancePx = Math.max(0, event.clientY - dragStart.startY);
    const sheetHeightPx = sheetRef.current?.getBoundingClientRect().height ?? 0;
    if (shouldAgentSheetCloseAfterDrag(distancePx, sheetHeightPx)) onCloseRef.current();
    else setDragDistancePx(0);
  };

  if (phase === "closed") return null;
  const isKeyboardUp = keyboardInsetPx > 0;
  const shownPhase = phase === "entering" ? "closed" : phase === "leaving" ? "closed" : "open";
  const isDragging = dragStartRef.current !== null && dragDistancePx > 0;
  const sheet = (
    <div
      className={classNames(styles.layer, className)}
      data-state={shownPhase}
      data-agents-sheet-layer=""
      style={{ ["--agents-sheet-keyboard-inset" as string]: `${keyboardInsetPx}px` }}
    >
      <div className={styles.veil} aria-hidden onClick={() => onCloseRef.current()} data-testid={`${testId}-veil`} />
      <div
        ref={sheetRef}
        className={classNames(styles.sheet, isFullHeight && styles.sheetFullHeight, isDragging && styles.sheetDragging)}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        data-testid={testId}
        data-sheet={kind}
        data-keyboard-up={isKeyboardUp || undefined}
        style={dragDistancePx > 0 ? { transform: `translateY(${dragDistancePx}px)` } : undefined}
        onKeyDown={handleKeyDown}
      >
        <div
          className={styles.dragArea}
          onPointerDown={handleDragStart}
          onPointerMove={handleDragMove}
          onPointerUp={handleDragEnd}
          onPointerCancel={handleDragEnd}
        >
          <div className={styles.grabberBand} data-testid="agent-sheet-grabber">
            <span className={styles.grabber} aria-hidden />
          </div>
          <h2
            ref={titleRef}
            id={titleId}
            tabIndex={-1}
            className={classNames(styles.title, isTitleHidden && styles.visuallyHidden)}
          >
            {title}
          </h2>
        </div>
        {header !== undefined ? <div className={styles.header}>{header}</div> : null}
        <div className={styles.body}>{children}</div>
        <div className={styles.foot}>
          <div className={styles.footStart}>{foot ?? null}</div>
          <button
            type="button"
            className={styles.close}
            aria-label={closeLabel ?? translateText("Close")}
            title={closeLabel ?? translateText("Close")}
            onClick={() => onCloseRef.current()}
            data-testid="agent-sheet-close"
          >
            <Icon name="close" pixelSize={20} />
          </button>
        </div>
      </div>
    </div>
  );
  return container ? createPortal(sheet, container) : sheet;
};

export interface AgentSheetRowProps {
  /** The row's text (15/20 600), one line with an ellipsis. */
  label: string;
  /** A second line under it (12/16); the row is 56 px high then, else 46. */
  secondLine?: string;
  /** An icon before the label. */
  icon?: ReactNode;
  /** An arrow at the end: the row closes the sheet and opens its target. */
  hasArrow?: boolean;
  /** The row's own end (a time, a "…" button), instead of the arrow. */
  end?: ReactNode;
  /** The selected fill (`--agents-selected`): the open conversation, a search match. */
  isSelected?: boolean;
  disabled?: boolean;
  onSelect: () => void;
  testId?: string;
  className?: string;
}

/** A row of a sheet: a button the arrows of the sheet move through (`data-agents-sheet-row`). */
export const AgentSheetRow = (props: AgentSheetRowProps) => {
  const { label, secondLine, icon, hasArrow = false, end, isSelected = false, disabled = false, onSelect, testId, className } = props;
  return (
    <button
      type="button"
      className={classNames(styles.row, secondLine !== undefined && styles.rowTwoLines, isSelected && styles.rowSelected, className)}
      disabled={disabled}
      aria-current={isSelected ? "true" : undefined}
      data-agents-sheet-row=""
      data-testid={testId}
      onClick={onSelect}
    >
      {icon !== undefined ? <span className={styles.rowIcon}>{icon}</span> : null}
      <span className={styles.rowText}>
        <span className={styles.rowLabel}>{label}</span>
        {secondLine !== undefined ? <span className={styles.rowSecondLine}>{secondLine}</span> : null}
      </span>
      {end ?? (hasArrow ? <Icon name="chevronRight" pixelSize={16} className={styles.rowArrow} /> : null)}
    </button>
  );
};
