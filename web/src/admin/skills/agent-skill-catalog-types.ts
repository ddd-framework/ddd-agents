import type { AdminWireSet } from "../wire/admin-wire";

/**
 * Tokens by name as they arrive: a map (`{ query: 47, mode: 45 }`), an empty list for an empty map, or a list of
 * `{ name, tokens }`. Read it through `normalizeSkillTokenEntries`.
 */
export type AgentSkillTokenMap = Readonly<Record<string, number>> | readonly AgentSkillTokenEntry[] | readonly never[];

/** One named token count (a parameter or a shared definition of a tool). */
export interface AgentSkillTokenEntry {
  name: string;
  tokens: number;
}

/** Where a tool's wire-schema tokens sit (`AISkillCatalogToolComponents`). */
export interface AgentSkillCatalogToolComponents {
  total?: number;
  /** Tokens of the tool description. */
  description?: number;
  /** Tokens per input parameter. */
  parameters?: AgentSkillTokenMap | null;
  /** The same per parameter as a set of `{ name, tokens }` (`AISkillCatalogTokenCounts`); a plain list from an older backend. */
  parameterTokens?: AdminWireSet<AgentSkillTokenEntry> | null;
  /** Tokens per shared `$def`. */
  defs?: AgentSkillTokenMap | null;
  /** The same per shared `$def` as a set of `{ name, tokens }`; a plain list from an older backend. */
  defTokens?: AdminWireSet<AgentSkillTokenEntry> | null;
  /** Structural remainder (name, types, required, wrappers). */
  envelope?: number;
}

/** One tool of a package (`AISkillCatalogTool`); `components` is null for a package whose reflection failed. */
export interface AgentSkillCatalogTool {
  name: string;
  tokens?: number;
  components?: AgentSkillCatalogToolComponents | null;
}

/** One tool package of a skill (`AISkillCatalogPackage`). */
export interface AgentSkillCatalogPackage {
  name: string;
  total?: number;
  toolCount?: number;
  tools?: AgentSkillCatalogTool[] | null;
}

/** One skill (`AISkillCatalogEntry`). */
export interface AgentSkillCatalogEntry {
  /** The dotted skill name. */
  name: string;
  /** Instruction tokens plus tool-definition tokens of this skill alone (sub-skills count separately). */
  total?: number;
  instructionTokens?: number;
  toolDefTokens?: number;
  toolCount?: number;
  packages?: AgentSkillCatalogPackage[] | null;
  /** True: offered only while one of its roots is loaded. */
  isSubSkill?: boolean;
  /** A root's sub-skills. */
  subSkillNames?: string[] | null;
  /** Tokens of the skill's line in the system prompt's catalog. */
  catalogLineTokens?: number;
  onlyUnderPurposeNames?: string[] | null;
  notUnderPurposeNames?: string[] | null;
  /** True: never offered in an open conversation, only under its purposes. */
  isPurposeBound?: boolean;
  offeredUnderPurposeNames?: string[] | null;
  /** True: pinned into every conversation from its start (no catalog line, part of the base load). */
  isBaseSkill?: boolean;
}

/** The figures every skill group carries (`AISkillCatalogSkillGroup`). */
export interface AgentSkillCatalogSkillGroup {
  skillNames?: string[] | null;
  rootSkillCount?: number;
  subSkillCount?: number;
  toolCount?: number;
  catalogTokens?: number;
  instructionTokens?: number;
  uniqueToolDefTokens?: number;
  sumOfSkillTotals?: number;
}

/** A namespace group of the general skills (`AISkillCatalogNamespaceGroup`). */
export interface AgentSkillCatalogNamespaceGroup extends AgentSkillCatalogSkillGroup {
  name: string;
  /** `domain`, `common`, `agent` or `ungrouped`. */
  kind?: string;
  shortDescription?: string;
  description?: string;
  isUngrouped?: boolean;
}

