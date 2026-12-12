import React, { type CSSProperties, useCallback, useEffect, useRef, useState } from "react";
import { useAgentsTexts } from "../../provider/AgentsProvider";
import { classNames } from "../../provider/class-names";
import { Button } from "../../provider/components";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type { StartedConversation } from "../../contract/conversation";
import type { SendMessageHandler, SendMessageOptions } from "../conversation-send-message";
import {
  ConversationMessageInput,
  type ConversationMessageInputHandle,
  type ConversationMessageInputProps,
} from "../ConversationMessageInput/ConversationMessageInput";
import { AGENTS_PHONE_MAX_WIDTH_PX, agentsPhoneMediaQueryOf, useAgentsKeyboardInset } from "../phone/phone-layout";
import { agentComposerBarShortcutLabel, isAgentComposerBarShortcut } from "./agent-composer-bar-shortcut";
import {
  AGENT_MODAL_OPEN_CLASS_NAME,
  DDD_BOTTOM_BAR_ATTRIBUTE,
  DDD_BOTTOM_BAR_STATE_OTHER,
  DDD_COMPOSER_BAND_HEIGHT_PROPERTY,
  markDddBottomBarComposerFocus,
  readDddBottomBarState,
} from "./ddd-bottom-bar-contract";
import { AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE } from "./page-bottom-bar";
import { AGENT_COMPOSER_BAR_FIRST_VISIT_HINT_STORAGE_KEY, useAgentComposerBarFirstVisitHint } from "./first-visit-hint";
import { type AgentComposerBarScrollContainer, useAgentComposerBarScrollCompact } from "./use-agent-composer-bar-compact";
import styles from "./AgentComposerBar.module.scss";

/**
 * The state of the bar, for the host's mascot rig (the `mascot` render function's argument and the root's
 * `data-agent-composer-bar-state`): `busy` while the host says the agent works (`isBusy`), else `focused` while the input
 * or the mascot has the focus, `compact` while the bar is the short pill, `idle` otherwise.
 */
export type AgentComposerBarState = "idle" | "compact" | "focused" | "busy";

/** The bar with its input (`bar`, default), or the mascot alone in the bottom end corner (`face`). */
export type AgentComposerBarForm = "bar" | "face";

/** The first-visit bubble beside the mascot: shown once per browser until dismissed. */
export interface AgentComposerBarFirstVisitHint {
  /** The bubble's text, already translated by the host. */
  text: string;
  /** The localStorage key that remembers the dismissal. Default `AGENT_COMPOSER_BAR_FIRST_VISIT_HINT_STORAGE_KEY`. */
  storageKey?: string;
}

/** The input's props the bar passes through; the bar owns its form, collapse, send and test id. */
export type AgentComposerBarInputProps = Omit<
  ConversationMessageInputProps,
  "onSendMessage" | "placeholder" | "compact" | "collapsed" | "onCollapsedPillWidthChange" | "testId" | "apiRef" | "sendReplacementWhenEmpty"
>;

