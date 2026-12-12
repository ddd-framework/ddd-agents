// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import { AgentComposerBar, type AgentComposerBarState } from "./AgentComposerBar";
import { DDD_BOTTOM_BAR_ATTRIBUTE } from "./ddd-bottom-bar-contract";
import { AGENT_COMPOSER_BAR_FIRST_VISIT_HINT_STORAGE_KEY } from "./first-visit-hint";
import { AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE, useAgentComposerBarPageBottomBar } from "./page-bottom-bar";
import { AGENT_COMPOSER_BAR_REST_DELAY_MS } from "./use-agent-composer-bar-compact";

/**
 * The agent composer bar: always open at the bottom, the short pill while the page scrolls, back at rest or with the
 * focus; the phone band that rests as the pill; the bottom-bar contract on focus and blur; the host's options.
 */

/** The browser's storage, in memory (the setup's global points back at the window's). */
class MemoryStorage {
  protected readonly items = new Map<string, string>();
  get length(): number {
    return this.items.size;
  }
  key(index: number): string | null {
    return [...this.items.keys()][index] ?? null;
  }
  getItem(key: string): string | null {
    return this.items.get(key) ?? null;
  }
  setItem(key: string, value: string): void {
    this.items.set(key, value);
  }
  removeItem(key: string): void {
    this.items.delete(key);
  }
  clear(): void {
    this.items.clear();
  }
}
Object.defineProperty(window, "localStorage", { configurable: true, value: new MemoryStorage() });

const matchMediaBefore = window.matchMedia;

const installWindowWidth = (isPhone: boolean) => {
  window.matchMedia = vi.fn((query: string) => ({
    matches: query.startsWith("(max-width:") && isPhone,
    media: query,
    onchange: null,
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
    addListener: vi.fn(),
    removeListener: vi.fn(),
    dispatchEvent: vi.fn(),
  })) as unknown as typeof window.matchMedia;
};

// A window scroll reaches the document (where the bar listens in the capture phase); the page is 5000 px long.
const scrollWindowTo = (scrollY: number) => {
  Object.defineProperty(window, "scrollY", { configurable: true, value: scrollY });
  Object.defineProperty(document.documentElement, "scrollHeight", { configurable: true, value: 5000 });
  fireEvent.scroll(document);
};

const makeScroller = (): HTMLElement => {
  const scroller = document.createElement("div");
  Object.defineProperty(scroller, "scrollHeight", { configurable: true, value: 3000 });
  Object.defineProperty(scroller, "clientHeight", { configurable: true, value: 600 });
  document.body.appendChild(scroller);
  return scroller;
};

const barOf = () => screen.getByTestId("agent-composer-bar");
const textareaOf = () => screen.getByTestId("agent-composer-bar-input-textarea");

const typeText = (text: string) => {
  const textarea = textareaOf();
  textarea.textContent = text;
  fireEvent.input(textarea);
};

beforeEach(() => {
  installWindowWidth(false);
  window.localStorage.clear();
});

afterEach(() => {
  cleanup();
  vi.useRealTimers();
  window.matchMedia = matchMediaBefore;
  document.body.removeAttribute(DDD_BOTTOM_BAR_ATTRIBUTE);
  scrollWindowTo(0);
});

