import type {
  AgentSkillCatalog,
  AgentSkillCatalogEntry,
  AgentSkillCatalogNamespaceGroup,
  AgentSkillCatalogPackage,
  AgentSkillCatalogPurposeGroup,
  AgentSkillCatalogSharedBlock,
  AgentSkillCatalogTool,
  AgentSkillCatalogToolComponents,
  AgentSkillLoadCounts,
  AgentSkillSharedBlocksResponse,
  AgentSkillTokenEntry,
} from "./agent-skill-catalog-types";

const countOf = (value: unknown): number => (typeof value === "number" && Number.isFinite(value) ? value : 0);

/**
 * Named token counts as a list, whatever shape they arrived in: a map keeps its key order, a list of
 * `{ name, tokens }` its own, an empty list (how an empty map arrives) or anything else gives none.
 */
export const normalizeSkillTokenEntries = (value: unknown): AgentSkillTokenEntry[] => {
  if (value !== null && typeof value === "object" && !Array.isArray(value) && Array.isArray((value as { elements?: unknown }).elements)) {
    // an object set of `{ name, tokens }` (`AISkillCatalogTokenCounts`)
    return normalizeSkillTokenEntries((value as { elements: unknown[] }).elements);
  }
  if (Array.isArray(value)) {
    return value
      .filter((entry): entry is AgentSkillTokenEntry => entry !== null && typeof entry === "object" && typeof (entry as AgentSkillTokenEntry).name === "string")
      .map((entry) => ({ name: entry.name, tokens: countOf(entry.tokens) }));
  }
  if (value !== null && typeof value === "object") {
    return Object.entries(value as Record<string, unknown>).map(([name, tokens]) => ({ name, tokens: countOf(tokens) }));
  }
  return [];
};

/** The parameters of a tool with their tokens: the list form (`parameterTokens`) when sent, else the map. */
export const skillToolParameterTokensOf = (components: AgentSkillCatalogToolComponents | null | undefined): AgentSkillTokenEntry[] => {
  const listed = normalizeSkillTokenEntries(components?.parameterTokens);
  return listed.length > 0 ? listed : normalizeSkillTokenEntries(components?.parameters);
};

/** The shared definitions of a tool with their tokens: the list form (`defTokens`) when sent, else the map. */
export const skillToolDefinitionTokensOf = (components: AgentSkillCatalogToolComponents | null | undefined): AgentSkillTokenEntry[] => {
  const listed = normalizeSkillTokenEntries(components?.defTokens);
  return listed.length > 0 ? listed : normalizeSkillTokenEntries(components?.defs);
};

/** The loads of a period by skill name (`AgentSkillLoadCounts`); a skill named twice adds up. */
export const skillLoadCountsByNameOf = (loadCounts: AgentSkillLoadCounts | null | undefined): Map<string, number> => {
  const countsByName = new Map<string, number>();
  for (const entry of loadCounts?.elements ?? []) {
    if (typeof entry?.skillName !== "string" || entry.skillName === "") continue;
    countsByName.set(entry.skillName, (countsByName.get(entry.skillName) ?? 0) + countOf(entry.loadCount));
  }
  return countsByName;
};

/** The kind of a part of a tool's wire schema. */
export type SkillToolTokenPartKind = "description" | "parameter" | "envelope" | "definition";

/** One part of a tool's wire schema with its tokens. */
export interface SkillToolTokenPart {
  key: string;
  kind: SkillToolTokenPartKind;
  /** The parameter or definition name; empty for the description and the envelope. */
  name: string;
  tokens: number;
}

/**
 * The parts of a tool's tokens in the order of the bar: the description, every parameter, the envelope, every shared
 * definition. Parts without tokens are left out.
 */
export const buildSkillToolTokenParts = (components: AgentSkillCatalogToolComponents | null | undefined): SkillToolTokenPart[] => {
  if (!components) return [];
  const parts: SkillToolTokenPart[] = [
    { key: "description", kind: "description", name: "", tokens: countOf(components.description) },
    ...skillToolParameterTokensOf(components).map((entry): SkillToolTokenPart => ({ key: `parameter:${entry.name}`, kind: "parameter", name: entry.name, tokens: entry.tokens })),
    { key: "envelope", kind: "envelope", name: "", tokens: countOf(components.envelope) },
    ...skillToolDefinitionTokensOf(components).map((entry): SkillToolTokenPart => ({ key: `definition:${entry.name}`, kind: "definition", name: entry.name, tokens: entry.tokens })),
  ];
  return parts.filter((part) => part.tokens > 0);
};

