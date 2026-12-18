import { staticQueryFailure } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import { createStaticAgentSkillCatalogApi } from "./agent-skill-catalog-api";
import { AgentSkillCatalogScreen } from "./AgentSkillCatalogScreen";
import { sampleSkillCatalog, sampleToolDocumentation } from "./skill-catalog.spec-helper";

const withProviders = (node: ReactNode) => <TooltipProvider>{node}</TooltipProvider>;
const renderMarkdown = (source: string) => <div data-testid="markdown">{source}</div>;

const catalogApi = () =>
  createStaticAgentSkillCatalogApi({
    skills: () => ({ catalog: sampleSkillCatalog() }),
    tool: ({ toolName }) => (toolName === "searchTheWeb" ? { documentation: sampleToolDocumentation() } : staticQueryFailure({ status: 404, data: { error: "Unknown tool" } })),
    sharedBlocks: () => ({ sharedBlocks: { blocks: [{ key: "queryOptionsSyntax", title: "QueryOptions syntax", tokens: 1_683, markdown: "## QueryOptions syntax" }] } }),
  });

const renderScreen = (props: Partial<Parameters<typeof AgentSkillCatalogScreen>[0]> = {}) =>
  render(withProviders(<AgentSkillCatalogScreen api={catalogApi()} renderMarkdown={renderMarkdown} {...props} />));

const cellsOf = (container: HTMLElement, rowKey: string): string[] => [...container.querySelectorAll(`[data-totals-row="${rowKey}"] td`)].slice(1).map((cell) => cell.textContent ?? "");
const skillNamesIn = (root: ParentNode): string[] => [...root.querySelectorAll("[data-slot='skill-row']")].map((row) => row.getAttribute("data-skill") ?? "");

