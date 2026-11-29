import type { AgentSkillCatalog, AgentSkillCatalogEntry, AgentSkillCatalogTool, AgentSkillToolDocumentation } from "./agent-skill-catalog-types";

const tool = (name: string, tokens: number, parameters: Record<string, number> | never[] = []): AgentSkillCatalogTool => ({
  name,
  tokens,
  components: { total: tokens, description: Math.round(tokens / 3), parameters, defs: [], envelope: 20 },
});

const skill = (name: string, instructionTokens: number, packages: AgentSkillCatalogEntry["packages"], further: Partial<AgentSkillCatalogEntry> = {}): AgentSkillCatalogEntry => {
  const toolDefTokens = (packages ?? []).reduce((sum, skillPackage) => sum + (skillPackage.total ?? 0), 0);
  return {
    name,
    total: instructionTokens + toolDefTokens,
    instructionTokens,
    toolDefTokens,
    toolCount: (packages ?? []).reduce((count, skillPackage) => count + (skillPackage.tools ?? []).length, 0),
    packages,
    isSubSkill: false,
    subSkillNames: [],
    catalogLineTokens: 40,
    onlyUnderPurposeNames: [],
    notUnderPurposeNames: [],
    isPurposeBound: false,
    offeredUnderPurposeNames: [],
    ...further,
  };
};

const SEARCH_TOOLS = [tool("searchTheWeb", 1_200, { query: 47, mode: 45 }), tool("getWebPageAsMarkdown", 495, { url: 30 })];
const PAGE_TOOLS = [tool("readPageSection", 300, { url: 30, section: 25 })];
const TASK_TOOLS = [tool("createTask", 700, { title: 20 }), tool("getWebPageAsMarkdown", 495, { url: 30 })];
const REPORT_TOOLS = [tool("readReport", 184)];
const LOOSE_TOOLS = [tool("looseTool", 90)];

/** A small catalog in the answer's shape: two namespace groups, a root with a sub-skill, a shared tool, one purpose. */
export const sampleSkillCatalog = (): AgentSkillCatalog => {
  const skills: AgentSkillCatalogEntry[] = [
    skill("Agent.Web.Search", 800, [{ name: "WebSearchToolPackage", total: 1_695, toolCount: 2, tools: SEARCH_TOOLS }], { subSkillNames: ["Agent.Web.Pages"] }),
    skill("Agent.Tasks", 500, [{ name: "TaskToolPackage", total: 1_195, toolCount: 2, tools: TASK_TOOLS }]),
    skill("Agent.Web.Pages", 200, [{ name: "WebPagesToolPackage", total: 300, toolCount: 1, tools: PAGE_TOOLS }], { isSubSkill: true }),
    skill("Reports.Run", 200, [{ name: "ReportToolPackage", total: 184, toolCount: 1, tools: REPORT_TOOLS }], {
      onlyUnderPurposeNames: ["Schedule.Run"],
      isPurposeBound: true,
      offeredUnderPurposeNames: ["Schedule.Run"],
    }),
    skill("Loose.Skill", 100, [{ name: "LooseToolPackage", total: 90, toolCount: 1, tools: LOOSE_TOOLS }]),
  ];
  return {
    totals: {
      skillCount: 5,
      uniqueToolCount: 6,
      sumOfSkillTotals: 5_264,
      instructionTokens: 1_800,
      uniqueToolDefTokens: 2_969,
      rootSkillCount: 4,
      subSkillCount: 1,
      rootCatalogTokens: 120,
      generalRootSkillCount: 3,
      generalSubSkillCount: 1,
      generalToolCount: 5,
      generalInstructionTokens: 1_600,
      generalSumOfSkillTotals: 4_880,
      purposeBoundRootSkillCount: 1,
      purposeBoundSubSkillCount: 0,
      purposeBoundToolCount: 1,
      purposeBoundCatalogTokens: 40,
      purposeBoundInstructionTokens: 200,
      purposeBoundSumOfSkillTotals: 384,
      purposeCount: 1,
    },
    skills,
    namespaceGroups: [
      {
        name: "Agent",
        kind: "agent",
        shortDescription: "The agent itself.",
        description: "What the agent can do independent of a product domain.",
        skillNames: ["Agent.Web.Search", "Agent.Tasks", "Agent.Web.Pages"],
        rootSkillCount: 2,
        subSkillCount: 1,
        toolCount: 4,
        catalogTokens: 80,
        instructionTokens: 1_500,
        uniqueToolDefTokens: 2_695,
        sumOfSkillTotals: 4_690,
      },
      {
        name: "Ungrouped",
        kind: "ungrouped",
        isUngrouped: true,
        shortDescription: "General skills whose name matches no configured namespace group.",
        description: "Add the prefix to a group.",
        skillNames: ["Loose.Skill"],
        rootSkillCount: 1,
        subSkillCount: 0,
        toolCount: 1,
        catalogTokens: 40,
        instructionTokens: 100,
        uniqueToolDefTokens: 90,
        sumOfSkillTotals: 190,
      },
    ],
    purposeGroups: [
      {
        purposeName: "Schedule.Run",
        description: "One firing of a schedule.",
        isDefined: true,
        preloadSkillNames: ["Reports.Run"],
        allowedLoadSkillNames: [],
        skillNames: ["Reports.Run"],
        rootSkillCount: 1,
        subSkillCount: 0,
        toolCount: 1,
        catalogTokens: 40,
        instructionTokens: 200,
        uniqueToolDefTokens: 184,
        sumOfSkillTotals: 384,
      },
    ],
  };
};

/** The documentation of `searchTheWeb` in the answer's shape. */
export const sampleToolDocumentation = (): AgentSkillToolDocumentation => ({
  name: "searchTheWeb",
  skill: "Agent.Web.Search",
  package: "WebSearchToolPackage",
  tokens: 1_200,
  components: { total: 1_200, description: 484, parameters: { queries: 71, query: 47, mode: 45 }, defs: { SearchWindow: 120 }, envelope: 433 },
  openAiToolSchema: {
    type: "function",
    function: {
      name: "searchTheWeb",
      description: "Searches the live web.",
      parameters: {
        type: "object",
        required: ["query"],
        properties: {
          query: { type: "string", description: "What to look for." },
          queries: { type: "array", items: { type: "string" }, description: "Several searches of one step." },
          mode: { type: "string", enum: ["fast", "web"], description: "How deep to search." },
          window: { $ref: "#/$defs/SearchWindow" },
        },
        $defs: { SearchWindow: { type: "object", properties: { from: { type: "string" }, to: { type: "string" } } } },
      },
    },
  },
});