type JsonSchemaLike = Readonly<Record<string, unknown>>;

const isRecord = (value: unknown): value is JsonSchemaLike => value !== null && typeof value === "object" && !Array.isArray(value);

const referenceNameOf = (reference: string): string => reference.slice(reference.lastIndexOf("/") + 1);

/**
 * A JSON-Schema type in one short text: `string`, `integer`, `array<string>`, `enum(3)`, `object{name, id}`, a `$ref`
 * by its definition name, unions as `a | b`, a nullable type with ` | null`. Nested types are named, not unfolded
 * (two levels at most).
 */
export const summarizeJsonSchemaType = (schema: unknown, depth = 0): string => {
  if (!isRecord(schema)) return "any";
  if (typeof schema.$ref === "string") return referenceNameOf(schema.$ref);
  for (const unionKey of ["anyOf", "oneOf"] as const) {
    const variants = schema[unionKey];
    if (Array.isArray(variants) && variants.length > 0) {
      return [...new Set(variants.map((variant) => summarizeJsonSchemaType(variant, depth + 1)))].join(" | ");
    }
  }
  if (Array.isArray(schema.allOf) && schema.allOf.length > 0) {
    return [...new Set(schema.allOf.map((variant) => summarizeJsonSchemaType(variant, depth + 1)))].join(" & ");
  }
  const type = schema.type;
  if (Array.isArray(type)) {
    return type.map((single) => summarizeJsonSchemaType({ ...schema, type: single }, depth + 1)).join(" | ");
  }
  if (Array.isArray(schema.enum) && (type === undefined || type === "string" || type === "integer" || type === "number")) {
    return `enum(${schema.enum.length})`;
  }
  if (type === "array") {
    return depth >= 2 ? "array" : `array<${summarizeJsonSchemaType(schema.items, depth + 1)}>`;
  }
  if (type === "object" || (type === undefined && isRecord(schema.properties))) {
    const propertyNames = isRecord(schema.properties) ? Object.keys(schema.properties) : [];
    if (propertyNames.length === 0 || depth >= 2) return "object";
    const shownNames = propertyNames.slice(0, 4).join(", ");
    return `object{${shownNames}${propertyNames.length > 4 ? ", …" : ""}}`;
  }
  return typeof type === "string" ? type : "any";
};

/** One row of a tool's parameter table. */
export interface SkillToolParameterRow {
  name: string;
  /** The type in short (`summarizeJsonSchemaType`). */
  type: string;
  isRequired: boolean;
  /** The parameter's tokens; `null` when the breakdown does not name it. */
  tokens: number | null;
  description: string;
}

/** The `function.parameters` schema of a tool's wire schema; `null` when the schema has none. */
export const skillToolParametersSchemaOf = (openAiToolSchema: unknown): JsonSchemaLike | null => {
  if (!isRecord(openAiToolSchema)) return null;
  const functionSchema = isRecord(openAiToolSchema.function) ? openAiToolSchema.function : openAiToolSchema;
  return isRecord(functionSchema.parameters) ? functionSchema.parameters : null;
};

/** The description of a tool's wire schema (`function.description`). */
export const skillToolDescriptionOf = (openAiToolSchema: unknown): string => {
  if (!isRecord(openAiToolSchema)) return "";
  const functionSchema = isRecord(openAiToolSchema.function) ? openAiToolSchema.function : openAiToolSchema;
  return typeof functionSchema.description === "string" ? functionSchema.description : "";
};

/**
 * A text without the line breaks of its source's line length: a single line break between two lines of prose becomes a
 * space; an empty line (a paragraph) and a break before a list line (`-`, `*`, `1.`) stay.
 */
