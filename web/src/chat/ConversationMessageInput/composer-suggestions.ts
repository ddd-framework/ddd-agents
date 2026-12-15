/**
 * The suggestions of the composer (`ConversationMessageInput.suggestionProvider`): a host names when its list opens
 * (a trigger over the draft and the caret) and what it offers (`getSuggestions`); the package narrows the list by the
 * typed query, groups it, draws it at the composer and puts the chosen entry into the draft. Pure helpers, covered by
 * `_ConversationMessageInput.suggestions.spec.tsx`.
 */

/** A stretch of the draft by character offsets: `start` inclusive, `end` exclusive. */
export interface ComposerTextRange {
  start: number;
  end: number;
}

/** The draft as the composer holds it: its text and where the caret stands (a character offset into the text). */
export interface ComposerDraft {
  text: string;
  caret: number;
}

/** What a trigger found before the caret: the list opens for it. */
export interface SuggestionQuery {
  /** The whole draft. */
  text: string;
  /** The caret's offset into the draft. */
  caret: number;
  /** The token the trigger matched, as typed (`/com`). */
  trigger: string;
  /** What the list is narrowed by (the trigger's first group, else the token): `com`. */
  query: string;
  /** The stretch of the draft an accepted entry replaces (default: the token). */
  range: ComposerTextRange;
}

/** One entry of the list. */
export interface ComposerSuggestion {
  /** Unique within one answer of `getSuggestions`. */
  id: string;
  /** The entry's name in the list (`/commit`). */
  label: string;
  /** A quiet second line (what the entry does). */
  detail?: string;
  /** What an accepted entry puts into the draft. */
  insertText: string;
  /** The stretch it replaces; default the query's `range`. */
  replaceRange?: ComposerTextRange;
  /** The group it is listed under; groups are shown in the order of their first entry. */
  group?: string;
}

/**
 * When the list opens and what it offers. `trigger` is a regular expression tested against the draft up to the caret
 * (anchor it at the end, `/(?:^|\s)\/(\S*)$/`: its first group is the query, the match without leading blanks the
 * token), or a function that answers the query itself (null: no list). `getSuggestions` answers for a query, at once
 * or as a promise; an answer that arrives after the draft moved on is dropped.
 */
export interface ComposerSuggestionProvider {
  trigger: RegExp | ((text: string, caret: number) => SuggestionQuery | null);
  getSuggestions: (query: SuggestionQuery) => ComposerSuggestion[] | Promise<ComposerSuggestion[]>;
}

/** What `renderSuggestion` gets beside the entry: whether it is the active one, and the query. */
export interface ComposerSuggestionRenderState {
  isActive: boolean;
  query: SuggestionQuery;
}

/** The query of a draft, or null when the trigger finds none (or the caret stands outside the text). */
export const resolveSuggestionQuery = (trigger: ComposerSuggestionProvider["trigger"], text: string, caret: number): SuggestionQuery | null => {
  if (caret < 0 || caret > text.length) return null;
  if (typeof trigger === "function") return trigger(text, caret);
  // a global or sticky expression keeps its position between calls: every test starts at the beginning
  const expression = new RegExp(trigger.source, trigger.flags.replace(/[gy]/g, ""));
  const beforeCaret = text.slice(0, caret);
  const match = expression.exec(beforeCaret);
  if (match === null) return null;
  const leadingBlanks = match[0].length - match[0].trimStart().length;
  const start = match.index + leadingBlanks;
  const end = match.index + match[0].length;
  const token = beforeCaret.slice(start, end);
  return { text, caret, trigger: token, query: match[1] ?? token, range: { start, end } };
};

/** Lower case without accents, for a narrowing that ignores both. */
const foldForSearch = (value: string): string =>
  value
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase();

/**
 * The entries the query names: each whose label, insert text or detail contains the query (case and accents ignored);
 * an empty query keeps all. A provider may answer its whole catalog.
 */
export const filterComposerSuggestions = (suggestions: readonly ComposerSuggestion[], query: string): ComposerSuggestion[] => {
  const foldedQuery = foldForSearch(query.trim());
  if (foldedQuery === "") return [...suggestions];
  return suggestions.filter((suggestion) =>
    [suggestion.label, suggestion.insertText, suggestion.detail ?? ""].some((value) => foldForSearch(value).includes(foldedQuery)),
  );
};

/** A group of the list with its entries. */
export interface ComposerSuggestionGroup {
  /** The group's name; null for the entries without one. */
  name: string | null;
  suggestions: ComposerSuggestion[];
}

/** The entries by group, the groups in the order of their first entry, each group's entries in their order. */
export const groupComposerSuggestions = (suggestions: readonly ComposerSuggestion[]): ComposerSuggestionGroup[] => {
  const groups: ComposerSuggestionGroup[] = [];
  const groupByName = new Map<string | null, ComposerSuggestionGroup>();
  for (const suggestion of suggestions) {
    const name = suggestion.group ?? null;
    let group = groupByName.get(name);
    if (group === undefined) {
      group = { name, suggestions: [] };
      groupByName.set(name, group);
      groups.push(group);
    }
    group.suggestions.push(suggestion);
  }
  return groups;
};

/** The draft after an accepted entry: its insert text in place of its range, the caret right after it. */
export const applyComposerSuggestion = (draft: ComposerDraft, suggestion: ComposerSuggestion, query: SuggestionQuery): ComposerDraft =>
  replaceComposerTextRange(draft.text, suggestion.replaceRange ?? query.range, suggestion.insertText);

/** A text with `insertText` in place of `range` (clamped to the text), the caret right after the inserted text. */
export const replaceComposerTextRange = (text: string, range: ComposerTextRange, insertText: string): ComposerDraft => {
  const start = Math.max(0, Math.min(range.start, text.length));
  const end = Math.max(start, Math.min(range.end, text.length));
  return { text: text.slice(0, start) + insertText + text.slice(end), caret: start + insertText.length };
};

/** The caret's offset into the text of `element` (its end when the selection is elsewhere). */
export const readCaretOffset = (element: HTMLElement): number => {
  const textLength = (element.textContent ?? "").length;
  const selection = typeof window === "undefined" ? null : window.getSelection();
  if (!selection || selection.rangeCount === 0) return textLength;
  const selectionRange = selection.getRangeAt(0);
  if (!element.contains(selectionRange.endContainer)) return textLength;
  const beforeCaret = document.createRange();
  beforeCaret.selectNodeContents(element);
  beforeCaret.setEnd(selectionRange.endContainer, selectionRange.endOffset);
  return Math.min(beforeCaret.toString().length, textLength);
};

/** Puts the caret at a character offset into the text of `element` (past its end: at the end). */
export const placeCaretAtOffset = (element: HTMLElement, offset: number): void => {
  const selection = typeof window === "undefined" ? null : window.getSelection();
  if (!selection) return;
  const range = document.createRange();
  let remaining = offset;
  const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
  let textNode = walker.nextNode();
  let isPlaced = false;
  while (textNode !== null) {
    const length = textNode.textContent?.length ?? 0;
    if (remaining <= length) {
      range.setStart(textNode, remaining);
      isPlaced = true;
      break;
    }
    remaining -= length;
    textNode = walker.nextNode();
  }
  if (!isPlaced) {
    range.selectNodeContents(element);
    range.collapse(false);
  } else {
    range.collapse(true);
  }
  selection.removeAllRanges();
  selection.addRange(range);
};
