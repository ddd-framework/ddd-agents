// @vitest-environment jsdom
import { cleanup, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, test, vi } from "vitest";
import { ConversationMessageInput } from "./ConversationMessageInput";

/**
 * Cmd/Ctrl+V of files: with `onFilesPasted` the host gets them (read by `readPastedFiles`) and no
 * text goes into the input; a copy out of an office program stays text; without the handler a paste takes its plain
 * text only, as before.
 */

const fileItem = (file: File) =>
  ({ kind: "file", type: file.type, getAsFile: () => file, webkitGetAsEntry: () => null }) as unknown as DataTransferItem;

const paste = (target: HTMLElement, clipboard: { types: string[]; files?: File[]; text?: string }) => {
  const event = new Event("paste", { bubbles: true, cancelable: true });
  Object.defineProperty(event, "clipboardData", {
    value: {
      types: clipboard.types,
      items: (clipboard.files ?? []).map(fileItem),
      files: clipboard.files ?? [],
      getData: (format: string) => (format === "text/plain" ? (clipboard.text ?? "") : ""),
    },
  });
  target.dispatchEvent(event);
  return event;
};

const picture = (name: string) => new File(["png"], name, { type: "image/png" });

afterEach(cleanup);

describe("ConversationMessageInput paste of files", () => {
  test("hands several pasted files to the host and puts no text into the input", async () => {
    const onFilesPasted = vi.fn();
    render(<ConversationMessageInput onFilesPasted={onFilesPasted} />);
    const input = screen.getByTestId("chat-input-textarea");

    const event = paste(input, { types: ["Files", "text/plain"], files: [picture("a.png"), picture("b.png")], text: "a.png" });

    expect(event.defaultPrevented).toBe(true);
    await waitFor(() => expect(onFilesPasted).toHaveBeenCalledTimes(1));
    expect(onFilesPasted.mock.calls[0][0].files.map((file: File) => file.name)).toEqual(["a.png", "b.png"]);
    expect(input.textContent).toBe("");
  });

  test("keeps a copy out of an office program as text", async () => {
    const onFilesPasted = vi.fn();
    const execCommand = vi.fn();
    Object.assign(document, { execCommand, queryCommandSupported: () => true });
    render(<ConversationMessageInput onFilesPasted={onFilesPasted} />);

    paste(screen.getByTestId("chat-input-textarea"), {
      types: ["text/plain", "text/html", "Files"],
      files: [picture("range.png")],
      text: "Q1\t1200",
    });

    expect(execCommand).toHaveBeenCalledWith("insertText", false, "Q1\t1200");
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(onFilesPasted).not.toHaveBeenCalled();
  });

  test("without a handler a paste of files inserts nothing, as before", async () => {
    const execCommand = vi.fn();
    Object.assign(document, { execCommand, queryCommandSupported: () => true });
    render(<ConversationMessageInput />);

    const event = paste(screen.getByTestId("chat-input-textarea"), { types: ["Files"], files: [picture("a.png")] });

    expect(event.defaultPrevented).toBe(true);
    expect(execCommand).not.toHaveBeenCalled();
  });
});