export const unwrapHardLineBreaks = (text: string): string => text.replace(/[ \t]*\r?\n(?!\s*\r?\n|\s*(?:[-*•]|\d+[.)])\s)(?<!\n[ \t]*\r?\n)[ \t]*/g, " ").trim();

/**
 * The parameters of a tool for its table, from `function.parameters.properties` of the wire schema, with the tokens of
 * the breakdown: heaviest first where tokens are known, the rest in schema order. A parameter the breakdown names but
 * the schema lacks is listed too (type `any`). A description loses the line breaks of its source's line length.
 */
export const buildSkillToolParameterRows = (openAiToolSchema: unknown, components: AgentSkillCatalogToolComponents | null | undefined): SkillToolParameterRow[] => {
  const parametersSchema = skillToolParametersSchemaOf(openAiToolSchema);
  const properties = parametersSchema && isRecord(parametersSchema.properties) ? parametersSchema.properties : {};
  const requiredNames = new Set(parametersSchema && Array.isArray(parametersSchema.required) ? parametersSchema.required.filter((name): name is string => typeof name === "string") : []);
  const tokensByName = new Map(skillToolParameterTokensOf(components).map((entry) => [entry.name, entry.tokens]));
  const names = [...new Set([...Object.keys(properties), ...tokensByName.keys()])];
  const rows = names.map((name): SkillToolParameterRow => {
    const propertySchema = properties[name];
    return {
      name,
      type: summarizeJsonSchemaType(propertySchema),
      isRequired: requiredNames.has(name),
      tokens: tokensByName.get(name) ?? null,
      description: isRecord(propertySchema) && typeof propertySchema.description === "string" ? unwrapHardLineBreaks(propertySchema.description) : "",
    };
  });
  // a stable sort: rows without tokens keep their schema order after the weighed ones
  return rows.sort((first, second) => (second.tokens ?? -1) - (first.tokens ?? -1));
};

/** One row of a skill tree: a skill and the sub-skills listed under it. */
export interface SkillTreeRow {
  skill: AgentSkillCatalogEntry;
  subSkills: AgentSkillCatalogEntry[];
}

const indexSkillsByName = (skills: readonly AgentSkillCatalogEntry[]): Map<string, AgentSkillCatalogEntry> => new Map(skills.map((skill) => [skill.name, skill]));

/**
 * A tree over `candidates`: the top level is every candidate no candidate root claims as its sub-skill; each root
 * carries the sub-skills it lists (looked up in `skillsByName`, so a root always shows all of them). A sub-skill of
 * several roots appears under each; a sub-skill no candidate root lists stays at the top level instead of vanishing.
 */
export const buildSkillTreeRows = (candidates: readonly AgentSkillCatalogEntry[], skillsByName: ReadonlyMap<string, AgentSkillCatalogEntry>): SkillTreeRow[] => {
  const candidateNames = new Set(candidates.map((skill) => skill.name));
  const claimedSubSkillNames = new Set<string>();
  for (const skill of candidates) {
    if (skill.isSubSkill) continue;
    for (const subSkillName of skill.subSkillNames ?? []) {
      if (skillsByName.get(subSkillName)?.isSubSkill && candidateNames.has(subSkillName)) claimedSubSkillNames.add(subSkillName);
    }
  }
  return candidates
    .filter((skill) => !skill.isSubSkill || !claimedSubSkillNames.has(skill.name))
    .map((skill) => ({
      skill,
      subSkills: skill.isSubSkill
        ? []
        : (skill.subSkillNames ?? []).map((subSkillName) => skillsByName.get(subSkillName)).filter((subSkill): subSkill is AgentSkillCatalogEntry => subSkill?.isSubSkill === true),
    }));
};

/** The general skills of a catalog: those an open conversation is offered. */
export const generalSkillsOf = (catalog: AgentSkillCatalog | null | undefined): AgentSkillCatalogEntry[] => (catalog?.skills ?? []).filter((skill) => !skill.isPurposeBound);

/** One namespace group with its skill tree. */
export interface SkillNamespaceSection {
  key: string;
  group: AgentSkillCatalogNamespaceGroup;
  rows: SkillTreeRow[];
}