export interface AgentComposerBarProps {
  /**
   * What a send does: the host opens its chat with the text as the first message. Answer `false` to keep the text in
   * the input (a refused send). Absent: the bar starts a conversation in `agentSpaceKey` through the conversation client
   * around (`startConversation`) and hands it to `onConversationStarted`, then `onOpenConversation`.
   */
  onSubmit?: SendMessageHandler;
  /** The agent space a send without `onSubmit` starts its conversation in. */
  agentSpaceKey?: number;
  /** A conversation the default send started (see `onSubmit`). */
  onConversationStarted?: (started: StartedConversation) => void;
  /**
   * Opens the host's chat: a click on the mascot (no argument), and after the default send (the started conversation's
   * id). Absent: the mascot is no button.
   */
  onOpenConversation?: (conversationId?: number) => void;
  /** The host's mascot, beside the input outside the pill: a node, or a function of the bar's state. Not interactive itself. */
  mascot?: React.ReactNode | ((state: AgentComposerBarState) => React.ReactNode);
  /** The mascot button's accessible name (with `onOpenConversation`), already translated. Default "Open the conversation". */
  mascotLabel?: string;
  /** The input's placeholder, a text key (translated by the input). Default "Ask anything". */
  placeholder?: string;
  /** `face`: the mascot alone in the bottom end corner (the host's "face only" choice). Default `bar`. */
  form?: AgentComposerBarForm;
  /** Hides the bar (the host's chat route, its chat window open). Hidden, it is out of the tab order. */
  isHidden?: boolean;
  /** The agent works (a run of the host's conversation): the state is `busy`. */
  isBusy?: boolean;
  /** Drawn on the mascot's corner, e.g. the host's count of unread answers. */
  countBadge?: React.ReactNode;
  /** The element whose scroll shrinks the bar; default every scroll of the page (the window and inner containers). */
  scrollContainer?: AgentComposerBarScrollContainer;
  /** How long the scroll must rest before the bar grows back, in ms. Default `AGENT_COMPOSER_BAR_REST_DELAY_MS`. */
  restDelayMs?: number;
  /** The widest window that gets the phone band, in px. Default `AGENTS_PHONE_MAX_WIDTH_PX` (767). */
  phoneMaxWidthPx?: number;
  /** Shown in place of send while the input is empty, e.g. `AgentVoiceChatStartButton` of `@mgamadeus/ddd-agents/voice`. */
  voiceStartButton?: React.ReactNode;
  /** The first-visit bubble beside the mascot. */
  firstVisitHint?: AgentComposerBarFirstVisitHint;
  /** Further props of the input (`actionsSlot`, `actionsSlotStart`, `topSlot`, `hostComposerWidgets`, `onFilesPasted`, …). */
  inputProps?: AgentComposerBarInputProps;
  /** Imperative handle of the input (`focusInput`, `insertTextIntoInput`), e.g. for the host's own shortcut. */
  inputApiRef?: React.Ref<ConversationMessageInputHandle>;
  /**
   * ⌘J / Ctrl+J from anywhere (also inside a text field) puts the caret into the bar's input, which grows a compact bar
   * back. Default false. While the bar shows no input (hidden, `face`), `onKeyboardShortcutWithoutInput` runs instead.
   */
  keyboardShortcut?: boolean;
  /** The shortcut while the bar shows no input, e.g. the host opens its chat and calls `focusAgentsComposerInput()`. */
  onKeyboardShortcutWithoutInput?: () => void;
  className?: string;
  /** Default `agent-composer-bar`; the input's is `<testId>-input`. */
  testId?: string;
}

const useMatchesMediaQuery = (query: string): boolean => {
  const readMatches = () => typeof window !== "undefined" && typeof window.matchMedia === "function" && window.matchMedia(query).matches;
  const [matches, setMatches] = useState(readMatches);
  useEffect(() => {
    if (typeof window === "undefined" || typeof window.matchMedia !== "function") return undefined;
    const mediaQueryList = window.matchMedia(query);
    const update = () => setMatches(mediaQueryList.matches);
    update();
    mediaQueryList.addEventListener?.("change", update);
    return () => mediaQueryList.removeEventListener?.("change", update);
  }, [query]);
  return matches;
};

/**
 * Whether the focus is inside the element, from the native `focusin` / `focusout` (they also see a child another
 * component portals into it); a move between two elements inside never reports false in between.
 */
const useHasFocusWithin = (element: HTMLElement | null): boolean => {
  const [hasFocusWithin, setHasFocusWithin] = useState(false);
  useEffect(() => {
    if (element === null) return undefined;
    const markFocusWithin = () => setHasFocusWithin(true);
    const markFocusGoneUnlessStillWithin = (event: FocusEvent) => {
      if (!element.contains(event.relatedTarget as Node | null)) setHasFocusWithin(false);
    };
    element.addEventListener("focusin", markFocusWithin);
    element.addEventListener("focusout", markFocusGoneUnlessStillWithin);
    return () => {
      element.removeEventListener("focusin", markFocusWithin);
      element.removeEventListener("focusout", markFocusGoneUnlessStillWithin);
    };
  }, [element]);
  return hasFocusWithin;
};

/** Whether something outside the bar hides it now: an open agent window, the shell's `other`, a page bar's `hidden`. */
const isComposerBandHiddenByThePage = (): boolean =>
  document.body.classList.contains(AGENT_MODAL_OPEN_CLASS_NAME) ||
  readDddBottomBarState() === DDD_BOTTOM_BAR_STATE_OTHER ||
  document.querySelector(`[${AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE}="hidden"]`) !== null;

