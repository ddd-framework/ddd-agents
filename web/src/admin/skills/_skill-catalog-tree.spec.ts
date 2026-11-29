import { describe, expect, it } from "vitest";
import type { AgentSkillCatalogEntry } from "./agent-skill-catalog-types";
import { SERIES_FILL_CLASS_NAMES } from "../blocks/series-fill-classes";
import { agentSkillCatalogEndpointDefinitions, buildAgentSkillCatalogRequests, createStaticAgentSkillCatalogApi } from "./agent-skill-catalog-api";
import { sampleSkillCatalog, sampleToolDocumentation } from "./skill-catalog.spec-helper";
import { skillToolTokenPartFillClassNameOf } from "./skill-catalog-colors";
import {
  buildSkillNamespaceSections,
  buildSkillPurposeSections,
  buildSkillToolParameterRows,
  buildSkillToolTokenParts,
  buildSkillTreeRows,
  countFilteredSkills,
  filterSkill,
  filterSkillTreeRows,
  findSkillToolLocations,
  generalSkillsOf,
  groupSkillTreeRowsByArea,
  heaviestToolTokensOf,
  normalizeSkillTokenEntries,
  sharedBlocksOf,
  skillAreaOf,
  skillLoadCountsByNameOf,
  skillToolDefinitionTokensOf,
  skillToolParameterTokensOf,
  summarizeJsonSchemaType,
  summarizeSkillGroup,
  sumSubSkillTotals,
  unwrapHardLineBreaks,
} from "./skill-catalog-tree";

describe("reading the token maps of a tool", () => {
  it("accepts a map, an empty list for an empty map, and a list of named counts", () => {
    expect(normalizeSkillTokenEntries({ query: 47, mode: 45 })).toEqual([
      { name: "query", tokens: 47 },
      { name: "mode", tokens: 45 },
    ]);
    expect(normalizeSkillTokenEntries([])).toEqual([]);
    expect(normalizeSkillTokenEntries([{ name: "query", tokens: 47 }, { name: "mode" }, "junk", null])).toEqual([
      { name: "query", tokens: 47 },
      { name: "mode", tokens: 0 },
    ]);
    expect([normalizeSkillTokenEntries(null), normalizeSkillTokenEntries(undefined), normalizeSkillTokenEntries("x")]).toEqual([[], [], []]);
  });

  it("prefers the list form of the parameters when the backend sends it", () => {
    expect(skillToolParameterTokensOf({ parameters: { query: 47 }, parameterTokens: [{ name: "query", tokens: 50 }] })).toEqual([{ name: "query", tokens: 50 }]);
    expect(skillToolParameterTokensOf({ parameters: { query: 47 }, parameterTokens: [] })).toEqual([{ name: "query", tokens: 47 }]);
    expect(skillToolParameterTokensOf({ parameters: [] })).toEqual([]);
    expect(skillToolParameterTokensOf({ parameters: { query: 47 }, parameterTokens: { elements: [{ name: "query", tokens: 52 }] } })).toEqual([{ name: "query", tokens: 52 }]);
    expect(skillToolParameterTokensOf({ parameters: { query: 47 }, parameterTokens: { elements: [] } })).toEqual([{ name: "query", tokens: 47 }]);
    expect(skillToolParameterTokensOf(null)).toEqual([]);
  });

  it("lists the parts of a tool's tokens: description, parameters, envelope, definitions", () => {
    const parts = buildSkillToolTokenParts(sampleToolDocumentation().components);
    expect(parts.map((part) => [part.key, part.tokens])).toEqual([
      ["description", 484],
      ["parameter:queries", 71],
      ["parameter:query", 47],
      ["parameter:mode", 45],
      ["envelope", 433],
      ["definition:SearchWindow", 120],
    ]);
    expect(parts.reduce((sum, part) => sum + part.tokens, 0)).toBe(1_200);
    expect(buildSkillToolTokenParts({ total: 10, description: 10, parameters: [], defs: [], envelope: 0 }).map((part) => part.key)).toEqual(["description"]);
    expect(buildSkillToolTokenParts(null)).toEqual([]);
  });

  it("colours the parts by kind and steps parameters and definitions", () => {
    expect(skillToolTokenPartFillClassNameOf("description")).toBe(SERIES_FILL_CLASS_NAMES.series1[0]);
    expect([0, 1, 2, 3].map((position) => skillToolTokenPartFillClassNameOf("parameter", position))).toEqual([...SERIES_FILL_CLASS_NAMES.series7, SERIES_FILL_CLASS_NAMES.series7[0]]);
    expect(skillToolTokenPartFillClassNameOf("envelope", 5)).toBe(SERIES_FILL_CLASS_NAMES.neutral[0]);
    expect(skillToolTokenPartFillClassNameOf("definition", 1)).toBe(SERIES_FILL_CLASS_NAMES.series3[1]);
  });
});