/** One purpose with the tree of the skills bound to it. */
export interface SkillPurposeSection {
  key: string;
  group: AgentSkillCatalogPurposeGroup;
  rows: SkillTreeRow[];
}

/** The key of a group section; namespace and purpose groups never collide. */
export const skillGroupSectionKeyOf = (kind: "namespace" | "purpose", name: string): string => `${kind}:${name}`;

/**
 * The general skills, one tree per namespace group in the backend's order (it decides the membership and puts
 * "Ungrouped" last). A backend that sends no groups gives one unnamed group over all general skills, so the screen
 * always has a section to draw.
 */
export const buildSkillNamespaceSections = (catalog: AgentSkillCatalog | null | undefined): SkillNamespaceSection[] => {
  const generalSkills = generalSkillsOf(catalog);
  const generalByName = indexSkillsByName(generalSkills);
  const groups = catalog?.namespaceGroups ?? [];
  if (groups.length === 0) {
    if (generalSkills.length === 0) return [];
    return [{ key: skillGroupSectionKeyOf("namespace", ""), group: summarizeSkillGroup("", generalSkills), rows: buildSkillTreeRows(generalSkills, generalByName) }];
  }
  return groups.map((group) => ({
    key: skillGroupSectionKeyOf("namespace", group.name),
    group,
    rows: buildSkillTreeRows(
      (group.skillNames ?? []).map((name) => generalByName.get(name)).filter((skill): skill is AgentSkillCatalogEntry => skill !== undefined),
      generalByName,
    ),
  }));
};

/** The purpose-bound skills, one tree per purpose in the backend's order. */
export const buildSkillPurposeSections = (catalog: AgentSkillCatalog | null | undefined): SkillPurposeSection[] => {
  const skillsByName = indexSkillsByName(catalog?.skills ?? []);
  return (catalog?.purposeGroups ?? []).map((group) => ({
    key: skillGroupSectionKeyOf("purpose", group.purposeName),
    group,
    rows: buildSkillTreeRows(
      (group.skillNames ?? []).map((name) => skillsByName.get(name)).filter((skill): skill is AgentSkillCatalogEntry => skill !== undefined),
      skillsByName,
    ),
  }));
};

/** The tools of a skill that carry a breakdown, by name with their tokens (a package's error rows are skipped). */
const toolTokensByNameOf = (skill: AgentSkillCatalogEntry): Map<string, number> => {
  const tokensByName = new Map<string, number>();
  for (const skillPackage of skill.packages ?? []) {
    for (const tool of skillPackage.tools ?? []) {
      if (tool.components !== null && tool.components !== undefined) tokensByName.set(tool.name, countOf(tool.tokens));
    }
  }
  return tokensByName;
};

/** The figures of a group over its skills, computed as the backend computes them (a shared tool counts once). */
export const summarizeSkillGroup = (name: string, skills: readonly AgentSkillCatalogEntry[]): AgentSkillCatalogNamespaceGroup => {
  const toolTokensByName = new Map<string, number>();
  for (const skill of skills) for (const [toolName, tokens] of toolTokensByNameOf(skill)) toolTokensByName.set(toolName, tokens);
  const rootSkills = skills.filter((skill) => !skill.isSubSkill);
  return {
    name,
    skillNames: skills.map((skill) => skill.name),
    rootSkillCount: rootSkills.length,
    subSkillCount: skills.length - rootSkills.length,
    toolCount: toolTokensByName.size,
    catalogTokens: rootSkills.reduce((sum, skill) => sum + countOf(skill.catalogLineTokens), 0),
    instructionTokens: skills.reduce((sum, skill) => sum + countOf(skill.instructionTokens), 0),
    uniqueToolDefTokens: [...toolTokensByName.values()].reduce((sum, tokens) => sum + tokens, 0),
    sumOfSkillTotals: skills.reduce((sum, skill) => sum + countOf(skill.total), 0),
  };
};

/** Σ of the totals of a root's sub-skills (counted beside the root's own total, never inside it). */
export const sumSubSkillTotals = (subSkills: readonly AgentSkillCatalogEntry[]): number => subSkills.reduce((sum, subSkill) => sum + countOf(subSkill.total), 0);

