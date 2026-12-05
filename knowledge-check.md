# Knowledge check 0.19.0

Version: 0.19.0
Since: v0.18.0

## Changelog entries

- **New: a list tool lets the agent sort on a property it does not filter on, and search a part of a text property.**
  `#[MCPExposedSortProperties('name')]` beside `#[MCPExposedFilterProperties]`: listed under the tool's `orderBy`
  ("Sortable properties", `MCPObjectProperty::narrowAllowedSortPropertiesTo()`), accepted there, refused in `filters`.
  `#[MCPContainsFilterProperties('city')]`: marked "contains: `city eq '*text*'`" in the tool's `filters` list
  (`MCPContainsFilterProperties::CONTAINS_FORM`), and the executor refuses a `*` on every other property of the tool
  (`MCPToolExecutorService::refuseWildcardOutsideContainsFilterProperties()`), per property because a leading wildcard
  reads the whole table. A tool without the attributes behaves as before. A subclass that overrides
  `MCPToolExecutorService::refusePropertyNamesOutsideExposedFilterProperties()` takes its new optional parameters. —
  `ddd-module-agents-tools-specialist` references/tool-attributes.md (the two rows of "Schema shaping": schema line,
  refusal text, raw and hydrated check, any operator and `in` items, the marker needs the filter allow-list, the shared
  grammar never teaches `*`, behaviour without the attributes), references/schema-and-dtos.md (the allow-list bullet:
  sort-only, contains, unchanged tools, the override's new parameters), references/definition-size-and-descriptions.md
  (the narrowing table row), SKILL.md (task row "What an attribute does")

## New symbols

The new classes `MCPExposedSortProperties` and `MCPContainsFilterProperties` (with `CONTAINS_FORM`) and the new public
method `MCPObjectProperty::narrowAllowedSortPropertiesTo()` are named in tool-attributes.md; the new executor hook
`refuseWildcardOutsideContainsFilterProperties()` and the new parameters of
`refusePropertyNamesOutsideExposedFilterProperties()` in schema-and-dtos.md.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description change — the tools-specialist description is at
  the 1,024-character limit and already routes "adding or changing an MCP tool" and "a result or schema is too large";
  the SKILL.md task row "What an attribute does" now names the three attributes and both refusal texts.
- References and READMEs updated: in the change commit tool-attributes.md, schema-and-dtos.md,
  definition-size-and-descriptions.md. In this pass: tool-attributes.md (the contains marker shows only beside
  `MCPExposedFilterProperties` and not on a property with allowed values or a moment form; the refusal covers any
  operator, `in` items and a literal `*`, raw and hydrated; `ne '*x*'` is a NOT LIKE; the shared QueryOptions grammar
  does not teach `*`, the contains form lives only in the tool's list; a sort-only name left out when the entity has no
  filter for it; the refusal text with sort-only properties); schema-and-dtos.md (raw and hydrated, unchanged tools,
  marker needs the allow-list, the override's parameters); SKILL.md task row. README.md, web/README.md and AGENTS.md
  need no change (they do not describe tool schema attributes).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none — no symbol was
  renamed or removed; the `MCPExposedFilterProperties` row ("`id` is always accepted, in filters and in orderBy")
  still holds.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The agent keeps trying `orderBy=name asc` on my list tool and gets refused, but I do not want it to filter on
    name — how do I let it only sort?" -> ddd-module-agents-tools-specialist -> references/tool-attributes.md
    (`MCPExposedSortProperties`).
  - "How can the agent search accounts whose city contains 'Berlin' without a fulltext index, and why is
    `name eq '*Max*'` refused with 'searches for a part of a value (`*`) only on city'?" ->
    ddd-module-agents-tools-specialist -> references/tool-attributes.md (`MCPContainsFilterProperties`) and
    references/schema-and-dtos.md (the allow-list bullet).
  - "I declared `MCPContainsFilterProperties` but the tool's filters description shows no contains hint — why?" ->
    ddd-module-agents-tools-specialist -> references/tool-attributes.md (the marker needs `MCPExposedFilterProperties`).
- Findings and fixes: the docs did not say that the contains marker needs the filter allow-list, that the shared
  grammar block never mentions `*` (so the per-tool list is the only teaching), which values the refusal covers, or
  that the subclass override gained parameters outside the changelog; all fixed in docs. Not a doc fix, for the
  maintainer: the executor refuses any `*` in a filter value outside the contains properties, also a literal `*` in a
  value compared with `gt`/`lt` or in an `in` list, where the framework treats it as no wildcard; a
  `MCPContainsFilterProperties` property with allowed values or a moment form gets no contains marker (the marker sits
  in the same else-if chain).