describe("summing up a JSON-Schema type", () => {
  it("names scalars, enums, arrays, objects, references and unions", () => {
    expect(summarizeJsonSchemaType({ type: "string" })).toBe("string");
    expect(summarizeJsonSchemaType({ type: "string", enum: ["a", "b", "c"] })).toBe("enum(3)");
    expect(summarizeJsonSchemaType({ type: "array", items: { type: "integer" } })).toBe("array<integer>");
    expect(summarizeJsonSchemaType({ type: "array", items: { $ref: "#/$defs/Money" } })).toBe("array<Money>");
    expect(summarizeJsonSchemaType({ type: "object", properties: { id: {}, name: {} } })).toBe("object{id, name}");
    expect(summarizeJsonSchemaType({ type: "object", properties: { a: {}, b: {}, c: {}, d: {}, e: {} } })).toBe("object{a, b, c, d, …}");
    expect(summarizeJsonSchemaType({ type: "object" })).toBe("object");
    expect(summarizeJsonSchemaType({ $ref: "#/$defs/SearchWindow" })).toBe("SearchWindow");
    expect(summarizeJsonSchemaType({ anyOf: [{ type: "string" }, { type: "null" }] })).toBe("string | null");
    expect(summarizeJsonSchemaType({ type: ["integer", "null"] })).toBe("integer | null");
    expect(summarizeJsonSchemaType({})).toBe("any");
    expect(summarizeJsonSchemaType(undefined)).toBe("any");
  });

  it("does not unfold nested types beyond two levels", () => {
    expect(summarizeJsonSchemaType({ type: "array", items: { type: "array", items: { type: "array", items: { type: "string" } } } })).toBe("array<array<array>>");
    expect(summarizeJsonSchemaType({ type: "array", items: { type: "array", items: { type: "object", properties: { a: {} } } } })).toBe("array<array<object>>");
  });
});

