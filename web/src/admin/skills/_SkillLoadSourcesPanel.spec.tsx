import { staticQueryFailure } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { createStaticAgentSkillCatalogApi } from "./agent-skill-catalog-api";
import type { AgentSkillLoadSourcesResponse } from "./agent-skill-catalog-types";
import { isSkillPreloadCandidate, SKILL_LOAD_SOURCES_COLLAPSED_ROW_COUNT, SkillLoadSourcesPanel } from "./SkillLoadSourcesPanel";

const period = { from: "2026-11-16", to: "2026-11-29" };

const renderPanel = (skillLoadSources: () => AgentSkillLoadSourcesResponse | ReturnType<typeof staticQueryFailure>) =>
  render(
    <TooltipProvider>
      <SkillLoadSourcesPanel api={createStaticAgentSkillCatalogApi({ skillLoadSources })} period={period} />
    </TooltipProvider>,
  );

const cellsOf = (container: HTMLElement, skillName: string): string[] =>
  [...container.querySelectorAll(`[data-slot='skill-load-source'][data-skill='${skillName}'] td`)].slice(1).map((cell) => cell.textContent ?? "");

describe("SkillLoadSourcesPanel", () => {
  it("shows the loads of each skill by source, the preload outcome of the period and marks a preload candidate", () => {
    const skillLoadSources = vi.fn(() => ({
      isLoadSourceDataAvailable: true,
      loadSources: {
        elements: [
          { skillName: "Accounts.Profiles", modelLoadCount: 41 },
          { skillName: "Support.Tickets", preloadCount: 12, subPassPreloadCount: 0, modelLoadCount: 3, preloadUsedCount: 10, preloadUnusedCount: 2 },
          { skillName: "Agent.Web.Downloads", subPassPreloadCount: 4, preloadUsedCount: 1, preloadUnusedCount: 3 },
        ],
        preloadUsedTurnCount: 11,
        preloadUnusedTurnCount: 5,
        preloadUsedShare: 11 / 16,
        isModelLoadCountAvailable: true,
      },
    }));
    const { container } = renderPanel(skillLoadSources);

    expect(skillLoadSources).toHaveBeenCalledWith(period);
    expect(cellsOf(container, "Support.Tickets")).toEqual(["12", "0", "3", "10", "2"]);
    expect(cellsOf(container, "Agent.Web.Downloads")).toEqual(["0", "4", "0", "1", "3"]);
    const candidateRow = container.querySelector("[data-skill='Accounts.Profiles']");
    expect(candidateRow?.textContent).toContain("preload candidate");
    expect(container.querySelector("[data-skill='Support.Tickets']")?.textContent).not.toContain("preload candidate");
    expect(screen.getByRole("meter", { name: "Preloads used" }).getAttribute("aria-valuenow")).toBe("69");
    expect(container.textContent).toContain("11 used, 5 unused");
  });

  it("collapses a long list and shows it all on asking", () => {
    const elements = Array.from({ length: SKILL_LOAD_SOURCES_COLLAPSED_ROW_COUNT + 3 }, (_, index) => ({ skillName: `Skill.N${index}`, modelLoadCount: 1 }));
    const { container } = renderPanel(() => ({ loadSources: { elements, preloadUsedShare: null } }));

    expect(container.querySelectorAll("[data-slot='skill-load-source']")).toHaveLength(SKILL_LOAD_SOURCES_COLLAPSED_ROW_COUNT);
    expect(container.textContent).toContain("no preloading turn");
    fireEvent.click(screen.getByRole("button", { name: `Show all ${elements.length} skills` }));
    expect(container.querySelectorAll("[data-slot='skill-load-source']")).toHaveLength(elements.length);
  });

  it("says so when the model's loads or the events cannot be read, and shows a failed request", () => {
    const partial = renderPanel(() => ({ isLoadSourceDataAvailable: false, loadSources: { elements: [], isModelLoadCountAvailable: false, isTruncated: true } }));
    expect(partial.container.textContent).toContain("The turn events cannot be read on this database");
    expect(partial.container.textContent).toContain("only the preloads are shown");
    expect(partial.container.textContent).toContain("the newest were counted");
    expect(partial.container.textContent).toContain("No skill was loaded in this period.");
    partial.unmount();

    renderPanel(() => staticQueryFailure({ status: 403, data: { error: "Not allowed" } }));
    expect(screen.getByText("The skill load sources could not be loaded.")).toBeTruthy();
  });

  it("calls a skill a preload candidate only when the model loaded it and no preload brought it", () => {
    expect(isSkillPreloadCandidate({ skillName: "A", modelLoadCount: 2 })).toBe(true);
    expect(isSkillPreloadCandidate({ skillName: "A", modelLoadCount: 2, subPassPreloadCount: 1 })).toBe(false);
    expect(isSkillPreloadCandidate({ skillName: "A", preloadCount: 3 })).toBe(false);
  });
});