describe("AgentComposerBar", () => {
  test("is open at rest: the input with the placeholder, the mascot beside it", () => {
    render(<AgentComposerBar mascot={<span data-testid="mascot-face" />} placeholder="Ask anything" />);
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("idle");
    expect(barOf().getAttribute("data-layout")).toBe("wide");
    expect(barOf().getAttribute("data-form")).toBe("bar");
    expect(textareaOf().getAttribute("data-placeholder")).toBe("Ask anything");
    expect(screen.getByTestId("mascot-face")).toBeTruthy();
  });

  test("shrinks to the pill while the page scrolls down and grows back once the scroll rested", () => {
    vi.useFakeTimers();
    render(<AgentComposerBar mascot={<span />} />);
    act(() => scrollWindowTo(200));
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("compact");
    expect(barOf().hasAttribute("data-compact")).toBe(true);
    act(() => vi.advanceTimersByTime(AGENT_COMPOSER_BAR_REST_DELAY_MS - 50));
    act(() => scrollWindowTo(400));
    act(() => vi.advanceTimersByTime(AGENT_COMPOSER_BAR_REST_DELAY_MS - 50));
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("compact");
    act(() => vi.advanceTimersByTime(100));
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("idle");
  });

  test("grows back on the way up and at the top", () => {
    render(<AgentComposerBar />);
    act(() => scrollWindowTo(600));
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("compact");
    act(() => scrollWindowTo(500));
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("idle");
    act(() => scrollWindowTo(900));
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("compact");
    act(() => scrollWindowTo(10));
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("idle");
  });

  test("a scroll of a few px does not shrink it", () => {
    scrollWindowTo(300);
    render(<AgentComposerBar />);
    act(() => scrollWindowTo(303));
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("idle");
  });

  test("by default follows an inner scroller of the page too (capture on the document)", () => {
    const scroller = makeScroller();
    render(<AgentComposerBar />);
    act(() => {
      scroller.scrollTop = 300;
      fireEvent.scroll(scroller);
    });
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("compact");
    scroller.remove();
  });

  test("with a host's scroll container it follows only that one", () => {
    const scroller = makeScroller();
    render(<AgentComposerBar scrollContainer={scroller} />);
    act(() => scrollWindowTo(300));
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("idle");
    act(() => {
      scroller.scrollTop = 300;
      fireEvent.scroll(scroller);
    });
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("compact");
    scroller.remove();
  });

  test("grows back with the focus while the page still scrolls", () => {
    render(<AgentComposerBar />);
    act(() => scrollWindowTo(200));
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("compact");
    act(() => textareaOf().focus());
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("focused");
    expect(barOf().hasAttribute("data-compact")).toBe(false);
  });

  test("hands its state to the mascot; busy wins", () => {
    const seenStates: AgentComposerBarState[] = [];
    const mascot = (state: AgentComposerBarState) => {
      seenStates.push(state);
      return <span data-testid="mascot-face" data-state={state} />;
    };
    const { rerender } = render(<AgentComposerBar mascot={mascot} />);
    expect(screen.getByTestId("mascot-face").getAttribute("data-state")).toBe("idle");
    rerender(<AgentComposerBar mascot={mascot} isBusy />);
    expect(screen.getByTestId("mascot-face").getAttribute("data-state")).toBe("busy");
    expect(seenStates).toContain("idle");
  });

  test("sends through the host's onSubmit and lets the focus go", () => {
    const onSubmit = vi.fn(() => true);
    render(<AgentComposerBar onSubmit={onSubmit} />);
    act(() => textareaOf().focus());
    typeText("Plan my week");
    fireEvent.keyDown(textareaOf(), { key: "Enter" });
    expect(onSubmit).toHaveBeenCalledWith("Plan my week", expect.any(Object));
    expect(document.activeElement).not.toBe(textareaOf());
    expect(textareaOf().textContent).toBe("");
  });

  test("a refused send keeps the text", () => {
    render(<AgentComposerBar onSubmit={() => false} />);
    typeText("Keep me");
    fireEvent.keyDown(textareaOf(), { key: "Enter" });
    expect(textareaOf().textContent).toBe("Keep me");
  });

  test("without onSubmit it starts a conversation in the agent space and opens it", async () => {
    const startConversation = vi.fn().mockResolvedValue({ conversation: { id: 42 }, messages: [], reopenedExisting: false });
    const client = { startConversation } as unknown as AgentsConversationClient;
    const onOpenConversation = vi.fn();
    const onConversationStarted = vi.fn();
    render(
      <AgentsConversationClientProvider client={client}>
        <AgentComposerBar agentSpaceKey={7} onOpenConversation={onOpenConversation} onConversationStarted={onConversationStarted} />
      </AgentsConversationClientProvider>,
    );
    typeText("Hello");
    await act(async () => {
      fireEvent.keyDown(textareaOf(), { key: "Enter" });
    });
    expect(startConversation).toHaveBeenCalledWith(expect.objectContaining({ agentSpaceKey: 7, text: "Hello" }));
    expect(onConversationStarted).toHaveBeenCalled();
    expect(onOpenConversation).toHaveBeenCalledWith(42);
  });

  test("the mascot opens the conversation when the host passes onOpenConversation", () => {
    const onOpenConversation = vi.fn();
    render(<AgentComposerBar mascot={<span />} onOpenConversation={onOpenConversation} mascotLabel="Open the agent" />);
    fireEvent.click(screen.getByRole("button", { name: "Open the agent" }));
    expect(onOpenConversation).toHaveBeenCalledWith();
  });

  test("face form: the mascot alone with its count, no input", () => {
    render(<AgentComposerBar form="face" mascot={<span />} countBadge={<span>3</span>} />);
    expect(barOf().getAttribute("data-form")).toBe("face");
    expect(screen.queryByTestId("agent-composer-bar-input-textarea")).toBeNull();
    expect(screen.getByTestId("agent-composer-bar-count").textContent).toBe("3");
  });

  test("hidden by the host: out of the tab order", () => {
    render(<AgentComposerBar isHidden />);
    expect(barOf().hasAttribute("data-hidden")).toBe(true);
    expect(barOf().hasAttribute("inert")).toBe(true);
  });

  test("the first-visit bubble shows once per browser", () => {
    const { unmount } = render(<AgentComposerBar mascot={<span />} firstVisitHint={{ text: "Ask me anything here" }} />);
    expect(screen.getByTestId("agent-composer-bar-hint").textContent).toContain("Ask me anything here");
    fireEvent.click(screen.getByTestId("agent-composer-bar-hint-close"));
    expect(screen.queryByTestId("agent-composer-bar-hint")).toBeNull();
    expect(window.localStorage.getItem(AGENT_COMPOSER_BAR_FIRST_VISIT_HINT_STORAGE_KEY)).not.toBeNull();
    unmount();
    render(<AgentComposerBar mascot={<span />} firstVisitHint={{ text: "Ask me anything here" }} />);
    expect(screen.queryByTestId("agent-composer-bar-hint")).toBeNull();
  });

  test("the first-visit bubble keeps its own storage key", () => {
    window.localStorage.setItem(AGENT_COMPOSER_BAR_FIRST_VISIT_HINT_STORAGE_KEY, "1");
    render(<AgentComposerBar mascot={<span />} firstVisitHint={{ text: "Hi", storageKey: "host.hint" }} />);
    expect(screen.getByTestId("agent-composer-bar-hint")).toBeTruthy();
  });
});