/** The heaviest tool of a skill in tokens (the full width of the tool bars of that skill); 0 without tools. */
export const heaviestToolTokensOf = (skill: AgentSkillCatalogEntry): number =>
  (skill.packages ?? []).reduce((heaviest, skillPackage) => (skillPackage.tools ?? []).reduce((inner, tool) => Math.max(inner, countOf(tool.tokens)), heaviest), 0);

const normalizeSearchText = (text: string): string => text.trim().toLowerCase();

/** A skill as the search left it: the skill, why it stayed, and the packages and tools still shown. */
export interface FilteredSkill {
  skill: AgentSkillCatalogEntry;
  /** True: the skill's own name matches (all its packages and tools stay). */
  isNameMatch: boolean;
  /** The packages shown: all of them on a name match or without a query, else those with a matching name or tool. */
  packages: AgentSkillCatalogPackage[];
  /** True: the skill stayed because of a package or a tool, so its content opens by itself. */
  isOpenedBySearch: boolean;
}

/**
 * One skill against a search text (case-insensitive, part of a name): it stays when its name matches (everything
 * inside stays), or when a package name or a tool name matches (then only the matching packages, and inside a package
 * that does not match by name only the matching tools). `null` when nothing matches. An empty query keeps everything.
 */
export const filterSkill = (skill: AgentSkillCatalogEntry, query: string): FilteredSkill | null => {
  const needle = normalizeSearchText(query);
  const packages = skill.packages ?? [];
  if (needle === "") return { skill, isNameMatch: false, packages, isOpenedBySearch: false };
  if (skill.name.toLowerCase().includes(needle)) return { skill, isNameMatch: true, packages, isOpenedBySearch: false };
  const matchingPackages = packages
    .map((skillPackage): AgentSkillCatalogPackage | null => {
      if (skillPackage.name.toLowerCase().includes(needle)) return skillPackage;
      const matchingTools = (skillPackage.tools ?? []).filter((tool: AgentSkillCatalogTool) => tool.name.toLowerCase().includes(needle));
      return matchingTools.length > 0 ? { ...skillPackage, tools: matchingTools } : null;
    })
    .filter((skillPackage): skillPackage is AgentSkillCatalogPackage => skillPackage !== null);
  return matchingPackages.length > 0 ? { skill, isNameMatch: false, packages: matchingPackages, isOpenedBySearch: true } : null;
};

/** One row of a filtered tree. */
export interface FilteredSkillTreeRow {
  skill: FilteredSkill;
  subSkills: FilteredSkill[];
  /** True: a sub-skill matched (and the root did not match by name), so the root is shown as the path to it. */
  isKeptForSubSkill: boolean;
}

/**
 * The rows of a tree against a search text: a root stays when it matches or one of its sub-skills does; under a root
 * that matches by name every sub-skill stays, else only the matching ones. An empty query keeps every row.
 */
export const filterSkillTreeRows = (rows: readonly SkillTreeRow[], query: string): FilteredSkillTreeRow[] => {
  const needle = normalizeSearchText(query);
  const unfiltered = (skill: AgentSkillCatalogEntry): FilteredSkill => ({ skill, isNameMatch: false, packages: skill.packages ?? [], isOpenedBySearch: false });
  if (needle === "") return rows.map((row) => ({ skill: unfiltered(row.skill), subSkills: row.subSkills.map(unfiltered), isKeptForSubSkill: false }));
  const filteredRows: FilteredSkillTreeRow[] = [];
  for (const row of rows) {
    const ownMatch = filterSkill(row.skill, needle);
    const matchingSubSkills = row.subSkills.map((subSkill) => filterSkill(subSkill, needle)).filter((subSkill): subSkill is FilteredSkill => subSkill !== null);
    if (ownMatch?.isNameMatch) {
      filteredRows.push({ skill: ownMatch, subSkills: row.subSkills.map((subSkill) => filterSkill(subSkill, needle) ?? unfiltered(subSkill)), isKeptForSubSkill: false });
    } else if (ownMatch !== null) {
      filteredRows.push({ skill: ownMatch, subSkills: matchingSubSkills, isKeptForSubSkill: false });
    } else if (matchingSubSkills.length > 0) {
      filteredRows.push({ skill: { skill: row.skill, isNameMatch: false, packages: [], isOpenedBySearch: false }, subSkills: matchingSubSkills, isKeptForSubSkill: true });
    }
  }
  return filteredRows;
};