describe("AgentSkillCatalogScreen", () => {
  it("draws the host's block under the page head, before the section bar", () => {
    const { container } = renderScreen({ belowHeader: <nav data-testid="host-tabs">Tabs</nav> });
    const slot = container.querySelector("[data-slot='screen-below-header']");
    expect(slot?.querySelector("[data-testid='host-tabs']")).toBeTruthy();
    const sectionBar = container.querySelector("[data-slot='skill-catalog-sections']");
    expect((slot as Node).compareDocumentPosition(sectionBar as Node) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });

  it("shows the three total lines: general, purpose-bound, all", () => {
    const { container } = renderScreen();
    expect(cellsOf(container, "general")).toEqual(["3", "1", "5", "≈120", "≈1,600", "≈4,880"]);
    expect(cellsOf(container, "purposeBound")).toEqual(["1", "0", "1", "≈40", "≈200", "≈384"]);
    expect(cellsOf(container, "all")).toEqual(["4", "1", "6", "≈160", "≈1,800", "≈5,264"]);
    expect(container.querySelector('[data-totals-row="purposeBound"]')?.textContent).toContain("Only inside the runs of 1 purpose.");
  });

  it("lists the namespace groups closed, each with its kind and figures, the ungrouped one last", () => {
    const { container } = renderScreen();
    const groups = [...container.querySelectorAll("[data-slot='skill-general-section'] [data-slot='skill-group']")];
    expect(groups.map((group) => group.getAttribute("data-group"))).toEqual(["namespace:Agent", "namespace:Ungrouped"]);
    // the kind is a word of the package ("agent" → "Agent"), the ungrouped group is named by the package
    expect(groups[0]?.textContent).toContain("AgentAgent");
    expect(groups[0]?.textContent).toContain("The agent itself.");
    expect(groups[1]?.textContent).toContain("Skills without a group");
    expect(groups[0]?.querySelector("[data-slot='skill-group-figures']")?.textContent).toBe(
      "2 roots + 1 sub-skill· 4 tools· Catalog lines ≈80· Instructions ≈1,500· Tool definitions, each counted once ≈2,695· Σ if all loaded ≈4,690",
    );
    expect(skillNamesIn(container)).toEqual([]);
  });

  it("opens a group to its skills, a sub-skill nested under its root", () => {
    const { container } = renderScreen();
    fireEvent.click(screen.getByRole("button", { name: /^Agent/ }));
    const group = container.querySelector("[data-group='namespace:Agent']") as HTMLElement;
    // by area (Tasks, Web), the sub-skill under its root
    expect(skillNamesIn(group)).toEqual(["Agent.Tasks", "Agent.Web.Search", "Agent.Web.Pages"]);
    expect([...group.querySelectorAll('[data-slot="skill-area"]')].map((area) => area.getAttribute("data-area"))).toEqual(["Tasks", "Web"]);
    const searchRow = group.querySelector("[data-area='Web'] [data-slot='skill-tree-row']") as HTMLElement;
    expect(searchRow.querySelector("[data-slot='skill-sub-skills'] [data-skill]")?.getAttribute("data-skill")).toBe("Agent.Web.Pages");
    expect(searchRow.textContent).toContain("own share · +1 sub-skill ≈500 (counted separately)");
    expect(searchRow.textContent).toContain("≈2,495");
    expect(group.textContent).toContain("What the agent can do independent of a product domain.");
  });

  it("opens a skill to its packages and tools, and a tool to its drawer", () => {
    const { container } = renderScreen();
    fireEvent.click(screen.getByRole("button", { name: /^Agent/ }));
    fireEvent.click(screen.getByRole("button", { name: "Agent.Web.Search" }));
    const packages = container.querySelector("[data-skill='Agent.Web.Search'] [data-slot='skill-packages']") as HTMLElement;
    expect(packages.querySelector("[data-package]")?.getAttribute("data-package")).toBe("WebSearchToolPackage");
    expect([...packages.querySelectorAll("[data-slot='skill-tool']")].map((tool) => tool.textContent)).toEqual(["searchTheWeb≈1,200", "getWebPageAsMarkdown≈495"]);

    fireEvent.click(within(packages).getByRole("button", { name: /searchTheWeb/ }));
    const drawer = screen.getByRole("dialog");
    expect(drawer.textContent).toContain("Skill Agent.Web.Search");
    expect(drawer.textContent).toContain("Package WebSearchToolPackage");
    expect(drawer.textContent).toContain("≈1,200 tokens per turn");
    const legend = drawer.querySelector("[data-slot='proportion-bar-legend']");
    expect([...(legend?.querySelectorAll("li") ?? [])].map((entry) => entry.textContent)).toEqual([
      "Description≈484 · 40%",
      "queries≈71 · 5.9%",
      "query≈47 · 3.9%",
      "mode≈45 · 3.8%",
      "Envelope≈433 · 36%",
      "$defs.SearchWindow≈120 · 10%",
    ]);
    const parameterRows = [...drawer.querySelectorAll("[data-slot='tool-parameters'] tbody tr")].map((row) => [...row.querySelectorAll("td")].map((cell) => cell.textContent));
    expect(parameterRows).toEqual([
      ["queries", "array<string>", "71", "Several searches of one step."],
      ["queryrequired", "string", "47", "What to look for."],
      ["mode", "enum(2)", "45", "How deep to search."],
      ["window", "SearchWindow", "—", ""],
    ]);
    expect(drawer.querySelector("[data-slot='tool-wire-schema']")).toBeNull();
    fireEvent.click(within(drawer).getByRole("button", { name: "Show raw wire schema (what the model receives)" }));
    expect(within(drawer).getByRole("tree", { name: "Wire schema of the tool" })).toBeTruthy();
  });

  it("names the other skills that expose a shared tool, and shows a failed tool request", () => {
    renderScreen();
    fireEvent.click(screen.getByRole("button", { name: /^Agent/ }));
    fireEvent.click(screen.getByRole("button", { name: "Agent.Tasks" }));
    fireEvent.click(screen.getByRole("button", { name: /getWebPageAsMarkdown/ }));
    const drawer = screen.getByRole("dialog");
    expect(drawer.textContent).toContain("Skill Agent.Tasks");
    expect(drawer.textContent).toContain("Also exposed by: Agent.Web.Search");
    expect(drawer.textContent).toContain("The tool documentation could not be loaded.");
  });

  it("narrows skills and tools by the search, opens what it finds and counts the matches", () => {
    const { container } = renderScreen();
    fireEvent.change(screen.getByRole("searchbox"), { target: { value: "createTask" } });
    expect(container.querySelector("[data-slot='skill-search-count']")?.textContent).toBe("1 skill matches");
    expect([...container.querySelectorAll("[data-slot='skill-group']")].map((group) => group.getAttribute("data-group"))).toEqual(["namespace:Agent"]);
    expect(skillNamesIn(container)).toEqual(["Agent.Tasks"]);
    expect([...container.querySelectorAll("[data-slot='skill-tool']")].map((tool) => tool.getAttribute("data-tool"))).toEqual(["createTask"]);
    expect(container.querySelector("[data-slot='skill-purpose-section']")?.textContent).toContain("No purpose-bound skill matches the search.");

    fireEvent.change(screen.getByRole("searchbox"), { target: { value: "reports" } });
    expect(container.querySelector("[data-slot='skill-general-section']")?.textContent).toContain("No general skill matches the search.");
    expect(skillNamesIn(container)).toEqual(["Reports.Run"]);
  });

  it("shows the host's words for a configured group, the long description too, and the server's for the fields it leaves out", () => {
    const { container } = renderScreen({
      describeSkillGroup: (group) => (group.name === "Agent" ? { name: "Agent (host)", description: "The host's long description." } : null),
    });
    const group = container.querySelector("[data-group='namespace:Agent']") as HTMLElement;
    expect(group.textContent).toContain("Agent (host)");
    expect(group.textContent).toContain("The agent itself.");
    fireEvent.click(within(group).getByRole("button", { name: /^Agent \(host\)/ }));
    expect(group.textContent).toContain("The host's long description.");
    expect(group.textContent).not.toContain("What the agent can do independent of a product domain.");
  });

  it("lists the purposes with what they preload and may load", () => {
    const { container } = renderScreen();
    const purpose = container.querySelector("[data-group='purpose:Schedule.Run']") as HTMLElement;
    expect(purpose.textContent).toContain("Schedule.Run");
    // the package words for its own purpose, not the model-facing description of the purpose file
    expect(purpose.textContent).toContain("One run of a scheduled task:");
    expect(purpose.textContent).not.toContain("One firing of a schedule.");
    fireEvent.click(within(purpose).getByRole("button", { name: /^Schedule\.Run/ }));
    expect(purpose.textContent).toContain("PreloadsReports.Run");
    expect(purpose.textContent).toContain("May loadevery skill the account is entitled to");
    expect(skillNamesIn(purpose)).toEqual(["Reports.Run"]);
  });

  it("opens and closes all groups at once", () => {
    const { container } = renderScreen();
    fireEvent.click(screen.getByRole("button", { name: "Expand all groups" }));
    expect(skillNamesIn(container)).toEqual(["Agent.Tasks", "Agent.Web.Search", "Agent.Web.Pages", "Loose.Skill", "Reports.Run"]);
    fireEvent.click(screen.getByRole("button", { name: "Collapse all groups" }));
    expect(skillNamesIn(container)).toEqual([]);
  });

  it("shows the shared blocks with their tokens and their markdown on opening", () => {
    const { container } = renderScreen();
    const panel = container.querySelector("[data-slot='skill-shared-blocks']") as HTMLElement;
    expect(panel.querySelector("[data-shared-block='queryOptionsSyntax']")?.textContent).toBe("QueryOptions syntax≈1,683 tokens");
    fireEvent.click(within(panel).getByRole("button", { name: /QueryOptions syntax/ }));
    expect(screen.getByTestId("markdown").textContent).toBe("## QueryOptions syntax");
  });

  it("lets the host keep the open tool", () => {
    const onSelectTool = vi.fn();
    const { rerender } = renderScreen({ selectedToolName: null, onSelectTool });
    expect(screen.queryByRole("dialog")).toBeNull();
    fireEvent.click(screen.getByRole("button", { name: /^Agent/ }));
    fireEvent.click(screen.getByRole("button", { name: "Agent.Web.Search" }));
    fireEvent.click(screen.getByRole("button", { name: /searchTheWeb/ }));
    expect(onSelectTool).toHaveBeenLastCalledWith("searchTheWeb");
    // the host decides: nothing opens until it passes the tool back
    expect(screen.queryByRole("dialog")).toBeNull();
    rerender(withProviders(<AgentSkillCatalogScreen api={catalogApi()} renderMarkdown={renderMarkdown} selectedToolName="searchTheWeb" onSelectTool={onSelectTool} />));
    expect(screen.getByRole("dialog").textContent).toContain("searchTheWeb");
    fireEvent.click(within(screen.getByRole("dialog")).getByRole("button", { name: "Close" }));
    expect(onSelectTool).toHaveBeenLastCalledWith(null);
  });

  it("shows a failed catalog request and a custom title", () => {
    const failing = createStaticAgentSkillCatalogApi({ skills: () => staticQueryFailure({ status: 403, data: { error: "Not allowed" } }) });
    const { container } = render(withProviders(<AgentSkillCatalogScreen api={failing} title="Skills of the assistant" />));
    expect(container.textContent).toContain("Skills of the assistant");
    expect(container.textContent).toContain("The skill catalog could not be loaded.");
  });

  it("shows no loads column until the counts arrived, then the loads of every skill of the period", () => {
    const first = renderScreen();
    expect(first.container.querySelector("[data-slot='skill-load-count']")).toBeNull();
    first.unmount();

    const skillLoadCounts = vi.fn(() => ({ isLoadCountDataAvailable: true, loadCounts: { elements: [{ skillName: "Agent.Tasks", loadCount: 1_520 }], countedCallCount: 12_779, isTruncated: false } }));
    const { container } = render(
      withProviders(
        <AgentSkillCatalogScreen
          api={{ ...catalogApi(), useSkillLoadCountsQuery: createStaticAgentSkillCatalogApi({ skillLoadCounts }).useSkillLoadCountsQuery }}
          renderMarkdown={renderMarkdown}
        />,
      ),
    );
    expect(skillLoadCounts).toHaveBeenCalledWith(expect.objectContaining({ from: expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/), to: expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/) }));
    fireEvent.click(screen.getByRole("button", { name: /^Agent/ }));
    expect(container.querySelector("[data-skill='Agent.Tasks'] [data-slot='skill-load-count']")?.textContent).toBe("1,520");
    const others = [...container.querySelectorAll("[data-slot='skill-row']:not([data-skill='Agent.Tasks']) [data-slot='skill-load-count']")];
    expect(others.length).toBeGreaterThan(0);
    expect(others.every((cell) => cell.textContent === "0")).toBe(true);
    expect(container.textContent).toContain("12,779 counted");
  });

  it("says so when the database cannot count loads, and shows no column", () => {
    const { container } = render(
      withProviders(
        <AgentSkillCatalogScreen
          api={{ ...catalogApi(), useSkillLoadCountsQuery: createStaticAgentSkillCatalogApi({ skillLoadCounts: () => ({ isLoadCountDataAvailable: false, loadCounts: null }) }).useSkillLoadCountsQuery }}
          renderMarkdown={renderMarkdown}
        />,
      ),
    );
    expect(container.querySelector("[data-slot='skill-load-count']")).toBeNull();
    expect(container.textContent).toContain("Loads cannot be counted on this database");
  });

  it("lists the purposes with what they declare and how their runs ended", () => {
    const purposesApi = createStaticAgentSkillCatalogApi({
      purposes: () => ({
        purposes: { elements: [
          { purposeName: "Schedule.Run", description: "One firing of a task schedule.", isDefined: true, preloadSkillNames: ["Agent.TaskRunReports"], allowedLoadSkillNames: [], isScheduleRunPurpose: true, runCount: 36, finishedRunCount: 34, finishRate: 0.9444 },
          { purposeName: "Support.Ticket", description: "Answers one ticket.", isDefined: true, preloadSkillNames: [], allowedLoadSkillNames: ["Support.Replies"], isScheduleRunPurpose: false, runCount: 0, finishedRunCount: 0 },
        ] },
      }),
    });
    const { container } = render(
      withProviders(
        <AgentSkillCatalogScreen
          api={{ ...catalogApi(), useSkillPurposesQuery: purposesApi.useSkillPurposesQuery }}
          renderMarkdown={renderMarkdown}
          describeSkillPurpose={(purposeName) => (purposeName === "Support.Ticket" ? "The host's words for the ticket purpose." : null)}
        />,
      ),
    );
    fireEvent.click(within(screen.getByRole("navigation", { name: "Sections of the skill catalog" })).getByRole("button", { name: "Purposes" }));
    expect(container.querySelector("[data-slot='agent-skill-catalog-screen']")?.getAttribute("data-section")).toBe("purposes");
    const rows = [...container.querySelectorAll("[data-slot='skill-purpose']")] as HTMLElement[];
    expect(rows.map((row) => row.getAttribute("data-purpose"))).toEqual(["Schedule.Run", "Support.Ticket"]);
    expect(rows[0]?.textContent).toContain("scheduled runs");
    expect(rows[0]?.textContent).toContain("Agent.TaskRunReports");
    expect(rows[0]?.textContent).toContain("94%");
    expect(rows[0]?.textContent).toContain("34 of 36");
    expect(within(rows[0] as HTMLElement).getByRole("meter").getAttribute("aria-valuenow")).toBe("94");
    expect(rows[0]?.textContent).toContain("One run of a scheduled task:");
    expect(rows[1]?.textContent).toContain("The host's words for the ticket purpose.");
    expect(rows[1]?.textContent).not.toContain("Answers one ticket.");
    expect(rows[1]?.textContent).toContain("Support.Replies");
    expect(rows[1]?.textContent).toContain("no run");
  });
});
