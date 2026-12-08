// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, renderHook, screen } from "@testing-library/react";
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

  it("takes the host's test id, default resizable-split-handle", () => {
    render(<Column />);
    expect(separator().getAttribute("data-testid")).toBe("resizable-split-handle");
    cleanup();
    const split = renderHook(() => useResizableSplit({ minWidth: 200, maxWidth: 500 })).result.current;
    render(<ResizableSplitHandle split={split} label="Resize the list" testId="history-column-handle" />);
    expect(screen.getByTestId("history-column-handle")).toBe(separator());
  });

  it("follows a changed storage key: the width kept under the new key, else that state's default, and writes there", () => {
    storage.setItem("example.split.canvas", "450");
    const { rerender } = render(<Column storageKey="example.split.card" defaultWidth={300} />);
    expect(separator().getAttribute("aria-valuenow")).toBe("300");
    fireEvent.keyDown(separator(), { key: "Home" });
    expect(storage.getItem("example.split.card")).toBe("200");
    // the canvas opens: its own remembered width
    rerender(<Column storageKey="example.split.canvas" defaultWidth={400} />);
    expect(separator().getAttribute("aria-valuenow")).toBe("450");
    fireEvent.keyDown(separator(), { key: "End" });
    expect(storage.getItem("example.split.canvas")).toBe("500");
    expect(storage.getItem("example.split.card")).toBe("200");
    // back to the card: its width, untouched by the canvas state
    rerender(<Column storageKey="example.split.card" defaultWidth={300} />);
    expect(separator().getAttribute("aria-valuenow")).toBe("200");
    // a key nothing was kept under: the default of that state
    rerender(<Column storageKey="example.split.wide" defaultWidth={420} />);
    expect(separator().getAttribute("aria-valuenow")).toBe("420");
    fireEvent.doubleClick(separator());
    expect(storage.getItem("example.split.wide")).toBeNull();
    expect(storage.getItem("example.split.canvas")).toBe("500");
  });

  it("keeps independent widths per key: a reset under one key leaves the other's width", () => {
    const { rerender } = render(<Column storageKey="example.split.card" />);
    fireEvent.keyDown(separator(), { key: "End" });
    rerender(<Column storageKey="example.split.canvas" />);
    fireEvent.keyDown(separator(), { key: "Home" });
    fireEvent.doubleClick(separator());
    expect(separator().getAttribute("aria-valuenow")).toBe("300");
    expect(storage.getItem("example.split.canvas")).toBeNull();
    rerender(<Column storageKey="example.split.card" />);
    expect(separator().getAttribute("aria-valuenow")).toBe("500");
    expect(storage.getItem("example.split.card")).toBe("500");
  });

  it("ignores garbage stored under the new key and shows that state's default", () => {
    storage.setItem("example.split.canvas", "-40");
    storage.setItem("example.split.other", "{\"width\":300}");
    const { rerender } = render(<Column storageKey="example.split.card" />);
    rerender(<Column storageKey="example.split.canvas" defaultWidth={410} />);
    expect(separator().getAttribute("aria-valuenow")).toBe("410");
    rerender(<Column storageKey="example.split.other" defaultWidth={260} />);
    expect(separator().getAttribute("aria-valuenow")).toBe("260");
  });

  it("switches keys while the storage throws: each key keeps its width for this page", () => {
    vi.spyOn(storage, "getItem").mockImplementation(() => {
      throw new Error("blocked");
    });
    vi.spyOn(storage, "setItem").mockImplementation(() => {
      throw new Error("blocked");
    });
    vi.spyOn(storage, "removeItem").mockImplementation(() => {
      throw new Error("blocked");
    });
    const { rerender } = render(<Column storageKey="example.split.card" />);
    fireEvent.keyDown(separator(), { key: "End" });
    expect(separator().getAttribute("aria-valuenow")).toBe("500");
    rerender(<Column storageKey="example.split.canvas" defaultWidth={350} />);
    expect(separator().getAttribute("aria-valuenow")).toBe("350");
    fireEvent.keyDown(separator(), { key: "Home" });
    fireEvent.doubleClick(separator());
    expect(separator().getAttribute("aria-valuenow")).toBe("350");
    rerender(<Column storageKey="example.split.card" />);
    expect(separator().getAttribute("aria-valuenow")).toBe("500");
  });

  it("ends a drag when the storage key changes: the new key keeps its own width", () => {
    storage.setItem("example.split.canvas", "450");
    const { rerender } = render(<Column storageKey="example.split.card" />);
    act(() => {
      fireEvent.pointerDown(separator(), { button: 0, clientX: 300, pointerId: 1 });
    });
    act(() => {
      separator().dispatchEvent(new MouseEvent("pointermove", { clientX: 340, bubbles: true }));
    });
    expect(storage.getItem("example.split.card")).toBe("340");
    // the canvas opens mid-drag
    rerender(<Column storageKey="example.split.canvas" />);
    expect(separator().getAttribute("data-dragging")).toBeNull();
    act(() => {
      separator().dispatchEvent(new MouseEvent("pointermove", { clientX: 360, bubbles: true }));
    });
    expect(separator().getAttribute("aria-valuenow")).toBe("450");
    expect(storage.getItem("example.split.canvas")).toBe("450");
    expect(storage.getItem("example.split.card")).toBe("340");
  });

  it("clamps a remembered width to the window's limits now, and keeps the stored value until the reader changes it", () => {
    storage.setItem("example.split", "640");
    const { rerender } = render(<Column storageKey="example.split" maxWidth={450} />);
    // the window got narrower since the width was saved: shown, reported and dragged from the widest allowed now
    expect(separator().getAttribute("aria-valuenow")).toBe("450");
    expect(screen.getByTestId("column").style.width).toBe("450px");
    expect(storage.getItem("example.split")).toBe("640");
    // the window grows again: the remembered width returns
    rerender(<Column storageKey="example.split" maxWidth={800} />);
    expect(separator().getAttribute("aria-valuenow")).toBe("640");
    rerender(<Column storageKey="example.split" maxWidth={450} />);
    act(() => {
      fireEvent.pointerDown(separator(), { button: 0, clientX: 1000, pointerId: 1 });
    });
    // the first pixels of a drag move the edge (its start is the clamped 450, not the stored 640)
    act(() => {
      separator().dispatchEvent(new MouseEvent("pointermove", { clientX: 990, bubbles: true }));
    });
    expect(separator().getAttribute("aria-valuenow")).toBe("440");
    expect(storage.getItem("example.split")).toBe("440");
    act(() => {
      separator().dispatchEvent(new MouseEvent("pointerup", { bubbles: true }));
    });
  });

  it("a key moves from the clamped width; a default wider than the window shows clamped", () => {
    storage.setItem("example.split", "640");
    render(<Column storageKey="example.split" maxWidth={450} keyStepPx={10} />);
    fireEvent.keyDown(separator(), { key: "ArrowLeft" });
    expect(separator().getAttribute("aria-valuenow")).toBe("440");
    cleanup();
    render(<Column defaultWidth={900} maxWidth={() => 480} />);
    expect(separator().getAttribute("aria-valuenow")).toBe("480");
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