/**
 * The room the band takes at the window's bottom: its layout height and its resolved `bottom` offset, both untouched by
 * the reveal's `transform`; where the offset does not resolve to px, the distance of its top from the window's bottom.
 */
const measureComposerBandRoomPx = (band: HTMLElement): number => {
  const bottomOffsetPx = parseFloat(getComputedStyle(band).bottom);
  return Number.isFinite(bottomOffsetPx) && band.offsetHeight > 0
    ? band.offsetHeight + bottomOffsetPx
    : window.innerHeight - band.getBoundingClientRect().top;
};

/**
 * Publishes `--ddd-composer-band-height` on `<body>`: the window's bottom the band takes (its height and its offset from
 * the bottom edge), `0px` while it is hidden; measured on every resize of the band and the window and whenever the body's
 * class or bottom-bar state changes. `isFrozen` keeps the last value (the phone band on the keyboard). Removed on unmount.
 */
const usePublishComposerBandHeight = (band: HTMLElement | null, isHidden: boolean, isFrozen: boolean): void => {
  const isFrozenRef = useRef(isFrozen);
  isFrozenRef.current = isFrozen;
  useEffect(() => {
    if (band === null || typeof window === "undefined") return undefined;
    const body = document.body;
    let lastValue = "";
    const publish = () => {
      if (isFrozenRef.current) return;
      const heightPx =
        isHidden || isComposerBandHiddenByThePage() ? 0 : Math.max(0, Math.round(measureComposerBandRoomPx(band)));
      const value = `${heightPx}px`;
      if (value === lastValue) return;
      lastValue = value;
      body.style.setProperty(DDD_COMPOSER_BAND_HEIGHT_PROPERTY, value);
    };
    publish();
    const resizeObserver = typeof ResizeObserver === "undefined" ? null : new ResizeObserver(publish);
    resizeObserver?.observe(band);
    // the body's style is left out: the bar writes there itself
    const mutationObserver = typeof MutationObserver === "undefined" ? null : new MutationObserver(publish);
    mutationObserver?.observe(body, { attributes: true, attributeFilter: ["class", DDD_BOTTOM_BAR_ATTRIBUTE, AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE] });
    window.addEventListener("resize", publish);
    // the band slides (compact, the lift): measure again once a transition ends
    band.addEventListener("transitionend", publish);
    return () => {
      resizeObserver?.disconnect();
      mutationObserver?.disconnect();
      window.removeEventListener("resize", publish);
      band.removeEventListener("transitionend", publish);
    };
  }, [band, isHidden, isFrozen]);
  useEffect(
    () => () => {
      document.body?.style.removeProperty(DDD_COMPOSER_BAND_HEIGHT_PROPERTY);
    },
    [],
  );
};

/**
 * The agent's input, always open at the bottom of every page: the host's mascot left of a pill, centred in the content
 * area (after `--ddd-content-inset-left`). While the page scrolls it shrinks to a short pill that shows only the
 * placeholder (or the start of a draft) and grows back once the scroll rested, under the pointer and with the focus.
 *
 * On a phone (window ≤ `phoneMaxWidthPx`) it is a band over the window's width that rests as a 48 px pill; with a host's
 * bottom bar (`body[data-ddd-bottom-bar]`) it ends before the menu button and, with the focus, sets the attribute to
 * `composer` and takes the row above the keyboard. Hidden by `isHidden`, `body[data-ddd-bottom-bar="other"]`,
 * `body.agent-modal-open` and a page bottom bar that asks so (`data-agents-page-bottom-bar`). Colours: the roles
 * `--agents-composer-bar-*`. Mount it once in the shell, outside the page, so a draft survives a page change.
 */
