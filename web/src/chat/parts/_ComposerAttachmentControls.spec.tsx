// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, renderHook, screen } from "@testing-library/react";
import type { DragEvent } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { installMarkingTexts } from "./chat-parts.spec-helper";
import { ComposerAttachButton, ComposerDropHint, dropCarriesFolder, useComposerFileDrop, useComposerFilePaste } from "./ComposerAttachmentControls";

let restoreTexts: () => void;
beforeEach(() => {
  restoreTexts = installMarkingTexts();
});
afterEach(() => {
  cleanup();
  restoreTexts();
});

const file = (name: string) => new File(["x"], name, { type: "text/plain" });

describe("ComposerAttachButton", () => {
  it("picks files from the device without host entries", () => {
    const onFiles = vi.fn();
    render(<ComposerAttachButton onFiles={onFiles} />);
    const button = screen.getByTestId("agent-composer-attach");
    expect(button.getAttribute("aria-label")).toBe("[t] Attach files");
    const input = screen.getByTestId("agent-composer-attach-input") as HTMLInputElement;
    const click = vi.spyOn(input, "click");
    fireEvent.click(button);
    expect(click).toHaveBeenCalled();
    fireEvent.change(input, { target: { files: [file("a.txt")] } });
    expect(onFiles).toHaveBeenCalledWith([expect.objectContaining({ name: "a.txt" })]);
    expect(screen.queryByRole("menu")).toBeNull();
  });

  it("opens a menu with the device upload and the host's entries", () => {
    const onSelect = vi.fn();
    render(<ComposerAttachButton onFiles={() => undefined} items={[{ id: "drive", label: "Choose from files", onSelect, icon: <span data-testid="drive-icon" /> }]} />);
    const button = screen.getByTestId("agent-composer-attach");
    fireEvent.click(button);
    expect(button.getAttribute("aria-expanded")).toBe("true");
    const entries = screen.getAllByRole("menuitem");
    expect(entries.map((entry) => entry.textContent)).toEqual(["[t] Upload from device", "Choose from files"]);
    expect(screen.getByTestId("drive-icon")).toBeTruthy();
    fireEvent.click(entries[1]);
    expect(onSelect).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole("menu")).toBeNull();

    const click = vi.spyOn(screen.getByTestId("agent-composer-attach-input") as HTMLInputElement, "click");
    fireEvent.click(button);
    fireEvent.click(screen.getAllByRole("menuitem")[0]);
    expect(click).toHaveBeenCalled();
  });

  it("does what the host's onClick says, and nothing while disabled", () => {
    const onClick = vi.fn();
    const { rerender } = render(<ComposerAttachButton onFiles={() => undefined} onClick={onClick} items={[{ id: "drive", label: "Choose from files", onSelect: () => undefined }]} />);
    fireEvent.click(screen.getByTestId("agent-composer-attach"));
    expect(onClick).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole("menu")).toBeNull();
    rerender(<ComposerAttachButton onFiles={() => undefined} onClick={onClick} disabled />);
    fireEvent.click(screen.getByTestId("agent-composer-attach"));
    expect(onClick).toHaveBeenCalledTimes(1);
  });
});

describe("ComposerDropHint", () => {
  it("names the agent when the host gives its name", () => {
    const { rerender } = render(<ComposerDropHint agentName="Ada" />);
    expect(screen.getByTestId("agent-composer-drop-hint").textContent).toBe("[t] Drop files to give them to Ada");
    rerender(<ComposerDropHint />);
    expect(screen.getByTestId("agent-composer-drop-hint").textContent).toBe("[t] Drop files here");
  });
});

/** A drag event of files, with the items a folder drop carries when asked. */
const fileDrag = (files: File[], withFolder = false) =>
  ({
    preventDefault: vi.fn(),
    dataTransfer: {
      types: ["Files"],
      files,
      dropEffect: "none",
      items: withFolder ? [{ kind: "file", webkitGetAsEntry: () => ({ isDirectory: true }) }] : [],
    },
  }) as unknown as DragEvent<HTMLElement>;

describe("useComposerFileDrop and useComposerFilePaste", () => {
  it("shows the hint while files are dragged over and hands dropped files over", () => {
    const onFiles = vi.fn();
    const { result } = renderHook(() => useComposerFileDrop(onFiles, true));
    act(() => result.current.chatAreaProps.onDragEnter?.(fileDrag([])));
    expect(result.current.isDragging).toBe(true);
    act(() => result.current.chatAreaProps.onDrop?.(fileDrag([file("a.txt")])));
    expect(result.current.isDragging).toBe(false);
    expect(onFiles).toHaveBeenCalledWith([expect.objectContaining({ name: "a.txt" })]);
  });

  it("hands a folder drop to the host, and ignores a drop while disabled", () => {
    const onFiles = vi.fn();
    const onDroppedFolder = vi.fn();
    const { result, rerender } = renderHook(({ isEnabled }) => useComposerFileDrop(onFiles, isEnabled, onDroppedFolder), { initialProps: { isEnabled: true } });
    act(() => result.current.chatAreaProps.onDrop?.(fileDrag([file("a.txt")], true)));
    expect(onDroppedFolder).toHaveBeenCalledTimes(1);
    expect(onFiles).not.toHaveBeenCalled();
    rerender({ isEnabled: false });
    act(() => result.current.chatAreaProps.onDrop?.(fileDrag([file("b.txt")])));
    expect(onFiles).not.toHaveBeenCalled();
    expect(dropCarriesFolder(null)).toBe(false);
  });

  it("hands pasted files over and names a pasted folder", () => {
    const onFiles = vi.fn();
    const onFolderPasted = vi.fn();
    const { result } = renderHook(() => useComposerFilePaste(onFiles, true, onFolderPasted));
    result.current({ files: [file("a.txt")], unreadableNames: ["Photos"] });
    expect(onFiles).toHaveBeenCalledTimes(1);
    expect(onFolderPasted).toHaveBeenCalledWith(["Photos"]);
  });
});
