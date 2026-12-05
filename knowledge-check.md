# Knowledge check 0.17.2

Version: 0.17.2
Since: v0.17.1

## Changelog entries

- **Changed: the QueryOptions grammar in the model's context covers only what the loaded tools show.** The block (`QUERY_OPTIONS_SYNTAX`) used to carry all four families with fulltext and dot-notation examples whenever a loaded skill had any QueryOptions tool (about 1,700 tokens per turn). It now leaves out a family every tool hides (`#[MCPHiddenQueryOptions]`), shows `ft` / `fb` and score ordering only when an offered filter property supports fulltext, and dot-notation only when an offered property is a relation path or a tool shows `expand`. For list tools with filters and orderBy only it is about 40 % of the old block, and the model stops writing `name fb …` or `relation.field ft …` filters its tools cannot take. New: `MCPPackageDocumentation::findQueryOptionsSyntaxScopeOfPackage()`, `MCPSchema::getQueryOptionsSyntaxScope()`, `markQueryOptionsFamilyShown()`, `markFilterFeaturesShown()`, `AgentModelInput::findQueryOptionsSyntaxScopeOfSkills()`; `buildQueryOptionsSyntaxText()` takes the scope. Under append-only loading an appended skill adds a block only when it needs more than the epoch showed. The system content of a conversation with QueryOptions tools changes once with the deploy (one uncached call). — `ddd-module-agents-context-specialist` references/tool-call-efficiency.md (section 5: the scope, its families, fulltext and dot-notation rules, the append-only rule with `QueryOptionsSyntaxScope::covers()` / `mergedWith()`) and references/what-the-model-sees.md (the `QUERY_OPTIONS_SYNTAX` row); `ddd-module-agents-tools-specialist` references/schema-and-dtos.md (`MCPHiddenQueryOptions` / `MCPExposedFilterProperties` narrow the shared block: `markQueryOptionsFamilyShown()`, `markFilterFeaturesShown()`, `findQueryOptionsSyntaxScopeOfPackage()`; the HTTP `initialize` keeps the whole grammar) and references/definition-size-and-descriptions.md ("What the package already does once", the two lever rows); `ddd-module-agents-specialist` references/admin-exports.md (`SharedBlocksPanel` shows the whole grammar as an upper bound)

## New symbols

None by the tool's count (it counts classes): no public class is new since v0.17.1. The new public methods
`MCPPackageDocumentation::findQueryOptionsSyntaxScopeOfPackage()`, `MCPSchema::getQueryOptionsSyntaxScope()`,
`MCPSchema::markQueryOptionsFamilyShown()`, `MCPSchema::markFilterFeaturesShown()` and
`AgentModelInput::findQueryOptionsSyntaxScopeOfSkills()` are named in tool-call-efficiency.md, schema-and-dtos.md and
definition-size-and-descriptions.md (see above); `buildQueryOptionsSyntaxText()` keeps its name and takes an optional
scope.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description changes. `ddd-module-agents-context-specialist`
  already routes "the context grows" and "meta tools cost too much"; `ddd-module-agents-tools-specialist` routes "a
  result or schema is too large".
- References and READMEs updated: context specialist tool-call-efficiency.md and what-the-model-sees.md (in the
  change commit); in this pass tools specialist schema-and-dtos.md and definition-size-and-descriptions.md (hiding a
  family or exposing only plain properties also shrinks the shared grammar block) and agents specialist
  admin-exports.md (`SharedBlocksPanel`). README.md, web/README.md and AGENTS.md need no change (they do not describe
  the grammar block).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): admin-exports.md said
  the shared blocks are carried "whatever is loaded" — they are carried only when a loaded tool needs them, and the
  panel's grammar (`AISkillCatalogDocService::buildSharedBlocks()`, still the whole grammar) is now an upper bound of
  what a turn carries; the row says so. definition-size-and-descriptions.md described the grammar as sent once whole;
  it now states the scoping. No doc named the removed protected helper `namedSkillsExposeQueryOptions()`.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Why does the system context of my agent still carry `ft` / `fb` and `relation.field` examples although my list
    tools only filter and sort plain columns?" -> ddd-module-agents-context-specialist ->
    references/tool-call-efficiency.md (section 5: the QueryOptions block covers only what the loaded tools show).
  - "Will hiding `expand` with `MCPHiddenQueryOptions` on my tool also make the QueryOptions grammar block smaller?"
    -> ddd-module-agents-tools-specialist -> references/definition-size-and-descriptions.md ("Levers on the schema")
    and references/schema-and-dtos.md.
- Findings and fixes: the tools specialist did not say that `MCPHiddenQueryOptions` / `MCPExposedFilterProperties`
  shrink the shared block, and the `SharedBlocksPanel` row overstated when the blocks are carried; both fixed in docs.
  Not a doc fix, for the maintainer: the docblock of `AISkillCatalogDocService::buildSharedBlocks()` still says it
  "mirrors" `AgentModelInput`, which is no longer exact (it shows the unscoped grammar).