describe("the parameter table of a tool", () => {
  it("lists the schema's parameters with type, required mark, tokens and description, heaviest first", () => {
    const documentation = sampleToolDocumentation();
    expect(buildSkillToolParameterRows(documentation.openAiToolSchema, documentation.components)).toEqual([
      { name: "queries", type: "array<string>", isRequired: false, tokens: 71, description: "Several searches of one step." },
      { name: "query", type: "string", isRequired: true, tokens: 47, description: "What to look for." },
      { name: "mode", type: "enum(2)", isRequired: false, tokens: 45, description: "How deep to search." },
      { name: "window", type: "SearchWindow", isRequired: false, tokens: null, description: "" },
    ]);
  });

  it("joins the lines a description was wrapped into, and keeps paragraphs and list lines", () => {
    expect(unwrapHardLineBreaks("True: a fast model reads the pages\nand returns only what\n`task` asks for.")).toBe("True: a fast model reads the pages and returns only what `task` asks for.");
    expect(unwrapHardLineBreaks("First paragraph\nstill first.\n\nSecond paragraph.")).toBe("First paragraph still first.\n\nSecond paragraph.");
    expect(unwrapHardLineBreaks("Values:\n- fast: cheap\n- web: deep\n  and slow\n1. first\n2) second")).toBe("Values:\n- fast: cheap\n- web: deep and slow\n1. first\n2) second");
    expect(unwrapHardLineBreaks("  one line  ")).toBe("one line");
    const schema = { type: "function", function: { name: "x", parameters: { type: "object", properties: { query: { type: "string", description: "What to\nlook for." } } } } };
    expect(buildSkillToolParameterRows(schema, null)[0]?.description).toBe("What to look for.");
  });

  it("lists a parameter only the breakdown names, and gives none for a schema without parameters", () => {
    expect(buildSkillToolParameterRows({ type: "function", function: { name: "x" } }, { parameters: { ghost: 5 } })).toEqual([
      { name: "ghost", type: "any", isRequired: false, tokens: 5, description: "" },
    ]);
    expect(buildSkillToolParameterRows(null, null)).toEqual([]);
    expect(buildSkillToolParameterRows({ type: "function", function: { name: "x", parameters: { type: "object", properties: [] } } }, { parameters: [] })).toEqual([]);
  });
});

describe("the skill tree", () => {
  const catalog = sampleSkillCatalog();

  it("separates the general skills from the purpose-bound ones", () => {
    expect(generalSkillsOf(catalog).map((skill) => skill.name)).toEqual(["Agent.Web.Search", "Agent.Tasks", "Agent.Web.Pages", "Loose.Skill"]);
  });

  it("nests a sub-skill under its root and keeps it off the top level", () => {
    const [agent, ungrouped] = buildSkillNamespaceSections(catalog);
    expect(agent?.key).toBe("namespace:Agent");
    expect(agent?.rows.map((row) => [row.skill.name, row.subSkills.map((subSkill) => subSkill.name)])).toEqual([
      ["Agent.Web.Search", ["Agent.Web.Pages"]],
      ["Agent.Tasks", []],
    ]);
    expect(ungrouped?.group.isUngrouped).toBe(true);
    expect(ungrouped?.rows.map((row) => row.skill.name)).toEqual(["Loose.Skill"]);
  });

  it("keeps a sub-skill at the top level when no root of the group lists it", () => {
    const skills = generalSkillsOf(catalog);
    const byName = new Map(skills.map((skill) => [skill.name, skill]));
    const rows = buildSkillTreeRows(skills.filter((skill) => skill.name !== "Agent.Web.Search"), byName);
    expect(rows.map((row) => row.skill.name)).toEqual(["Agent.Tasks", "Agent.Web.Pages", "Loose.Skill"]);
  });

  it("builds one section per purpose over the skills bound to it", () => {
    const sections = buildSkillPurposeSections(catalog);
    expect(sections.map((section) => [section.key, section.group.purposeName, section.rows.map((row) => row.skill.name)])).toEqual([["purpose:Schedule.Run", "Schedule.Run", ["Reports.Run"]]]);
  });

  it("gives one unnamed group over all general skills when the backend sends no namespace groups", () => {
    const sections = buildSkillNamespaceSections({ ...catalog, namespaceGroups: [] });
    expect(sections).toHaveLength(1);
    expect(sections[0]?.group).toMatchObject({ name: "", rootSkillCount: 3, subSkillCount: 1, catalogTokens: 120, instructionTokens: 1_600, sumOfSkillTotals: 4_880 });
    expect(sections[0]?.rows.map((row) => row.skill.name)).toEqual(["Agent.Web.Search", "Agent.Tasks", "Loose.Skill"]);
    expect(buildSkillNamespaceSections(null)).toEqual([]);
  });

  it("counts a tool two skills share once in a group's figures", () => {
    const group = summarizeSkillGroup("Agent", generalSkillsOf(catalog).filter((skill) => skill.name.startsWith("Agent.")));
    // searchTheWeb 1200 + getWebPageAsMarkdown 495 (once) + createTask 700 + readPageSection 300
    expect(group).toMatchObject({ toolCount: 4, uniqueToolDefTokens: 2_695, sumOfSkillTotals: 4_690 });
  });

  it("sums the sub-skills beside the root and finds a skill's heaviest tool", () => {
    const [agent] = buildSkillNamespaceSections(catalog);
    const searchRow = agent?.rows[0];
    expect(sumSubSkillTotals(searchRow?.subSkills ?? [])).toBe(500);
    expect(searchRow && heaviestToolTokensOf(searchRow.skill)).toBe(1_200);
    expect(heaviestToolTokensOf({ name: "Empty" })).toBe(0);
  });

  it("finds every place a shared tool sits", () => {
    expect(findSkillToolLocations(catalog, "getWebPageAsMarkdown").map((location) => [location.skillName, location.packageName])).toEqual([
      ["Agent.Web.Search", "WebSearchToolPackage"],
      ["Agent.Tasks", "TaskToolPackage"],
    ]);
    expect(findSkillToolLocations(catalog, "missing")).toEqual([]);
  });
});

