// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { createRef } from "react";
import { afterEach, describe, expect, test, vi } from "vitest";
import {
  filterComposerSuggestions,
  groupComposerSuggestions,
  resolveSuggestionQuery,
  type ComposerSuggestion,
  type ComposerSuggestionProvider,
} from "./composer-suggestions";
import { ConversationMessageInput, type ConversationMessageInputHandle } from "./ConversationMessageInput";

/**
 * The composer's suggestions: a trigger before the caret opens the list, which is narrowed by the query, grouped in the
 * order of the groups' first entries and scrolls; ↑ ↓ move, Enter and Tab take the active entry (no send), Esc closes
 * it until the draft changes; the list is a listbox the text names as active. `onDraftChange` reports text and caret;
 * `insertText` puts text at the caret or in place of a range.
 */

afterEach(cleanup);

const CATALOG: ComposerSuggestion[] = [
  { id: "commit", label: "/commit", detail: "Commit the staged changes", insertText: "/commit ", group: "Git" },
  { id: "help", label: "/help", detail: "Show the commands", insertText: "/help ", group: "Session" },
  { id: "compact", label: "/compact", detail: "Compact the conversation", insertText: "/compact ", group: "Session" },
  { id: "review", label: "/review", detail: "Review the diff", insertText: "/review ", group: "Git" },
  { id: "clear", label: "/clear", insertText: "/clear " },
];

/** 80 entries, as a host catalog of commands. */
const LONG_CATALOG: ComposerSuggestion[] = Array.from({ length: 80 }, (_unused, index) => ({
  id: `command-${index}`,
  label: `/command-${index}`,
  insertText: `/command-${index} `,
  group: index % 2 === 0 ? "Even" : "Odd",
}));

const SLASH_TRIGGER = /(?:^|\s)\/(\S*)$/;

const slashProvider = (catalog: ComposerSuggestion[] = CATALOG): ComposerSuggestionProvider => ({
  trigger: SLASH_TRIGGER,
  getSuggestions: vi.fn(() => catalog),
});

/** Types `text` into the input: the text, the caret at its end, the input event. */
const typeDraft = (input: HTMLElement, text: string) => {
  input.focus();
  input.textContent = text;
  const range = document.createRange();
  range.selectNodeContents(input);
  range.collapse(false);
  const selection = window.getSelection()!;
  selection.removeAllRanges();
  selection.addRange(range);
  fireEvent.input(input);
};

const optionLabels = () => within(screen.getByRole("listbox")).getAllByRole("option").map((option) => option.textContent);

describe("composer suggestion helpers", () => {
  test("a trigger expression finds the token before the caret, its group is the query", () => {
    expect(resolveSuggestionQuery(SLASH_TRIGGER, "fix it /com", 11)).toEqual({
      text: "fix it /com",
      caret: 11,
      trigger: "/com",
      query: "com",
      range: { start: 7, end: 11 },
    });
    expect(resolveSuggestionQuery(SLASH_TRIGGER, "a/b", 3)).toBeNull();
    // only the text before the caret counts
    expect(resolveSuggestionQuery(SLASH_TRIGGER, "/com and more", 4)?.query).toBe("com");
    // a global expression answers the same on every call
    const globalTrigger = /(?:^|\s)\/(\S*)$/g;
    expect(resolveSuggestionQuery(globalTrigger, "/x", 2)?.query).toBe("x");
    expect(resolveSuggestionQuery(globalTrigger, "/x", 2)?.query).toBe("x");
  });

  test("a trigger function answers the query itself", () => {
    const trigger = vi.fn((text: string, caret: number) =>
      text.startsWith("@") ? { text, caret, trigger: text, query: text.slice(1), range: { start: 0, end: caret } } : null,
    );
    expect(resolveSuggestionQuery(trigger, "@ann", 4)?.query).toBe("ann");
    expect(resolveSuggestionQuery(trigger, "ann", 3)).toBeNull();
  });

  test("narrows by label, insert text or detail, case and accents ignored, and keeps all for an empty query", () => {
    expect(filterComposerSuggestions(CATALOG, "").map((suggestion) => suggestion.id)).toEqual(["commit", "help", "compact", "review", "clear"]);
    expect(filterComposerSuggestions(CATALOG, "CO").map((suggestion) => suggestion.id)).toEqual(["commit", "help", "compact"]);
    expect(filterComposerSuggestions([{ id: "a", label: "Résumé", insertText: "x" }], "resume")).toHaveLength(1);
  });

  test("lists the groups in the order of their first entry", () => {
    expect(groupComposerSuggestions(CATALOG).map((group) => [group.name, group.suggestions.map((suggestion) => suggestion.id)])).toEqual([
      ["Git", ["commit", "review"]],
      ["Session", ["help", "compact"]],
      [null, ["clear"]],
    ]);
  });
});

