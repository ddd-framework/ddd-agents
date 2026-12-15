import { Button, GlowFrame, Text, Tooltip } from "../../provider/components";
import React, {
  useRef,
  useState,
  KeyboardEvent,
  useEffect,
  useImperativeHandle,
  useCallback,
  useId,
  useLayoutEffect,
  useMemo,
} from "react";
import {
  applyComposerSuggestion,
  filterComposerSuggestions,
  groupComposerSuggestions,
  placeCaretAtOffset,
  readCaretOffset,
  replaceComposerTextRange,
  resolveSuggestionQuery,
  type ComposerDraft,
  type ComposerSuggestion,
  type ComposerSuggestionProvider,
  type ComposerSuggestionRenderState,
  type ComposerTextRange,
  type SuggestionQuery,
} from "./composer-suggestions";
import { ComposerSuggestionList, composerSuggestionOptionId } from "./ComposerSuggestionList";
import { isPasteOfFiles, type PastedFiles, readPastedFiles } from "./pasted-files";
import styles from "./ConversationMessageInput.module.scss";
import type { ConversationAttachmentReference } from "../../contract/conversation";
import { SendMessageHandler } from "../conversation-send-message";
import { useAgentsTexts } from "../../provider/AgentsProvider";
import { classNames } from "../../provider/class-names";
import { ConversationComposerWidget } from "../../renderer/conversation-composer-widget";
import { buildMessageTextWithComposerWidgets } from "../../renderer/composer-widget-fence";
import { conversationWidgetRegistry } from "../../renderer/conversationWidgetRegistry";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetContext";
import { useAgentsPhoneLayout } from "../phone/phone-layout";

// The phone layout (`AgentsEnvironment.phoneLayout`): the pill at rest is 44 px high (its corners half of it), the open
// box has 16 px corners.
const PHONE_REST_RADIUS_PX = 22;
const PHONE_OPEN_RADIUS_PX = 16;

/** Whether the device types on a touch keyboard: there "Return" adds a line and only the send button sends. */
const typesOnTouchKeyboard = (): boolean =>
  typeof window !== "undefined" &&
  typeof window.matchMedia === "function" &&
  window.matchMedia("(hover: none) and (pointer: coarse)").matches;

// Half the one-line compact input (8px padding + the 40px send row + 8px): fully round at rest, and the same corners
// as it grows with the text. The glow and the input share it through --ai-border-radius.
const COMPACT_INPUT_RADIUS_PX = 28;

/**
 * Cap on the message a user can send. Covers the longest legitimate business
 * inputs (pasted homepage copy, article drafts, menus ≈ 8k chars) while blocking
 * accidental huge dumps. Typing and pasting past it stay possible — the text is
 * never trimmed — but sending is blocked until the user edits back under the cap.
 */
export const MAX_MESSAGE_LENGTH = 10000;

/** The character counter stays hidden until the message approaches the cap. */
export const CHARACTER_COUNTER_SHOWN_FROM_LENGTH = Math.floor(MAX_MESSAGE_LENGTH * 0.9);

/**
 * Imperative handle so a host-owned control (e.g. the agent "+" menu's "Generate image" entry)
 * can put text into the input without owning the contentEditable itself.
 */
export interface ConversationMessageInputHandle {
  /** Replaces the input's text and focuses the caret at the end. */
  insertTextIntoInput: (text: string) => void;
  /** Focuses the input, the caret at the end of its text (e.g. after files were dropped on the chat). */
  focusInput?: () => void;
  /**
   * Puts `text` into the draft without replacing the rest: in place of `range` (character offsets into the draft), else
   * at the caret (the draft's end when the input had no caret). The caret stands after the inserted text, the input
   * has the focus, and the suggestions follow the new draft (a host button that inserts "/" opens the list). Never sends.
   */
  insertText?: (text: string, range?: ComposerTextRange) => void;
}

export interface ConversationMessageInputProps {
  /**
   * Callback when a message is submitted. The text already carries every outgoing composer widget's fence;
   * `options.composerWidgets` lists the same widgets (`outgoingComposerWidgets`, then `hostComposerWidgets`).
   */
  onSendMessage?: SendMessageHandler;

  /**
   * Placeholder text for the input
   */
  placeholder?: string;

  /**
   * Whether the input is disabled
   */
  disabled?: boolean;