describe("searching the skill tree", () => {
  const catalog = sampleSkillCatalog();
  const agentRows = buildSkillNamespaceSections(catalog)[0]?.rows ?? [];
  const namesOf = (query: string) => filterSkillTreeRows(agentRows, query).map((row) => [row.skill.skill.name, row.subSkills.map((subSkill) => subSkill.skill.name)]);

  it("keeps everything for an empty search", () => {
    expect(namesOf("  ")).toEqual([
      ["Agent.Web.Search", ["Agent.Web.Pages"]],
      ["Agent.Tasks", []],
    ]);
    expect(countFilteredSkills(filterSkillTreeRows(agentRows, ""))).toBe(3);
  });

  it("matches a skill by a part of its name, whatever the case, and keeps its sub-skills", () => {
    expect(namesOf("web.search")).toEqual([["Agent.Web.Search", ["Agent.Web.Pages"]]]);
    const match = filterSkill(agentRows[0]?.skill ?? { name: "" }, "WEB.SEARCH");
    expect(match).toMatchObject({ isNameMatch: true, isOpenedBySearch: false });
    expect(match?.packages[0]?.tools).toHaveLength(2);
  });

  it("matches a skill by a tool and shows only the matching tools, opened", () => {
    const rows = filterSkillTreeRows(agentRows, "createTask");
    expect(rows.map((row) => row.skill.skill.name)).toEqual(["Agent.Tasks"]);
    expect(rows[0]?.skill).toMatchObject({ isNameMatch: false, isOpenedBySearch: true });
    expect(rows[0]?.skill.packages.map((skillPackage) => (skillPackage.tools ?? []).map((tool) => tool.name))).toEqual([["createTask"]]);
  });

  it("matches a package by name and keeps all its tools", () => {
    const match = filterSkill(agentRows[1]?.skill ?? { name: "" }, "tasktoolpackage");
    expect(match?.packages[0]?.tools).toHaveLength(2);
    expect(match?.isOpenedBySearch).toBe(true);
  });

  it("finds a shared tool in every skill that lists it", () => {
    expect(namesOf("getWebPage")).toEqual([
      ["Agent.Web.Search", []],
      ["Agent.Tasks", []],
    ]);
  });

  it("keeps a root as the path to a matching sub-skill", () => {
    const rows = filterSkillTreeRows(agentRows, "readPageSection");
    expect(rows).toHaveLength(1);
    expect(rows[0]).toMatchObject({ isKeptForSubSkill: true });
    expect(rows[0]?.skill.packages).toEqual([]);
    expect(rows[0]?.subSkills.map((subSkill) => subSkill.skill.name)).toEqual(["Agent.Web.Pages"]);
    expect(countFilteredSkills(rows)).toBe(2);
  });

  it("gives nothing when nothing matches", () => {
    expect(namesOf("no such thing")).toEqual([]);
    expect(filterSkill(agentRows[0]?.skill ?? { name: "" }, "no such thing")).toBeNull();
  });
});

