// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, test, vi } from "vitest";
import { installPhoneLayout } from "../phone/phone.spec-helper";
import { ConversationMessageInput } from "./ConversationMessageInput";

/**
 * The composer on a phone (`AgentsEnvironment.phoneLayout`): at rest a pill with the paperclip beside it, open while the
 * text has the focus or the composer holds text or files; "Return" of a touch keyboard adds a line.
 */

let undoPhoneLayout: (() => void) | null = null;
afterEach(() => {
  cleanup();
  undoPhoneLayout?.();
  undoPhoneLayout = null;
  vi.restoreAllMocks();
});

const composerRootOf = (textarea: HTMLElement) => textarea.closest("[data-agents-composer]") as HTMLElement;

const typeText = (textarea: HTMLElement, text: string) => {
  textarea.textContent = text;
  fireEvent.input(textarea);
};

describe("ConversationMessageInput on a phone", () => {
  test("rests as a pill, opens on focus and with text, and rests again when empty and left", () => {
    undoPhoneLayout = installPhoneLayout();
    render(<ConversationMessageInput actionsSlotStart={<button type="button">Attach</button>} actionsSlot={<button type="button">Settings</button>} />);
    const textarea = screen.getByTestId("chat-input-textarea");
    const composerRoot = composerRootOf(textarea);
    expect(composerRoot.getAttribute("data-agents-composer")).toBe("rest");
    // the paperclip is one element beside the pill (never remounted between the two states)
    const attach = screen.getByRole("button", { name: "Attach" });
    expect(attach.parentElement?.className).toMatch(/phoneStart/);
    fireEvent.focus(textarea);
    expect(composerRoot.getAttribute("data-agents-composer")).toBe("open");
    expect(screen.getByRole("button", { name: "Attach" })).toBe(attach);
    typeText(textarea, "Hello");
    fireEvent.blur(textarea);
    expect(composerRoot.getAttribute("data-agents-composer")).toBe("open");
    typeText(textarea, "");
    fireEvent.blur(textarea);
    expect(composerRoot.getAttribute("data-agents-composer")).toBe("rest");
  });

  test("a tap on its own controls keeps it open; a tap outside lets it rest", () => {
    undoPhoneLayout = installPhoneLayout();
    render(
      <div>
        <ConversationMessageInput actionsSlotStart={<button type="button">Attach</button>} />
        <p data-testid="outside">thread</p>
      </div>,
    );
    const textarea = screen.getByTestId("chat-input-textarea");
    const composerRoot = composerRootOf(textarea);
    fireEvent.focus(textarea);
    fireEvent.pointerDown(screen.getByRole("button", { name: "Attach" }));
    fireEvent.blur(textarea);
    expect(composerRoot.getAttribute("data-agents-composer")).toBe("open");
    fireEvent.pointerDown(screen.getByTestId("outside"));
    expect(composerRoot.getAttribute("data-agents-composer")).toBe("rest");
  });

  test("is open while it holds files above the text", async () => {
    undoPhoneLayout = installPhoneLayout();
    vi.spyOn(HTMLElement.prototype, "getBoundingClientRect").mockImplementation(function (this: HTMLElement) {
      const height = this.querySelector('[data-testid="attachments"]') ? 44 : 0;
      return { x: 0, y: 0, top: 0, left: 0, bottom: height, right: 0, width: 300, height, toJSON: () => ({}) } as DOMRect;
    });
    render(<ConversationMessageInput topSlot={<div data-testid="attachments">a.pdf</div>} />);
    await act(async () => undefined);
    expect(composerRootOf(screen.getByTestId("chat-input-textarea")).getAttribute("data-agents-composer")).toBe("open");
  });

  test("Return of a touch keyboard adds a line; a hardware keyboard's Enter sends", () => {
    const onSendMessage = vi.fn();
    undoPhoneLayout = installPhoneLayout({ typesOnTouchKeyboard: true });
    const { unmount } = render(<ConversationMessageInput onSendMessage={onSendMessage} />);
    const touchTextarea = screen.getByTestId("chat-input-textarea");
    typeText(touchTextarea, "Hello");
    fireEvent.keyDown(touchTextarea, { key: "Enter" });
    expect(onSendMessage).not.toHaveBeenCalled();
    unmount();
    undoPhoneLayout();
    undoPhoneLayout = installPhoneLayout({ typesOnTouchKeyboard: false });
    render(<ConversationMessageInput onSendMessage={onSendMessage} />);
    const textarea = screen.getByTestId("chat-input-textarea");
    typeText(textarea, "Hello");
    fireEvent.keyDown(textarea, { key: "Enter" });
    expect(onSendMessage).toHaveBeenCalledTimes(1);
  });

  test("a wide window keeps the composer as it was", () => {
    undoPhoneLayout = installPhoneLayout({ isPhoneWidth: false });
    render(<ConversationMessageInput actionsSlotStart={<button type="button">Attach</button>} />);
    const textarea = screen.getByTestId("chat-input-textarea");
    expect(textarea.closest("[data-agents-composer]")).toBeNull();
    expect(screen.getByRole("button", { name: "Attach" }).parentElement?.className).toMatch(/actionsStart/);
  });
});