  /**
   * Theme color for the input
   */
  themeColor?: string;

  /**
   * One-line form: text and send button on the same row inside a pill, growing with the text. The agent dashboard's
   * input; the chat keeps the full form.
   */
  compact?: boolean;

  /**
   * The compact form only: the top slot takes a row of its own above the text and the start cluster stands left of the
   * text instead of in the action row. Default false: the compact layout keeps both where the full form has them.
   */
  compactStackedSlots?: boolean;

  /**
   * Compact only: shrunk to a small glowing pill showing one line, the placeholder or the start of a draft, its buttons
   * hidden but kept (the agent dashboard while the page is scrolled). The host expands it again on hover, focus or at the
   * top of the page.
   */
  collapsed?: boolean;

  /**
   * Compact only: called with the width in px the collapsed pill needs to show the whole translated placeholder on one
   * line, its side padding included, and again whenever that width changes (a font loading, another language). The
   * host gives the pill this width, so the placeholder fits in every language.
   */
  onCollapsedPillWidthChange?: (collapsedPillWidthPx: number) => void;

  /**
   * Whether the AI is currently processing a response
   */
  isProcessing?: boolean;

  /**
   * Test ID for the component
   */
  testId?: string;

  /**
   * Additional CSS classes to apply to the component
   */
  className?: string;

  /**
   * Additional CSS classes on the input's own box (the pill in the compact form), inside its glow. A host's decoration
   * drawn over the input (e.g. a host's file-drop ring) gets the input's exact size this way, and its
   * corners from `var(--ai-border-radius)`.
   */
  inputContainerClassName?: string;

  /**
   * Extra action controls rendered inside the input's bottom action row, left of the send button —
   * e.g. the agent model picker pill.
   */
  actionsSlot?: React.ReactNode;

  /**
   * Action controls pinned to the LEFT edge of the bottom action row (the `actionsSlot` cluster
   * stays right, next to the send button) — e.g. the agent "+" attachments menu. In the compact form with
   * `compactStackedSlots` they stand left of the text, on its row.
   */
  actionsSlotStart?: React.ReactNode;

  /**
   * Host-owned content rendered above the editable text area, inside the input container —
   * attachment preview cards, validation error boxes, selection chips. Each injected block owns
   * its reveal/collapse animation. In the compact form with `compactStackedSlots` it takes a row of its own above the
   * text.
   */
  topSlot?: React.ReactNode;

  /** Shown in place of the send button while there is nothing to send — e.g. the button that starts a voice chat. */
  sendReplacementWhenEmpty?: React.ReactNode;

  /** Painted behind the input, over its whole box — e.g. the voice glow of a running voice chat. */
  glowUnderlay?: React.ReactNode;

  /**
   * Hard send gate: blocks the send button AND Enter while true, but keeps the text editable
   * (unlike `disabled`/`isProcessing`). The host sets it e.g. while attachment uploads run.
   */
  sendDisabled?: boolean;

  /**
   * Uploaded media-library images that ride along in `onSendMessage`'s options object (`attachments`)
   * on the next send. Owned and cleared by the host; ConversationMessageInput only forwards them.
   */
  outgoingAttachmentImages?: ConversationAttachmentReference[];

  /**
   * Composer widgets the HOST holds outside the widget context (e.g. a widget built from the files the host uploaded
   * through its own control), sent exactly like `outgoingComposerWidgets`: their fences follow the
   * context's own in the message text and in `options.composerWidgets`. Owned and cleared by the host; Backspace never
   * touches them.
   */
  hostComposerWidgets?: ConversationComposerWidget[];

  /**
   * Composer widgets that ride along on the next send — mirrors `outgoingAttachmentImages`. On send their fences
   * are appended to the typed text (`buildMessageTextWithComposerWidgets`) and they ride along in `onSendMessage`'s
   * options object (`composerWidgets`); a widget-only send (empty typed text) is allowed. Backspace on an empty
   * input removes the last part / widget via the widget context directly (`useConversationWidgetContext`).
   */
  outgoingComposerWidgets?: ConversationComposerWidget[];

  /** Called right after a successful send — the host clears the composer widgets it owns. */
  onComposerWidgetsSent?: () => void;

  /** Imperative handle for host-owned controls to put text into the input. */
  apiRef?: React.Ref<ConversationMessageInputHandle>;