/** The roots of one area of a namespace group, with the sub-skills under each. */
export interface SkillAreaSection {
  /** The area: the first name segment after the group's prefix (`Agent.Web.Search` in `Agent` → `Web`). */
  area: string;
  rows: FilteredSkillTreeRow[];
}

/**
 * The area of a skill inside its group: the first name segment after the group's name as a prefix; a skill outside
 * that prefix (an ungrouped skill, a group named otherwise) takes its own first segment.
 */
export const skillAreaOf = (skillName: string, groupName: string): string => {
  const segments = skillName.split(".").filter((segment) => segment !== "");
  const prefixSegments = groupName.split(".").filter((segment) => segment !== "");
  const hasPrefix = prefixSegments.length > 0 && prefixSegments.length < segments.length && prefixSegments.every((segment, index) => segments[index] === segment);
  return (hasPrefix ? segments[prefixSegments.length] : segments[0]) ?? skillName;
};

const compareSkillRowsByBaseThenName = (first: FilteredSkillTreeRow, second: FilteredSkillTreeRow): number =>
  Number(second.skill.skill.isBaseSkill === true) - Number(first.skill.skill.isBaseSkill === true) || first.skill.skill.name.localeCompare(second.skill.skill.name);

/**
 * The rows of a namespace group by area ({@link skillAreaOf} of each root): inside an area the base skills first, then
 * the roots by name; the sub-skills stay under their root. The areas that hold a base skill come first, then the
 * areas by name. Derived from the names and the root/sub-skill data alone: a root that becomes a sub-skill moves
 * under its new root with no change here.
 */
export const groupSkillTreeRowsByArea = (rows: readonly FilteredSkillTreeRow[], groupName: string): SkillAreaSection[] => {
  const rowsByArea = new Map<string, FilteredSkillTreeRow[]>();
  for (const row of rows) {
    const area = skillAreaOf(row.skill.skill.name, groupName);
    rowsByArea.set(area, [...(rowsByArea.get(area) ?? []), row]);
  }
  const areas = [...rowsByArea.entries()].map(([area, areaRows]) => ({ area, rows: [...areaRows].sort(compareSkillRowsByBaseThenName) }));
  const hasBaseSkill = (section: SkillAreaSection): boolean => section.rows.some((row) => row.skill.skill.isBaseSkill === true);
  return areas.sort((first, second) => Number(hasBaseSkill(second)) - Number(hasBaseSkill(first)) || first.area.localeCompare(second.area));
};

/** How many skills (roots and sub-skills) a filtered tree shows. */
export const countFilteredSkills = (rows: readonly FilteredSkillTreeRow[]): number => rows.reduce((count, row) => count + 1 + row.subSkills.length, 0);

/** The shared blocks of the answer as a list, whether they arrive as a set (`blocks`) or as a list. */
export const sharedBlocksOf = (response: AgentSkillSharedBlocksResponse | null | undefined): AgentSkillCatalogSharedBlock[] => {
  const sharedBlocks = response?.sharedBlocks;
  if (Array.isArray(sharedBlocks)) return sharedBlocks;
  return sharedBlocks?.blocks ?? [];
};

/** Where a tool sits in the catalog: the first skill and package that list it. */
export interface SkillToolLocation {
  skillName: string;
  packageName: string;
  tool: AgentSkillCatalogTool;
}

/** Every place of the catalog that lists the tool (a shared tool sits in several skills), in catalog order. */
export const findSkillToolLocations = (catalog: AgentSkillCatalog | null | undefined, toolName: string): SkillToolLocation[] => {
  const locations: SkillToolLocation[] = [];
  for (const skill of catalog?.skills ?? []) {
    for (const skillPackage of skill.packages ?? []) {
      for (const tool of skillPackage.tools ?? []) {
        if (tool.name === toolName) locations.push({ skillName: skill.name, packageName: skillPackage.name, tool });
      }
    }
  }
  return locations;
};