export const AgentComposerBar = (props: AgentComposerBarProps) => {
  const {
    onSubmit,
    agentSpaceKey,
    onConversationStarted,
    onOpenConversation,
    mascot,
    mascotLabel,
    placeholder = "Ask anything",
    form = "bar",
    isHidden = false,
    isBusy = false,
    countBadge,
    scrollContainer,
    restDelayMs,
    phoneMaxWidthPx = AGENTS_PHONE_MAX_WIDTH_PX,
    voiceStartButton,
    firstVisitHint,
    inputProps,
    inputApiRef,
    keyboardShortcut = false,
    onKeyboardShortcutWithoutInput,
    className,
    testId = "agent-composer-bar",
  } = props;

  const texts = useAgentsTexts();
  const conversationClient = useOptionalAgentsConversationClient();
  const isPhone = useMatchesMediaQuery(agentsPhoneMediaQueryOf(phoneMaxWidthPx));
  const [rowElement, setRowElement] = useState<HTMLDivElement | null>(null);
  const [bandElement, setBandElement] = useState<HTMLDivElement | null>(null);
  const hasFocusWithin = useHasFocusWithin(rowElement);
  const [isPointerOverInput, setPointerOverInput] = useState(false);
  const [collapsedPillWidthPx, setCollapsedPillWidthPx] = useState<number | null>(null);
  const isBar = form === "bar";

  const isScrollCompact = useAgentComposerBarScrollCompact({
    scrollContainer,
    restDelayMs,
    isHeld: hasFocusWithin || isPointerOverInput,
    isEnabled: isBar && !isPhone && !isHidden,
  });
  // A phone rests as the pill and grows only with the focus; a wider window shrinks while it scrolls.
  const isCompact = isBar && (isPhone ? !hasFocusWithin : isScrollCompact);
  const state: AgentComposerBarState = isBusy ? "busy" : hasFocusWithin ? "focused" : isCompact ? "compact" : "idle";

  // The contract with a host's bottom bar: the focus event on every change, and `composer` while the input has the
  // focus (the attribute only while it is there). A blur reports only a focus that was reported.
  const reportedFocusRef = useRef(false);
  useEffect(() => {
    if (hasFocusWithin) {
      markDddBottomBarComposerFocus(true);
      reportedFocusRef.current = true;
    } else if (reportedFocusRef.current) {
      markDddBottomBarComposerFocus(false);
      reportedFocusRef.current = false;
    }
  }, [hasFocusWithin]);
  useEffect(
    () => () => {
      if (reportedFocusRef.current) markDddBottomBarComposerFocus(false);
    },
    [],
  );

  // The room the band takes at the window's bottom, for the shell's content padding; kept while the phone band rides
  // on the keyboard.
  usePublishComposerBandHeight(bandElement, isHidden, isPhone && hasFocusWithin);

  // The keyboard's inset where no shell publishes `--ddd-keyboard-inset` (the CSS takes the shell's first).
  const keyboardInsetPx = useAgentsKeyboardInset(isPhone && hasFocusWithin);

  const [isHintShown, dismissHint] = useAgentComposerBarFirstVisitHint(
    firstVisitHint?.storageKey ?? AGENT_COMPOSER_BAR_FIRST_VISIT_HINT_STORAGE_KEY,
    firstVisitHint !== undefined && !isHidden,
  );

  // The bar's own handle of its input, handed on to the host's `inputApiRef` too.
  const ownInputApiRef = useRef<ConversationMessageInputHandle | null>(null);
  const setInputApi = useCallback(
    (handle: ConversationMessageInputHandle | null) => {
      ownInputApiRef.current = handle;
      if (typeof inputApiRef === "function") inputApiRef(handle);
      else if (inputApiRef) (inputApiRef as React.MutableRefObject<ConversationMessageInputHandle | null>).current = handle;
    },
    [inputApiRef],
  );

  const showsInput = isBar && !isHidden;
  const onKeyboardShortcutWithoutInputRef = useRef(onKeyboardShortcutWithoutInput);
  onKeyboardShortcutWithoutInputRef.current = onKeyboardShortcutWithoutInput;
  useEffect(() => {
    if (!keyboardShortcut) return undefined;
    const onKeyDown = (event: KeyboardEvent) => {
      if (!isAgentComposerBarShortcut(event)) return;
      event.preventDefault();
      // the CSS-only hiders leave no input either: a page bar (face or hidden), an open agent window, the shell's `other`
      const isInputTakenAway =
        document.querySelector(`[${AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE}]:not([${AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE}="lift"])`) !== null ||
        document.body.classList.contains(AGENT_MODAL_OPEN_CLASS_NAME) ||
        readDddBottomBarState() === DDD_BOTTOM_BAR_STATE_OTHER;
      if (showsInput && !isInputTakenAway && ownInputApiRef.current?.focusInput) ownInputApiRef.current.focusInput();
      else onKeyboardShortcutWithoutInputRef.current?.();
    };
    document.addEventListener("keydown", onKeyDown);
    return () => document.removeEventListener("keydown", onKeyDown);
  }, [keyboardShortcut, showsInput]);

  const startConversationWithText = useCallback(
    (text: string, options: SendMessageOptions): boolean => {
      if (conversationClient === null || agentSpaceKey === undefined) return false;
      void conversationClient
        .startConversation({
          agentSpaceKey,
          text,
          attachments: options.attachments,
          entryPointKey: options.entryPointKey,
          startSignalText: options.startSignalText,
        })
        .then((started) => {
          onConversationStarted?.(started);
          onOpenConversation?.(started.conversation.id);
        });
      return true;
    },
    [conversationClient, agentSpaceKey, onConversationStarted, onOpenConversation],
  );

  const sendMessage: SendMessageHandler = (text, options) => {
    const accepted = onSubmit ? onSubmit(text, options) : startConversationWithText(text, options);
    if (accepted === false) return false;
    // the chat takes over: the input lets the focus go, so the bar rests again (and the bottom bar returns to `rest`)
    if (document.activeElement instanceof HTMLElement && rowElement?.contains(document.activeElement)) {
      document.activeElement.blur();
    }
    return accepted;
  };

  const renderedMascot = typeof mascot === "function" ? mascot(state) : mascot;
  const hasFace = renderedMascot !== undefined && renderedMascot !== null;
  const mascotAccessibleName = mascotLabel ?? texts.translate("Open the conversation");

  const bandStyle = {
    ...(collapsedPillWidthPx !== null && { "--agents-composer-bar-pill-width": `${collapsedPillWidthPx}px` }),
    ...(keyboardInsetPx > 0 && { "--agents-composer-bar-keyboard-inset": `${keyboardInsetPx}px` }),
  } as CSSProperties;

  return (
    <div
      ref={setBandElement}
      className={classNames(styles.band, isCompact && styles.bandCompact, !hasFace && styles.bandWithoutFace, className)}
      style={bandStyle}
      data-agent-composer-bar=""
      data-agent-composer-bar-state={state}
      data-form={form}
      data-layout={isPhone ? "phone" : "wide"}
      data-focused={hasFocusWithin || undefined}
      data-compact={isCompact || undefined}
      data-hidden={isHidden || undefined}
      inert={isHidden || undefined}
      data-testid={testId}
    >
      <div ref={setRowElement} className={styles.row}>
        {(hasFace || !isBar) && (
          <div className={styles.face} data-testid={`${testId}-face`}>
            {onOpenConversation ? (
              <button
                type="button"
                className={styles.faceButton}
                aria-label={mascotAccessibleName}
                aria-keyshortcuts={keyboardShortcut ? "Meta+J Control+J" : undefined}
                title={keyboardShortcut && !isHintShown ? `${mascotAccessibleName} (${agentComposerBarShortcutLabel()})` : undefined}
                onClick={() => onOpenConversation()}
                data-testid={`${testId}-mascot`}
              >
                {renderedMascot}
              </button>
            ) : (
              <div className={styles.faceButton} data-testid={`${testId}-mascot`}>
                {renderedMascot}
              </div>
            )}
            {countBadge !== undefined && countBadge !== null && countBadge !== false && (
              <span className={styles.countBadge} data-testid={`${testId}-count`}>
                {countBadge}
              </span>
            )}
            {isHintShown && firstVisitHint && (
              <div className={styles.hint} role="status" data-testid={`${testId}-hint`}>
                <span className={styles.hintText}>{firstVisitHint.text}</span>
                <Button
                  variant="muted"
                  size="small"
                  icon="close"
                  rounded
                  ariaLabel={texts.translate("Close")}
                  onClick={dismissHint}
                  testId={`${testId}-hint-close`}
                />
              </div>
            )}
          </div>
        )}
        {isBar && (
          <div
            className={styles.input}
            onPointerEnter={() => setPointerOverInput(true)}
            onPointerLeave={() => setPointerOverInput(false)}
          >
            <ConversationMessageInput
              {...inputProps}
              inputContainerClassName={classNames(styles.inputContainer, inputProps?.inputContainerClassName)}
              compact
              collapsed={isCompact}
              onCollapsedPillWidthChange={setCollapsedPillWidthPx}
              placeholder={placeholder}
              onSendMessage={sendMessage}
              sendReplacementWhenEmpty={voiceStartButton}
              apiRef={setInputApi}
              testId={`${testId}-input`}
            />
          </div>
        )}
      </div>
    </div>
  );
};
