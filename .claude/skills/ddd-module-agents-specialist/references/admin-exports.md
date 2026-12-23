# The `./admin` exports of the npm package

**Reader:** host developer

Every export of the entry `@mgamadeus/ddd-agents/admin`, by admin area: what it is and what a host does with it. The
routes behind the API factories, the access hooks and the host duties are in [admin-views](admin-views.md); this file is
the map of the names. Props types (`…Props`), the options of the `create…Api` factories (`Create…ApiOptions`) and the
argument types of the queries and mutations (`Agent…Arg`, one per route, mirroring its request DTO) are not listed:
each belongs to the component, factory or hook it is named after.

Every API factory follows one pattern: `create…Api(options)` builds the RTK Query slice on the host's base query
(hooks `use…Query` / `use…Mutation`, one per route), `…EndpointDefinitions` and `build…Requests` are its route table,
`createStatic…Api(data)` answers fixed data (tests, previews) and the `…_TAG` constant is its cache tag.

## Contents

1. [Generic blocks](#generic-blocks)
2. [Context composition and sent payload of a model call](#context)
3. [Skill catalog](#skill-catalog)
4. [Period, links into host screens, wire helpers](#period-links-wire)
5. [Control panel](#control-panel)
6. [Chronicle](#chronicle)
7. [Schedules](#schedules)
8. [Quality](#quality)
9. [Eval runs](#eval-runs)
10. [Conversations and inspection](#conversations)
11. [Connections](#connections)

<a id="generic-blocks"></a>

## Generic blocks

The building blocks the screens stand on; a host may use them on its own screens.

| Export | Kind | What |
|---|---|---|
| `CodeBlock` | component | Text in a monospaced block with a wrap toggle and a copy button. |
| `DetailModal` | component | A large modal for reading one thing in full: the title, a toolbar slot, the Formatted / Raw control, Copy and Close in a fixed head, the content scrolling below. |
| `DetailModalView` | type | The two readings of a detail: prepared for reading, or the text exactly as it is. |
| `Disclosure` | component | A line that opens the content below it: a chevron that turns, the title, an optional right-aligned `meta`. |
| `formatJsonScalar` | function | A scalar as the tree writes it: a string in quotes with its escapes, the others as JSON. |
| `formatJsonText` | function | A JSON value as indented text (two spaces), key order kept; a value JSON cannot carry gives `null`. |
| `isJsonContainer` | function | True for an object or an array: a value with children. |
| `JSON_TREE_WINDOW_SIZE` | constant | How many children of one object or array a tree shows before it asks to show more. |
| `JsonChildEntry` | type | One child of a container: its key (an array index as a number) and its value. |
| `jsonChildCountOf` | function | How many children a container has; 0 for a scalar. |
| `jsonChildEntriesOf` | function | The children of an object (key order as given) or an array (by index); none for a scalar. |
| `JsonEntryWindow` | type | The part of a list a window shows and how many entries wait behind it. |
| `JsonValue` | type | A value as JSON carries it. |
| `JsonValueKind` | type | The kind of a JSON value: object, array, string, number, boolean or null. |
| `jsonValueKindOf` | function | The kind of a JSON value; anything JSON cannot carry (undefined, a function) reads as `null`. |
| `parseJsonContainer` | function | The object or array a text holds as JSON, or `undefined` when the text is anything else (prose, markdown, a JSON scalar, broken JSON). |
| `windowJsonEntries` | function | The first `visibleCount` entries and the number left out (a count below 1 shows one entry). |
| `JsonTree` | component | A JSON value as a tree: objects and arrays open and close (the first `defaultExpandDepth` levels are open), a closed one says how many keys or items it holds, scalars are coloured by kind. |
| `diffLines` | function | The line diff of two texts by their longest common subsequence of lines. |
| `foldEqualLines` | function | The rows cut into sections: every changed line with `contextLineCount` equal lines around it stays visible, a longer run of equal lines between (or before, or after) the changes is one folded section. |
| `LineDiff` | type | The result of `diffLines()`: the rows, the added and removed counts and whether the differing part was too large to align. |
| `LineDiffOptions` | type | Options of `diffLines()`: the largest alignment table it builds (above it the differing part is listed unaligned). |
| `LineDiffRow` | type | One line of a line diff: in both texts, only in the first (`removed`) or only in the second (`added`). |
| `LineDiffSection` | type | A stretch of a diff as it is drawn: changed and nearby lines, or a run of equal lines folded away. |
| `LineDiffView` | component | A line diff as a table: line number in the first text, line number in the second, the mark (`−` only in the first, `+` only in the second) and the line. |
| `computeProportionShares` | function | The shares and bar widths of the parts of a whole. |
| `formatProportionShare` | function | A share as a percentage in `locale` (`12.4%`, German `12,4 %`): one decimal below 10 %, none from there, and `<0.1%` for a share that would round to zero but is not zero. |
| `ProportionShare` | type | A part with its share of the whole and its width in the bar. |
| `ProportionShareOptions` | type | Options of `computeProportionShares()`: the smallest width in percent a part with a value keeps. |
| `ProportionValue` | type | One part of a whole, as the maths reads it. |
| `ProportionBar` | component | Parts of one whole as a single horizontal bar, each part as wide as its share, with a 2 px gap between parts, and a legend that names every part with its value and share. |
| `ProportionBarSegment` | type | One part of the whole a `ProportionBar` draws. |
| `SERIES_FILL_CLASS_NAMES` | constant | The Tailwind fill classes of each series slot, three steps strongest first, on the host's `--series-<n>` colour (fallback the brand colour). |
| `seriesFillClassNameOf` | function | The fill class of a slot for the n-th part of that slot (0-based): the steps repeat, strongest first. |
| `SeriesFillSlot` | type | Fill classes for parts of a whole (proportion bars, legends): the slots of the host's categorical series palette (`--series-1` … `--series-8`, a fixed, validated order) and two neutral slots. |
| `SeriesFillSteps` | type | The three steps of one slot, strongest first. |
| `formatTokenFigure` | function | A token count as text: grouped digits in `locale`, `≈` before an estimate (`≈7,505`), `—` without a number. |
| `TokenFigureFormatOptions` | type | Options of `formatTokenFigure()`: estimate mark and the locale of the digit grouping. |
| `TokenFigure` | component | A token count in tabular digits: `≈7,505` for an estimate, `7,505` for an exact count, in the UI language's locale. |

<a id="context"></a>

## Context composition and sent payload of a model call

What one model call was made of and the payload that was sent (inspection).

| Export | Kind | What |
|---|---|---|
| `AGENT_INSPECT_CONTEXT_TAG` | constant | The cache tag type of the context reads (ids `COMPOSITION`, `PAYLOAD`). |
| `AgentInspectContextApi` | type | The hooks `createAgentInspectContextApi` returns; `ContextCompositionPanel` and `SentPayloadPanel` take them as `api`. |
| `agentInspectContextEndpointDefinitions` | function | The operations as injected. |
| `buildAgentInspectContextRequests` | function | The request of every operation, on `apiPrefix`. |
| `createAgentInspectContextApi` | function | Injects the context reads into the host's RTK Query api and returns their hooks. |
| `createStaticAgentInspectContextApi` | function | An `AgentInspectContextApi` answering fixed payloads, without a store or a request (previews, tests, reviews). |
| `StaticAgentInspectContextData` | type | Fixed answers of a `createStaticAgentInspectContextApi`; a query without one stays loading. |
| `AGENT_CONTEXT_SEGMENT_TYPES` | constant | Every kind of segment a model call's context is made of, as the backend names them (`AgentContextSegmentType`): the parts of the composed system message in compose order, the two tool-schema blocks, then the kinds of the wire message array. |
| `AgentCompactionThreshold` | type | The compaction threshold in effect for a conversation and how full the context is (`CompactionThresholdBreakdown`). |
| `AgentCompactionThresholdSource` | type | Where a conversation's compaction threshold comes from (`CompactionThresholdBreakdown::SOURCE_*`). |
| `AgentContextCompactionNode` | type | A compaction cover node as far as a segment's label reads it; the node carries more. |
| `AgentContextCompositionResponse` | type | `GET {prefix}/{conversationId}/messages/{messageId}/contextComposition`. |
| `AgentContextSegment` | type | One labelled piece of a model call's context (`AgentContextSegment`). |
| `AgentContextSegmentType` | type | The type of one context segment of a model call (one of `AGENT_CONTEXT_SEGMENT_TYPES`). |
| `AgentModelCallComposition` | type | The whole breakdown of one model call (`ModelCallComposition`). |
| `AgentSentPayloadResponse` | type | `GET {prefix}/{conversationId}/messages/{messageId}/sentPayload`. |
| `CompactionThresholdBanner` | component | The compaction threshold in effect for the conversation: its size, whether compaction is due, where the threshold comes from (an override on the conversation, the purpose's context budget, the model, the default), how full the context is … |
| `compactionThresholdFillPercentOf` | function | The context's fill of the threshold in whole percent, or `null` when one of the two is unknown. |
| `AGENT_CONTEXT_TAIL_GROUP_LABELS` | constant | The plural name of a role group of the message tail, as an English text key (the panel translates it with the context `AGENT_CONTEXT_TEXT_CONTEXT`). |
| `AGENT_CONTEXT_TAIL_GROUP_ORDER` | constant | The fixed order of the role groups; other tail types follow in the order they first appear. |
| `AGENT_CONTEXT_TEXT_CONTEXT` | constant | The translation context of the role group names. |
| `AgentContextCompositionEntry` | type | One part of the composition bar and its legend entry: a structural segment, or the messages of one role. |
| `AgentContextCompositionSummary` | type | The figures of the line under the bar. |
| `AgentContextSegmentView` | type | A segment as the detail modal lists it: label, colour, tokens, the text. |
| `agentContextCompositionOf` | function | The breakdown an answer of the composition read carries, under either of its two names (`contextComposition`, or `composition` with the reconstruction mark beside it); null for an answer without one. |
| `agentContextSegmentViewsToText` | function | The text Copy writes for a list of segments: one segment as it is, several under a heading line each. |
| `buildAgentContextCompositionEntries` | function | The parts of the composition bar: one entry per structural segment (system parts, tool-schema blocks) in order, then the message tail grouped by type: the five message roles in their fixed order, then every other type the tail carries. |
| `buildAgentContextEntrySegmentViews` | function | The segments of one bar entry as the detail modal lists them, in order. |
| `buildAgentContextSegmentViews` | function | The segments of the whole composition in reading order, each with the colour of the bar entry it belongs to (a wire message takes its role group's colour), for "View whole context". |
| `orderedAgentContextSegmentsOf` | function | Every segment of the composition in the order the model reads it: system parts, tool schemas, wire messages. |
| `summarizeAgentContextComposition` | function | The summary of a model call's composition: segment count and the totals the panel heads with. |
| `AGENT_CONTEXT_FAMILY_FILL_SLOTS` | constant | The fill slot of every family, defined once. |
| `AGENT_CONTEXT_SEGMENT_TYPE_FAMILIES` | constant | The family of every segment type. |
| `agentContextFamilyFillClassNameOf` | function | The fill class of a family for its n-th part (0-based): parts of one family that sit side by side take the family's three steps in turn. |
| `AgentContextSegmentFamily` | type | The colour families of a model call's context: one hue per family, shared by the bar, the legend and the modal. |
| `agentContextSegmentFamilyOf` | function | The family of a segment type; a type this version does not know reads as a signal (neutral). |
| `AGENT_CONTEXT_SEGMENT_TYPE_LABELS` | constant | The label of every segment type for a backend that does not send `label` yet: the fixed part of what the backend's `AgentContextSegment::getLabel()` writes. |
| `agentContextCompactionNodesOf` | function | The cover nodes of a compaction segment, whether they arrive as a set (`elements`) or as a list. |
| `agentContextSegmentLabelOf` | function | The label of a segment: the backend's `label` when it sends one, else the label built from type and provenance. |
| `agentContextSegmentVariantsOf` | function | The variants of a segment as `dimension → value`; an empty list (how an empty map arrives) gives none. |
| `buildAgentContextSegmentFallbackLabel` | function | The label built from the type and the provenance, as the backend builds it; an unknown type is its own label. |
| `isKnownAgentContextSegmentType` | function | True for a type of `AGENT_CONTEXT_SEGMENT_TYPES`. |
| `ContextCompositionPanel` | component | What one model call was made of: every part of the system message, the tool schemas and the wire messages as one bar weighed by tokens, a legend with the tokens of each part, and the texts on a click. |
| `CONTEXT_SEGMENT_LIST_WINDOW_SIZE` | constant | How many segments the list draws before "Show more" (a whole context can hold hundreds of messages). |
| `ContextSegmentList` | component | Segments of a model call's context one below the other, each under its colour mark, label and token count (and the variants a loaded-skills segment was selected by). |
| `formatSentPayloadText` | function | The payload as indented JSON text (a text that is not JSON stays as it is): what Raw shows, Copy writes and the diff compares. |
| `readSentPayloadValue` | function | The payload as a value: an object as it is, a JSON text parsed, anything else unchanged. |
| `SentPayloadComparableMessage` | type | Another model call the payload can be compared with. |
| `SentPayloadPanel` | component | The request body of one model call: as a tree, as raw JSON, or as a line diff against another model call of the conversation. |
| `SentPayloadPanelMode` | type | The view of `SentPayloadPanel`: tree, raw or diff. |

<a id="skill-catalog"></a>

## Skill catalog

The skill catalog screen: skills, token costs, purposes, usage, load sources, shared blocks, tool schemas.

| Export | Kind | What |
|---|---|---|
| `AGENT_SKILL_CATALOG_TAG` | constant | The cache tag type of the skill catalog reads (ids `CATALOG`, `TOOL`, `SHARED_BLOCKS`, `PURPOSES`, `LOAD_COUNTS`, `LOAD_SOURCES`). |
| `AgentSkillCatalogApi` | type | The hooks `createAgentSkillCatalogApi` returns; `AgentSkillCatalogScreen` takes them as `api`. |
| `agentSkillCatalogEndpointDefinitions` | function | The operations as injected. |
| `buildAgentSkillCatalogRequests` | function | The request of every operation, on `apiPrefix`. |
| `createAgentSkillCatalogApi` | function | Injects the skill catalog reads into the host's RTK Query api and returns their hooks. |
| `createStaticAgentSkillCatalogApi` | function | An `AgentSkillCatalogApi` answering fixed payloads, without a store or a request (previews, tests, reviews). |
| `StaticAgentSkillCatalogData` | type | Fixed answers of a `createStaticAgentSkillCatalogApi`; a query without one stays loading. |
| `AgentSkillCatalog` | type | The whole skill catalog (`AISkillCatalog`). |
| `AgentSkillCatalogEntry` | type | One skill (`AISkillCatalogEntry`). |
| `AgentSkillCatalogNamespaceGroup` | type | A namespace group of the general skills (`AISkillCatalogNamespaceGroup`). |
| `AgentSkillCatalogPackage` | type | One tool package of a skill (`AISkillCatalogPackage`). |
| `AgentSkillCatalogPurposeGroup` | type | The purpose-bound skills of one conversation purpose (`AISkillCatalogPurposeGroup`). |
| `AgentSkillCatalogResponse` | type | `GET {prefix}/skills`. |
| `AgentSkillCatalogSharedBlock` | type | One block the system prompt carries once per turn (`AISkillCatalogSharedBlock`). |
| `AgentSkillCatalogSkillGroup` | type | The figures every skill group carries (`AISkillCatalogSkillGroup`). |
| `AgentSkillCatalogTool` | type | One tool of a package (`AISkillCatalogTool`); `components` is null for a package whose reflection failed. |
| `AgentSkillCatalogToolComponents` | type | Where a tool's wire-schema tokens sit (`AISkillCatalogToolComponents`). |
| `AgentSkillCatalogTotals` | type | The catalog-wide totals (`AISkillCatalogTotals`). |
| `AgentSkillLoadCount` | type | How often one skill was asked for through the skill-loading tool (`AISkillCatalogSkillLoadCount`). |
| `AgentSkillLoadCounts` | type | The loads of a period (`AISkillCatalogSkillLoadCounts`, an object set): the loads the model asked for, not the preloads. |
| `AgentSkillLoadCountsResponse` | type | `GET {prefix}/skillLoadCounts`. |
| `AgentSkillLoadSource` | type | How one skill came into conversations in a period, by source (`AISkillCatalogSkillLoadSource`). |
| `AgentSkillLoadSources` | type | The loads of a period by source (`AISkillCatalogSkillLoadSources`, an object set), with the preload outcomes. |
| `AgentSkillLoadSourcesResponse` | type | `GET {prefix}/skillLoadSources`. |
| `AgentSkillPurposesResponse` | type | `GET {prefix}/purposes`. |
| `AgentSkillPurposeUsage` | type | One registered purpose with its runs of a period (`AISkillCatalogPurposeUsage`). |
| `AgentSkillSharedBlocksResponse` | type | `GET {prefix}/sharedBlocks`: the blocks as a set (`blocks`) or as a plain list. |
| `AgentSkillTokenEntry` | type | One named token count (a parameter or a shared definition of a tool). |
| `AgentSkillTokenMap` | type | Tokens by name as they arrive: a map (`{ query: 47, mode: 45 }`), an empty list for an empty map, or a list of `{ name, tokens }`. |
| `AgentSkillToolDocumentation` | type | The documentation of one tool (`AISkillToolDocumentation`). |
| `AgentSkillToolDocumentationResponse` | type | `GET {prefix}/tools/{toolName}`. |
| `AGENT_SKILL_CATALOG_URL_KEYS` | constant | The URL keys of the screen: the section, the period of the usage figures and the open tool. |
| `AgentSkillCatalogSection` | type | The sections of the screen. |
| `AgentSkillCatalogScreen` | component | The agent's skill catalog with what each part costs per turn: the totals (general, purpose-bound, all), the general skills by namespace group, the purpose-bound skills by purpose, every skill with its packages and tools, the tool's wire … |
| `SkillPurposesPanel` | component | The registered conversation purposes: what each declares (its description, the skills it preloads, the skills it may load, whether the runs of a schedule may start with it) and how it was used in a period (runs started, and the share of … |
| `isSkillPreloadCandidate` | function | A skill the chat model loaded itself while no preload brought it in the period: a preload candidate. |
| `SKILL_LOAD_SOURCES_COLLAPSED_ROW_COUNT` | constant | The rows the card shows before "show all". |
| `SkillLoadSourcesPanel` | component | How the skills came into conversations in a period, by source: the decision model's preloads (first pass and the follow-up pass under a preloaded root) and the chat model's own calls of the skill-loading tool, with the share of the … |
| `SharedBlocksPanel` | component | The blocks the system message carries once per turn when a loaded tool needs them (the query-options grammar, the shared request parameters): title, tokens, and the markdown the agent reads on opening one. The grammar shown is the whole one, an upper bound: a turn carries only the families and features its loaded tools show. |
| `SKILL_INSTRUCTIONS_FILL_CLASS_NAME` | constant | The fill of a skill's instruction tokens (the hue of the skills family of the context composition). |
| `SKILL_TOOL_DEFINITIONS_FILL_CLASS_NAME` | constant | The fill of tool-definition tokens (the neutral of the tool schemas of the context composition). |
| `skillToolTokenPartFillClassNameOf` | function | The fill of a part of a tool's wire schema: one hue per kind of part; parameters and definitions, of which a tool has many, take their hue's steps in turn (`positionInKind`, 0-based). |
| `buildSkillNamespaceSections` | function | The general skills, one tree per namespace group in the backend's order (it decides the membership and puts "Ungrouped" last). |
| `buildSkillPurposeSections` | function | The purpose-bound skills, one tree per purpose in the backend's order. |
| `buildSkillToolParameterRows` | function | The parameters of a tool for its table, from `function.parameters.properties` of the wire schema, with the tokens of the breakdown: heaviest first where tokens are known, the rest in schema order. |
| `buildSkillToolTokenParts` | function | The parts of a tool's tokens in the order of the bar: the description, every parameter, the envelope, every shared definition. |
| `buildSkillTreeRows` | function | A tree over `candidates`: the top level is every candidate no candidate root claims as its sub-skill; each root carries the sub-skills it lists (looked up in `skillsByName`, so a root always shows all of them). |
| `countFilteredSkills` | function | How many skills (roots and sub-skills) a filtered tree shows. |
| `FilteredSkill` | type | A skill as the search left it: the skill, why it stayed, and the packages and tools still shown. |
| `FilteredSkillTreeRow` | type | One row of a filtered tree. |
| `filterSkill` | function | One skill against a search text (case-insensitive, part of a name): it stays when its name matches (everything inside stays), or when a package name or a tool name matches (then only the matching packages, and inside a package that does … |
| `filterSkillTreeRows` | function | The rows of a tree against a search text: a root stays when it matches or one of its sub-skills does; under a root that matches by name every sub-skill stays, else only the matching ones. |
| `findSkillToolLocations` | function | Every place of the catalog that lists the tool (a shared tool sits in several skills), in catalog order. |
| `generalSkillsOf` | function | The general skills of a catalog: those an open conversation is offered. |
| `heaviestToolTokensOf` | function | The heaviest tool of a skill in tokens (the full width of the tool bars of that skill); 0 without tools. |
| `normalizeSkillTokenEntries` | function | Named token counts as a list, whatever shape they arrived in: a map keeps its key order, a list of `{ name, tokens }` its own, an empty list (how an empty map arrives) or anything else gives none. |
| `sharedBlocksOf` | function | The shared blocks of the answer as a list, whether they arrive as a set (`blocks`) or as a list. |
| `skillGroupSectionKeyOf` | function | The key of a group section; namespace and purpose groups never collide. |
| `skillLoadCountsByNameOf` | function | The loads of a period by skill name (`AgentSkillLoadCounts`); a skill named twice adds up. |
| `SkillNamespaceSection` | type | One namespace group with its skill tree. |
| `SkillPurposeSection` | type | One purpose with the tree of the skills bound to it. |
| `skillToolDefinitionTokensOf` | function | The shared definitions of a tool with their tokens: the list form (`defTokens`) when sent, else the map. |
| `skillToolDescriptionOf` | function | The description of a tool's wire schema (`function.description`). |
| `SkillToolLocation` | type | Where a tool sits in the catalog: the first skill and package that list it. |
| `SkillToolParameterRow` | type | One row of a tool's parameter table. |
| `skillToolParametersSchemaOf` | function | The `function.parameters` schema of a tool's wire schema; `null` when the schema has none. |
| `skillToolParameterTokensOf` | function | The parameters of a tool with their tokens: the list form (`parameterTokens`) when sent, else the map. |
| `SkillToolTokenPart` | type | One part of a tool's wire schema with its tokens. |
| `SkillToolTokenPartKind` | type | The kind of a part of a tool's wire schema. |
| `SkillTreeRow` | type | One row of a skill tree: a skill and the sub-skills listed under it. |
| `summarizeJsonSchemaType` | function | A JSON-Schema type in one short text: `string`, `integer`, `array<string>`, `enum(3)`, `object{name, id}`, a `$ref` by its definition name, unions as `a \| b`, a nullable type with ` \| null`. |
| `summarizeSkillGroup` | function | The figures of a group over its skills, computed as the backend computes them (a shared tool counts once). |
| `sumSubSkillTotals` | function | Σ of the totals of a root's sub-skills (counted beside the root's own total, never inside it). |
| `SKILL_ROW_GRID_CLASS_NAME` | constant | The columns of a skill line and of the lines inside it, so figures sit below each other: name, catalog line, total, the bar, tools. |
| `SKILL_ROW_WITH_LOADS_GRID_CLASS_NAME` | constant | The same columns with one more at the end from `md`: how often the skill was loaded in a period. |
| `SkillTreeRowView` | component | One skill of the catalog as a line that opens: its name, what it adds to the catalog block, its own total, the split between instructions and tool definitions as a two-colour bar, its tool count; opened, its packages with their tools (each … |
| `ToolSchemaDrawer` | component | One tool of the skill catalog in a side sheet: the skill and package that expose it and what its wire schema costs per turn, the tokens of the schema by part (description, every parameter, the structural envelope, shared definitions) as a … |

<a id="period-links-wire"></a>

## Period, links into host screens, wire helpers

The period control of the admin screens, links into the host and the helpers for the admin wire shape.

| Export | Kind | What |
|---|---|---|
| `ADMIN_PERIOD_MAX_DAYS` | constant | The longest range the admin reads accept (`AgentControlPanelRange::MAX_DAYS`). |
| `ADMIN_PERIOD_PRESETS` | constant | The period presets of the admin screens: 7, 14, 30 and 90 days, and a custom range. |
| `AdminPeriod` | type | A period as the requests take it: two inclusive calendar days and how many days they cover. |
| `adminPeriodBucketKeyOf` | function | The bucket key of a point's day under a granularity: the day itself, or its week's Monday. |
| `adminPeriodBucketKeys` | function | Every bucket key of a period in order: each day, or the Monday of each ISO week the period touches (the first Monday may lie before `from`). |
| `AdminPeriodGranularity` | type | The bucket of a time series: one point per day, or per ISO week keyed by its Monday. |
| `AdminPeriodPreset` | type | One preset with the days it covers (today included); the custom preset covers the two typed days. |
| `AdminPeriodPresetId` | type | The presets of a period control: the last n days up to today, or a range of two typed days. |
| `AdminPeriodState` | type | What a screen keeps of its period (its URL keys `period`, `from`, `to`): each `""` when unset. |
| `countAdminPeriodDays` | function | The days from `from` to `to`, both counted; 0 when `to` is before `from` or a day is invalid. |
| `isAdminPeriodDay` | function | Whether `value` is a calendar day that exists (`2026-02-30` does not). |
| `mondayOfAdminPeriodDay` | function | The Monday of the ISO week `day` lies in. |
| `precedingAdminPeriod` | function | The period of the same length that ends the day before `period` starts. |
| `resolveAdminPeriod` | function | The period of a screen's state on `today`: a preset of days ends today; the custom preset takes the two typed days when both exist, are in order and cover at most `ADMIN_PERIOD_MAX_DAYS` days, else the default preset applies. |
| `AdminPeriodControl` | component | The period of an admin screen: the last 7, 14, 30 or 90 days up to today, or two typed days. |
| `AdminHrefLink` | component | A link into a host screen (a conversation, an account, a space), or its content as text when the host names no route. |
| `AdminWireChangeHistory` | type | The change history a stored row carries. |
| `AdminWireSet` | type | A set of the backend as it arrives: its elements under `elements` (an object set), or a plain list. |
| `wireCreatedTimeOf` | function | When a stored row was created: its change history's time, else its own `created`. |
| `wireElementsOf` | function | The elements of a set in either wire form; empty for anything else. |
| `wireNumberOf` | function | A finite number of a wire value (a number, or digits as text); `null` for everything else. |

<a id="control-panel"></a>

## Control panel

Statistics, runtime settings, agent spaces and budgets.

| Export | Kind | What |
|---|---|---|
| `AGENT_CONTROL_PANEL_TAG` | constant | The cache tag type of the control panel reads (ids `STATISTICS`, `TOOL_SAMPLES`, `SETTINGS`, `SPACES`, `BUDGETS`). |
| `AgentControlPanelApi` | type | The hooks `createAgentControlPanelApi` returns; `AgentControlPanelScreen` takes them as `api`. |
| `agentControlPanelEndpointDefinitions` | function | The operations as injected. |
| `buildAgentControlPanelRequests` | function | The request of every operation, on `apiPrefix`. |
| `buildAgentRuntimeSettingsBody` | function | The six settings as the store route takes them: every one named, an unset one as null. |
| `createAgentControlPanelApi` | function | Injects the control panel operations into the host's RTK Query api and returns their hooks. |
| `createStaticAgentControlPanelApi` | function | An `AgentControlPanelApi` answering fixed payloads, without a store or a request (previews, tests, reviews). |
| `StaticAgentControlPanelData` | type | Fixed answers of a `createStaticAgentControlPanelApi`; a query without one stays loading. |
| `AGENT_RUNTIME_SETTING_NAMES` | constant | The names of the runtime settings, in display order (`AgentRuntimeSettingsValues::SETTING_PROPERTY_NAMES`). |
| `AgentBudgetMeter` | type | One budget meter (`AgentBudgetMeter`). |
| `AgentBudgetMeterKind` | type | The kind of a budget meter: TOTAL, ACCOUNT or SCHEDULED_RUNS. |
| `AgentBudgetMeters` | type | The budget meters of the current period (`AgentBudgetMeters`, an object set: the meters are its `elements`). |
| `AgentBudgetsResponse` | type | `GET {prefix}/budgets`. |
| `AgentControlPanelAIUsagePerBucket` | type | Tokens and cost per bucket (`AgentAIUsagePerBucket`), from the application's usage log. |
| `AgentControlPanelCostPerBucketByOrigin` | type | The cost per bucket by the way a conversation starts (`AgentCostPerBucketByOrigin`). |
| `AgentControlPanelDateValue` | type | One point of a time series (`DateValue`): the bucket's day and its value. |
| `AgentControlPanelSequence` | type | A time series (`DateValueSequence`): its metric name and its points, as an object set or a plain list. |
| `AgentControlPanelPeriodTotals` | type | The totals of one period behind the key figures (`AgentControlPanelPeriodTotals`); a figure that was not read is absent. |
| `AgentControlPanelSpace` | type | One agent space of a period (`AgentControlPanelSpace`); without a space id: the conversations at account level. |
| `AgentControlPanelSpacesResponse` | type | `GET {prefix}/spaces`. |
| `AgentControlPanelStatistics` | type | The statistics of one range (`AgentControlPanelStatistics`). |
| `AgentControlPanelStatisticsResponse` | type | `GET {prefix}/statistics`. |
| `AgentConversationStat` | type | One conversation of the top list (`AgentConversationStat`). |
| `AgentRuntimeSettingChange` | type | One recorded change of one setting (`AgentRuntimeSettingChange`). |
| `AgentRuntimeSettingName` | type | The name of one runtime setting (one of `AGENT_RUNTIME_SETTING_NAMES`). |
| `AgentRuntimeSettingsResponse` | type | `GET` and `POST {prefix}/settings`. |
| `AgentRuntimeSettingsValues` | type | The values of the runtime settings (`AgentRuntimeSettingsValues`); null = the default applies. |
| `AgentToolResponseSample` | type | One stored tool response (`AgentToolResponseSample`). |
| `AgentToolResponseSamplesResponse` | type | `GET {prefix}/statistics/toolResponseSamples`. |
| `AgentToolResponseStat` | type | One tool's response sizes over the range (`AgentToolResponseStat`). |
| `AgentTopConversationsOrder` | type | What the top conversations are ordered by. |
| `AGENT_CONTROL_PANEL_TABS` | constant | The tabs of the control panel, in order. |
| `AGENT_CONTROL_PANEL_URL_KEYS` | constant | The URL keys of the screen: the tab, the period (`period`, `from`, `to`), the bucket of the charts, the switch that leaves test users out, the order of the top conversations, the tool whose responses are open and the schedule whose runs … |
| `AgentControlPanelScreen` | component | The control centre of the agent: the statistics of a period (key figures, cost, conversations, tokens, tools, top conversations), the runtime settings with their change log, the agent spaces of the period, the schedules and the budget … |
| `AgentControlPanelTab` | type | One tab of the control panel (one of `AGENT_CONTROL_PANEL_TABS`). |
| `BUDGET_METER_WARNING_SHARE` | constant | The share of a cap from which a meter warns. |
| `BudgetMeterLevel` | type | How full a meter is: `normal`, `warning` from 80 % of its cap, `over` from 100 %; `none` without a cap. |
| `budgetMeterLevelOf` | function | The level of a spend against its cap. |
| `BudgetMeterView` | type | One meter as the screen draws it. |
| `BudgetMeterViews` | type | The meters split as the screen lists them: the total and the scheduled runs first, then the accounts by spend. |
| `buildBudgetMeterView` | function | The view of one meter; `totalSpentInUSD` is the spend of the total meter. |
| `buildBudgetMeterViews` | function | The meter views of a budgets answer. |
| `BudgetsTab` | component | The budget meters of the current period (read-only): the agent's total spend and the runs of schedules, then the accounts that spent most. |
| `buildControlPanelKeyFigures` | function | The key figures the tiles show, summed from the statistics of one range. |
| `controlPanelBucketsOf` | function | The buckets of a chart: every bucket of the period in order, joined with the buckets the sequences name outside it (a week's Monday before the first day). |
| `ControlPanelKeyFigures` | type | The key figures of a range, each null when the statistics do not carry it. |
| `controlPanelSequencePointsOf` | function | The points of a sequence in either wire form. |
| `controlPanelSeriesValuesOf` | function | The values of a sequence along `buckets`: a bucket without a point is 0; points of one bucket add up. |
| `formatBucketTick` | function | A bucket key as an axis label: day and month (`15 Nov`). |
| `formatBucketTitle` | function | A bucket key in full (`Sat, 28 Nov 2026`). |
| `formatCharacterCount` | function | A character count in a short form (`940`, `2.1k`, `1.4M`), in `locale`. |
| `formatShare` | function | A share of 0 to 1 as a percentage with one decimal below 10 % (`1.4 %`, `91 %`). |
| `formatUsdAmount` | function | An amount in USD ($1.92); below one cent with four decimals ($0.0042), zero as $0.00. |
| `hasControlPanelSequencePoints` | function | Whether a sequence holds a point at all (an application that supplies no usage log sends empty sequences). |
| `sortToolResponseStats` | function | The tools ordered by a measure, largest first; equal values by name. |
| `sumControlPanelSequence` | function | The sum of a sequence's values. |
| `ToolResponseStatSort` | type | What the tool table is sorted by. |
| `diffRuntimeSettings` | function | The settings whose form value differs from the stored one, in display order. |
| `isRuntimeSettingName` | function | Whether a name is one of the six settings. |
| `isRuntimeSettingSwitch` | function | Whether a setting is a switch (its change-log text is `true` or `false`). |
| `isRuntimeSettingText` | function | Whether a setting holds a text (a model name, an effort). |
| `parseCompactionTriggerText` | function | The digits of a typed compaction trigger as a number; null for an empty field, `NaN` for anything else. |
| `RuntimeSettingChangeEntry` | type | One setting that differs between the stored values and the form. |
| `RuntimeSettingsFormValues` | type | The six settings with every value named: a string, a number, a boolean, or null for "uses the default". |
| `runtimeSettingsFormValuesOf` | function | The form values of stored settings: an absent value and an empty text are "uses the default" (null). |
| `RuntimeSettingsLimits` | type | The bounds the settings form checks against: compaction trigger tokens and the selectable reasoning efforts. |
| `RuntimeSettingsProblem` | type | What stops a save: a compaction trigger that is no whole number or lies outside the allowed range. |
| `RuntimeSettingValue` | type | One value of the form. |
| `runtimeSettingValueAsText` | function | A value as the change log stores it (`AgentRuntimeSettingsValues::getValueAsText`): `true` / `false` for a switch, the text of everything else, null for "uses the default". |
| `usesRuntimeSettingDefault` | hook | Whether a setting has no value of its own, so the package's or the configuration's default applies. |
| `validateRuntimeSettings` | function | The problems of the form values, by setting; empty = the values can be stored. |
| `SettingsTab` | component | The runtime settings of the current environment: a form of the six settings (each shows what applies while it has no value of its own, and goes back to that with "Use the default"), a save that names what changes and that only new … |
| `SpacesTab` | component | The agent spaces conversations were started for in a period, the busiest first: the label and kind the application gives a space, its owner, its time zone, the conversations of the period (with a bar against the busiest space) and when the … |
| `StatisticsTab` | component | The statistics of a range: the key figures, the cost per bucket (by origin when the statistics carry it), three small charts (tokens, conversations, active accounts per bucket: one axis each), the tools by response size (a row opens its … |
| `AGENT_SERIES_COLOR_VALUES` | constant | The colour of a series slot as a CSS value, for a chart library that takes colours as values: the host's categorical series property, with the colour role the fill classes fall back to. |
| `AgentTimeSeriesChartRenderer` | type | Draws a time-series chart with the host's chart library; the package's own bars are the fallback. |
| `AgentTimeSeriesChartSeries` | type | One series of a time-series chart: its values along the chart's buckets. |
| `timeSeriesAxisLabelPositions` | function | The positions of the buckets an axis labels when there is room for about `maximumLabels`: the first, the last, and even steps between. |
| `timeSeriesChartMaximumOf` | function | The largest stacked sum (bars) or single value (lines) of a chart; 0 for an empty chart. |
| `TimeSeriesChartCard` | component | One chart of the statistics in a card: the title, the legend with every series' total in the period (so a series is never told by colour alone), the plot, and the same figures as a table that opens below. |
| `TimeSeriesFallbackChart` | component | The package's own drawing of a time-series chart, without a chart library: one column per bucket, the series of a bucket stacked (`bar`) or side by side (`line`), scaled to the largest value; every column names its values in its hover text. |
| `ToolResponseSamplesDrawer` | component | The largest responses of one tool in a period, in a side sheet: the tool's figures of the range and one line per stored response (when, the size of the result and of the arguments in characters, the conversation it happened in). |

<a id="chronicle"></a>

## Chronicle

The agent's chronicle (skill `ddd-module-agents-context-specialist`, chronicle reference) on the routes of
`ChronicleNodesControllerTrait`.

| Export | Kind | What |
|---|---|---|
| `AGENT_CHRONICLE_TAG` | constant | The cache tag type of the chronicle reads (ids `AREAS`, `LIST`, `ENTRY`). |
| `AgentChronicleApi` | type | The hooks `createAgentChronicleApi` returns: `useChronicleAreasQuery`, `useChronicleNodesQuery`, `useChronicleNodeQuery`. |
| `agentChronicleEndpointDefinitions` | function | The reads as injected. |
| `buildAgentChronicleRequests` | function | The request of every read, on `apiPrefix`. |
| `chronicleNodesQueryOptionsOf` | function | The query options of a list read: area (none = every readable area), interval, newest first, the window. |
| `createAgentChronicleApi` | function | Injects the chronicle reads into the host's RTK Query api and returns their hooks. |
| `createStaticAgentChronicleApi` | function | An `AgentChronicleApi` answering fixed payloads (previews, tests). |
| `StaticAgentChronicleData` | type | Fixed answers of a `createStaticAgentChronicleApi`. |
| `CHRONICLE_INTERVALS`, `CHRONICLE_INTERVAL_VALUES`, `CHRONICLE_INTERVAL_CONTEXT` | constants | The intervals (day, week, month, year) with their names and translation context. |
| `CHRONICLE_OVERALL_AREA`, `CHRONICLE_OVERALL_LABEL` | constants | The area across every area and its name. |
| `chronicleAreaLabelOf` | function | An area's name for a person: OVERALL translated, a host area from the host's describer, else its name in words. |
| `chronicleIntervalOf` | function | The interval of a URL value; unknown is the day. |
| `chroniclePeriodLabel`, `chroniclePeriodLine`, `isoWeekOf`, `ChroniclePeriodLabel` | functions, type | The period of an entry in the UI language (a day with its weekday, a week by number and range, a month, a year). |
| `chronicleFactGroups`, `chronicleFactsOf`, `ChronicleFactGroup` | functions, type | The numbers of an entry, an overall entry's grouped by the area in front of the key. |
| `ChronicleAreasResponse`, `ChronicleAreaWire`, `ChronicleFactWire`, `ChronicleInterval`, `ChronicleNodeArg`, `ChronicleNodeResponse`, `ChronicleNodesArg`, `ChronicleNodesResponse`, `ChronicleNodeWire`, `ChronicleReferenceWire` | types | The wire shapes of the three routes. |
| `AgentChronicleScreen`, `AGENT_CHRONICLE_URL_KEYS`, `ALL_CHRONICLE_AREAS`, `DEFAULT_CHRONICLE_PAGE_SIZE` | component, constants | The list: tabs of the readable areas (OVERALL first, "All" mixed), the interval switch, newest first, pages; props `api`, `urlStateAdapter`, `buildEntryHref`, `onOpenEntry`, `describeArea`. |
| `AgentChronicleEntryScreen`, `CHRONICLE_NODE_REFERENCE_KIND` | component, constant | One entry: headline, attention, summary, numbers (per area for OVERALL), records; props `api`, `chronicleNodeId`, `listHref`, `buildEntryHref`, `buildReferenceHref`, `describeReferenceKind`, `describeArea`, `describeFactLabel`. |
| `ChronicleAreaTag`, `ChronicleImportance`, `ChronicleAttentionCount` | components | The area tag, the importance dots, the attention count of a row. |

<a id="schedules"></a>

## Schedules

The scheduled runs of the agent and their runs.

| Export | Kind | What |
|---|---|---|
| `AGENT_SCHEDULES_TAG` | constant | The cache tag type of the schedule operations (ids `LIST`, `RUNS`). |
| `AgentSchedulesApi` | type | The hooks `createAgentSchedulesApi` returns; `AgentSchedulesPanel` takes them as `api`. |
| `agentSchedulesEndpointDefinitions` | function | The operations as injected. |
| `buildAgentSchedulesRequests` | function | The request of every operation, on `apiPrefix`. |
| `createAgentSchedulesApi` | function | Injects the schedule operations into the host's RTK Query api and returns their hooks. |
| `createStaticAgentSchedulesApi` | function | An `AgentSchedulesApi` answering fixed payloads, without a store or a request (previews, tests, reviews). |
| `StaticAgentSchedulesData` | type | Fixed answers of a `createStaticAgentSchedulesApi`; a query without one stays loading, an action without one answers empty. |
| `AGENT_RUN_STATE` | constant | The run state of a run's conversation (`AIConversationRunState`). |
| `AGENT_SCHEDULE_STATUS` | constant | Where a schedule stands (`AIConversationScheduleStatus`). |
| `AGENT_SCHEDULE_TITLE_MAX_LENGTH` | constant | The longest title the update route takes. |
| `AgentScheduleEditValues` | type | What the edit dialog holds, as its fields hold it. |
| `agentScheduleEditValuesOf` | function | The fields of the edit dialog for a schedule as listed. |
| `buildAgentScheduleUpdate` | function | The update of a schedule: only the fields that differ from what the dialog started with (the route changes only what is sent). |
| `scheduleLocalDateTimeOf` | function | A UTC moment of the backend (`Y-m-d H:i:s`) as the wall time of `timeZone`, in the form of a `datetime-local` field; `""` when unreadable. |
| `AgentSchedule` | type | A schedule as stored (`AIConversationSchedule`), the fields the panel reads. |
| `AgentScheduleActionResponse` | type | The answer of every action on a schedule. |
| `AgentScheduleListItem` | type | One schedule of the list (`AgentScheduleListItem`). |
| `AgentScheduleNewestRun` | type | The newest run of a schedule (`AIConversationScheduleNewestRun`). |
| `AgentSchedulePlace` | type | Where a schedule lives (`AgentSchedulePlace`): `ACCOUNT`, `SPACE`, or a kind the application names. |
| `AgentScheduleRun` | type | One run of a schedule (`AIConversationScheduleRunSummary`). |
| `AgentScheduleRunsResponse` | type | `GET {prefix}/{scheduleId}/runs`. |
| `AgentSchedulesResponse` | type | `GET {prefix}/list`. |
| `AgentSchedulesScope` | type | Whose schedules a list holds: the signed-in account's, or every account's (an operator's view the server allows or refuses). |
| `AgentScheduleStatus` | type | `AIConversationScheduleStatus`. |
| `AgentSchedulesPanel` | component | The agent's schedules as a table: where a schedule lives, its label and task, its timing (cron expression or one-time moment, with its time zone), its state, the last and the next run and how the newest run ended. |

<a id="quality"></a>

## Quality

Figures of a period, failures by kind, evaluation runs, the draft of an evaluation case.

| Export | Kind | What |
|---|---|---|
| `AGENT_QUALITY_TAG` | constant | The cache tag type of the quality reads (ids `SUMMARY`, `FAILURES`, `EVAL_RUNS`, `EVAL_RUN`). |
| `AgentQualityApi` | type | The hooks `createAgentQualityApi` returns; the quality screens and `SaveAsEvalCaseDialog` take them as `api`. |
| `agentQualityEndpointDefinitions` | function | The operations as injected. |
| `buildAgentQualityRequests` | function | The request of every operation, on `apiPrefix`. |
| `createAgentQualityApi` | function | Injects the quality operations into the host's RTK Query api and returns their hooks. |
| `createStaticAgentQualityApi` | function | An `AgentQualityApi` answering fixed payloads, without a store or a request (previews, tests, reviews). |
| `StaticAgentQualityData` | type | Fixed answers of a `createStaticAgentQualityApi`; a query without one stays loading. |
| `abortedAndExpiredTurnCountOf` | function | The turns of a period that ended without an answer: aborted (failed, given up, cancelled) and expired; null when neither was read. |
| `AGENT_QUALITY_EVAL_VERDICT` | constant | The verdict of an evaluation case. |
| `AGENT_QUALITY_EVAL_VERDICT_FILTERS` | constant | The verdict filter of a run's cases: which verdicts each choice asks for (none = every case). |
| `AGENT_QUALITY_FAILURE_KIND_DEFINITIONS` | constant | Label and description of every failure kind of the quality screen (tool timeout, …). |
| `AgentQualityEvalVerdictFilter` | type | A verdict filter of the evaluation runs list (a key of `AGENT_QUALITY_EVAL_VERDICT_FILTERS`). |
| `AgentQualityFailureKindDefinition` | type | How a failure kind shows: its name, what it means, its icon. |
| `AgentQualityFailureKindSection` | type | The failures of one kind, as the table lists them under one heading. |
| `agentQualityFailureSubjectOf` | function | What a failure line happened with: its tool, else its model, with the error code beside it; null when it names none. |
| `evalCaseFileNameOf` | function | The name of the file a drafted case is saved as (eval-case-CASEID.json, the case id in place of CASEID), safe for a file system. |
| `evalRunModelNamesOf` | function | The models a run names in its options (`models`, `model`, `aiModelName`), in order and without repeats; empty when it names none. |
| `formatQualityDuration` | function | Seconds as a short duration (`48 s`, `3 min 20 s`, `1 h 4 min`). |
| `groupAgentQualityFailuresByKind` | function | The failure lines by kind: the kind with the most occurrences first (equal counts in the order of `AGENT_QUALITY_FAILURE_KINDS`, unknown kinds last by name); inside a kind the lines keep the order they came in (the most frequent first). |
| `isKnownAgentQualityFailureKind` | function | Whether a kind is one the package names. |
| `qualityFigureChangeOf` | function | `current - previous`; null when one of them is missing. |
| `AGENT_QUALITY_FAILURE_KINDS` | constant | The kinds a quality view groups failures by (`AgentQualityFailureKind::KINDS`), in the order equal counts are listed. |
| `AgentQualityEvalCase` | type | One case of a recorded run (`AgentEvalSuiteCase`). |
| `AgentQualityEvalCaseDraft` | type | The draft of an evaluation case (`AgentQualityEvalCaseDraft`). |
| `AgentQualityEvalCaseDraftResponse` | type | The answer of `POST {prefix}/evalCases`. |
| `AgentQualityEvalRunResponse` | type | `GET {prefix}/evalRuns/{evalRunId}`. |
| `AgentQualityEvalRunsResponse` | type | `GET {prefix}/evalRuns`. |
| `AgentQualityEvalRunSummary` | type | One recorded evaluation run (`AgentQualityEvalRunSummary`). |
| `AgentQualityEvalVerdict` | type | The verdict of an evaluation case: PASS, FAIL, ERROR, NOT_APPLICABLE or EXPECTED_FAIL. |
| `AgentQualityFailureGroup` | type | One line of the failures of a period (`AgentQualityFailureGroup`). |
| `AgentQualityFailureKind` | type | A failure kind of the quality screen (one of `AGENT_QUALITY_FAILURE_KINDS`). |
| `AgentQualityFailuresResponse` | type | `GET {prefix}/failures`. |
| `AgentQualityPeriodFigures` | type | The counted figures of one period (`AgentQualityPeriodFigures`); a figure that could not be read is null. |
| `AgentQualitySummary` | type | The quality figures of a period (`AgentQualitySummary`). |
| `AgentQualitySummaryResponse` | type | `GET {prefix}/summary`. |
| `AGENT_QUALITY_EVAL_RUN_URL_KEYS` | constant | The URL keys of the screen: the verdict filter and the page of the cases (1-based). |
| `AgentQualityEvalRunScreen` | component | One recorded evaluation run: what ran and how its cases ended, and its cases with a verdict filter and pages. |
| `AGENT_QUALITY_URL_KEYS` | constant | The URL keys of the screen: the period (`period`, `from`, `to`) and how many of the newest evaluation runs are skipped. |
| `AgentQualityScreen` | component | Where the agent fails and whether it still passes its evaluation: the figures of a period beside the period before (conversations with a failure, tool timeouts, aborted or expired turns, purposes finished, the newest evaluation run … |
| `EvalRunCounts` | component | The counts of a run as three marks with their numbers: passed, failed, broken. |
| `SaveAsEvalCaseDialog` | component | Drafts an evaluation case from one stored turn and shows it for a person to keep: the prompt, the skills the agent loaded and the tools it called in the turn, and the case as JSON (alone, or as a fixture file with this one case) with copy … |

<a id="eval-runs"></a>

## Eval runs

Start, watch and stop eval runs (`AdminAgentEvalsTrait`); the routes and the host's duties are in
[admin-views](admin-views.md) › "Eval runs".

| Export | Kind | What |
|---|---|---|
| `AGENT_EVALS_TAG` | constant | The cache tag type of the eval-run reads (ids `SUITES`, `ACTIVE_RUN`, `RUN_PROGRESS`, `FOLLOW_UP`); start and stop also invalidate the quality's `EVAL_RUNS`, `EVAL_RUN` and `SUMMARY`. |
| `AgentEvalsApi` | type | The hooks `createAgentEvalsApi` returns: `useEvalSuitesQuery`, `useEvalEstimateMutation`, `useStartEvalRunMutation`, `useActiveEvalRunQuery`, `useEvalRunProgressQuery`, `useStopEvalRunMutation`, `useEvalFollowUpSelectionQuery`; the eval screens take them as `evalsApi`. |
| `agentEvalsEndpointDefinitions` | function | The operations as injected (the estimate is a mutation without tags). |
| `buildAgentEvalsRequests` | function | The request of every route of `AdminAgentEvalsTrait`, on `apiPrefix`. |
| `createAgentEvalsApi` | function | Injects the eval-run operations into the host's RTK Query api and returns their hooks; the active run and the progress poll on their own while the run is active. |
| `createStaticAgentEvalsApi` | function | An `AgentEvalsApi` answering fixed payloads (tests, previews); a thrown `{ status, data }` of `startRun` is a refusal. |
| `StaticAgentEvalsData` | type | Fixed answers of a `createStaticAgentEvalsApi`; a query without one stays loading. |
| `withEvalRunPolling` | function | Wraps a query hook of one run so it polls every `EVAL_RUN_POLLING_INTERVAL_MS` while the answered run is active and stops at an end state; a caller's `pollingInterval` wins. |
| `EVAL_RUN_POLLING_INTERVAL_MS` | constant | How often an active run is read again (4000 ms; the process writes its progress every 5 s). |
| `evalRunPollingIntervalOf` | function | The polling interval for a run: `EVAL_RUN_POLLING_INTERVAL_MS` while PREPARING, RUNNING or STOPPING, else 0. |
| `isActiveEvalRunStatus` | function | Whether a state holds the run slot (PREPARING, RUNNING, STOPPING). |
| `isEmptyEvalFollowUpSelection` | function | Whether a follow-up selection names nothing to prepare: `emptyReasonCode` set, or an exact selection with `caseRunCount` 0; false while it loads and for a selection by filters (since 3.22.2). |
| `effectiveEvalRunStatusOf` | function | The state of a run; a row without one reads FINISHED. |
| `AgentEvalRunOutcome` | type | How a run shows: PREPARING, RUNNING, STOPPING, STOPPED, CAP_REACHED, MAX_DURATION, START_CANCELLED, START_FAILED, ABORTED, GREEN, NOT_GREEN, NOTHING_JUDGED. |
| `AgentEvalRunOutcomeFields` | type | The fields `evalRunOutcomeOf` reads (a run row or a quality run summary). |
| `evalRunOutcomeOf` | function | The outcome of a run: an active state as it is, an ended run by its end reason, else green / not green (errors and case runs without a verdict count as not passed). |
| `AGENT_EVAL_RUN_OUTCOME` | constant | The outcome of a run as a `StatusBadge` map. |
| `AgentEvalEstimatePartDefinition` | type | How a cost part is named: its label and what it does. |
| `AGENT_EVAL_ESTIMATE_PART_DEFINITIONS` | constant | Label and detail of every cost part; the agent's label is `%agentName% on %modelName%`. |
| `isKnownAgentEvalEstimatePart` | function | Whether a part is one the package names. |
| `EvalCostLine` | type | One line of `EvalCostBreakdown`: part, model, cost, case runs, unit, unit source and the measured / assumed / default case runs. |
| `evalCostLinesOfEstimate` | function | The lines of an estimate: the agent per model first, then judge, simulated user, decision model, advisor, the rest. |
| `evalCostLinesOfRunCosts` | function | A run's measured cost by part (`AgentEvalRunCosts`) as lines. |
| `EvalEstimateUnitCounts` | type | The measured, assumed and default case runs of an estimate. |
| `evalEstimateUnitCountsOf` | function | The units of the agent lines of an estimate. |
| `EvalRunProgressFigures` | type | Where a run stands: planned, finished (case runs with a verdict), running, queued, not run, skipped, the verdict counts, the finished share, the measured cost, the charged cost, the cost against the cap (the total, charged amount counted once), the projection. |
| `evalRunProgressFiguresOf` | function | The figures of a run from its progress while it runs, else from its stored counts. |
| `wireMomentOf` | function | A moment of the wire (`2026-12-21 09:12:04` or ISO) in ms; a value without a zone is UTC (the server's), never the viewer's local time; null when it does not parse. |
| `AGENT_EVAL_RUN_KIND_LABELS` | constant | What a run of an evaluation command covers, by its command (`app:agent:eval-suite` → "Evaluation suites"); the screens show it instead of the command. |
| `evalRunKindLabelOf` | function | The untranslated label of a run's command from `AGENT_EVAL_RUN_KIND_LABELS`; null for a command the package does not name. |
| `evalRunElapsedSecondsOf` | function | Seconds since a run started. |
| `evalRunRemainingSecondsOf` | function | About how long a run still needs: from its pace once a case run finished, else the estimate's wall time minus the elapsed time. |
| `AGENT_EVAL_RUN_START_URL_KEYS` | constant | The URL keys of the start screen: `followUpKind`, `followUpOf`. |
| `agentEvalFollowUpUrlValuesOf` | function | A follow-up reference as the start screen's two URL values. |
| `parseAgentEvalFollowUpReference` | function | The follow-up reference of the start screen's URL values; null for none or a malformed one. |
| `agentEvalRunStartRefusalOf` | function | A refused start (422 with `refusalCode` and the fresh estimate, 409 with the running run) as `AgentEvalRunStartRefusal`. |
| `EvalRunSelectionMode` | type | How the start screen chooses: `suites` or `cases`. |
| `EvalRunSelectionDraft` | type | The start screen's choice before it becomes an `AgentEvalRunSelection`. |
| `EMPTY_EVAL_RUN_SELECTION_DRAFT` | constant | An empty choice. |
| `buildAgentEvalRunSelection` | function | The selection the server takes for a draft: the exact case runs of a follow-up, else suites (or cases with their suites), models, flavor, skill, harness models. |
| `hasAgentEvalRunSelectionContent` | function | Whether a selection names something to run. |
| `evalRunSelectionDraftOf` | function | The draft of a selection the server sent (a follow-up's). |
| `evalFlavorsOfSuites` | function | The flavors the chosen suites run in. |
| `EvalSelectionSuiteCount` | type | One suite of a selection with the cases it brings. |
| `evalSelectionSuiteCountsOf` | function | The cases a selection brings per suite (case filter and skill applied). |
| `AGENT_EVAL_RUN_STATUSES` | constant | The states of a run (`AgentEvalSuiteRun::STATUSES`). |
| `AGENT_EVAL_RUN_ACTIVE_STATUSES` | constant | The states that hold the run slot. |
| `AGENT_EVAL_RUN_END_REASONS` | constant | Why a run ended (`AgentEvalSuiteRun::END_REASONS`). |
| `AGENT_EVAL_ESTIMATE_PARTS` | constant | The parts an estimate line prices, in the breakdown's order. |
| `AGENT_EVAL_UNIT_SOURCES` | constant | Where a line's unit comes from: MEASURED, ASSUMED, DEFAULT, MIXED. |
| `AGENT_EVAL_FLAVORS` | constant | The flavors of a suite task: `call`, `judge`. |
| `AgentEvalRunStatus` | type | A state of a run. |
| `AgentEvalRunEndReason` | type | Why a run ended. |
| `AgentEvalEstimatePart` | type | A part of an estimate line. |
| `AgentEvalUnitSource` | type | Where a line's unit comes from. |
| `AgentEvalFlavor` | type | A flavor of a suite task. |
| `AgentEvalFollowUpKind` | type | REST, REPEAT or CASE. |
| `AgentEvalFollowUpReference` | type | Where a follow-up start comes from: the rest or the repeat of a run, or one stored case. |
| `AgentEvalSuiteCatalogCase` | type | One case of a suite in the catalog (`AgentEvalSuiteCatalogCase`). |
| `AgentEvalSuiteCatalogEntry` | type | One suite of the catalog (`AgentEvalSuiteCatalogEntry`). |
| `AgentEvalRunEnvironment` | type | The facts of the stage (`AgentEvalRunEnvironment`). |
| `AgentEvalSelectedCaseRun` | type | One exact case run of a selection (`AgentEvalRunSelectedCaseRun`). |
| `AgentEvalRunSelection` | type | What a run runs (`AgentEvalRunSelection`). |
| `AgentEvalEstimateLine` | type | One line of an estimate (`AgentEvalRunEstimateLine`). |
| `AgentEvalCapPreset` | type | A cap preset (`AgentEvalRunCapPreset`). |
| `AgentEvalEstimateBlocker` | type | What blocks a start (`AgentEvalRunEstimateBlocker`). |
| `AgentEvalRunEstimate` | type | The estimate of a selection (`AgentEvalRunEstimate`). |
| `AgentEvalRunCosts` | type | The cost of a run by part (`AgentEvalRunCosts`). |
| `AgentEvalRunProgress` | type | What a running run's process wrote last (`AgentEvalSuiteRunProgress`). |
| `AgentEvalRun` | type | One eval run as stored (`AgentEvalSuiteRun`). |
| `AgentEvalSuitesResponse` | type | `GET {prefix}/suites`. |
| `AgentEvalEstimateResponse` | type | `POST {prefix}/estimates`. |
| `AgentEvalRunResponse` | type | `POST {prefix}/runs`, `GET …/progress`, `POST …/stop`. |
| `AgentEvalActiveRunResponse` | type | `GET {prefix}/runs/active`. |
| `AgentEvalFollowUpSelectionResponse` | type | The answer of a follow-up selection read; `emptyReasonCode` / `emptyReason` when it names no case run (since 3.22.2). |
| `AgentEvalFollowUpEmptyReasonCode` | type | Why a follow-up selection names no case run: `nothing_left`, `no_cases`, `cases_without_suite` (since 3.22.2). |
| `AgentEvalRunStartRefusal` | type | A refused start as the screens read it. |
| `EVAL_CAP_EPSILON_IN_USD` | constant | Below this difference (half a cent) two amounts count as equal. |
| `parseEvalCapInput` | function | The cap a person typed in USD (dot or comma, `$`, `USD`, grouped thousands); null for empty, not a number or not above zero. |
| `evalCostToCoverOf` | function | What a cap must at least cover: the estimate, or the top of the range of former runs when higher. |
| `evalStartedCaseRunsOf` | function | The case runs that start: planned minus skipped. |
| `EvalCapCheck` | type | A cap against an estimate: covered, headroom, covered share. |
| `evalCapCheckOf` | function | How a cap stands against an estimate. |
| `EvalCapPresetChoice` | type | A cap the screen offers as a one-click choice. |
| `evalCapAbovePercent` | function | An amount raised by a percentage, rounded up to the cent (as `AgentEvalRunCapPreset::abovePercent()`). |
| `evalCapPresetsOf` | function | The cap presets of an estimate: its own, else the stage's percentages above the cost to cover; none above the highest cap (third argument `maxCapInUSD`, default the estimate's `maxCapInUSD`): one preset at exactly that cap instead, none when the cost to cover is above it. |
| `EvalStartBlockerCode` | type | Why the start screen cannot start now; the server's blocker codes pass through. |
| `EvalStartBlocker` | type | One reason the start is blocked, with the server's sentence for a server blocker. |
| `EvalStartGateInput` | type | What `evalStartBlockersOf` reads. |
| `evalStartBlockersOf` | function | Every reason the start is blocked, in the server's order: run slot taken, job columns missing, cost log off, nothing chosen, no estimate, the estimate's blockers, the cap (missing, not an amount, below the estimate). |
| `isEvalEstimateConfirmedBy` | function | Whether a confirmed amount lies within the tolerance of the estimate (as `AgentEvalRunEstimate::isConfirmedBy()`). |
| `AGENT_EVAL_RUN_URL_KEYS` | constant | The URL keys of the run screen: the verdict filter and the page of the case runs. |
| `AgentEvalRunScreen` | component | One eval run, live and after its end: preparing, progress, cost so far against the cap with projection and estimate, running case runs, stopping, why it ended, rest run and repeat (they open the start screen), figures and case runs. |
| `AgentEvalRunStartScreen` | component | Starts an eval run, cost first: selection, models, flavor, cap (required, presets), estimate by part with measured / assumed / default units, blockers, confirmation, the already-running banner, follow-ups by reference. |
| `AGENT_EVALUATION_URL_KEYS` | constant | The URL key of the evaluation screen: how many of the newest runs are skipped. |
| `AgentEvaluationScreen` | component | The evaluation: the active run, the runs with state, starter, models, case runs and cost, "Start run" (locked while a run runs), the empty state. |
| `EvalCapMeter` | component | An amount against a run's cap: the meter with the budget meters' levels, marks for estimate and projection, headroom or the amount over the cap. |
| `EvalCapMeterMark` | type | A mark on `EvalCapMeter` (estimate, projection). |
| `EvalCostBreakdown` | component | What a run costs, line by line, with case runs, unit and unit source, and the sum; also a run's measured cost by part. |
| `EvalFollowUpEmptyReason` | component | The sentence why a follow-up has nothing to prepare: the server's `emptyReason` (a server message), else the package's sentence of `emptyReasonCode` (since 3.22.2). |
| `EvalStopDialog` | component | The stop of a run with its question first (what ends, what finishes, what no longer starts); cancels the start of a run being prepared. |

<a id="conversations"></a>

## Conversations and inspection

The list with its figures, one conversation with its trace, delegation, sandbox, files and context, and the admin actions on it.

| Export | Kind | What |
|---|---|---|
| `AGENT_INSPECT_TAG` | constant | The cache tag type of the inspection reads (ids `LIST`, `METRICS`, `CONVERSATION`). |
| `AgentInspectApi` | type | The hooks `createAgentInspectApi` returns; the conversation screens take them as `api`. |
| `agentInspectEndpointDefinitions` | function | The operations as injected. |
| `buildAgentInspectListQuery` | function | The query string of the list and the metrics: the filters as the request DTO names them, lists comma-separated. |
| `buildAgentInspectRequests` | function | The request of every operation, on `apiPrefix`. |
| `createAgentInspectApi` | function | Injects the inspection and drive operations into the host's RTK Query api and returns their hooks. |
| `createStaticAgentInspectApi` | function | An `AgentInspectApi` answering fixed payloads, without a store or a request (previews, tests, reviews). |
| `StaticAgentInspectData` | type | Fixed answers of a `createStaticAgentInspectApi`; a query without one stays loading, a mutation without one answers `{}`. |
| `mapAgentInspectCompactionNode` | function | A compaction node as sent; null for anything else. |
| `mapAgentInspectDelegationTree` | function | `GET /{id}/delegations`. |
| `mapAgentInspectBackgroundJobs` | function | `GET /{id}/backgroundJobs`: the jobs (`AgentInspectBackgroundJob`), newest first; an answer without elements reads as none. |
| `mapAgentInspectFileChange` | function | An `AgentTraceFileChange` with the facts the files table reads. |
| `mapAgentInspectFileChanges` | function | `GET /{id}/fileChanges`: the file changes, oldest first. |
| `mapAgentInspectWorkedSubjects` | function | `GET /{id}/workedSubjects`: the worked records of the page, oldest first (the next page's `nextAfterId` is on the response). |
| `mapAgentInspectWorkedSubject` | function | One worked record (`AgentInspectWorkedSubject`); null for anything else. |
| `shortAgentInspectSubjectClass` | function | The short name of a record's class (the last segment of the namespaced class), the label when no describer named the record. |
| `mapAgentInspectSandboxChronicle` | function | `GET /{id}/sandbox`. |
| `mapAgentInspectStep` | function | An `AgentTraceStep`: the contract's step and the admin facts; null for a step of an unknown kind. |
| `mapAgentInspectSubAgent` | function | An `AgentTraceSubAgent` outside a step (the delegation tree). |
| `mapAgentInspectTrace` | function | `GET /{id}/trace`; an answer without turns reads as an empty trace. |
| `mapAgentInspectTurn` | function | An `AgentTurnTrace`. |
| `AGENT_INSPECT_ORIGINS` | constant | The origins the package itself knows; an application adds its own initiator types. |
| `AGENT_INSPECT_RUN_STATES` | constant | The run states a conversation is listed by. |
| `AGENT_INSPECT_SEGMENTS` | constant | The segments of the list (`AgentInspectFilters::SEGMENT_*`). |
| `AgentInspectCompactionNode` | type | `AgentTraceCompaction`: one compaction node. |
| `AgentInspectCompactionNodesResponse` | type | `GET /{id}/compactionNodes`. |
| `AgentInspectDecision` | type | A side decision of a turn, as the conversation contract carries it. |
| `AgentInspectConversationHeader` | type | `AgentInspectConversationHeader`. |
| `AgentInspectConversationResponse` | type | `GET /{id}`. |
| `AgentInspectConversationsResponse` | type | `GET /list`: the page (`AgentInspectedConversations`, an object set: its conversations under `elements`) and the labels. |
| `AgentInspectDelegationBatch` | type | `AgentInspectDelegationBatch`. |
| `AgentInspectDelegationsResponse` | type | `GET /{id}/delegations` as sent (`AgentInspectDelegationTree` under `delegationTree`). |
| `AgentInspectDelegationTree` | type | The delegation tree with its sub-agents mapped. |
| `AgentInspectBackgroundJobsResponse` | type | `GET /{id}/backgroundJobs` as sent (`AgentBackgroundJobs` under `elements`); read with `useBackgroundJobsQuery` of the inspect API (also answered by `createStaticAgentInspectApi`, data key `backgroundJobs`). A host implementing `AgentInspectApi` itself adds that hook. |
| `AgentInspectBackgroundJob` | type | One background job with every stored field (`AgentBackgroundJob`): the inspection sees the provider's reference, the workspace, the tool call and the outcome the owner's chat never reads. |
| `AgentInspectBackgroundJobOutcome` | type | What the job's work answered (`AgentBackgroundJobOutcome`): text, location of the whole result, exit code, run seconds. |
| `AgentInspectDriveResponse` | type | The answer of driving a conversation from the inspection: conversation id, run state, whether it runs async. |
| `AgentInspectedConversation` | type | `AgentInspectedConversation`: one row of the list; cost and tokens are those of the conversation's tree. |
| `AgentInspectFileChange` | type | A file change with what the files table reads beside the contract's fields. |
| `AgentInspectFileChangeDiffResponse` | type | `GET /{id}/fileChanges/{fileChangeId}/diff`. |
| `AgentInspectFileChangesResponse` | type | `GET /{id}/fileChanges` as sent. |
| `AgentInspectWorkedSubject` | type | One record a writing call of the conversation changed or held: class, id, the describer's name and link, changed and held counts, first and last touch, the conversation it was bound under (a sub-agent's). |
| `AgentInspectWorkedSubjectsResponse` | type | `GET /{id}/workedSubjects` as sent; `nextAfterId` for the next keyset page (`useWorkedSubjectsQuery` of the inspect API, argument `afterId`, `limit`). A host implementing `AgentInspectApi` itself adds that hook. |
| `AgentInspectLabel` | type | `AgentInspectLabel`: the application's label of an account or an agent space. |
| `AgentInspectMetric` | type | `AgentInspectMetric`: a figure of the period and of the period of equal length before. |
| `AgentInspectMetrics` | type | `AgentInspectMetrics`. |
| `AgentInspectMetricsResponse` | type | `GET /metrics`. |
| `AgentInspectModelCallFacts` | type | The facts of a model call the conversation contract leaves out. |
| `AgentInspectRunControlResponse` | type | `POST /{id}/cancel` and `POST /{id}/stop`. |
| `AgentInspectRunSettingsOverride` | type | `RunSettingsOverride`, the switches the action dialog offers; a field left out stays as it is. |
| `AgentInspectRunSettingsResponse` | type | The answer of the run-settings route: the stored run settings of the conversation. |
| `AgentInspectRunState` | type | A run state of the inspection list (one of `AGENT_INSPECT_RUN_STATES`). |
| `AgentInspectSandboxChronicle` | type | The sandbox chronicle with its entries and mounts mapped. |
| `AgentInspectSandboxEntry` | type | One entry of the sandbox chronicle: a shell command or a file change. |
| `AgentInspectSandboxResponse` | type | `GET /{id}/sandbox` as sent (`AgentInspectSandboxChronicle` under `sandboxChronicle`). |
| `AgentInspectSegment` | type | A segment of the conversations list (one of `AGENT_INSPECT_SEGMENTS`). |
| `AgentInspectStep` | type | One step of a turn: the contract's step and the admin facts of its row. |
| `AgentInspectSubAgent` | type | A sub-agent with the facts of its delegation. |
| `AgentInspectToolCallReplay` | type | `AgentToolCallReplay`: the answer of a tool run again with the stored arguments. |
| `AgentInspectToolCallReplayResponse` | type | `POST /{id}/toolCalls/{messageId}/replay`. |
| `AgentInspectToolCallResultResponse` | type | `GET /{id}/toolCalls/{messageId}/result`. |
| `AgentInspectTouchedFile` | type | `AgentInspectTouchedFile`. |
| `AgentInspectTouchedMount` | type | `AgentInspectTouchedMount`. |
| `AgentInspectTrace` | type | `AgentTurnTraces` as the admin reads it. |
| `AgentInspectTraceResponse` | type | `GET /{id}/trace` as sent: `AgentTurnTraces` under `trace`. |
| `AgentInspectTruncateResponse` | type | The answer of the truncate route: how many messages were cut. |
| `AgentInspectTurn` | type | One turn: the contract's turn and what the admin reads of its start and its end. |
| `AgentInspectWaitingWindow` | type | `AgentInspectWaitingWindow`: a window in which the conversation waited for sub-agents. |
| `AGENT_CONVERSATION_DETAIL_KEYS` | constant | What the detail keeps in the URL: the tab, the debug switch, the view mode of the steps, the switches of the debug bar (unless the host keeps them, `debugSwitches`) and its truncated rows, the model call whose context is open (`call` = its … |
| `buildAgentConversationSandboxQuery` | function | The query of a link to a file of a conversation's sandbox tab: `tab=sandbox&file=<path>&change=<id>`. |
| `AGENT_CONVERSATION_DETAIL_TABS` | constant | The tabs of the conversation detail, in order. |
| `AGENT_BACKGROUND_JOB_STATE` / `AGENT_BACKGROUND_JOB_STATE_CONTEXT` | constant | The job states as status badges (`RUNNING` … `LOST`) / their translation context `agent-background-job-state`. |
| `AGENT_BACKGROUND_JOB_REPORT_KIND_LABELS` / `AGENT_BACKGROUND_JOB_REPORT_CONTEXT` | constant | How a job's end reached the conversation (`AgentBackgroundJob::REPORT_KINDS`: notification, tool result, same step, a stop, deletion) in words / their translation context `agent-background-job-report`. |
| `AgentConversationDetailScreen` | component | One agent conversation for an admin: its facts in the header, a Debug switch for a reader who may, and eight tabs kept in the URL ("Background jobs": the jobs of the conversation's tree, newest first, with state, delivery, live status, deadline, checks, how the end was reported and the outcome; empty at the trace level RESULT) (since 0.15.2 "Worked records": the records the conversation's writing calls changed or held; prop `describeSubjectKind` labels a record's kind).  - **Conversation**: turn by turn — the message that started the turn, its steps in the chosen view mode with … |
| `AgentConversationDetailTab` | type | One tab of the conversation detail (one of `AGENT_CONVERSATION_DETAIL_TABS`). |
| `AGENT_CONVERSATION_COLUMN_IDS` | constant | The columns a reader may switch off in the column chooser (the conversation column always shows). |
| `AGENT_CONVERSATIONS_MAX_PAGE_SIZE` | constant | The most conversations one page shows (the route's cap). |
| `AgentConversationsScreen` | component | The conversations of the agent as an analysis list: the figures of the period with their change against the period before, the segments (all, running, awaiting owner, with problems, scheduled runs, sub-agents), a search, filters (period … |
| `AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS` | constant | Every switch on except the signals and decisions (they are many and quiet: the reader turns them on when needed). |
| `AGENT_INSPECT_DEBUG_SWITCH_NAMES` | constant | The switches, in the order of the bar. |
| `AgentInspectDebugSwitchName` | type | The name of one debug switch of the detail (one of `AGENT_INSPECT_DEBUG_SWITCH_NAMES`). |
| `AgentInspectDebugSwitches` | type | Which switch is on. |
| `applyAgentInspectDebugSwitches` | function | The steps of a turn as the switches show them: the kinds of a switch that is off are left out, and the facts of a switch that is off are taken off the steps that stay (arguments and results, tokens and costs, durations, the loaded skills). |
| `readAgentInspectDebugSwitches` | function | The switches a stored text names (`writeAgentInspectDebugSwitches`); an unknown or broken part is ignored. |
| `writeAgentInspectDebugSwitches` | function | The switches as a stored text keeps them: the names of the switches that differ from the defaults, each with `+` (on) or `-` (off), comma-separated (`-times,+signalsAndDecisions`); `""` = the defaults. |
| `AGENT_CONVERSATION_LIST_DEFAULT_PERIOD` | constant | The period of a list whose URL names none: the one the metrics default to. |
| `AGENT_CONVERSATION_LIST_KEYS` | constant | The filters of the conversations list as the URL holds them: one search parameter per key, each a string (`""` = unset), lists comma-separated. |
| `AGENT_CONVERSATION_LIST_PERIODS` | constant | The periods the list offers; `custom` shows the two day fields, `all` has no bounds. |
| `AGENT_CONVERSATION_LIST_UNCOUNTED_KEYS` | constant | The keys that are no filter of the toolbar's count: the search has its own clear button, the segment and the page are places, the order is no filter. |
| `AgentConversationListArgOptions` | type | What `buildAgentConversationListArg()` needs besides the URL values: the viewer's day and the page size. |
| `AgentConversationListKey` | type | One URL key of the conversations list (one of `AGENT_CONVERSATION_LIST_KEYS`). |
| `AgentConversationListPeriod` | type | A period of the conversations list (one of `AGENT_CONVERSATION_LIST_PERIODS`). |
| `AgentConversationListValues` | type | The URL values of the conversations list, by key. |
| `buildAgentConversationListArg` | function | The request of the list for the URL's values. |
| `buildAgentConversationListSearch` | function | The query string of a link to the list with these values (`?segment=RUNNING&q=…`), `""` without any. |
| `buildAgentConversationListValues` | function | The URL values that stand for a request (the reverse of `buildAgentConversationListArg` for a custom period): what a link to a filtered list carries. |
| `buildAgentConversationMetricsArg` | function | The request of the metrics and the segment counts: the list's filters without its page and its order (neither changes a figure). |
| `readAgentConversationListCost` | function | A cost threshold as typed (`0.10`, `0,10`); undefined for no or an unreadable value. |
| `readAgentConversationListIds` | function | The ids of a comma-separated key; anything that is no positive whole number is dropped. |
| `readAgentConversationListPage` | function | The page the values name, from 1. |
| `readAgentConversationListPeriod` | function | The period the values name: the URL's, else the default; a custom period needs at least one valid day. |
| `readAgentConversationListSegment` | function | The segment the values name; an unknown one reads as all. |
| `readAgentConversationListValues` | function | The values of a comma-separated key, trimmed, without empty ones and repeats. |
| `resolveAgentConversationListPeriod` | function | The first and the last day (inclusive) of the values' period on `today`; an open bound is left out. |
| `shiftAgentInspectDay` | function | `day` moved by `days` calendar days (`YYYY-MM-DD`, no clock involved). |
| `buildDelegationSwimlanes` | function | The swimlanes of a conversation's sub-agents; null when no run and no window has a readable start. |
| `BuildDelegationSwimlanesInput` | type | The input of `buildDelegationSwimlanes()`: the sub-agents, their waiting windows and the moment open runs end at. |
| `buildSwimlaneTicks` | function | The marks of an axis of `durationMs`: at round distances, at most `maximumTicks` of them, the start included. |
| `DelegationSwimlane` | type | One lane of the delegation view: a sub-agent and its run bars. |
| `DelegationSwimlaneBar` | type | One run of a sub-agent on the lane: run number, stored status, start, end and its place on the axis. |
| `DelegationSwimlanes` | type | The delegation view: the axis (start, end, ticks), the parent's waiting windows and the lanes. |
| `DelegationSwimlaneTick` | type | A tick of the delegation axis: offset in milliseconds and its left position. |
| `DelegationSwimlaneWindow` | type | A window in which the parent waited for its sub-agents (open while it still waits). |
| `DelegationTotals` | type | The totals of a conversation's sub-agents. |
| `summarizeDelegation` | function | What the sub-agents cost together. |
| `SWIMLANE_MINIMUM_BAR_PERCENT` | constant | The smallest width of a bar, so a run of a few milliseconds stays visible and clickable. |
| `AGENT_LIVE_RUN_STATES` | constant | The run states in which a turn is live. |
| `AGENT_ORIGIN_CONTEXT` | constant | The translation context of the origins. |
| `AGENT_ORIGIN_LABELS` | constant | The origins the package knows, in words; an application's own initiator type is shown as it is stored. |
| `AGENT_RUN_HEARTBEAT_FRESH_MS` | constant | A heartbeat older than this is no sign of life (the worker writes one every few seconds while a turn runs). |
| `AGENT_CONVERSATION_RUN_STATE` | constant | The run states of a conversation as status badges. |
| `AGENT_CONVERSATION_RUN_STATE_CONTEXT` | constant | The translation context of the run states. |
| `agentInspectLabelsById` | function | The labels of a response by id. |
| `agentInspectMetricChange` | function | The change of a metric against the period before; null when either figure is missing. |
| `agentInspectMetricRelativeChange` | function | The change of a metric as a fraction of the figure before (`0.18` = +18 %); null without a figure before or a zero one. |
| `agentOriginOf` | function | The origin of a conversation: a sub-agent's, its initiator type, else the owner's chat. |
| `AgentRunStateValue` | type | A run state the screens know (a key of `AGENT_CONVERSATION_RUN_STATE`). |
| `formatAgentInspectCost` | function | The default cost format: US dollars with three decimals below one dollar. |
| `formatAgentInspectCount` | function | A count in short form (`812`, `1.2K`, `2.1M`). |
| `formatAgentInspectSeconds` | function | A duration in seconds in short form (`11 s`, `2:05 min`). |
| `isAgentRunLive` | function | Whether a conversation shows the live mark: a live run state whose heartbeat is fresh, or no heartbeat to judge by. |
| `isKnownAgentRunState` | function | Whether a run state is one the badge map knows. |
| `AgentTraceFrame` | component | The element around trace blocks of the chat side that are drawn outside the chat window. |
| `AgentTraceFrameAttributes` | type | The attributes a host puts on the element around the chat's trace blocks (the scope of its theme mapping). |
| `LiveDot` | component | A small pulsing dot: a turn runs right now. |
| `AgentInspectActions` | type | What the admin may do to the open conversation; each function asks before it acts. |
| `AgentInspectFilePreviewOptions` | type | What the detail hands the host's file preview beside the change. |
| `AgentInspectFileSelection` | type | The file and the change of the sandbox and files tabs a link names (`?file=…&change=…`). |
| `AgentInspectSubjectFilter` | type | The record whose steps the conversation tab shows (URL key `subject` = `<class>#<id>`, set by "Show steps" of the worked records tab). |
| `readSubjectFilter` | function | The `subject` URL value as an `AgentInspectSubjectFilter`; null when absent or malformed. |
| `writeSubjectFilter` | function | An `AgentInspectSubjectFilter` as the `subject` URL value. |
| `subjectKindLabelOf` | function | The label of a record's kind: the host's `describeSubjectKind`, else the short class name. |
| `AgentInspectRenderFilePreview` | type | The host's preview of a changed file as it is stored (the rendered document, the picture, the highlighted code); null for a change without a stored version (a temporary file, a deleted file): the detail then shows `options.fallback` itself … |
| `buildTouchedFilesNodes` | function | The files of one mount as a tree of folders. |
| `buildTouchedFilesTree` | function | The touched files by mount, as trees; a mount without files is left out. |
| `findTouchedFile` | function | The file of a key (`touchedFileKeyOf`) with its mount; null when the tree holds none. |
| `flattenTouchedFilesNodes` | function | The nodes of a mount as rows in display order, each with its depth; the folders named in `closedPaths` stay shut. |
| `touchedFileKeyOf` | function | The key of a file in the whole tree: its mount and its path. |
| `TouchedFilesDirectoryNode` | type | A folder node of the touched-files tree (a chain of folders with nothing else in them is one node). |
| `TouchedFilesFileNode` | type | A file node of the touched-files tree. |
| `TouchedFilesMountGroup` | type | The touched files of one mount (own drive, mounted space): counts, added and removed lines, its nodes. |
| `TouchedFilesNode` | type | A node of the touched-files tree: folder or file. |
| `TouchedFilesRow` | type | A node of the touched-files tree as a display row, with its depth. |
| `touchedMountKeyOf` | function | The key of a mount: its kind, its name and its drive space. |
| `AGENT_INSPECT_TURN_PAGE_SIZE` | constant | Turns loaded per window (the newest ones first, then each "load earlier turns"). |
| `AgentInspectModelCallReference` | type | A model call of the conversation, as a picker names it. |
| `AgentInspectTurnWindow` | type | A window of turns of the trace read. |
| `collectAgentInspectModelCalls` | function | The model calls of the loaded turns, oldest first. |
| `mergeAgentInspectTraces` | function | The trace a screen shows: the page of the newest turns with the pages of older turns before it and the follow-up read of a running conversation over it.  - `hasOlderTurns` is the fact of the page that reaches furthest back (the server says … |
| `mergeAgentInspectTurns` | function | The turns of two reads as one list, oldest first: a turn of `incoming` replaces the loaded turn of the same number (a polled running turn carries more steps than the one loaded before), every other turn stays. |
| `newestAgentInspectModelCallMessageId` | function | The message whose model call is the newest of the loaded turns; null without one. |
| `previousAgentInspectTurnWindow` | function | The page before the first loaded turn: null when the trace says nothing is older (`hasOlderTurns`), else the `pageSize` turns that end right before `firstTurnNumber` (turn numbers are positions among all turns, from 1). |
| `buildTurnTimeline` | function | The timeline of a turn: one segment per step that has a start and a duration, placed between the turn's start and its end (the later of its recorded duration and the end of its last step). |
| `TurnTimeline` | type | Where the time of a turn went: its duration and segments. |
| `TurnTimelineSegment` | type | One step on the turn's time axis: the step id it opens, kind, label, duration and position. |
| `TurnTimelineSegmentKind` | type | The kind of a timeline segment: modelCall, toolCall, subAgent or failed. |
| `AGENT_DECISION_ENGINE_LABELS` | constant | What decided, in words; another engine shows the server's label, else its name. |
| `AGENT_DECISION_STATUS_LABELS` | constant | How a side decision ended, in words (the keys are the server's statuses in lowercase). |
| `AgentDecisionWords` | type | A decision step in words: the site, what decided and the outcome. |
| `agentDecisionLine` | function | One line for the row of a side decision: `Skill preload · decision model · applied: preloaded Agent.Sandbox.Shell`. |
| `describeAgentDecision` | function | The words of a side decision: where it was taken (the stable words of a known site, `translateLabel`; else the server's label, else the id in words), what decided, how it ended and what came out. |
| `withInspectStepLine` | function | The step with the line of its row: a side decision by its words (site, what decided, end, result — more than the server's own short line), a signal without a line by its name in words (`describeTraceSignal`: its tag, else its source) and … |
| `wordsOfIdentifier` | function | An id in camel case as words (`skillPreload` → `Skill preload`); anything else stays as it is. |

<a id="connections"></a>

## Connections

The accounts the agent works with (one block for a page and for a dialog column). The api, wire types, values and OAuth
helpers below are also exported without the screens by `@mgamadeus/ddd-agents/admin/connections-api`, the request
builders, wire types, values and OAuth helpers without any package by `@mgamadeus/ddd-agents/connections/pure`
([admin-views](admin-views.md)).

Since 2.0.0 the screens are the list page (`AgentConnectionsScreen`) and one page per account
(`AgentConnectionAccountScreen`); the panel with its drawers and dialogs (levels, drives, sharing, cell editor,
explainer, comparison, presets, approver) is removed. The query links of the older page (`?levels=`,
`?connection=&driveRoot=`, `?connection=&reconnect=1`, `?profile=`, `?compare=`, `?slack=`) and their builders and
readers below stay exported: they are older links a host forwards with `agentConnectionsRedirectOf()`.

| Export | Kind | What |
|---|---|---|
| `AGENT_CONNECTIONS_TAG` | constant | The cache tag type of the connection operations (ids `LIST`, `DETAIL`, `DRIVES`, `APPROVALS`). |
| `AgentConnectionsApi` | type | The hooks `createAgentConnectionsApi` returns: every route of `AdminAgentConnectionsTrait` a browser calls with the session, and the drive routes of `AdminAgentConnectionDrivesTrait` (a host that does not mount that trait answers 404 … |
| `agentConnectionsEndpointDefinitions` | function | The operations as injected. |
| `buildAgentConnectionsRequests` | function | The request of every operation, on `apiPrefix`. |
| `createAgentConnectionsApi` | function | Injects the connection operations into the host's RTK Query api and returns their hooks. |
| `createStaticAgentConnectionsApi` | function | An `AgentConnectionsApi` answering fixed payloads, without a store or a request (previews, tests, reviews). |
| `StaticAgentConnectionsData` | type | Fixed answers of a `createStaticAgentConnectionsApi`; a query without one stays loading, a write without one answers empty. |
| `AgentConnectionAccountLink` | type | A link of a connection to an account at the provider (external user id and name, how it was verified). |
| `AgentConnectionAction` | type | A recorded action of a connection: capability, operation and its outcome. |
| `AgentConnectionAddress` | type | An address of a connection (external address and display name). |
| `AgentConnectionApprovalOption` | type | One answer a person may give to an approval request (`AgentConnectionApprovalOption`). |
| `AgentConnectionApprovalRequest` | type | An approval request of a connection step waiting for the owner: connection, account, conversation and the options. |
| `AgentConnectionApprovalsResponse` | type | The answer of the approvals route: the open approval requests of the connections. |
| `AgentConnectionCapability` | type | A capability of a connection (`AgentConnectionPermission::CAPABILITY_*`). |
| `AgentConnectionCapabilityLevel` | type | One capability with a level (`AgentConnectionLevelRequest`). |
| `AgentConnectionDetailResponse` | type | `GET /connections/{connectionId}` and the answer of every write on one connection; `grantedLevels` per capability what the provider's grant covers, `allowedLevels` (a wire set, read with `wireElementsOf`) per capability the highest level the application allows (`capabilityLevelCeilings`): the screens offer no level above it. |
| `AgentConnectionDriveItem` | type | One item of a connected drive (`AgentConnectionDriveItem`). |
| `AgentConnectionDriveItemsPage` | type | A page of drive items; `nextPageToken` continues it. |
| `AgentConnectionDriveItemsSection` | type | What the top of a drive lists for the picker (`section` of `driveItems`): the account's own drive, the shared drives it is a member of (one item per drive), or the folders others shared with it. |
| `AgentConnectionDriveLabel` | type | The host's label of an agent space or an account named in a drive answer (`AgentInspectLabel`). |
| `AgentConnectionDriveReleaseRole` | type | The roles a release to the agent may grant (`AgentConnectionDriveReleasesService::RELEASE_ROLES`). |
| `AgentConnectionDriveRoot` | type | One root of a drive connection (`AgentConnectionDriveRoot`): a folder, shared drive or file the agent may use. |
| `AgentConnectionDriveRootKind` | type | What a root is at the provider (`AgentConnectionDriveRoot::KIND_*`), or a rule; `UNKNOWN` for a row stored before the kind was kept. |
| `AgentConnectionDriveRootSection` | type | The part of the drive a root lies in (`AgentConnectionDriveRoot::SECTION_*`: MY_DRIVE, SHARED_DRIVE, SHARED_WITH_ME), the root's `section`; with `path` and `lastCheckedAt` since 0.25.0. |
| `AgentConnectionDriveRootRuleKind` | type | A root that is a rule, not one item (no `itemId`): `ALL_SHARED_DRIVES` = every shared drive the account sees, new ones automatically; `WHOLE_ACCOUNT` = the account's own drive and every shared drive, only while the connection is visible to its owner alone; `MY_DRIVE` = the account's whole own drive, new folders automatically, only while the connection is visible to its owner alone unless the application allows it for a share. |
| `AgentConnectionDriveRootRuleResolution` | type | What an active rule root stands for now (`AgentConnectionDriveRootRuleResolution`). |
| `AgentConnectionDriveRootRelease` | type | One release of a root to one agent space (`AgentConnectionDriveRootRelease`); `revokedAt` empty = active. |
| `AgentConnectionDriveRootsResponse` | type | The answer of every drive route: the roots (the ended ones too unless `includeRevoked` was false), their releases to agent spaces, the spaces the viewer may release to, the connection is shared with (`connectionAgentSpaceIds`) and that use only their released roots (`driveRootsOnlyAgentSpaceIds`), the host's labels, the items of a … |
| `AgentConnectionDriveRootStatus` | type | `AgentConnectionDriveRoot::STATUS_*`. |
| `AgentConnectionDriveRootWay` | type | How a root came to a drive connection (`AgentConnectionDriveRoot::WAY_*`). |
| `AgentConnectionDrivePlaceFilesLevel` | type | The FILES level of one place of a connected drive (`READ`, `WRITE_WITH_APPROVAL`, `SEND_BY_RULE`); a root's `filesLevel`, null = as the connection. |
| `AgentConnectionLevel` | type | A level of one capability (`AgentConnectionPermission::LEVEL_*`), lowest first. |
| `AgentConnectionCapabilityLevelEntry` | type | One entry of the summary's `capabilityLevels` (since 0.25.0): capability, the level usable here and its `ceiling`. |
| `AgentConnectionCapabilityCeiling` | type | One ceiling of a release; `isMainInAgentSpace` marks the space's main connection of the capability (since 0.25.0). |
| `AgentConnectionMainMark` | type | One agent space and capability in which a connection is the main one (the summary's `mainInAgentSpaces`, since 0.25.0). |
| `AgentConnectionLevelRequest` | type | A capability and level as the wire carries them (`AgentConnectionLevelRequest`): plain strings. |
| `AgentConnectionLevelShortfall` | type | A level asked for at an OAuth consent that the provider did not grant in full (`AgentConnectionLevelShortfall`): capability, requested level, granted level (`OFF` = not even reading). |
| `AgentConnectionOAuthStartResponse` | type | The answer of the OAuth start: the connection id, the consent URL the browser opens and the redirect URI to register at the provider. |
| `AgentConnectionPermission` | type | The level of one capability of a connection. |
| `AgentConnectionRelease` | type | A release of a connection to a target (an agent space, or every space of an account). |
| `AgentConnectionReleaseTargetType` | type | The target kind of a release: `AGENT_SPACE` (one space) or `ACCOUNT_SPACES` (every space the granting account may share the connection with, those created later included); an unknown value is kept. |
| `AgentConnectionScopeBoundary` | type | One boundary line of a connection or release (`AgentConnectionScopeBoundary`). |
| `AgentConnectionsResponse` | type | `GET /connections`. |
| `AgentConnectionStatus` | type | The state of a connection (`AgentConnection::STATUS_*`); `GRANT_REVOKED` (since 0.25.0): the provider refused to renew the grant, the owner connects again like for `EXPIRED`. |
| `AgentConnectionSummary` | type | One connection as the screens see it (`AgentConnectionSummaryDto`); `lowerLevelNote` says why a level is lower in the asking context than set, null when none is. |
| `AgentConnectionVisibility` | type | Who sees a connection (`AgentConnectionsService::VISIBILITY_*`). |
| `AGENT_CONNECTION_CAPABILITIES` | constant | The capabilities of a connection: MAIL, CALENDAR, CONTACTS, FILES, CHAT, MESSAGING. |
| `AGENT_CONNECTION_CAPABILITY_CONTEXT` | constant | Translation context of the capability names. |
| `AGENT_CONNECTION_CAPABILITY_LABEL` | constant | The capability's name (English key, translated with its context). |
| `AGENT_CONNECTION_LEVEL_CONTEXT` | constant | Translation context of the level names. |
| `AGENT_CONNECTION_LEVEL_HELP` | constant | What a level allows, one line under the level choice (English key, `%agentName%` = the agent's name). |
| `AGENT_CONNECTION_LEVEL_HELP_CONTEXT` | constant | Translation context of the level explanations; they name the agent as `%agentName%`. |
| `AGENT_CONNECTION_LEVEL_LABEL` | constant | What the agent may do with one capability, as a short name (English key, translated with its context). |
| `AGENT_CONNECTION_LEVELS` | constant | The levels by power, exactly `AgentConnectionPermission::LEVELS` (each one includes everything below it). |
| `AGENT_CONNECTION_STATUS` | constant | The status of a connection (`AgentConnection::STATUS_*`; GRANT_REVOKED "Access revoked" since 0.25.0); an unknown value shows as a neutral badge. |
| `AGENT_CONNECTION_STATUS_GROUP_LABEL` | constant | The label of each status group (Connected, Needs you, Paused, Disconnected). |
| `AGENT_CONNECTION_STATUS_GROUPS` | constant | The status groups of the connections list: connected, attention, paused, disconnected. |
| `AGENT_CONNECTION_RECONNECT_STATUSES` | constant | The states whose owner must connect again: EXPIRED and GRANT_REVOKED (`AgentConnection::RECONNECT_NEEDED_STATUSES`). |
| `AgentConnectionsFilter` | type | The filter of the connections list: scope, status group and search text. |
| `AgentConnectionsScope` | type | Which connections a panel lists: all the account sees, or only the ones it may change. |
| `AgentConnectionStatusGroup` | type | The quick filters of the list: connected, needs the viewer, paused, disconnected. |
| `AgentConnectionsViewer` | type | Who looks at the connections: the signed-in account and whether it holds the system right. |
| `agentConnectionLevelRank` | function | The position of a level in the order by power; -1 for an unknown one. |
| `agentConnectionLevelsWithCeilingsOf` | function | The levels of a connection with their caps: from `capabilityLevels`, else from the `levels` text of an older server (each capped at its own level). |
| `AgentConnectionLevelWithCeiling` | type | One capability with the level usable here and its cap, as `agentConnectionLevelsWithCeilingsOf` answers it. |
| `agentConnectionMainCapabilitiesIn` | function | The capabilities for which a connection is the main one in an agent space (`mainInAgentSpaces`). |
| `agentConnectionLevelToneClass` | function | The level's text colour on a chip: read plain, "with approval" in the warning tone, "on its own" in the brand tone. |
| `agentConnectionNameOf` | function | The connection's shown name: its own, else the provider's. |
| `agentConnectionPortOf` | function | A port of a mail server from a form field: 1 to 5 digits, else `undefined`. |
| `agentConnectionProviderName` | function | The provider's name; provider names are brands and stay untranslated. |
| `agentConnectionsOfScope` | function | The connections of a scope (before status and search): the base of the quick filter counts. |
| `agentConnectionStatusGroupOf` | function | The status group of a stored connection status. |
| `agentConnectionVisibilityOf` | function | The visibility of a connection as the dialogs start with it: `OWNER_ONLY` for anything unknown. |
| `canManageAgentConnection` | function | Whether the viewer may change a connection, as the server decides it (`requireManageableConnection`): the owner of an account's own connection, a holder of the system right for a connection of the agent. |
| `countAgentConnectionsByStatusGroup` | function | How many connections each status group holds. |
| `filterAgentConnections` | function | The connections a filter keeps (client side: an account has a handful of connections). |
| `GOOGLE_CONNECT_CAPABILITIES` | constant | The capabilities a Google connect can ask for, in the order of the consent screen. |
| `hasAgentConnectionDriveAccess` | function | Whether a connection lists the capability FILES at a level above OFF: it can carry drive roots. |
| `hasAgentConnectionMailAccess` | function | Whether a connection lists the capability MAIL at a level above OFF: its menu offers the section "Signature" (since 0.43.0). |
| `isAgentConnectionCapability` | function | Whether a string is a connection capability. |
| `isAgentConnectionConsentRequiredMessage` | function | The server refused a level whose scopes the provider has not granted (409, `consent_required: CAP at LEVEL`). |
| `isAgentConnectionLevel` | function | Whether a string is a connection level. |
| `isAgentConnectionStatusGroup` | function | Whether a string is a status group. |
| `isAgentConnectionVisibility` | function | Whether a value is a connection visibility (OWNER_ONLY or AGENT_SPACE). |
| `needsAgentConnectionReconnect` | function | Whether the owner must connect the connection again before the agent can use it (EXPIRED, GRANT_REVOKED): the screens offer the reconnect. |
| `parseAgentConnectionLevels` | function | The levels of a connection from the summary's `levels` text (`"MAIL=DRAFT (draft); CALENDAR=READ (read, free/busy)"`); a part with a capability or level this web does not know is left out. |
| `AGENT_CONNECT_LEVEL_SHORTFALLS_PARAMETER` | constant | The return parameter with the levels the provider did not grant in full (`<capability>:<requested>:<granted>,…`). |
| `AGENT_CONNECT_RETURN_PARAMETERS` | constant | What the callback appends to the return route (`connected`, `connectError`, `levelShortfalls`); removed once read. |
| `AGENT_CONNECTION_DRIVE_LINK_PARAMETERS` | constant | The search parameters of the deep link into the drive roots of one connection. |
| `AGENT_CONNECTION_LEVELS_LINK_PARAMETERS` | constant | The search parameters of the deep link into the levels drawer of one connection. |
| `AGENT_CONNECTION_RECONNECT_LINK_PARAMETERS` | constant | The search parameters of the deep link that renews a connection: `connection=<id>&reconnect=1`. |
| `AGENT_CONNECTIONS_PAGE_SURFACE` | constant | The surface of a panel that names none: the page of the connections, where the provider's return lands. |
| `AgentConnectionDriveSelection` | type | The connection whose drive roots are open, and the root to scroll to and mark. |
| `AgentConnectionLevelsRequest` | type | A request to open the levels drawer of a connection, with a suggested capability and level. |
| `AgentConnectionReconnectRequest` | type | A request to reconnect one connection (the deep link `connection=<id>&reconnect=1`). |
| `AgentConnectionsOAuthAdapter` | type | How a panel leaves for a provider and finds its way back: the host's storage, address and navigation. |
| `AgentConnectReturn` | type | What the OAuth callback sent the browser back with. |
| `AgentConnectReturnParameters` | type | The parameters the OAuth return adds to the address: connected and connectError, and the raw `levelShortfalls` when present. |
| `agentConnectionDriveRootDomId` | function | The DOM id of a root's row in the drive roots of a connection (the target of the deep link). |
| `buildAgentConnectionDriveSearch` | function | The query string (without `?`) of a drive selection: `connection=<id>[&driveRoot=<id>]`. |
| `buildAgentConnectionLevelsSearch` | function | The query string (without `?`) of a levels request: `levels=<id>&capability=…&level=…`. |
| `buildAgentConnectionReconnectSearch` | function | The query string (without `?`) of a reconnect request: `connection=<id>&reconnect=1`. |
| `isAgentConnectCancelledReason` | function | Whether the provider's reason says the person cancelled the consent. |
| `parseAgentConnectLevelShortfalls` | function | The levels of a consent the provider did not grant in full, from the `levelShortfalls` return parameter; unknown entries are left out, `[]` for none. The host screen names them in its own words. |
| `parsePendingAgentConnect` | function | The stored pending connect; `null` for nothing stored or a value that cannot be read. |
| `PendingAgentConnect` | type | What a started OAuth connect remembers for the way back. |
| `pendingAgentConnectSurfaceOf` | function | The surface a stored pending connect was started on; the page for none (a return without a stored start). |
| `readAgentConnectionDriveSelection` | function | The drive selection of an address, `null` without a valid `connection` id. |
| `readAgentConnectionLevelsRequest` | function | The levels request of an address, `null` without a valid `levels` id; an unknown capability or level drops the preset. |
| `readAgentConnectionReconnectRequest` | function | The reconnect request of an address, `null` unless `reconnect=1` names a valid `connection` id. |
| `readAgentConnectReturnParameters` | function | The return parameters of an address, `null` when it carries none. |
| `resolveAgentConnectReturn` | function | Tells the outcomes apart from the return parameters and the pending connect: an error of an extension, an error of a connect, a renewed connection ("Reconnect"), an extension, a consent merged into another row than the started one, a new … |
| `serializePendingAgentConnect` | function | Writes a pending connect (kept across the OAuth round trip) as JSON. |
| `AGENT_CONNECTION_DRIVE_ITEMS_SECTION_LABEL` | constant | The name of each top as the provider's own screens call it. |
| `AGENT_CONNECTION_DRIVE_ITEMS_SECTIONS` | constant | The tops of a drive the picker lists, in the order of its switch (`section` of `driveItems`). |
| `AGENT_CONNECTION_DRIVE_RELEASE_ROLES` | constant | The roles a release to the agent may grant, weakest first (`AgentConnectionDriveReleasesService::RELEASE_ROLES`). |
| `AGENT_CONNECTION_DRIVE_ROLE_LABEL` | constant | The provider's role as people know it from its share dialog. |
| `AGENT_CONNECTION_DRIVE_ROOT_GROUP_LABEL` | constant | The heading of each group of roots. |
| `AGENT_CONNECTION_DRIVE_ROOT_KIND_LABEL` | constant | What a root is at the provider (`AgentConnectionDriveRoot::KIND_*`); a root of unknown kind has no label. |
| `AGENT_CONNECTION_DRIVE_ROOT_SECTION_LABEL` | constant | The name of a root's `section` (My Drive, Shared drive, Shared with me); the drawer shows it when the provider named no path. |
| `AGENT_CONNECTION_DRIVE_ROOT_STATUS` | constant | The status of a root (`AgentConnectionDriveRoot::STATUS_*`). |
| `AGENT_CONNECTION_DRIVE_ROOT_WAY_LABEL` | constant | How a root came (`AgentConnectionDriveRoot::WAY_*`), as a short phrase; `%agentName%` = the agent's name. |
| `AGENT_CONNECTION_DRIVE_SEARCH_MAX_LENGTH` | constant | The longest search text the drive item search sends (200). |
| `AGENT_CONNECTION_DRIVE_SEARCH_MIN_LENGTH` | constant | The shortest and longest name search the drive search route takes (the `query` of the drive items search). |
| `AgentConnectionDriveRootActions` | type | What the viewer may do with one root, as the server decides it; the screens only hide what it would refuse. |
| `AgentConnectionDriveRootGroup` | type | The roots of a connection of one kind (rules first, then shared drives and folders). |
| `AgentConnectionDriveRootGroupKind` | type | The groups the roots of a connection are listed in: the rules (no item) first. |
| `AgentConnectionDriveRootSpaceState` | type | Which agent spaces use an active root: `connection` = it follows the connection's sharing (every space the connection is shared with), `spaces` = only the spaces of its active releases, `none` = restricted with no space (only the owner's … |
| `activeAgentConnectionDriveRootReleasesOf` | function | The active releases of one root to agent spaces, oldest first (the releases taken back are the audit). |
| `agentConnectionDriveItemKindOf` | function | The kind a drive item would have as a root: a shared drive's own item carries its drive id, a folder opens, anything else is a file. |
| `agentConnectionDriveItemsSectionsOf` | function | The tops the picker offers: "Shared drives" only when the host's backend lists them. |
| `agentConnectionDriveLabelOf` | function | The host's label of an agent space or account by id; `null` when the host supplied none (the screen then names the id). |
| `agentConnectionDriveReleaseTargetsOf` | function | The agent's own drive identities an item of `source` can be released to: connected system connections of the same provider with an address and drive access, never `source` itself. |
| `agentConnectionDriveRootActionsOf` | function | What the viewer may do with a drive root: from the connection's ownership and the viewer. |
| `agentConnectionDriveRootAttachWayOf` | function | The way an ended root is attached again (`POST driveRoots`): the way it came, a picked root by default. |
| `agentConnectionDriveRootGroupsOf` | value | The roots of a connection by what they are at the provider: the rules first (all shared drives, the whole account, My Drive), then the shared drives, the folders (a root whose kind nobody stored counts as one), then the single files; a group without roots is left out. |
| `agentConnectionDriveRootIdOf` | function | The numeric id of a root row, `null` for a row without one. |
| `agentConnectionDriveRootReleaseIdOf` | function | The numeric id of a release row, `null` for a row without one. |
| `agentConnectionDriveRootSpaceStateOf` | function | Whether a drive root is open to every agent space or restricted, with its releases. |
| `agentConnectionDriveSearchQueryOf` | function | The query a typed search text sends: trimmed and cut to the route's length, `null` while it is too short to search. |
| `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVELS` | constant | The levels a place may take, read only first; "as the connection" is no level. |
| `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT` | constant | The value of the level control that stands for "as the connection" (the request sends null). |
| `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_LABEL` | constant | The names of the place levels and of "as the connection" in the control (text keys, context `agent-connection-drive`). |
| `agentConnectionDrivePlaceFilesLevelsUnder` | function | The place levels the server accepts under the connection's FILES level (`connectionFilesLevel`): never above it. |
| `agentConnectionDrivePlaceFilesLevelChoiceOf` | function | The value of the level control for one root: its level, or the inherit choice. |
| `canSetAgentConnectionDrivePlaceFilesLevel` | function | `POST /driveRoots/{id}/filesLevel` is offered: an active root of a connection the viewer manages, once the answer says `placeFilesLevelsAvailable`. |
| `isAgentConnectionDrivePlaceFilesLevel` | function | Whether a string is a place level. |
| `attachableAgentConnectionDriveItemsOf` | value | The rows of a picker listing: the folders and shared drives of a page, in its order; the files are left out. |
| `canReleaseAgentConnectionDriveItemToAgent` | function | Whether "release to the agent" is offered for an item. |
| `canRevokeAgentConnectionDriveRootRelease` | function | `POST /driveRootReleases/{id}/revoke`: the person who released the root to the space, or the system right. |
| `canShareAgentConnectionDriveItem` | function | Whether the provider lets the listing account share the item (a release to the agent needs it). |
| `findAgentConnectionDriveRootOfItem` | function | The root an item already is on the connection (ACTIVE or UNASSIGNED; never an ended one), else `null`. |
| `isAgentConnectionDriveFolder` | function | Whether an item of a drive listing can be opened (a folder; a shared drive is listed as one). |
| `isAgentConnectionDriveItemAttachable` | function | Whether the picker offers an item as a root: a folder or a shared drive. |
| `isAgentConnectionDriveReleaseRole` | function | Whether a string is a release role of a drive root. |
| `isAgentConnectionDriveRootEnded` | function | Whether a root ended: revoked by a person or lost at the provider. |
| `releasableAgentSpaceIdsOfDriveRoot` | function | The spaces a root can still be released to: the viewer's releasable ones it is not released to yet. |
| `AgentConnectionsTexts` | type | The texts of the connection screens a host words itself, already translated: the agent's name in the sentences, and what "shared" means here (who works in the space a connection is shared with). |
| `resolveAgentConnectionsTexts` | function | The resolved texts: the host's, else the package's generic ones. |
| `AgentConnectionLogo` | type | A mark component: a provider's or a product's. |
| `AgentConnectionLogos` | type | The marks by provider name (`GOOGLE`, `SLACK`, …): `providers` the provider's own mark, `capabilities` the product mark of a capability on that provider (Gmail for MAIL on Google). |
| `DEFAULT_AGENT_CONNECTION_LOGOS` | constant | The marks the package ships: Google and Slack, and Google's products per capability. |
| `GmailLogo` | component | Gmail (the 2020 "M"). |
| `GoogleCalendarLogo` | component | Google Calendar (the 2020 tile with "31"). |
| `GoogleContactsLogo` | component | Google Contacts (the blue person). |
| `GoogleDriveLogo` | component | Google Drive (the triangle). |
| `GoogleLogo` | component | The Google "G" (multicolour). |
| `mergeAgentConnectionLogos` | function | The package's marks with a host's on top (a host entry replaces the package's of the same provider or capability). |
| `SlackLogo` | component | The Slack mark (four colours). |
| `AGENT_CONNECT_PROVIDERS` | constant | The providers the add-connection menu offers: GOOGLE, IMAP, SLACK. |
| `AgentConnectProvider` | type | The providers the add menu can offer: an OAuth account (Google), a mailbox (IMAP/SMTP), the agent's Slack bot. |
| `AgentConnectionsScreen` | component | The list page of the connections (since 2.0.0): tabs "Accounts" (tiles or a table, the notices of accounts from before and of today's refusals), "Standard accounts" (only while two connected accounts offer one capability above OFF; one account per capability leaves no tab; a capability with exactly one account shows it as "only account", the footnote names an account that may not once per reason) and "History"; a tile opens the account's page (`hrefs.account`); "Connect account" connects Google, another mailbox or the agent's Slack bot, and a new account opens its page. |
| `AgentConnectionAccountScreen` | component | One account's page (since 2.0.0): header with the provider's mark, the name (renamed in place), the address and the state; the tabs the account has (`rights`, Slack `channels` and `people`, files `folders`, mail `signature`, `history`), each an address of its own; a team row says "only account" where the account is the only one that can do a capability there. The host routes `<base>/<connectionId>/<tab>` and names it in its breadcrumb (`onLabelChange`). |
| `AgentConnectionAccountLabel` | type | What a host's breadcrumb names: the account and the open tab. |
| `AgentConnectionsHostProps` | type | What the list and the account page get from the host alike (the api, the hrefs, navigation). |
| `AgentConnectionsHrefs` | type | Builds the address of an account page or of a list tab; a host passes its own (route without base path), the package builds every link with it. |
| `buildAgentConnectionsHrefs` | function | The default hrefs below a base path, the shape of the package's own links (`AgentConnectionsConfiguration::buildConnectionPageUrl()`). |
| `AGENT_CONNECTION_ACCOUNT_TABS` | constant | The tabs of one account page, in their order. |
| `AgentConnectionAccountTab` | type | One tab of an account page. |
| `isAgentConnectionAccountTab` | function | Whether a value is a tab of an account page. |
| `agentConnectionAccountTabOf` | function | The tab of a path segment (`[[...tab]]`); an unknown or missing one is `rights`. |
| `agentConnectionAccountTabsOf` | function | The tabs one account has: rights and history always, channels and people for the Slack bot, folders with files, signature with mail. |
| `AGENT_CONNECTIONS_LIST_TABS` | constant | The tabs of the list page: the accounts, the standard accounts (only while two connected accounts offer one capability above OFF), the history of all. |
| `AgentConnectionsListTab` | type | One tab of the list page. |
| `isAgentConnectionsListTab` | function | Whether a value is a tab of the list page. |
| `AGENT_CONNECTIONS_LIST_TAB_PARAMETER` | constant | The list's tab in the address (`?tab=`); `accounts` is the default and not written. |
| `AGENT_CONNECTION_ACCOUNT_LINK_PARAMETERS` | constant | The parameters an account page reads besides its tab: the notice of a refusal link, a preselected cell, a channel, a folder, a reconnect. |
| `AGENT_CONNECTION_CELL_EDITOR_LINK_VALUE` | constant | The value of the link parameter `cell` that opens the cell's editor (the backend's link value). |
| `AgentConnectionAccountNotice` | type | What a link into the account asks for: the notice "Why may the agent not do this here?" (a refusal id, or a capability and place with the level the step needed) and the row to open with the step preselected. The notice of a refusal dates the stop by the change's `changeHistory.createdTime` and names a team by the client's team name, never the server's description of the space. |
| `readAgentConnectionAccountNotice` | function | The notice of an account address, `null` when the link names nothing. |
| `AgentConnectionsRedirect` | type | Where an older query link of the list page leads now. |
| `agentConnectionsRedirectOf` | function | The redirect of an older list link (`?profile=`, `?levels=`, `?connection=&driveRoot=`, `?connection=&reconnect=1`, `?slack=`, `?view=`, `?compare=`, `?connected=`) to the account page or list tab; `null` when the link is current. |
| `agentConnectionHrefOfPermissionsLocation` | function | The address of a permission view a reused part asks for (the "Why?" of the history, the history of one account, the choice table): the account page or the list tab that holds it now; `null` = the list. |
| `agentConnectionStepsOf` | function | The steps a level picker offers for one capability: the row's `steps`, else a fallback. |
| `AGENT_CONNECTION_DRIVE_FILES_LEVELS` | constant | The levels of the capability Files the dialog offers, lowest first (`AgentConnectionPermission::LEVELS` of a drive). |
| `AGENT_CONNECTION_DRIVE_PICKER_SEARCH_FILTER_FIELDS` | constant | The controls of the picker's search: its items are folders and shared drives, which have no size. |
| `AGENT_CONNECTION_DRIVE_PICKER_SEARCH_TYPES` | constant | The kinds the picker offers: only folders and shared drives become roots there. |
| `AGENT_CONNECTION_DRIVE_RULE_KINDS` | constant | The rule kinds, in the order the dialog offers them (`AdminAgentConnectionDriveRootPostRequestDto::RULE_ROOT_KINDS`). |
| `AGENT_CONNECTION_DRIVE_RULE_LABEL` | constant | The name of a rule root (the server's `itemName` of a rule is the same key). |
| `AGENT_CONNECTION_DRIVE_RULE_WITH_ACCOUNT_LABEL` | constant | The key "%name% · %account%": a rule root named with the account it belongs to (the drawer shows "My Drive · <address>"). |
| `AGENT_CONNECTION_DRIVE_SCOPE_CHOICES` | constant | The scope choices of the drive dialog: chosen areas, My Drive, all shared drives, the whole account, decide later. |
| `AGENT_CONNECTION_DRIVE_SEARCH_FILTER_FIELDS` | constant | The filter fields of the drive item search: modified, created, types, size, location. |
| `AGENT_CONNECTION_DRIVE_SEARCH_FILTER_NAMES` | constant | The filter names a drive answer reports as applied (modifiedFrom … inFolderId). |
| `AGENT_CONNECTION_DRIVE_SEARCH_TYPE_LABEL` | constant | The label of each searchable item type. |
| `AGENT_CONNECTION_DRIVE_SEARCH_TYPES` | constant | The item types the drive search filters by (folder, shared drive, PDF, document, …). |
| `AgentConnectionDriveScopeBlocker` | type | Why a choice cannot be taken, `null` when it can: `comingSoon` = the server does not support the rule kind for this connection yet; `onlyMe` = the whole account (and My Drive, unless the application allows its share) only while the connection is visible to its owner alone (never a system connection of the agent). |
| `AgentConnectionDriveScopeChoice` | type | The choices of the dialog: certain areas (picked next), a rule, or nothing now. |
| `AgentConnectionDriveScopePlan` | type | What saving the dialog does, in this order (removals, visibility, level, rule, picker); a step is left out when nothing changes. |
| `AgentConnectionDriveSearchFilterField` | type | The groups of controls; each is on when the server applies at least one of its filters. |
| `AgentConnectionDriveSearchFilterName` | type | The filters of the item search (`AdminAgentConnectionDriveItemsSearchGetRequestDto::FILTERS`). |
| `AgentConnectionDriveSearchFilters` | type | The filter values as the controls hold them: days `YYYY-MM-DD`, sizes in megabytes as typed, `""` = not set. |
| `AgentConnectionDriveSearchType` | type | The kinds `types` names (`AdminAgentConnectionDriveItemsSearchGetRequestDto::TYPES`). |
| `agentConnectionDriveRuleResolutionOf` | function | What an active rule root covers now (`driveRootRuleResolutions` of the drive answer), `null` without an answer for it. |
| `agentConnectionDriveScopeBlockerOf` | function | Why a scope choice cannot be taken (`comingSoon`: the server does not support the rule kind for this connection yet; `onlyMe`: the whole account, or My Drive without `isMyDriveShareable`, only while the connection is visible to its owner alone), null when it can. |
| `agentConnectionDriveScopeChoiceOf` | function | The choice the dialog opens with: the active rule (the whole account first, then My Drive), else certain areas (the default). |
| `agentConnectionDriveSearchFilterArgsOf` | function | The request fields of the filters: only the ones the server applies and that hold a value (the route refuses the others); the kinds as the given list in their fixed order. |
| `agentConnectionDriveSizeBytesOf` | function | Megabytes as typed (a comma counts as the decimal point) in bytes, `null` for nothing or no number of zero or more. |
| `agentConnectionFilesLevelOf` | function | The saved level of Files of a connection; OFF when it lists none. |
| `countActiveAgentConnectionDriveSearchFilters` | function | How many groups of controls hold a value the search sends. |
| `EMPTY_AGENT_CONNECTION_DRIVE_SEARCH_FILTERS` | constant | The drive search filters with nothing set. |
| `findActiveAgentConnectionDriveRuleRoot` | value | The active rule root of a kind, `null` without one (one active rule per kind and connection). |
| `isAgentConnectionDriveRuleKind` | function | Whether a value is a rule kind of a drive root. |
| `isAgentConnectionDriveRuleRoot` | function | Whether a root is a rule (no item) rather than one folder, shared drive or file. |
| `isAgentConnectionDriveScopeAsked` | function | Whether the dialog opens by itself after a connect: a new connection of a drive provider that lists Files. |
| `isAgentConnectionMyDriveShareable` | function | Whether a share may keep the whole My Drive as a root, as the server checks it: every space the whole connection is shared with (`connectionAgentSpaceIds`, optional) and, for a person's connection, the space the dialog shares with are ones the application allows it for; a system connection without a listed space, or a person's connection without a target, is not shareable. |
| `myDriveRootShareableAgentSpaceIdsOf` | function | The spaces a share may keep the whole My Drive in (`myDriveRootShareableAgentSpaceIds` of the drive answer); none when absent. |
| `isAgentConnectionDriveSearchFilterFieldSupported` | function | Whether the drive answer supports a filter field. |
| `isAgentConnectionDriveSearchLeavingSharedDrivesOut` | function | Whether the search leaves shared drives out (`AgentConnectionDriveSearchFilters::allowsSharedDrives()`): a day range, a place or a size, since the provider answers neither dates nor a parent folder for a shared drive. |
| `isAgentConnectionDriveSearchRangeReversed` | function | A range whose start lies after its end (days compare as text; sizes as numbers): the control says so, the search still runs. |
| `planAgentConnectionDriveScope` | function | What the drive dialog saves for a scope choice: the rule roots to remove, the changed visibility and Files level, the rule root to add, and whether the area picker opens afterwards. |
| `supportedAgentConnectionDriveRuleKindsOf` | function | The rule kinds a drive answer says the connection supports; absent = none. |
| `supportedAgentConnectionDriveSearchFiltersOf` | function | The filters a drive answer says the search applies; absent = none. |
| `AgentConnectionDriveScopeDialog` | component | "What may the agent see?" of one drive connection, right after it was connected and again from "Drives and folders": certain areas (the default; picked next in the three sections of the picker), My Drive (a rule: the whole own drive, new folders automatically; only-for-me unless the application allows its share), all shared drives (a rule: new ones automatically), everything, or later; with the visibility and the level of Files. |
| `AgentConnectionDriveSearchLocation` | type | A place the search can stay below; `null` = everywhere. |
| `AgentConnectionDriveSearchFiltersPanel` | component | The filters of a drive search: changed and created between two days, kind, size in megabytes, and the place it stays below. |
| `AgentConnectionDriveSearchFilterToggle` | component | "Filters" beside the search field: opens and closes the filters, the number says how many are set. |

### Permissions management (since 0.47.0)

The screens of what a connection is for and what the agent may do with it where: the list grouped by purpose, the
profile of one connection (places × capabilities, the three limits per cell), the explainer of a refusal, the cell
editor, the read boundary, the comparison, "which connection does the agent take", the presets, the application's
ceilings and the history. They read the routes of `AdminAgentConnectionPermissionsTrait`
(skill `ddd-module-agents-tools-specialist` › references/agent-connections.md, "Permissions management (since 0.47.0)");
a host whose api lacks them (`hasAgentConnectionPermissionsApi`) shows the connections without these parts. Since
2.0.0 they are the tabs `rights` and `history` of the account page and the list tabs "Standard accounts" and
"History"; the explainer, cell editor, comparison, presets and ceilings components are removed (the values of the
comparison stay exported). Object
lists of the profiles arrive as wire sets (`{elements: [...]}`) and are read with `wireElementsOf`.

Values, readers and the location helpers (also on `./admin/connections-api` and `./connections/pure`):

| Export | Kind | What |
|---|---|---|
| `AGENT_CONNECTION_APPROVER_RULES` | constant | Who approves a step another person asked for (`AgentConnection::APPROVER_RULES`). |
| `AGENT_CONNECTION_COMPARE_MAXIMUM` | constant | The comparison shows two to four profiles; the address keeps at most four. |
| `AGENT_CONNECTION_COMPARE_MINIMUM` | constant | The connections a comparison may hold: at least two, at most four. |
| `AGENT_CONNECTION_FOLLOWS_CONNECTION` | constant | A release that stores no cap: the space follows the connection's level up and down. |
| `AGENT_CONNECTION_OWNER_PLACE_KEY` | constant | The place "only me": the owner's own conversations. |
| `AGENT_CONNECTION_PERMISSION_CHANGE_KINDS` | constant | The kinds of a history entry (`AgentConnectionPermissionChange::KINDS`). |
| `AGENT_CONNECTION_PERMISSION_GROUPS` | constant | The groups of the list in their order: UNSORTED (not chosen or not confirmed yet), AGENT, PERSONAL, TEAM, SHARED_WITH_VIEWER. |
| `AGENT_CONNECTION_PERMISSIONS_LINK_PARAMETERS` | constant | The search parameters of the permission views of the page "Connections": `profile=<id>` opens a connection's profile (with `capability`, `place` and optionally `needed` the explainer of one cell, the deep link of a refusal; with `cell=edit` the cell's editor instead, for a person who may change it: "View in the admin" of a direct message card); `compare=<id>,<id>` the comparison; `view=history` the history (with `profile=<id>` of one connection); `view=ceilings` the application's ceilings; `view=presets` the starting profiles of the purposes; `view=choice` which connection the agent takes per space (with `space=<id>` that space). `capability` is shared with the levels link (`AGENT_CONNECTION_LEVELS_LINK_PARAMETERS`); that link is read only with its `levels` parameter. Since 2.0.0 these are older links of the list page: `agentConnectionsRedirectOf()` leads them to the account page or a list tab. |
| `AGENT_CONNECTION_PURPOSES` | constant | What an account can be for, in the order the connect step offers them (`AgentConnection::PURPOSES`). |
| `AGENT_CONNECTION_READ_BOUNDARY_ALL` | constant | The value of a READ_BOUNDARY entry without values: everything the level allows. |
| `AGENT_CONNECTION_READ_BOUNDARY_KIND_BY_CAPABILITY` | constant | The boundary kind that narrows what the agent reads of a capability (`AgentConnectionReadBoundary::KIND_BY_CAPABILITY`); a capability without one (MESSAGING) has no read boundary. |
| `AGENT_CONNECTION_READ_BOUNDARY_MAXIMUM_VALUES` | constant | The most values one read boundary holds (`AgentConnectionReadBoundary::MAXIMUM_VALUES`). |
| `AGENT_CONNECTION_REVERTIBLE_CHANGE_KINDS` | constant | The kinds a person can revert from the history (`AgentConnectionPermissionChange::REVERTIBLE_KINDS`). |
| `agentConnectionCapabilityRowsOf` | function | The capability rows of a profile (without the drive roots with a release of their own). |
| `agentConnectionCellOf` | function | The cell of a row in one place. |
| `agentConnectionFolderRowsOf` | function | The drive roots with a release of their own of one capability (sub-rows under FILES). |
| `agentConnectionHistoryDayBefore` | function | The day `days` before `today` (`YYYY-MM-DD`, local calendar): the start of a range "the last 30 days". |
| `agentConnectionHistoryDayOf` | function | A day `YYYY-MM-DD` of a history filter, `null` for anything else (the server reads the same form). |
| `agentConnectionHistoryExportFileName` | function | The file name of a history export: `permission-history-<from>-<to>.csv` (`all` for an open end). |
| `agentConnectionLevelsUpTo` | function | The levels up to and including `highest`, lowest first (`OFF` always). |
| `agentConnectionMainMarksOf` | function | The agent spaces and capabilities in which the connection is the main one, from its cells. |
| `AgentConnectionPermissionChangeKind` | type | A kind of a history entry (`AgentConnectionPermissionChange::KIND_*`). |
| `AgentConnectionPermissionGroup` | type | The groups of the list of connections: not chosen yet first, then by purpose, then the ones others released to the viewer. |
| `agentConnectionPermissionGroupOf` | function | The group of a profile: a connection the viewer may not change (someone else's, reaching the viewer through a release) is read-only and stands apart; a connection without a purpose waits for its choice; the others by their purpose (an unknown purpose as personal, the server's default of rows of before). |
| `agentConnectionPermissionLevelOf` | function | The level of a wire value, `OFF` for anything unknown. |
| `AgentConnectionPermissionsCell` | type | The cell whose explainer (or, with `opensEditor`, editor) is open: capability, place and, from a refusal, the level the step needed. |
| `AgentConnectionPermissionsLocation` | type | Which permission view is open in place of the list. |
| `agentConnectionPermissionsParametersOf` | function | The parameters of a view, every one of `AGENT_CONNECTION_PERMISSIONS_LINK_PARAMETERS` named (`null` = remove), for a host's write. |
| `agentConnectionPlaceKeyOfAgentSpace` | function | The place key of an agent space (`space-<id>`). |
| `agentConnectionPlaceLevelOfCell` | function | What a place gets of a capability as the cell editor starts with it: "follows", the release's own ceiling, or the level. |
| `agentConnectionPlaceLevelRank` | function | The rank of a level or of "follows the connection" (as high as the connection goes); -1 for anything else. |
| `agentConnectionPlacesOf` | function | The places of a profile, in its order. |
| `agentConnectionReadBoundaryKindOf` | function | The boundary kind of a capability, `null` without one. |
| `agentConnectionReadBoundaryValuesOf` | function | The values of a read boundary as plain ids (empty = all). |
| `agentConnectionRowOf` | function | The capability row of a profile, `null` when the connection has no such capability. |
| `agentSpaceIdOfAgentConnectionPlaceKey` | function | The agent space of a place key; `null` for `owner` and anything that is no place key. |
| `buildAgentConnectionPermissionsSearch` | function | The query string (without `?`) of a view: `profile=12&capability=MAIL&place=space-3&needed=SEND_WITH_APPROVAL`, `compare=1,2`, `view=history`. |
| `groupAgentConnectionPermissionProfiles` | function | The profiles by group, each group in the order of the list (groups without a profile are left out). |
| `isAgentConnectionApproverRule` | function | Whether a value is an approver rule (OWNER or ASKER). |
| `isAgentConnectionCompareSelectionComplete` | function | The comparison can open: two to four connections picked. |
| `isAgentConnectionPermissionChangeRevertible` | function | Whether an entry can be reverted (`AgentConnectionPermissionChange::isRevertible()`): a revertible kind, not reverted yet, of a connection. |
| `isAgentConnectionPermissionLevel` | function | Whether a wire value is a level this web knows. |
| `isAgentConnectionPlaceKey` | function | Whether a text is a place key: `owner` or `space-<id>`. |
| `isAgentConnectionPurpose` | function | Whether a value is a purpose (PERSONAL, AGENT or TEAM); the pending marker is none. |
| `isAgentConnectionPurposeUnconfirmed` | function | The connection was sorted by nobody yet: a row of before, or a prefilled purpose ("not sorted yet"). |
| `isSameAgentConnectionPermissionsLocation` | function | Whether two views are the same (a host writes the address only on a change). |
| `readAgentConnectionPermissionsLocation` | function | The view of an address, `null` for the list (no or no valid parameters). |
| `toggleAgentConnectionCompareSelection` | function | Adds or removes one connection of the comparison's selection, never more than the maximum (the oldest pick stays). |

Screens, texts and navigation (`./admin` only):

| Export | Kind | What |
|---|---|---|
| `AGENT_CONNECTION_APPROVER_CONTEXT` | constant | Translation context of the approver rules. |
| `AGENT_CONNECTION_APPROVER_TEXT` | constant | Who approves, as the profile names it; the owner's words depend on who looks. |
| `AGENT_CONNECTION_CELL_LIMIT_CONTEXT` | constant | Translation context of the limit marks of a cell. |
| `AGENT_CONNECTION_CELL_LIMIT_LABEL` | constant | Why a cell holds what it holds, as a short mark under its level (`AgentConnectionPermissionCell::LIMIT_*`). |
| `AGENT_CONNECTION_CHANGE_KIND_CONTEXT` | constant | Translation context of the history. |
| `AGENT_CONNECTION_CHANGE_KIND_LABEL` | constant | The kind of a history entry (`AgentConnectionPermissionChange::KIND_*`). |
| `AGENT_CONNECTION_CHANGE_TRIGGER_CONTEXT` | constant | Translation context of the triggers. |
| `AGENT_CONNECTION_CHANGE_TRIGGER_LABEL` | constant | What led to a history entry (`AgentConnectionPermissionChange::TRIGGER_*`). |
| `AGENT_CONNECTION_HISTORY_DEFAULT_RANGE` | constant | The history's default range: the last 30 days. |
| `AGENT_CONNECTION_HISTORY_PAGE_SIZE` | constant | Entries per page of the history; "Show more" asks for the next ones. |
| `AGENT_CONNECTION_LEVEL_LABEL_BY_CAPABILITY` | constant | The level names that differ per capability: what "… with approval" at the top means for a calendar (inviting), files (sharing) and chat (posting). Every other level keeps its name of `AGENT_CONNECTION_LEVEL_LABEL`. |
| `AGENT_CONNECTION_LIMIT_CONTEXT` | constant | Translation context of the three limits of the explainer. |
| `AGENT_CONNECTION_LIMIT_TEXT` | constant | The three limits in the gate's order (`AgentConnectionPermissionLimit::KIND_*`): title and what it is. |
| `AGENT_CONNECTION_PERMISSION_GROUP_TEXT` | constant | The heading and the line under it of each group of the list. |
| `AGENT_CONNECTION_PERMISSIONS_CONTEXT` | constant | Translation context of the permission screens. |
| `AGENT_CONNECTION_PLACE_MODE_CONTEXT` | constant | Translation context of the place modes. |
| `AGENT_CONNECTION_PLACE_MODE_LABEL` | constant | How a place reaches the connection (`AgentConnectionPermissionPlace::MODE_*`). |
| `AGENT_CONNECTION_PRESET_MAIN_LABEL` | constant | Whether a preset makes the connection the main one (`AgentConnectionPurposePreset::MAIN_*`). |
| `AGENT_CONNECTION_PRESET_PLACES_LABEL` | constant | Where a preset releases the connection (`AgentConnectionPurposePreset::PLACES_*`). |
| `AGENT_CONNECTION_PURPOSE_CHOICE` | constant | The purpose as a choice at connect time: title, what it means, what its preset does. |
| `AGENT_CONNECTION_PURPOSE_CONTEXT` | constant | Translation context of the purposes. |
| `AGENT_CONNECTION_PURPOSE_LABEL` | constant | The purpose as a short label on a chip ("For the agent"). |
| `AGENT_CONNECTION_READ_BOUNDARY_ALL_LABEL` | constant | "All" of a read boundary, per kind: "all mails", "all calendars", … |
| `AGENT_CONNECTION_READ_BOUNDARY_CONTEXT` | constant | Translation context of the read boundary ("narrow the reading"). |
| `AGENT_CONNECTION_READ_BOUNDARY_KIND_LABEL` | constant | What the values of a read boundary are, per kind: "Label", "Calendar", "Contact group", "Folder", "Channel". |
| `AGENT_CONNECTION_REQUEST_OPERATION_LABEL` | constant | The operations of the owner's per-request path in a cell (`DRAFT`, `SEND`, `CREATE`). |
| `AGENT_CONNECTION_WAY_OUT_CONTEXT` | constant | Translation context of the ways out. |
| `AGENT_CONNECTION_WAY_OUT_TEXT` | constant | One way out of a refusal as the explainer offers it (`AgentConnectionPermissionWayOut::KIND_*`). |
| `agentConnectionCellLimitToneOf` | function | The tone of a limit mark: a cap a person can lift (warning), a fixed cap (strong), the plain case (muted). |
| `AgentConnectionChangeConsequences` | component | What changes at once with a lowering: the open approvals that lapse, the schedules that stop, the main marks that go. |
| `agentConnectionLevelLabelKeyOf` | function | The text key of a level's name, of the capability when it has its own (translated in the context `agent-connection-level`). |
| `AgentConnectionOwnerRequestRulesDialog` | component | "How it works" of the owner's per-request path: the four rules and what is covered per capability. |
| `AgentConnectionOwnerRequestSwitch` | component | The switch "On your explicit request" of a personal connection: when its owner writes "send it with my account" in a shared place, the agent uses it there for exactly that one step, with the owner's yes, without a release and without reading. `POST …/ownerRequest`. |
| `agentConnectionPermissionGroupTitleContextOf` | function | The translation context of a group's title: the purposes keep their own labels. |
| `AgentConnectionPermissionHistory` | component | The history of the permissions: every change of purpose, levels, releases, main connections, approver, the switch, the read boundaries and the application's ceilings, from → to, who, where and through what (a row dated "today, 14:02", "yesterday, 18:44", "9 Dec, 16:20"; a team named by the client's team name, never the stored `placeLabel`; a change without a team names no place); the steps the permissions refused, the agent as who and the reason and the asker in the sentence ("Why?" opens the explainer of that cell); every use of a personal account on its owner's request; changes that had no effect where they were meant. A revertible entry of a connection the viewer may change offers "Revert" (a new entry, the old value back). Filters: connection, kind, capability, place, person, time range (the last 30 days first), with or without the stopped steps, a search over the loaded entries. "Export" saves every entry of the filters as CSV. |
| `AgentConnectionPermissionsNavigation` | type | How the permission views move between each other and reach the panel's actions (reconnect, the provider's consent, sharing). |
| `AgentConnectionPermissionsNavigationProvider` | component | Gives the permission views their `AgentConnectionPermissionsNavigation` (the panel provides it; a host that renders a view alone wraps it). |
| `AgentConnectionPurposeDialog` | component | "What is this account for?" and the change of the purpose later, one dialog: first the three purposes with what each means and what its preset does (nothing preselected for a connection without one; a prefilled purpose of the provider is marked), then the preset's lines from `GET …/purpose/preview`: every raise with a tick (unticked lines stay as they are), every lowering listed with what lapses at once (open approvals, schedules that stop, main marks), the choice to keep a release of a narrower purpose. `POST …/purpose` takes the ticked raises. The same purpose again resets the profile to its preset (`mode="reset"`). |
| `AgentConnectionReadBoundaryEditor` | component | "Narrow the reading" of one cell: what the agent may read of the capability in this place, as a chip ("Label: all mails"), and a picker of what the provider lists (labels, calendars, contact groups, the released folders, channels) with free entry where no list exists. Saved on its own (`POST …/readBoundary`), the history keeps it as a revertible entry. The connection's own folders are its drive roots and change with the drives. |
| `hasAgentConnectionPermissionsApi` | function | Whether the host's api has the permission hooks (`AdminAgentConnectionPermissionsTrait`, since 0.47.0). |
| `useAgentConnectionPermissionsNavigation` | hook | The `AgentConnectionPermissionsNavigation` of the nearest provider. |