describe("the api of the skill catalog", () => {
  it("builds the routes on the prefix", () => {
    const requests = buildAgentSkillCatalogRequests("/api/admin/ai/skillCatalog/");
    expect(requests.skills()).toEqual({ url: "/api/admin/ai/skillCatalog/skills" });
    expect(requests.tool({ toolName: "searchTheWeb" })).toEqual({ url: "/api/admin/ai/skillCatalog/tools/searchTheWeb" });
    expect(requests.tool({ toolName: "a/b c" }).url).toBe("/api/admin/ai/skillCatalog/tools/a%2Fb%20c");
    expect(requests.sharedBlocks()).toEqual({ url: "/api/admin/ai/skillCatalog/sharedBlocks" });
    expect(requests.purposes({ from: "2026-11-15", to: "2026-11-28" })).toEqual({ url: "/api/admin/ai/skillCatalog/purposes?from=2026-11-15&to=2026-11-28" });
    expect(requests.purposes()).toEqual({ url: "/api/admin/ai/skillCatalog/purposes" });
    expect(requests.skillLoadCounts({ from: "2026-11-15", to: "2026-11-28" })).toEqual({ url: "/api/admin/ai/skillCatalog/skillLoadCounts?from=2026-11-15&to=2026-11-28" });
    expect(requests.skillLoadSources({ from: "2026-11-15", to: "2026-11-28" })).toEqual({ url: "/api/admin/ai/skillCatalog/skillLoadSources?from=2026-11-15&to=2026-11-28" });
    expect(Object.keys(agentSkillCatalogEndpointDefinitions("/prefix"))).toEqual([
      "adminUiAgentSkillCatalog",
      "adminUiAgentSkillToolDocumentation",
      "adminUiAgentSkillSharedBlocks",
      "adminUiAgentSkillPurposes",
      "adminUiAgentSkillLoadCounts",
      "adminUiAgentSkillLoadSources",
    ]);
  });

  it("prefers the list form of the shared definitions and adds up the loads by skill", () => {
    expect(skillToolDefinitionTokensOf({ defs: { Old: 5 }, defTokens: [{ name: "Address", tokens: 40 }] })).toEqual([{ name: "Address", tokens: 40 }]);
    expect(skillToolDefinitionTokensOf({ defs: { Old: 5 }, defTokens: [] })).toEqual([{ name: "Old", tokens: 5 }]);
    const counts = skillLoadCountsByNameOf({ elements: [{ skillName: "Agent.Web", loadCount: 3 }, { skillName: "Agent.Web", loadCount: 2 }, { skillName: "", loadCount: 9 }, { skillName: "Agent.Files" }] });
    expect([...counts.entries()]).toEqual([["Agent.Web", 5], ["Agent.Files", 0]]);
    expect(skillLoadCountsByNameOf(null).size).toBe(0);
  });

  it("answers fixed data from the static variant", () => {
    const api = createStaticAgentSkillCatalogApi({ skills: () => ({ catalog: sampleSkillCatalog() }), tool: ({ toolName }) => (toolName === "searchTheWeb" ? { documentation: sampleToolDocumentation() } : undefined) });
    expect(api.useSkillCatalogQuery().data?.catalog?.skills).toHaveLength(5);
    expect(api.useSkillToolDocumentationQuery({ toolName: "searchTheWeb" }).data?.documentation?.package).toBe("WebSearchToolPackage");
    expect(api.useSkillToolDocumentationQuery({ toolName: "other" }).isLoading).toBe(true);
    expect(api.useSkillSharedBlocksQuery().isLoading).toBe(true);
  });

  it("reads the shared blocks as a set or as a list", () => {
    const block = { key: "queryOptionsSyntax", title: "QueryOptions syntax", tokens: 1_683, markdown: "## Syntax" };
    expect(sharedBlocksOf({ sharedBlocks: { blocks: [block] } })).toEqual([block]);
    expect(sharedBlocksOf({ sharedBlocks: [block] })).toEqual([block]);
    expect([sharedBlocksOf({ sharedBlocks: null }), sharedBlocksOf(undefined), sharedBlocksOf({ sharedBlocks: {} })]).toEqual([[], [], []]);
  });
});