/** The purpose-bound skills of one conversation purpose (`AISkillCatalogPurposeGroup`). */
export interface AgentSkillCatalogPurposeGroup extends AgentSkillCatalogSkillGroup {
  purposeName: string;
  description?: string;
  /** False: a skill names the purpose, but no purpose definition exists. */
  isDefined?: boolean;
  preloadSkillNames?: string[] | null;
  allowedLoadSkillNames?: string[] | null;
}

/** The catalog-wide totals (`AISkillCatalogTotals`). */
export interface AgentSkillCatalogTotals {
  skillCount?: number;
  packageCount?: number;
  uniquePackageCount?: number;
  toolCount?: number;
  uniqueToolCount?: number;
  sumOfSkillTotals?: number;
  instructionTokens?: number;
  uniqueToolDefTokens?: number;
  rootSkillCount?: number;
  subSkillCount?: number;
  rootCatalogTokens?: number;
  generalRootSkillCount?: number;
  generalSubSkillCount?: number;
  generalToolCount?: number;
  generalInstructionTokens?: number;
  generalSumOfSkillTotals?: number;
  purposeBoundRootSkillCount?: number;
  purposeBoundSubSkillCount?: number;
  purposeBoundToolCount?: number;
  purposeBoundCatalogTokens?: number;
  purposeBoundInstructionTokens?: number;
  purposeBoundSumOfSkillTotals?: number;
  purposeCount?: number;
  /** Base skills: pinned into every conversation, not in `rootCatalogTokens`. */
  baseSkillCount?: number;
  baseToolCount?: number;
  baseInstructionTokens?: number;
  /** Instruction blocks + tool definitions of the base skills: part of every conversation's base load. */
  baseSkillTokens?: number;
}

/** The whole skill catalog (`AISkillCatalog`). */
export interface AgentSkillCatalog {
  totals?: AgentSkillCatalogTotals | null;
  /** Every skill, general and purpose-bound, heaviest first. */
  skills?: AgentSkillCatalogEntry[] | null;
  purposeGroups?: AgentSkillCatalogPurposeGroup[] | null;
  /** The general skills by namespace, in configuration order, an "Ungrouped" group last. */
  namespaceGroups?: AgentSkillCatalogNamespaceGroup[] | null;
}

/** The documentation of one tool (`AISkillToolDocumentation`). */
export interface AgentSkillToolDocumentation {
  name: string;
  /** The skill that exposes the tool. */
  skill?: string;
  /** The package that provides it. */
  package?: string;
  /** Tokens of the tool's wire schema, paid every turn the tool is loaded. */
  tokens?: number;
  components?: AgentSkillCatalogToolComponents | null;
  /** The tool schema as the model receives it (`{ type: "function", function: { name, description, parameters } }`). */
  openAiToolSchema?: unknown;
}

/** One block the system prompt carries once per turn (`AISkillCatalogSharedBlock`). */
export interface AgentSkillCatalogSharedBlock {
  key: string;
  title?: string;
  tokens?: number;
  markdown?: string;
}

/** `GET {prefix}/skills`. */
export interface AgentSkillCatalogResponse {
  catalog?: AgentSkillCatalog | null;
}

export interface AgentSkillToolArg {
  toolName: string;
}

/** `GET {prefix}/tools/{toolName}`. */
export interface AgentSkillToolDocumentationResponse {
  documentation?: AgentSkillToolDocumentation | null;
}

/** `GET {prefix}/sharedBlocks`: the blocks as a set (`blocks`) or as a plain list. */
export interface AgentSkillSharedBlocksResponse {
  sharedBlocks?: { blocks?: AgentSkillCatalogSharedBlock[] | null } | AgentSkillCatalogSharedBlock[] | null;
}

/** The period of a usage read of the skill catalog (purposes, skill loads): two inclusive days, `YYYY-MM-DD`. */
export interface AgentSkillUsageArg {
  from?: string;
  to?: string;
}

