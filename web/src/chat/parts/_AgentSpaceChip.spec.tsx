// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { AgentSpaceChip, type AgentSpaceChoice } from "./AgentSpaceChip";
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

  it("closes on Escape and shows the host's switch note", () => {
    render(<AgentSpaceChip spaces={SPACES} chosenSpaceKey="personal" onChoose={() => undefined} switchNote="New conversation in the Admin team space." testId="host-space" />);
    expect(screen.getByTestId("host-space-note").textContent).toBe("New conversation in the Admin team space.");
    fireEvent.click(screen.getByTestId("host-space-trigger"));
    expect(screen.getByTestId("host-space-list")).toBeTruthy();
    fireEvent.keyDown(document, { key: "Escape" });
    expect(screen.queryByTestId("host-space-list")).toBeNull();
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
});