describe("AgentComposerBar keyboard shortcut", () => {
  test("⌘J / Ctrl+J puts the caret into the bar's input, also from another field", () => {
    render(
      <div>
        <input data-testid="other-field" />
        <AgentComposerBar keyboardShortcut />
      </div>,
    );
    act(() => screen.getByTestId("other-field").focus());
    act(() => {
      fireEvent.keyDown(document, { code: "KeyJ", key: "j", ctrlKey: true });
    });
    expect(document.activeElement).toBe(textareaOf());
  });

  test("without an input (face form) it hands the shortcut to the host", () => {
    const onKeyboardShortcutWithoutInput = vi.fn();
    render(<AgentComposerBar form="face" keyboardShortcut onKeyboardShortcutWithoutInput={onKeyboardShortcutWithoutInput} />);
    fireEvent.keyDown(document, { code: "KeyJ", key: "j", metaKey: true });
    expect(onKeyboardShortcutWithoutInput).toHaveBeenCalledTimes(1);
  });

  test("off by default", () => {
    render(<AgentComposerBar />);
    fireEvent.keyDown(document, { code: "KeyJ", key: "j", ctrlKey: true });
    expect(document.activeElement).not.toBe(textareaOf());
  });
});

describe("AgentComposerBar on a phone", () => {
  beforeEach(() => installWindowWidth(true));

  test("rests as the pill and grows with the focus", () => {
    render(<AgentComposerBar mascot={<span />} />);
    expect(barOf().getAttribute("data-layout")).toBe("phone");
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("compact");
    act(() => textareaOf().focus());
    expect(barOf().getAttribute("data-agent-composer-bar-state")).toBe("focused");
    expect(barOf().hasAttribute("data-focused")).toBe(true);
  });

  test("with a shell's bottom bar: `composer` while focused, `rest` again on blur", () => {
    document.body.setAttribute(DDD_BOTTOM_BAR_ATTRIBUTE, "rest");
    render(<AgentComposerBar />);
    act(() => textareaOf().focus());
    expect(document.body.getAttribute(DDD_BOTTOM_BAR_ATTRIBUTE)).toBe("composer");
    act(() => textareaOf().blur());
    expect(document.body.getAttribute(DDD_BOTTOM_BAR_ATTRIBUTE)).toBe("rest");
  });

  test("without a shell's bottom bar it writes nothing (standalone)", () => {
    render(<AgentComposerBar />);
    act(() => textareaOf().focus());
    expect(document.body.hasAttribute(DDD_BOTTOM_BAR_ATTRIBUTE)).toBe(false);
  });

  test("reports focus and blur to a listening shell, once each", () => {
    const reported: boolean[] = [];
    const listener = (event: Event) => reported.push((event as CustomEvent<{ focused: boolean }>).detail.focused);
    document.addEventListener("ddd-bottom-bar-composer-focus", listener);
    render(<AgentComposerBar />);
    act(() => textareaOf().focus());
    act(() => textareaOf().blur());
    document.removeEventListener("ddd-bottom-bar-composer-focus", listener);
    expect(reported).toEqual([true, false]);
  });

  test("unmounted with the focus, it gives `rest` back", () => {
    document.body.setAttribute(DDD_BOTTOM_BAR_ATTRIBUTE, "rest");
    const { unmount } = render(<AgentComposerBar />);
    act(() => textareaOf().focus());
    expect(document.body.getAttribute(DDD_BOTTOM_BAR_ATTRIBUTE)).toBe("composer");
    unmount();
    expect(document.body.getAttribute(DDD_BOTTOM_BAR_ATTRIBUTE)).toBe("rest");
  });

  test("a narrower phone breakpoint of the host: a 700 px window is wide", () => {
    window.matchMedia = vi.fn((query: string) => ({
      matches: query === "(max-width: 600px)" ? false : query.startsWith("(max-width:"),
      media: query,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    })) as unknown as typeof window.matchMedia;
    render(<AgentComposerBar phoneMaxWidthPx={600} />);
    expect(barOf().getAttribute("data-layout")).toBe("wide");
  });
});