describe("ConversationMessageInput suggestions", () => {
  test("opens on the trigger, grouped and narrowed, as a listbox the input names", () => {
    const suggestionProvider = slashProvider();
    render(<ConversationMessageInput suggestionProvider={suggestionProvider} />);
    const input = screen.getByTestId("chat-input-textarea");
    expect(input.getAttribute("role")).toBe("combobox");
    expect(input.getAttribute("aria-expanded")).toBe("false");

    typeDraft(input, "please /");
    const listbox = screen.getByRole("listbox", { name: "Suggestions" });
    expect(optionLabels()).toEqual([
      "/commitCommit the staged changes",
      "/reviewReview the diff",
      "/helpShow the commands",
      "/compactCompact the conversation",
      "/clear",
    ]);
    expect(within(listbox).getAllByRole("group").map((group) => group.getAttribute("aria-labelledby") ? document.getElementById(group.getAttribute("aria-labelledby")!)?.textContent : null)).toEqual([
      "Git",
      "Session",
      null,
    ]);
    expect(input.getAttribute("aria-expanded")).toBe("true");
    expect(input.getAttribute("aria-controls")).toBe(listbox.id);
    const options = within(listbox).getAllByRole("option");
    expect(input.getAttribute("aria-activedescendant")).toBe(options[0].id);
    expect(options[0].getAttribute("aria-selected")).toBe("true");
    expect(suggestionProvider.getSuggestions).toHaveBeenLastCalledWith(expect.objectContaining({ query: "", trigger: "/", range: { start: 7, end: 8 } }));

    typeDraft(input, "please /com");
    expect(optionLabels()).toEqual(["/commitCommit the staged changes", "/helpShow the commands", "/compactCompact the conversation"]);

    typeDraft(input, "please");
    expect(screen.queryByRole("listbox")).toBeNull();
    expect(input.getAttribute("aria-expanded")).toBe("false");
  });

  test("↑ ↓ move through the groups' order and wrap, Enter takes the active entry and does not send", () => {
    const onSendMessage = vi.fn();
    render(<ConversationMessageInput suggestionProvider={slashProvider()} onSendMessage={onSendMessage} />);
    const input = screen.getByTestId("chat-input-textarea");
    typeDraft(input, "/");
    fireEvent.keyDown(input, { key: "ArrowDown" });
    fireEvent.keyDown(input, { key: "ArrowDown" });
    const options = within(screen.getByRole("listbox")).getAllByRole("option");
    expect(input.getAttribute("aria-activedescendant")).toBe(options[2].id);
    expect(options[2].textContent).toContain("/help");
    fireEvent.keyDown(input, { key: "ArrowUp" });
    fireEvent.keyDown(input, { key: "ArrowUp" });
    fireEvent.keyDown(input, { key: "ArrowUp" });
    expect(input.getAttribute("aria-activedescendant")).toBe(options[4].id);

    fireEvent.keyDown(input, { key: "ArrowDown" });
    fireEvent.keyDown(input, { key: "ArrowDown" });
    fireEvent.keyDown(input, { key: "Enter" });
    expect(onSendMessage).not.toHaveBeenCalled();
    expect(input.textContent).toBe("/review ");
    expect(screen.queryByRole("listbox")).toBeNull();

    // the list is closed: Enter sends again
    fireEvent.keyDown(input, { key: "Enter" });
    expect(onSendMessage).toHaveBeenCalledTimes(1);
  });

  test("Tab takes the entry in place of the token and the caret stands after it", () => {
    const onDraftChange = vi.fn();
    render(<ConversationMessageInput suggestionProvider={slashProvider()} onDraftChange={onDraftChange} />);
    const input = screen.getByTestId("chat-input-textarea");
    typeDraft(input, "run /rev");
    fireEvent.keyDown(input, { key: "Tab" });
    expect(input.textContent).toBe("run /review ");
    expect(onDraftChange).toHaveBeenLastCalledWith({ text: "run /review ", caret: 12 });
  });

  test("an entry's own replaceRange wins over the token", () => {
    const provider: ComposerSuggestionProvider = {
      trigger: SLASH_TRIGGER,
      getSuggestions: () => [{ id: "all", label: "whole draft", insertText: "/reset", replaceRange: { start: 0, end: 100 } }],
    };
    render(<ConversationMessageInput suggestionProvider={provider} />);
    const input = screen.getByTestId("chat-input-textarea");
    typeDraft(input, "keep this /");
    fireEvent.keyDown(input, { key: "Enter" });
    expect(input.textContent).toBe("/reset");
  });

  test("Esc closes the list until the draft changes, a click takes an entry", () => {
    render(<ConversationMessageInput suggestionProvider={slashProvider()} />);
    const input = screen.getByTestId("chat-input-textarea");
    typeDraft(input, "/c");
    fireEvent.keyDown(input, { key: "Escape" });
    expect(screen.queryByRole("listbox")).toBeNull();
    fireEvent.keyUp(input, { key: "Escape" });
    expect(screen.queryByRole("listbox")).toBeNull();

    typeDraft(input, "/cl");
    const clearOption = within(screen.getByRole("listbox")).getByRole("option");
    fireEvent.mouseDown(clearOption);
    fireEvent.click(clearOption);
    expect(input.textContent).toBe("/clear ");
  });

  test("narrows a catalog of 80 entries, draws each once and keeps the list scrollable", () => {
    render(<ConversationMessageInput suggestionProvider={slashProvider(LONG_CATALOG)} />);
    const input = screen.getByTestId("chat-input-textarea");
    typeDraft(input, "/");
    const listbox = screen.getByRole("listbox");
    expect(within(listbox).getAllByRole("option")).toHaveLength(80);
    // the even group first (its first entry comes first), then the odd one
    expect(within(listbox).getAllByRole("option")[40].textContent).toBe("/command-1");
    typeDraft(input, "/command-7");
    // now the odd group leads: its first match (/command-7) comes before the even group's first (/command-70)
    expect(optionLabels()).toEqual(["/command-7", "/command-71", "/command-73", "/command-75", "/command-77", "/command-79", "/command-70", "/command-72", "/command-74", "/command-76", "/command-78"]);
    expect(listbox.className).toMatch(/suggestions/);
  });

  test("an asynchronous answer shows when it arrives, an outdated one is dropped", async () => {
    let resolveFirst: (suggestions: ComposerSuggestion[]) => void = () => undefined;
    const getSuggestions = vi
      .fn()
      .mockImplementationOnce(() => new Promise<ComposerSuggestion[]>((resolve) => (resolveFirst = resolve)))
      .mockImplementationOnce(() => Promise.resolve([CATALOG[1]]));
    render(<ConversationMessageInput suggestionProvider={{ trigger: SLASH_TRIGGER, getSuggestions }} />);
    const input = screen.getByTestId("chat-input-textarea");
    typeDraft(input, "/");
    typeDraft(input, "/h");
    await waitFor(() => expect(optionLabels()).toEqual(["/helpShow the commands"]));
    await act(async () => resolveFirst(CATALOG));
    expect(optionLabels()).toEqual(["/helpShow the commands"]);
  });

  test("renderSuggestion draws an entry inside the package's option", () => {
    render(
      <ConversationMessageInput
        suggestionProvider={slashProvider()}
        renderSuggestion={(suggestion, state) => <b data-active={state.isActive}>{`${suggestion.id}:${state.query.query}`}</b>}
      />,
    );
    const input = screen.getByTestId("chat-input-textarea");
    typeDraft(input, "/hel");
    const option = within(screen.getByRole("listbox")).getByRole("option");
    expect(option.textContent).toBe("help:hel");
    expect(option.querySelector("b")?.getAttribute("data-active")).toBe("true");
  });

  test("onDraftChange reports text and caret; without a provider the input has no combobox role", () => {
    const onDraftChange = vi.fn();
    render(<ConversationMessageInput onDraftChange={onDraftChange} />);
    const input = screen.getByTestId("chat-input-textarea");
    expect(input.getAttribute("role")).toBeNull();
    typeDraft(input, "hello");
    expect(onDraftChange).toHaveBeenLastCalledWith({ text: "hello", caret: 5 });
    // a caret move without a text change
    const range = document.createRange();
    range.setStart(input.firstChild!, 2);
    range.collapse(true);
    window.getSelection()!.removeAllRanges();
    window.getSelection()!.addRange(range);
    fireEvent.keyUp(input, { key: "ArrowLeft" });
    expect(onDraftChange).toHaveBeenLastCalledWith({ text: "hello", caret: 2 });
    // the same draft is reported once
    fireEvent.keyUp(input, { key: "ArrowLeft" });
    expect(onDraftChange).toHaveBeenCalledTimes(2);
  });

  test("insertText puts text at the caret or in place of a range and opens the list it triggers", () => {
    const apiRef = createRef<ConversationMessageInputHandle>();
    const onDraftChange = vi.fn();
    render(<ConversationMessageInput apiRef={apiRef} suggestionProvider={slashProvider()} onDraftChange={onDraftChange} />);
    const input = screen.getByTestId("chat-input-textarea");
    typeDraft(input, "hello world");
    const range = document.createRange();
    range.setStart(input.firstChild!, 5);
    range.collapse(true);
    window.getSelection()!.removeAllRanges();
    window.getSelection()!.addRange(range);
    act(() => apiRef.current!.insertText!(","));
    expect(input.textContent).toBe("hello, world");
    expect(onDraftChange).toHaveBeenLastCalledWith({ text: "hello, world", caret: 6 });

    act(() => apiRef.current!.insertText!("there", { start: 7, end: 12 }));
    expect(input.textContent).toBe("hello, there");

    act(() => apiRef.current!.insertText!(" /", { start: 12, end: 12 }));
    expect(input.textContent).toBe("hello, there /");
    expect(screen.getByRole("listbox")).toBeTruthy();
  });
});