  /**
   * Files pasted into the input (Cmd/Ctrl+V of a screenshot, of copied pictures, of files copied in the file manager),
   * read by `readPastedFiles`: the host attaches them as it attaches dropped or picked files. A copy out of an office
   * program or a web page stays text (`isPasteOfFiles`); a pasted folder arrives as a name in `unreadableNames` (a
   * browser hands over no folder content on a paste). Absent: a paste takes its plain text only.
   */
  onFilesPasted?: (pasted: PastedFiles) => void;

  /**
   * Every change of the draft: its text and the caret's offset into it, after typing, a caret move (keys, click) and
   * an `insertText`. A notification only; the input keeps its draft.
   */
  onDraftChange?: (draft: ComposerDraft) => void;

  /**
   * The suggestions of the composer (slash commands, mentions): when its `trigger` finds a query before the caret, the
   * input lists what `getSuggestions` answers, narrowed by the query and grouped (groups in the order of their first
   * entry), above the text. ↑ ↓ move, Enter or Tab take the active entry (its `insertText` in place of its range), Esc
   * closes the list until the draft changes; a click takes an entry. The list is a listbox the text names as active
   * (`aria-activedescendant`).
   */
  suggestionProvider?: ComposerSuggestionProvider;

  /** Draws one entry of the list (inside the package's option); default its label and its detail. */
  renderSuggestion?: (suggestion: ComposerSuggestion, state: ComposerSuggestionRenderState) => React.ReactNode;
}