describe("the areas of a namespace group", () => {
  const entry = (name: string, extra: Partial<AgentSkillCatalogEntry> = {}): AgentSkillCatalogEntry => ({ name, total: 10, ...extra });
  const areasOf = (skills: AgentSkillCatalogEntry[], groupName: string) => {
    const rows = filterSkillTreeRows(buildSkillTreeRows(skills, new Map(skills.map((skill) => [skill.name, skill]))), "");
    return groupSkillTreeRowsByArea(rows, groupName).map((section) => ({
      area: section.area,
      roots: section.rows.map((row) => [row.skill.skill.name, row.subSkills.map((subSkill) => subSkill.skill.name)]),
    }));
  };

  it("takes the first segment after the group prefix, else the skill's own first segment", () => {
    expect(skillAreaOf("Agent.Web.Search", "Agent")).toBe("Web");
    expect(skillAreaOf("Agent.Tasks", "Agent")).toBe("Tasks");
    expect(skillAreaOf("Reports.Run", "Ungrouped")).toBe("Reports");
    expect(skillAreaOf("Agent", "Agent")).toBe("Agent");
    expect(skillAreaOf("Common.Texts.Edit", "")).toBe("Common");
  });

  it("lists the roots by area, base skills first, the others by name, the sub-skills under their root", () => {
    const skills = [
      entry("Agent.Web.Search", { subSkillNames: ["Agent.Web.Pages"] }),
      entry("Agent.Tasks"),
      entry("Agent.Web.Pages", { isSubSkill: true }),
      entry("Agent.Files", { isBaseSkill: true }),
      entry("Agent.Web.Fetch"),
      entry("Agent.UI"),
      entry("Agent.Memory"),
      entry("Agent.Files.Drive"),
    ];
    expect(areasOf(skills, "Agent")).toEqual([
      { area: "Files", roots: [["Agent.Files", []], ["Agent.Files.Drive", []]] },
      { area: "Memory", roots: [["Agent.Memory", []]] },
      { area: "Tasks", roots: [["Agent.Tasks", []]] },
      { area: "UI", roots: [["Agent.UI", []]] },
      { area: "Web", roots: [["Agent.Web.Fetch", []], ["Agent.Web.Search", ["Agent.Web.Pages"]]] },
    ]);
  });

  it("puts a base skill before the other roots of its area", () => {
    expect(areasOf([entry("Agent.Web.Alpha"), entry("Agent.Web.Search", { isBaseSkill: true })], "Agent")).toEqual([{ area: "Web", roots: [["Agent.Web.Search", []], ["Agent.Web.Alpha", []]] }]);
  });

  it("moves a root that becomes a sub-skill under its new root, out of its own area", () => {
    const before = [entry("Agent.Tasks"), entry("Agent.Schedules")];
    expect(areasOf(before, "Agent").map((section) => section.area)).toEqual(["Schedules", "Tasks"]);
    const after = [entry("Agent.Tasks", { subSkillNames: ["Agent.Schedules"] }), entry("Agent.Schedules", { isSubSkill: true })];
    expect(areasOf(after, "Agent")).toEqual([{ area: "Tasks", roots: [["Agent.Tasks", ["Agent.Schedules"]]] }]);
  });
});
