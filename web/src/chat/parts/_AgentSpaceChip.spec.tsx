// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, renderHook, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  AGENTS_COMPOSER_ROW_ATTRIBUTE,
  AgentSpaceChip,
  type AgentSpaceChoice,
  AgentSpaceSwitchNote,
  findAgentComposerRowElement,
  groupAgentSpaceChoices,
  useIsAgentComposerRowNarrow,
} from "./AgentSpaceChip";
import { installMarkingTexts } from "./chat-parts.spec-helper";

const SPACES: AgentSpaceChoice[] = [
  { key: "shared", label: "Admin team", description: "Every internal admin sees the conversation", icon: <svg data-testid="icon-shared" /> },
  { key: "personal", label: "Personal", description: "Only you" },
];

let restoreTexts: () => void;
beforeEach(() => {
  restoreTexts = installMarkingTexts();
});
afterEach(() => {
  cleanup();
  restoreTexts();
});

describe("AgentSpaceChip", () => {
  it("draws nothing while no space is chosen or the chosen key is unknown", () => {
    const { container, rerender } = render(<AgentSpaceChip spaces={SPACES} chosenSpaceKey={null} onChoose={() => undefined} />);
    expect(container.innerHTML).toBe("");
    rerender(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="world-7" onChoose={() => undefined} />);
    expect(container.innerHTML).toBe("");
  });

  it("names the space without a picker when the owner cannot choose", () => {
    render(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="personal" />);
    const trigger = screen.getByTestId("agent-space-chip-trigger");
    expect(trigger.tagName).toBe("SPAN");
    expect(trigger.textContent).toBe("Personal");
    expect(trigger.getAttribute("title")).toBe("[t] The agent works in this space for the whole conversation.");
  });

  it("opens no list with a single space on offer", () => {
    render(<AgentSpaceChip spaces={[SPACES[0] as AgentSpaceChoice]} chosenSpaceKey="shared" onChoose={() => undefined} />);
    expect(screen.getByTestId("agent-space-chip-trigger").tagName).toBe("SPAN");
  });

  it("lists the host's spaces above the chip and answers the picked key", () => {
    const onChoose = vi.fn();
    render(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={onChoose} hint="A wider space starts a new conversation" />);
    const trigger = screen.getByTestId("agent-space-chip-trigger");
    expect(trigger.getAttribute("aria-label")).toBe("[t] Space: Admin team");
    fireEvent.click(trigger);
    const list = screen.getByTestId("agent-space-chip-list");
    expect(list.textContent).toContain("[t] Space of the new conversation");
    expect(list.textContent).toContain("A wider space starts a new conversation");
    expect(list.textContent).toContain("Every internal admin sees the conversation");
    expect(screen.getByTestId("agent-space-chip-option-shared").getAttribute("aria-pressed")).toBe("true");
    fireEvent.click(screen.getByTestId("agent-space-chip-option-personal"));
    expect(onChoose).toHaveBeenCalledWith("personal");
    expect(screen.queryByTestId("agent-space-chip-list")).toBeNull();
  });

  it("closes without an answer when the chosen space is picked again", () => {
    const onChoose = vi.fn();
    render(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={onChoose} ofConversation />);
    fireEvent.click(screen.getByTestId("agent-space-chip-trigger"));
    expect(screen.getByTestId("agent-space-chip-list").textContent).toContain("[t] Space of this conversation");
    fireEvent.click(screen.getByTestId("agent-space-chip-option-shared"));
    expect(onChoose).not.toHaveBeenCalled();
    expect(screen.queryByTestId("agent-space-chip-list")).toBeNull();
  });

  it("closes on Escape with a host test id", () => {
    render(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="personal" onChoose={() => undefined} testId="host-space" />);
    fireEvent.click(screen.getByTestId("host-space-trigger"));
    expect(screen.getByTestId("host-space-list")).toBeTruthy();
    fireEvent.keyDown(document, { key: "Escape" });
    expect(screen.queryByTestId("host-space-list")).toBeNull();
  });

  it("shows the switch note above the text field in a status region that stays mounted", () => {
    const { rerender } = render(<AgentSpaceSwitchNote note={null} />);
    expect(screen.getByTestId("agent-space-switch-note-region").getAttribute("role")).toBe("status");
    expect(screen.queryByTestId("agent-space-switch-note")).toBeNull();
    rerender(<AgentSpaceSwitchNote note="New conversation in the Admin team space." />);
    expect(screen.getByTestId("agent-space-switch-note").textContent).toBe("New conversation in the Admin team space.");
  });

  it("shows the icon only on request and keeps the name as label, tooltip and hidden text", () => {
    const { rerender } = render(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={() => undefined} isIconOnly />);
    const trigger = screen.getByTestId("agent-space-chip-trigger");
    expect(trigger.getAttribute("data-icon-only")).toBe("true");
    expect(trigger.getAttribute("aria-label")).toBe("[t] Space: Admin team");
    expect(trigger.getAttribute("title")).toBe("[t] Space: Admin team");
    expect(screen.getByText("Admin team").className).toMatch(/visuallyHidden/);
    // a plain chip in icon-only mode names the space in its tooltip
    rerender(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" isIconOnly />);
    expect(screen.getByTestId("agent-space-chip-trigger").getAttribute("title")).toBe("[t] Space: Admin team");
    // a space without an icon keeps its name
    rerender(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="personal" onChoose={() => undefined} isIconOnly />);
    expect(screen.getByTestId("agent-space-chip-trigger").getAttribute("data-icon-only")).toBeNull();
  });

  it("lets another chip measure the same row with its own threshold", () => {
    const observers: { callback: ResizeObserverCallback }[] = [];
    vi.stubGlobal(
      "ResizeObserver",
      class {
        callback: ResizeObserverCallback;
        constructor(callback: ResizeObserverCallback) {
          this.callback = callback;
          observers.push(this);
        }
        observe() {}
        disconnect() {}
      },
    );
    try {
      const row = document.createElement("div");
      row.setAttribute(AGENTS_COMPOSER_ROW_ATTRIBUTE, "");
      const group = document.createElement("div");
      const chip = document.createElement("span");
      group.appendChild(chip);
      row.appendChild(group);
      const spaceChip = renderHook(() => useIsAgentComposerRowNarrow(chip, 480));
      const widerChip = renderHook(() => useIsAgentComposerRowNarrow(chip, 640));
      act(() => {
        for (const observer of observers) observer.callback([{ contentRect: { width: 576 } } as ResizeObserverEntry], observer as unknown as ResizeObserver);
      });
      expect(spaceChip.result.current).toBe(false);
      expect(widerChip.result.current).toBe(true);
    } finally {
      vi.unstubAllGlobals();
    }
  });

  it("shows the icon only while the row it sits in is narrow", () => {
    const observers: { callback: ResizeObserverCallback }[] = [];
    vi.stubGlobal(
      "ResizeObserver",
      class {
        callback: ResizeObserverCallback;
        constructor(callback: ResizeObserverCallback) {
          this.callback = callback;
          observers.push(this);
        }
        observe() {}
        disconnect() {}
      },
    );
    const resizeRowTo = (width: number) =>
      act(() => {
        for (const observer of observers) observer.callback([{ contentRect: { width } } as ResizeObserverEntry], observer as unknown as ResizeObserver);
      });
    try {
      render(
        <div>
          <AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={() => undefined} />
        </div>,
      );
      expect(screen.getByTestId("agent-space-chip-trigger").getAttribute("data-icon-only")).toBeNull();
      resizeRowTo(360);
      expect(screen.getByTestId("agent-space-chip-trigger").getAttribute("data-icon-only")).toBe("true");
      resizeRowTo(720);
      expect(screen.getByTestId("agent-space-chip-trigger").getAttribute("data-icon-only")).toBeNull();
    } finally {
      vi.unstubAllGlobals();
    }
  });

  it("shows the icon and the name cut with an ellipsis in a narrow row when asked, the icon only by default", () => {
    const observers: { callback: ResizeObserverCallback }[] = [];
    vi.stubGlobal(
      "ResizeObserver",
      class {
        callback: ResizeObserverCallback;
        constructor(callback: ResizeObserverCallback) {
          this.callback = callback;
          observers.push(this);
        }
        observe() {}
        disconnect() {}
      },
    );
    const resizeRowTo = (width: number) =>
      act(() => {
        for (const observer of observers) observer.callback([{ contentRect: { width } } as ResizeObserverEntry], observer as unknown as ResizeObserver);
      });
    try {
      const { rerender } = render(
        <div>
          <AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={() => undefined} truncatesLabelWhenNarrow />
        </div>,
      );
      const findLabel = () => screen.getByTestId("agent-space-chip-trigger").querySelector("[data-label-truncated]");
      expect(findLabel()).toBeNull();
      resizeRowTo(360);
      const trigger = screen.getByTestId("agent-space-chip-trigger");
      expect(trigger.getAttribute("data-icon-only")).toBeNull();
      expect(findLabel()?.textContent).toBe(SPACES[0].label);
      expect(findLabel()?.className).toMatch(/spaceChipLabelTruncated/);
      rerender(
        <div>
          <AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={() => undefined} truncatesLabelWhenNarrow isIconOnly />
        </div>,
      );
      expect(screen.getByTestId("agent-space-chip-trigger").getAttribute("data-icon-only")).toBe("true");
      rerender(
        <div>
          <AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={() => undefined} />
        </div>,
      );
      resizeRowTo(360);
      expect(screen.getByTestId("agent-space-chip-trigger").getAttribute("data-icon-only")).toBe("true");
      expect(findLabel()).toBeNull();
    } finally {
      vi.unstubAllGlobals();
    }
  });

  it("measures the composer's whole row, not the group of chips it sits in, and an explicit isIconOnly wins", () => {
    const observedElements: Element[] = [];
    const observers: { callback: ResizeObserverCallback }[] = [];
    vi.stubGlobal(
      "ResizeObserver",
      class {
        callback: ResizeObserverCallback;
        constructor(callback: ResizeObserverCallback) {
          this.callback = callback;
          observers.push(this);
        }
        observe(element: Element) {
          observedElements.push(element);
        }
        disconnect() {}
      },
    );
    const resizeRowTo = (width: number) =>
      act(() => {
        for (const observer of observers) observer.callback([{ contentRect: { width } } as ResizeObserverEntry], observer as unknown as ResizeObserver);
      });
    try {
      const { rerender } = render(
        <div {...{ [AGENTS_COMPOSER_ROW_ATTRIBUTE]: "actions" }} data-testid="composer-row">
          <div data-testid="start-group">
            <span>attach</span>
            <AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={() => undefined} />
          </div>
        </div>,
      );
      expect(observedElements.at(-1)).toBe(screen.getByTestId("composer-row"));
      resizeRowTo(900);
      expect(screen.getByTestId("agent-space-chip-trigger").getAttribute("data-icon-only")).toBeNull();
      resizeRowTo(360);
      expect(screen.getByTestId("agent-space-chip-trigger").getAttribute("data-icon-only")).toBe("true");
      rerender(
        <div {...{ [AGENTS_COMPOSER_ROW_ATTRIBUTE]: "actions" }} data-testid="composer-row">
          <div data-testid="start-group">
            <AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={() => undefined} isIconOnly={false} />
          </div>
        </div>,
      );
      expect(screen.getByTestId("agent-space-chip-trigger").getAttribute("data-icon-only")).toBeNull();
    } finally {
      vi.unstubAllGlobals();
    }
  });

  it("moves the focus to the chosen space on open and back to the chip after Escape or a pick", () => {
    const onChoose = vi.fn();
    render(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="personal" onChoose={onChoose} />);
    const trigger = screen.getByTestId("agent-space-chip-trigger");
    fireEvent.click(trigger);
    const list = screen.getByTestId("agent-space-chip-list");
    expect(trigger.getAttribute("aria-expanded")).toBe("true");
    expect(trigger.getAttribute("aria-controls")).toBe(list.id);
    expect(list.getAttribute("role")).toBe("group");
    expect(document.getElementById(list.getAttribute("aria-labelledby") ?? "")?.textContent).toBe("[t] Space of the new conversation");
    expect(document.activeElement).toBe(screen.getByTestId("agent-space-chip-option-personal"));
    fireEvent.keyDown(document.activeElement as Element, { key: "Escape" });
    expect(screen.queryByTestId("agent-space-chip-list")).toBeNull();
    expect(document.activeElement).toBe(trigger);
    fireEvent.click(trigger);
    fireEvent.click(screen.getByTestId("agent-space-chip-option-shared"));
    expect(onChoose).toHaveBeenCalledWith("shared");
    expect(document.activeElement).toBe(trigger);
  });

  it("opens the list above the chip by default and below on request", () => {
    const { rerender } = render(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={() => undefined} />);
    fireEvent.click(screen.getByTestId("agent-space-chip-trigger"));
    expect(screen.getByTestId("agent-space-chip-list").className).toMatch(/layerAbove/);
    rerender(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={() => undefined} listSide="below" />);
    expect(screen.getByTestId("agent-space-chip-list").className).not.toMatch(/layerAbove/);
  });

  it("groups the spaces under their headings and filters them through the search field", () => {
    const groupedSpaces: AgentSpaceChoice[] = [
      { key: "shared:ADMINS", label: "Admin team", groupLabel: "Shared" },
      { key: "personal", label: "Personal space", groupLabel: "Personal" },
    ];
    render(<AgentSpaceChip spaces={groupedSpaces} chosenSpaceKey="personal" onChoose={() => undefined} isSearchable />);
    fireEvent.click(screen.getByTestId("agent-space-chip-trigger"));
    const groups = screen.getAllByTestId("agent-space-chip-group");
    expect(groups.map((group) => group.getAttribute("aria-label"))).toEqual(["Shared", "Personal"]);
    fireEvent.change(screen.getByTestId("agent-space-chip-search"), { target: { value: "admin" } });
    expect(screen.queryByTestId("agent-space-chip-option-personal")).toBeNull();
    expect(screen.getByTestId("agent-space-chip-option-shared:ADMINS")).toBeTruthy();
    fireEvent.change(screen.getByTestId("agent-space-chip-search"), { target: { value: "nothing" } });
    expect(screen.getByTestId("agent-space-chip-empty").textContent).toBe("[t] No space matches.");
  });

  it("hands the search to the server when asked and shows the spaces as they come", () => {
    const onSearchTextChange = vi.fn();
    render(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="shared" onChoose={() => undefined} onSearchTextChange={onSearchTextChange} />);
    fireEvent.click(screen.getByTestId("agent-space-chip-trigger"));
    fireEvent.change(screen.getByTestId("agent-space-chip-search"), { target: { value: "zzz" } });
    expect(onSearchTextChange).toHaveBeenLastCalledWith("zzz");
    expect(screen.getByTestId("agent-space-chip-option-personal")).toBeTruthy();
  });

  it("keeps the order of first appearance when it groups", () => {
    const groups = groupAgentSpaceChoices([
      { key: "a", label: "A", groupLabel: "Shared" },
      { key: "b", label: "B", groupLabel: "Personal" },
      { key: "c", label: "C", groupLabel: "Shared" },
    ]);
    expect(groups.map((group) => [group.groupLabel, group.spaces.map((space) => space.key)])).toEqual([
      ["Shared", ["a", "c"]],
      ["Personal", ["b"]],
    ]);
  });
});

describe("findAgentComposerRowElement", () => {
  it("answers the closest marked composer row of an element, else its parent, so a host anchors a layer at the row", () => {
    const composerRow = document.createElement("div");
    composerRow.setAttribute(AGENTS_COMPOSER_ROW_ATTRIBUTE, "");
    const chipGroup = document.createElement("span");
    const hostChip = document.createElement("button");
    chipGroup.appendChild(hostChip);
    composerRow.appendChild(chipGroup);
    const unmarkedParent = document.createElement("div");
    const looseChip = document.createElement("button");
    unmarkedParent.appendChild(looseChip);

    expect(findAgentComposerRowElement(hostChip)).toBe(composerRow);
    expect(findAgentComposerRowElement(looseChip)).toBe(unmarkedParent);
    expect(findAgentComposerRowElement(document.createElement("button"))).toBeNull();
    expect(findAgentComposerRowElement(null)).toBeNull();
  });
});