/** One registered purpose with its runs of a period (`AISkillCatalogPurposeUsage`). */
export interface AgentSkillPurposeUsage {
  purposeName: string;
  description?: string;
  /** False: the name is registered, but no purpose definition loads for it. */
  isDefined?: boolean;
  preloadSkillNames?: string[] | null;
  /** The purpose's load rail; empty = the full entitled catalog. */
  allowedLoadSkillNames?: string[] | null;
  /** Whether the runs of a schedule may start with this purpose. */
  isScheduleRunPurpose?: boolean;
  /** Root conversations started with the purpose in the period. */
  runCount?: number;
  /** Of them, the ones closed as completed. */
  finishedRunCount?: number;
  /** Finished runs per run, 0 to 1; null without a run. */
  finishRate?: number | null;
}

/** `GET {prefix}/purposes`. */
export interface AgentSkillPurposesResponse {
  rangeFrom?: string;
  rangeTo?: string;
  /** The purposes (`AISkillCatalogPurposeUsages`, an object set; read through `wireElementsOf`). */
  purposes?: AdminWireSet<AgentSkillPurposeUsage> | null;
}

/** How often one skill was asked for through the skill-loading tool (`AISkillCatalogSkillLoadCount`). */
export interface AgentSkillLoadCount {
  skillName: string;
  loadCount?: number;
}

/** The loads of a period (`AISkillCatalogSkillLoadCounts`, an object set): the loads the model asked for, not the preloads. */
export interface AgentSkillLoadCounts {
  /** The skills, the most loaded first. */
  elements?: readonly AgentSkillLoadCount[] | null;
  /** The calls of the skill-loading tool that were counted. */
  countedCallCount?: number;
  /** True: the period holds more calls than one read counts; the newest were counted. */
  isTruncated?: boolean;
}

/** `GET {prefix}/skillLoadCounts`. */
export interface AgentSkillLoadCountsResponse {
  rangeFrom?: string;
  rangeTo?: string;
  /** False: the generated tool columns of the message table are missing on this database. */
  isLoadCountDataAvailable?: boolean;
  loadCounts?: AgentSkillLoadCounts | null;
}

/** How one skill came into conversations in a period, by source (`AISkillCatalogSkillLoadSource`). */
export interface AgentSkillLoadSource {
  skillName: string;
  /** Applied preloads of the decision model's first pass. */
  preloadCount?: number;
  /** Applied preloads of a follow-up pass (a sub-skill under a preloaded root). */
  subPassPreloadCount?: number;
  /** Calls of the skill-loading tool that named the skill: loads the chat model asked for itself. */
  modelLoadCount?: number;
  /** Turns that preloaded the skill and used a tool of a preloaded skill. */
  preloadUsedCount?: number;
  /** Turns that preloaded the skill and used none. */
  preloadUnusedCount?: number;
}

/** The loads of a period by source (`AISkillCatalogSkillLoadSources`, an object set), with the preload outcomes. */
export interface AgentSkillLoadSources {
  /** The skills, the most loaded by the chat model first. */
  elements?: readonly AgentSkillLoadSource[] | null;
  countedEventCount?: number;
  /** True: the period holds more rows than one read counts; the newest were counted. */
  isTruncated?: boolean;
  preloadUsedTurnCount?: number;
  preloadUnusedTurnCount?: number;
  /** The share of the preloading turns that used the preload (0…1); null without one. */
  preloadUsedShare?: number | null;
  /** False: the chat model's own loads could not be counted on this database. */
  isModelLoadCountAvailable?: boolean;
}

/** `GET {prefix}/skillLoadSources`. */
export interface AgentSkillLoadSourcesResponse {
  rangeFrom?: string;
  rangeTo?: string;
  /** False: the turn events could not be read on this database. */
  isLoadSourceDataAvailable?: boolean;
  loadSources?: AgentSkillLoadSources | null;
}
