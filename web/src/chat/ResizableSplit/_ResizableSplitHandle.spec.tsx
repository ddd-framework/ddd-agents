// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { ResizableSplitHandle } from "./ResizableSplitHandle";
import { clampResizableSplitWidth, useResizableSplit, type UseResizableSplitOptions } from "./use-resizable-split";

/** An in-memory storage (the spec setup's getter points the global at itself under jsdom). */
class MemoryStorage {
  protected readonly items = new Map<string, string>();
  getItem(key: string): string | null {
    return this.items.get(key) ?? null;
  }
  setItem(key: string, value: string): void {
    this.items.set(key, String(value));
  }
  removeItem(key: string): void {
    this.items.delete(key);
  }
  clear(): void {
    this.items.clear();
  }
}
const storage = new MemoryStorage();
Object.defineProperty(window, "localStorage", { configurable: true, value: storage });

afterEach(() => {
  cleanup();
  storage.clear();
  vi.restoreAllMocks();
});

const Column = (props: Partial<UseResizableSplitOptions>) => {
  const split = useResizableSplit({ minWidth: 200, maxWidth: 500, defaultWidth: 300, ...props });
  return (
    <div>
      <aside data-testid="column" style={{ width: split.shownWidth ?? undefined }} />
      <ResizableSplitHandle split={split} label="Resize the list" />
    </div>
  );
};

const separator = () => screen.getByRole("separator", { name: "Resize the list" });

describe("useResizableSplit with ResizableSplitHandle", () => {
  it("is a vertical separator with its values, and the default width before any change", () => {
    render(<Column />);
    expect(separator().getAttribute("aria-orientation")).toBe("vertical");
    expect(separator().getAttribute("aria-valuemin")).toBe("200");
    expect(separator().getAttribute("aria-valuemax")).toBe("500");
    expect(separator().getAttribute("aria-valuenow")).toBe("300");
    expect(separator().tabIndex).toBe(0);
  });

  it("moves with the arrows, Home and End within the limits, and a double click resets it", () => {
    const onWidthChange = vi.fn();
    render(<Column onWidthChange={onWidthChange} keyStepPx={50} />);
    fireEvent.keyDown(separator(), { key: "ArrowRight" });
    expect(separator().getAttribute("aria-valuenow")).toBe("350");
    fireEvent.keyDown(separator(), { key: "ArrowLeft" });
    fireEvent.keyDown(separator(), { key: "ArrowLeft" });
    expect(separator().getAttribute("aria-valuenow")).toBe("250");
    fireEvent.keyDown(separator(), { key: "End" });
    expect(separator().getAttribute("aria-valuenow")).toBe("500");
    fireEvent.keyDown(separator(), { key: "ArrowRight" });
    expect(separator().getAttribute("aria-valuenow")).toBe("500");
    fireEvent.keyDown(separator(), { key: "Home" });
    expect(separator().getAttribute("aria-valuenow")).toBe("200");
    fireEvent.doubleClick(separator());
    expect(separator().getAttribute("aria-valuenow")).toBe("300");
    expect(onWidthChange).toHaveBeenLastCalledWith(null);
  });

  it("on a start edge the arrows point the other way: left widens, Home is the widest", () => {
    render(<Column edge="start" keyStepPx={50} />);
    fireEvent.keyDown(separator(), { key: "ArrowLeft" });
    expect(separator().getAttribute("aria-valuenow")).toBe("350");
    fireEvent.keyDown(separator(), { key: "Home" });
    expect(separator().getAttribute("aria-valuenow")).toBe("500");
  });

  it("follows a drag of the pointer, clamped", () => {
    render(<Column />);
    act(() => {
      fireEvent.pointerDown(separator(), { button: 0, clientX: 300, pointerId: 1 });
    });
    act(() => {
      separator().dispatchEvent(new MouseEvent("pointermove", { clientX: 380, bubbles: true }));
    });
    expect(separator().getAttribute("aria-valuenow")).toBe("380");
    act(() => {
      separator().dispatchEvent(new MouseEvent("pointermove", { clientX: 900, bubbles: true }));
    });
    expect(separator().getAttribute("aria-valuenow")).toBe("500");
    act(() => {
      separator().dispatchEvent(new MouseEvent("pointerup", { bubbles: true }));
    });
    act(() => {
      separator().dispatchEvent(new MouseEvent("pointermove", { clientX: 320, bubbles: true }));
    });
    expect(separator().getAttribute("aria-valuenow")).toBe("500");
  });

  it("drives the width a host keeps", () => {
    const onWidthChange = vi.fn();
    render(<Column width={420} onWidthChange={onWidthChange} />);
    expect(separator().getAttribute("aria-valuenow")).toBe("420");
    fireEvent.keyDown(separator(), { key: "ArrowRight" });
    expect(onWidthChange).toHaveBeenCalledWith(444);
    // the host did not take it over: the shown width stays the host's
    expect(separator().getAttribute("aria-valuenow")).toBe("420");
  });

  it("remembers the width per key and forgets it on the reset", () => {
    const { unmount } = render(<Column storageKey="example.split" />);
    fireEvent.keyDown(separator(), { key: "End" });
    expect(storage.getItem("example.split")).toBe("500");
    unmount();
    render(<Column storageKey="example.split" />);
    expect(separator().getAttribute("aria-valuenow")).toBe("500");
    fireEvent.doubleClick(separator());
    expect(storage.getItem("example.split")).toBeNull();
  });

  it("works without storage and ignores a stored value that is no width", () => {
    storage.setItem("example.split", "wide");
    render(<Column storageKey="example.split" />);
    expect(separator().getAttribute("aria-valuenow")).toBe("300");
    cleanup();
    vi.spyOn(storage, "getItem").mockImplementation(() => {
      throw new Error("blocked");
    });
    vi.spyOn(storage, "setItem").mockImplementation(() => {
      throw new Error("blocked");
    });
    render(<Column storageKey="example.split" />);
    fireEvent.keyDown(separator(), { key: "End" });
    expect(separator().getAttribute("aria-valuenow")).toBe("500");
  });

  it("does nothing while disabled", () => {
    render(<Column disabled />);
    expect(separator().getAttribute("aria-disabled")).toBe("true");
    fireEvent.keyDown(separator(), { key: "End" });
    fireEvent.doubleClick(separator());
    expect(separator().getAttribute("aria-valuenow")).toBe("300");
  });

  it("clamps and rounds; a maximum below the minimum counts as the minimum", () => {
    expect(clampResizableSplitWidth(100.4, 200, 500)).toBe(200);
    expect(clampResizableSplitWidth(321.6, 200, 500)).toBe(322);
    expect(clampResizableSplitWidth(900, 200, 100)).toBe(200);
  });
});