export const ConversationMessageInput = (props: ConversationMessageInputProps) => {
  const {
    onSendMessage,
    placeholder = "Ask anything",
    disabled = false,
    isProcessing = false,
    testId = "chat-input",
    className,
    inputContainerClassName,
    actionsSlot,
    actionsSlotStart,
    topSlot,
    sendReplacementWhenEmpty,
    glowUnderlay,
    sendDisabled = false,
    outgoingAttachmentImages,
    hostComposerWidgets,
    outgoingComposerWidgets,
    onComposerWidgetsSent,
    apiRef,
    compact = false,
    compactStackedSlots = false,
    collapsed = false,
    onCollapsedPillWidthChange,
    onFilesPasted,
    onDraftChange,
    suggestionProvider,
    renderSuggestion,
  } = props;

  const { removeComposerWidget, replaceComposerWidgetFields } = useConversationWidgetContext();

  const [inputValue, setInputValue] = useState("");
  const inputRef = useRef<HTMLSpanElement>(null);
  const isComposingRef = useRef(false);
  // Through the texts of this subtree (an `AgentsProvider` environment's `texts`, else the app-wide ones).
  const texts = useAgentsTexts();
  const translatedPlaceholder = useMemo(() => texts.translate(placeholder), [texts, placeholder]);
  // The send button shows only an icon: its accessible name comes from the package's texts.
  const sendButtonAccessibleName = texts.translate("Send message");
  const collapsedPillSizerRef = useRef<HTMLSpanElement>(null);
  const measuresCollapsedPillWidth = compact && !!onCollapsedPillWidthChange;
  const isCompactStacked = compact && compactStackedSlots;

  // The phone layout (never for the compact form): at rest a 44 px pill with the paperclip beside it; open (the text
  // has the focus, or the composer holds text, files or composer widgets, or a turn runs) the box with the tools row.
  const isPhoneLayout = useAgentsPhoneLayout() && !compact;
  const [isTextEngaged, setTextEngaged] = useState(false);
  const pointerDownInsideRef = useRef(false);
  const composerRootRef = useRef<HTMLDivElement>(null);
  const [topSlotElement, setTopSlotElement] = useState<HTMLDivElement | null>(null);
  const [holdsTopSlotContent, setHoldsTopSlotContent] = useState(false);
  useEffect(() => {
    if (!isPhoneLayout || topSlotElement === null) {
      setHoldsTopSlotContent(false);
      return undefined;
    }
    const measure = () => setHoldsTopSlotContent(topSlotElement.getBoundingClientRect().height > 0);
    measure();
    if (typeof ResizeObserver === "undefined") return undefined;
    const observer = new ResizeObserver(measure);
    observer.observe(topSlotElement);
    return () => observer.disconnect();
  }, [isPhoneLayout, topSlotElement]);
  // A tap outside the composer while the text has no focus lets it rest again (a tap on the paperclip keeps it open).
  useEffect(() => {
    if (!isPhoneLayout || !isTextEngaged) return undefined;
    const onPointerDown = (event: PointerEvent) => {
      const composerRoot = composerRootRef.current;
      if (composerRoot && event.target instanceof Node && composerRoot.contains(event.target)) return;
      if (document.activeElement === inputRef.current) return;
      setTextEngaged(false);
    };
    document.addEventListener("pointerdown", onPointerDown);
    return () => document.removeEventListener("pointerdown", onPointerDown);
  }, [isPhoneLayout, isTextEngaged]);

  const isMessageTooLong = inputValue.length > MAX_MESSAGE_LENGTH;
  // Every composer widget the next send carries: the widget context's own, then the host's.
  const composerWidgetsToSend = [...(outgoingComposerWidgets ?? []), ...(hostComposerWidgets ?? [])];
  // Text OR at least one composer widget is enough to send (a fence-only message is allowed).
  const hasSendableContent = inputValue.trim() !== "" || composerWidgetsToSend.length > 0;
  const isPhoneOpen =
    isPhoneLayout && (isTextEngaged || inputValue !== "" || composerWidgetsToSend.length > 0 || holdsTopSlotContent || isProcessing);
  const phoneComposerState = isPhoneLayout ? (isPhoneOpen ? "open" : "rest") : undefined;

  const focusInputAtEnd = () => {
    if (!inputRef.current) return;
    inputRef.current.focus();
    const sel = window.getSelection();
    const range = document.createRange();
    range.selectNodeContents(inputRef.current);
    range.collapse(false);
    sel?.removeAllRanges();
    sel?.addRange(range);
  };

  const setInputText = (text: string) => {
    setInputValue(text);
    if (inputRef.current) {
      inputRef.current.textContent = text;
      focusInputAtEnd();
    }
  };

  // ── Draft notifications and suggestions ────────────────────────────────────────────────────────────────────────
  const suggestionListboxId = `${useId()}-suggestions`;
  const lastDraftRef = useRef<ComposerDraft>({ text: "", caret: 0 });
  const onDraftChangeRef = useRef(onDraftChange);
  onDraftChangeRef.current = onDraftChange;
  const suggestionProviderRef = useRef(suggestionProvider);
  suggestionProviderRef.current = suggestionProvider;
  const [suggestionQuery, setSuggestionQuery] = useState<SuggestionQuery | null>(null);
  const [suggestions, setSuggestions] = useState<ComposerSuggestion[]>([]);
  const [activeSuggestionIndex, setActiveSuggestionIndex] = useState(0);
  // The draft text the list was closed for (Esc, an accepted entry): it stays closed until the text changes.
  const dismissedSuggestionTextRef = useRef<string | null>(null);
  const suggestionRequestRef = useRef(0);

  const closeSuggestions = useCallback(() => {
    suggestionRequestRef.current += 1;
    setSuggestionQuery(null);
    setSuggestions([]);
    setActiveSuggestionIndex(0);
  }, []);

  /** Looks for a query in the draft and asks the provider; a newer draft drops an older answer. */
  const refreshSuggestions = useCallback(
    (draft: ComposerDraft) => {
      const provider = suggestionProviderRef.current;
      if (!provider) return;
      if (dismissedSuggestionTextRef.current !== null && dismissedSuggestionTextRef.current !== draft.text) dismissedSuggestionTextRef.current = null;
      const query = dismissedSuggestionTextRef.current === null ? resolveSuggestionQuery(provider.trigger, draft.text, draft.caret) : null;
      if (query === null) {
        closeSuggestions();
        return;
      }
      const request = (suggestionRequestRef.current += 1);
      const takeAnswer = (answer: ComposerSuggestion[]) => {
        if (request !== suggestionRequestRef.current) return;
        const shown = filterComposerSuggestions(answer, query.query);
        // the order shown is the grouped order: the active position counts through it
        setSuggestions(groupComposerSuggestions(shown).flatMap((group) => group.suggestions));
        setSuggestionQuery(query);
        setActiveSuggestionIndex(0);
      };
      let answer: ComposerSuggestion[] | Promise<ComposerSuggestion[]>;
      try {
        answer = provider.getSuggestions(query);
      } catch {
        closeSuggestions();
        return;
      }
      if (Array.isArray(answer)) takeAnswer(answer);
      else
        void Promise.resolve(answer).then(takeAnswer, () => {
          if (request === suggestionRequestRef.current) closeSuggestions();
        });
    },
    [closeSuggestions],
  );

  /** The draft moved (typing, a caret move, an insert): tells the host and follows it with the suggestions. */
  const followDraft = useCallback(
    (draft: ComposerDraft) => {
      const lastDraft = lastDraftRef.current;
      if (lastDraft.text === draft.text && lastDraft.caret === draft.caret) return;
      lastDraftRef.current = draft;
      onDraftChangeRef.current?.(draft);
      refreshSuggestions(draft);
    },
    [refreshSuggestions],
  );

  const readDraft = (): ComposerDraft => {
    const element = inputRef.current;
    const text = element?.textContent ?? "";
    if (!element || document.activeElement !== element) return { text, caret: Math.min(lastDraftRef.current.caret, text.length) };
    return { text, caret: readCaretOffset(element) };
  };

  /** Sets the draft and the caret (focusing the input) and follows it. */
  const setDraft = (draft: ComposerDraft) => {
    setInputValue(draft.text);
    const element = inputRef.current;
    if (element) {
      element.textContent = draft.text;
      element.focus();
      placeCaretAtOffset(element, draft.caret);
    }
    followDraft(draft);
  };

  const insertText = (text: string, range?: ComposerTextRange) => {
    const current = readDraft();
    setDraft(replaceComposerTextRange(current.text, range ?? { start: current.caret, end: current.caret }, text));
  };

  const acceptSuggestion = (suggestion: ComposerSuggestion) => {
    if (suggestionQuery === null) return;
    const draft = applyComposerSuggestion(readDraft(), suggestion, suggestionQuery);
    // the inserted entry may still read as a query ("/commit"): the list stays closed until the draft changes again
    dismissedSuggestionTextRef.current = draft.text;
    closeSuggestions();
    setDraft(draft);
  };

  const isSuggestionListOpen = suggestionProvider !== undefined && suggestionQuery !== null && suggestions.length > 0;

  useImperativeHandle(apiRef, () => ({
    insertTextIntoInput: (text: string) => {
      setInputText(text);
      followDraft({ text, caret: text.length });
    },
    focusInput: focusInputAtEnd,
    insertText,
  }));

  const handleSendMessage = () => {
    const messageText = buildMessageTextWithComposerWidgets(inputValue, composerWidgetsToSend);
    if (!messageText || disabled || isProcessing || isMessageTooLong || sendDisabled) return;

    const accepted = onSendMessage?.(messageText, {
      attachments: outgoingAttachmentImages?.length ? outgoingAttachmentImages : undefined,
      composerWidgets: composerWidgetsToSend.length ? composerWidgetsToSend : undefined,
    });
    // A refused send (a closed conversation, a start still in flight) keeps the text and every composer widget.
    if (accepted === false) return;
    onComposerWidgetsSent?.();
    setInputValue("");
    if (inputRef.current) {
      inputRef.current.textContent = "";
    }
    followDraft({ text: "", caret: 0 });
  };

  // Backspace on an EMPTY input removes the last removable part of the last composer widget (declared via the
  // registry's `removeLastPartFromComposerWidgetFields`), or the whole widget when the entry omits it / nothing is
  // left. Mutates through the widget context directly — `outgoingComposerWidgets` only supplies the "which
  // widget is last" snapshot, mirroring the host-owned value ridden into the send.
  const handleBackspaceOnEmptyInput = () => {
    const widgets = outgoingComposerWidgets ?? [];
    const lastWidget = widgets[widgets.length - 1];
    if (!lastWidget) return;

    const entry = conversationWidgetRegistry.widgets.find((candidate) => candidate.name === lastWidget.widgetName);
    const removeLastPart = entry?.removeLastPartFromComposerWidgetFields;
    if (!removeLastPart) {
      removeComposerWidget(lastWidget.composerWidgetId);
      return;
    }
    const nextFields = removeLastPart(lastWidget.fields);
    if (nextFields === null) {
      removeComposerWidget(lastWidget.composerWidgetId);
    } else {
      replaceComposerWidgetFields(lastWidget.composerWidgetId, nextFields);
    }
  };

  const handleKeyPress = (e: KeyboardEvent) => {
    if (isSuggestionListOpen && !isComposingRef.current) {
      if (e.key === "ArrowDown" || e.key === "ArrowUp") {
        e.preventDefault();
        const step = e.key === "ArrowDown" ? 1 : -1;
        setActiveSuggestionIndex((index) => (index + step + suggestions.length) % suggestions.length);
        return;
      }
      if ((e.key === "Enter" && !e.shiftKey) || (e.key === "Tab" && !e.shiftKey)) {
        e.preventDefault();
        const activeSuggestion = suggestions[Math.min(activeSuggestionIndex, suggestions.length - 1)];
        if (activeSuggestion) acceptSuggestion(activeSuggestion);
        return;
      }
      if (e.key === "Escape") {
        e.preventDefault();
        e.stopPropagation();
        dismissedSuggestionTextRef.current = inputRef.current?.textContent ?? "";
        closeSuggestions();
        return;
      }
    }
    if (e.key === "Enter" && !e.shiftKey) {
      if (isComposingRef.current) return;
      // On a phone's touch keyboard "Return" adds a line; the send button sends.
      if (isPhoneLayout && typesOnTouchKeyboard()) return;
      e.preventDefault();
      handleSendMessage();
      return;
    }
    if (e.key === "Backspace" && inputValue === "" && (outgoingComposerWidgets?.length ?? 0) > 0) {
      e.preventDefault();
      handleBackspaceOnEmptyInput();
    }
  };

  const handleInput = () => {
    if (isComposingRef.current) return;
    if (!inputRef.current) return;
    setInputValue(inputRef.current.textContent || "");
    followDraft(readDraft());
  };

  /** A caret move without a change of the text (arrow keys, Home, End, a click into the text). */
  const handleCaretMove = () => {
    if (isComposingRef.current) return;
    if (!onDraftChangeRef.current && !suggestionProviderRef.current) return;
    followDraft(readDraft());
  };

  const handleCompositionStart = () => {
    isComposingRef.current = true;
  };

  const handleCompositionEnd = () => {
    isComposingRef.current = false;
    handleInput();
  };

  const handleContainerMouseDown = (e: React.MouseEvent<HTMLDivElement>) => {
    const target = e.target as HTMLElement;
    // Let clicks on the editable span itself fall through — browser positions the caret at the click point.
    if (target === inputRef.current || inputRef.current?.contains(target)) return;
    // Let clicks on buttons (send, any future action buttons) fall through untouched.
    if (target.closest("button")) return;
    // Dead space click: redirect focus to end of input, but only when editing is allowed.
    if (disabled || isProcessing) return;
    e.preventDefault();
    focusInputAtEnd();
  };

  // Before the first paint, so the pill never shows at a width that cuts the placeholder off; again when the sizer's
  // text changes width.
  useLayoutEffect(() => {
    const collapsedPillSizer = collapsedPillSizerRef.current;
    if (!collapsedPillSizer || !onCollapsedPillWidthChange) return;
    const reportCollapsedPillWidth = () =>
      onCollapsedPillWidthChange(Math.ceil(collapsedPillSizer.getBoundingClientRect().width));
    reportCollapsedPillWidth();
    const resizeObserver = new ResizeObserver(reportCollapsedPillWidth);
    resizeObserver.observe(collapsedPillSizer);
    return () => resizeObserver.disconnect();
  }, [measuresCollapsedPillWidth, onCollapsedPillWidthChange]);

  const wasProcessingRef = useRef(isProcessing);
  useEffect(() => {
    if (wasProcessingRef.current && !isProcessing && !disabled) {
      inputRef.current?.focus();
    }
    wasProcessingRef.current = isProcessing;
  }, [isProcessing, disabled]);

  // The paste listener is bound once; it reads the host's current handler through the ref.
  const onFilesPastedRef = useRef(onFilesPasted);
  onFilesPastedRef.current = onFilesPasted;
  const followDraftRef = useRef(followDraft);
  followDraftRef.current = followDraft;
  const readDraftRef = useRef(readDraft);
  readDraftRef.current = readDraft;

  useEffect(() => {
    const handlePasteEvent = (e: ClipboardEvent) => {
      e.preventDefault();

      // Files: to the host, which attaches them; none of the clipboard's text goes into the input then.
      const takePastedFiles = onFilesPastedRef.current;
      if (takePastedFiles && e.clipboardData && isPasteOfFiles(e.clipboardData)) {
        void readPastedFiles(e.clipboardData).then((pasted) => {
          if (pasted.files.length > 0 || pasted.unreadableNames.length > 0) takePastedFiles(pasted);
        });
        return;
      }

      // Plain text (works across modern browsers)
      const text = e.clipboardData?.getData("text/plain");

      if (!text) {
        return;
      }

      // Insert text at caret position
      if (document.queryCommandSupported?.("insertText")) {
        document.execCommand("insertText", false, text);
      } else {
        // Fallback for newer/stricter environments
        const sel = window.getSelection();
        if (!sel || sel.rangeCount === 0) return;
        sel.deleteFromDocument();
        sel.getRangeAt(0).insertNode(document.createTextNode(text));
        sel.collapseToEnd();
      }
      // The fallback path mutates the DOM directly and fires no input event,
      // so sync state explicitly (harmless duplicate after execCommand).
      setInputValue(inputRef.current?.textContent || "");
      followDraftRef.current(readDraftRef.current());
    };
    const currentInput = inputRef.current;
    currentInput?.addEventListener("paste", handlePasteEvent);

    return () => {
      currentInput?.removeEventListener("paste", handlePasteEvent);
    };
  }, []);

  return (
    <div
      ref={composerRootRef}
      className={classNames(
        className,
        isPhoneLayout && styles.phoneComposer,
        isPhoneLayout && !!actionsSlotStart && styles.phoneComposerWithStart,
      )}
      data-agents-composer={phoneComposerState}
      data-agents-composer-row="composer"
      onPointerDownCapture={
        isPhoneLayout
          ? () => {
              // the blur of the text that this tap causes keeps the composer open (the paperclip, a tool)
              pointerDownInsideRef.current = true;
              window.setTimeout(() => {
                pointerDownInsideRef.current = false;
              }, 0);
            }
          : undefined
      }
    >
      {glowUnderlay}
      {/* The phone layout: the start cluster (the paperclip) stays one element in both states, beside the pill at rest
          and in the box's tools row when open, so a tap on it never remounts it. */}
      {isPhoneLayout && !!actionsSlotStart && <div className={styles.phoneStart}>{actionsSlotStart}</div>}
      {/* Without its own base the glow takes the inherited --ai-base-color: the agent's own base colour on an agent surface, the
          category colour in an AI-extension category conversation (ConversationViewBody), the theme's AI colour
          elsewhere. */}
      <GlowFrame
        className={classNames(styles.aiGlow)}
        color={isMessageTooLong ? "var(--agents-danger-500)" : undefined}
        borderRadius={
          compact ? COMPACT_INPUT_RADIUS_PX : isPhoneLayout ? (isPhoneOpen ? PHONE_OPEN_RADIUS_PX : PHONE_REST_RADIUS_PX) : undefined
        }
        borderWidth={2}
        blurWidth={6}
      >
        <div
          className={classNames(
            styles.inputContainer,
            {
              [styles.compact]: compact,
              [styles.compactStacked]: isCompactStacked,
              [styles.compactWithActionsStart]: isCompactStacked && !!actionsSlotStart,
              [styles.collapsed]: compact && collapsed,
            },
            inputContainerClassName,
          )}
          onMouseDown={handleContainerMouseDown}
        >
          {/* Stacked compact form: one flex row, the top slot wraps onto a row of its own above it, and the start
              cluster stands left of the text instead of in the action row. */}
          {isCompactStacked && !!topSlot && <div className={styles.compactTopSlot}>{topSlot}</div>}
          {isSuggestionListOpen && suggestionQuery !== null ? (
            <ComposerSuggestionList
              listboxId={suggestionListboxId}
              label={texts.translate("Suggestions")}
              groups={groupComposerSuggestions(suggestions)}
              activeIndex={activeSuggestionIndex}
              query={suggestionQuery}
              onActivate={setActiveSuggestionIndex}
              onAccept={acceptSuggestion}
              renderSuggestion={renderSuggestion}
            />
          ) : null}
          {!isCompactStacked && !isPhoneLayout && topSlot}
          {isPhoneLayout && (
            <div ref={setTopSlotElement} className={styles.phoneTopSlot}>
              {topSlot}
            </div>
          )}
          {isCompactStacked && !!actionsSlotStart && (
            <div className={styles.compactActionsStart}>{actionsSlotStart}</div>
          )}
          <span
            ref={inputRef}
            contentEditable={!(disabled || isProcessing)}
            onInput={handleInput}
            onCompositionStart={handleCompositionStart}
            onCompositionEnd={handleCompositionEnd}
            onKeyDown={handleKeyPress}
            onKeyUp={handleCaretMove}
            onMouseUp={handleCaretMove}
            onFocus={isPhoneLayout ? () => setTextEngaged(true) : undefined}
            onBlur={
              isPhoneLayout
                ? () => {
                    if (!pointerDownInsideRef.current) setTextEngaged(false);
                  }
                : undefined
            }
            // The placeholder shows while the input is empty, focused or not: the chat focuses the input after every
            // turn, and a focused empty input without it read as a field without purpose.
            className={`${styles.editableInput} ${!inputValue ? styles.showPlaceholder : ""}`}
            data-placeholder={translatedPlaceholder}
            {...(suggestionProvider
              ? {
                  role: "combobox",
                  "aria-autocomplete": "list" as const,
                  "aria-haspopup": "listbox" as const,
                  "aria-expanded": isSuggestionListOpen,
                  "aria-controls": isSuggestionListOpen ? suggestionListboxId : undefined,
                  "aria-activedescendant": isSuggestionListOpen ? composerSuggestionOptionId(suggestionListboxId, activeSuggestionIndex) : undefined,
                }
              : {})}
            data-agents-composer-input=""
            data-testid={`${testId}-textarea`}
          ></span>

          {/* Meta row above the actions: the character counter lives on its own line
              so it never crowds the send/attachment buttons on small screens. */}
          {inputValue.length >= CHARACTER_COUNTER_SHOWN_FROM_LENGTH && (
            <div className={styles.statusRow}>
              <Text
                role="caption"
                translate={false}
                color={isMessageTooLong ? "var(--agents-danger-500)" : "var(--agents-fg-lightest)"}
                className={styles.characterCounter}
                testId={`${testId}-character-counter`}
              >
                {`${inputValue.length.toLocaleString()} / ${MAX_MESSAGE_LENGTH.toLocaleString()}`}
              </Text>
            </div>
          )}

          <div className={styles.actions} data-agents-composer-row="actions">
            {!isCompactStacked && !isPhoneLayout && !!actionsSlotStart && (
              <div className={styles.actionsStart}>{actionsSlotStart}</div>
            )}
            {/* <div className={styles.buttons}> */}
            {/* TODO: Implement emoji functionality */}
            {/* <Button
                type={ButtonTypes.muted}
                onClick={() => {
                }}
                testId={`${testId}-voice-button`}
                disabled={disabled || isProcessing}
                icon={IconNames.audioMicrophone}
                rounded
              /> */}
            {/* Over the cap: send is disabled and hovering it shows the popover with the
                reason. The wrapper carries the not-allowed cursor and routes hover past
                the disabled button to the popover (see .sendBlocked in the module scss). */}
            {isPhoneLayout ? (actionsSlot ? <div className={styles.phoneTools}>{actionsSlot}</div> : null) : actionsSlot}
            {sendReplacementWhenEmpty && !hasSendableContent ? (
              sendReplacementWhenEmpty
            ) : (
              <div className={classNames(styles.ownAction, { [styles.sendBlocked]: isMessageTooLong })}>
                <Tooltip
                  text={isMessageTooLong ? "Your message is over the %maxLength% character limit" : undefined}
                  replacements={{ maxLength: MAX_MESSAGE_LENGTH.toLocaleString() }}
                  placement="top"
                >
                  <Button
                    variant={
                      hasSendableContent && !isMessageTooLong && !sendDisabled ? "shimmer" : "muted"
                    }
                    onClick={handleSendMessage}
                    icon="arrowUp"
                    testId={`${testId}-send-button`}
                    ariaLabel={sendButtonAccessibleName}
                    disabled={!hasSendableContent || disabled || isProcessing || isMessageTooLong || sendDisabled}
                    size={hasSendableContent && !isMessageTooLong && !sendDisabled ? "medium" : undefined}
                    rounded
                  />
                </Tooltip>
              </div>
            )}
            {/* </div> */}
          </div>
        </div>
      </GlowFrame>
      {measuresCollapsedPillWidth && (
        <span ref={collapsedPillSizerRef} className={styles.collapsedPillSizer} aria-hidden="true">
          {translatedPlaceholder}
        </span>
      )}
    </div>
  );
};