describe("the band height on <body>", () => {
  const bandHeight = () => document.body.style.getPropertyValue("--ddd-composer-band-height");

  test("publishes the room the band takes, 0px while hidden, and removes it on unmount", () => {
    Object.defineProperty(window, "innerHeight", { configurable: true, value: 900 });
    const rectSpy = vi.spyOn(HTMLElement.prototype, "getBoundingClientRect").mockImplementation(function (this: HTMLElement) {
      const isBand = this.hasAttribute("data-agent-composer-bar");
      return { top: isBand ? 832 : 0, bottom: isBand ? 888 : 0, left: 0, right: 0, width: 0, height: isBand ? 56 : 0, x: 0, y: 0, toJSON: () => ({}) } as DOMRect;
    });
    const { rerender, unmount } = render(<AgentComposerBar />);
    expect(bandHeight()).toBe("68px");
    rerender(<AgentComposerBar isHidden />);
    expect(bandHeight()).toBe("0px");
    rerender(<AgentComposerBar />);
    expect(bandHeight()).toBe("68px");
    act(() => document.body.classList.add("agent-modal-open"));
    expect(bandHeight()).toBe("68px"); // the mutation observer runs after this task
    unmount();
    document.body.classList.remove("agent-modal-open");
    expect(bandHeight()).toBe("");
    rectSpy.mockRestore();
  });

  test("an open agent window publishes 0px", async () => {
    document.body.classList.add("agent-modal-open");
    render(<AgentComposerBar />);
    expect(bandHeight()).toBe("0px");
    document.body.classList.remove("agent-modal-open");
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 0));
    });
    expect(bandHeight()).not.toBe("0px");
  });
});

describe("useAgentComposerBarPageBottomBar", () => {
  const PageWithBottomBar = (props: { mode: "face" | "hidden" }) => {
    useAgentComposerBarPageBottomBar(props.mode);
    return null;
  };

  test("marks the page while it is mounted", () => {
    const { unmount } = render(<PageWithBottomBar mode="hidden" />);
    expect(document.body.getAttribute(AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE)).toBe("hidden");
    unmount();
    expect(document.body.hasAttribute(AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE)).toBe(false);
  });
});
