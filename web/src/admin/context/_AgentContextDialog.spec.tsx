import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { AgentContextDialog, AgentContextPanels } from "./AgentContextDialog";
import { createStaticAgentInspectContextApi } from "./agent-inspect-context-api";
import { sampleContextCompositionResponse } from "../../context-composition/context-composition.spec-helper";

const withProviders = (node: ReactNode) => <TooltipProvider>{node}</TooltipProvider>;
const api = () => createStaticAgentInspectContextApi({ contextComposition: () => sampleContextCompositionResponse() });

afterEach(cleanup);

describe("AgentContextDialog", () => {
  it("is closed without a message, and opens on the composition with the compaction threshold", () => {
    const { rerender } = render(withProviders(<AgentContextDialog api={api()} conversationId={1} messageId={null} onClose={() => undefined} />));
    expect(screen.queryByRole("dialog")).toBeNull();
    rerender(withProviders(<AgentContextDialog api={api()} conversationId={1} messageId={15} onClose={() => undefined} />));
    const dialog = screen.getByRole("dialog");
    expect(within(dialog).getByText("What the model saw")).toBeTruthy();
    expect(dialog.textContent).toContain("The request of the model call behind message #15.");
    expect(dialog.querySelector('[data-slot="compaction-threshold"]')).not.toBeNull();
    expect(dialog.querySelectorAll("[data-proportion-key]").length).toBeGreaterThan(0);
  });

  it("switches to the sent payload and closes through the host", () => {
    const onClose = vi.fn();
    render(withProviders(<AgentContextDialog api={api()} conversationId={1} messageId={15} onClose={onClose} />));
    fireEvent.click(screen.getByRole("radio", { name: "Sent payload" }));
    expect(screen.getByRole("dialog").querySelector('[data-slot="compaction-threshold"]')).toBeNull();
    fireEvent.keyDown(screen.getByRole("dialog"), { key: "Escape" });
    expect(onClose).toHaveBeenCalled();
  });
});

describe("AgentContextPanels", () => {
  it("shows the threshold only when asked (the side pane asks)", () => {
    const { container, rerender } = render(withProviders(<AgentContextPanels api={api()} conversationId={1} messageId={15} view="composition" />));
    expect(container.querySelector('[data-slot="compaction-threshold"]')).toBeNull();
    rerender(withProviders(<AgentContextPanels api={api()} conversationId={1} messageId={15} view="composition" showCompactionThreshold />));
    expect(container.querySelector('[data-slot="compaction-threshold"]')).not.toBeNull();
  });
});
