# Knowledge check 0.22.2

Version: 0.22.2
Since: v0.22.1

## Changelog entries

- **Changed (schema): `agentSpaceId` indexed on background jobs, worked records and file changes.** — CHANGELOG.md
  (`## Unreleased`: three additive single-column indexes through the host's schema diff, no column change, no model
  regeneration, the code works before and after; a same-path subclass that redeclares `agentSpaceId` copies the
  attribute line); `ddd-module-agents-specialist` references/tables-and-persisted-names.md ("The schema": how a
  release's schema change reaches a host, the three indexed tables); `ddd-module-agents-autonomy-specialist`
  references/background-jobs.md ("The row and its states": `agentSpaceId` is indexed)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| none | | |

No new class or member. `AgentBackgroundJob::$agentSpaceId`, `AIConversationWorkedSubject::$agentSpaceId` and
`AIConversationFileChange::$agentSpaceId` change `#[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]` to
`TYPE_INDEX`. No config key, wire field, route or web export changed (`web/` untouched).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: none changed; `ddd-module-agents-specialist` already routes
  tables and the schema, `ddd-module-agents-autonomy-specialist` background jobs (no description change).
- References and READMEs updated in this pass: tables-and-persisted-names.md (the host applies a release's schema
  change through its schema diff, the changelog says whether the code runs before it; the three tables with the
  `agentSpaceId` index); background-jobs.md (field row of `agentSpaceId`); CHANGELOG.md (upgrade made explicit:
  single-column, no model regeneration, the same-path subclass case). README.md and web/README.md need no change (no
  wire, config or web change); worked-records.md and the file-change references list no indexes and need none.
- Stale knowledge removed: none found.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "What do we have to do in our database for ddd-agents 0.22.2?" -> CHANGELOG.md and ddd-module-agents-specialist
    -> references/tables-and-persisted-names.md ("The schema": three additive indexes through the schema diff).
  - "Purging one space's agent data scans AgentBackgroundJobs; is `agentSpaceId` indexed there?" ->
    ddd-module-agents-specialist -> references/tables-and-persisted-names.md, or ddd-module-agents-autonomy-specialist
    -> references/background-jobs.md ("The row and its states").
- Findings and fixes: verified in Core that a property-level `#[DatabaseIndex(indexType: TYPE_INDEX)]` with no columns
  becomes a single-column index over that property (`DatabaseModel` sets `indexColumns` to the property name, name
  base `idx_agentSpaceId`); the shipped `DB*Model.php` files carry no index metadata (only `ORM\Table` with the name),
  so none needs regeneration. No composite index of the three entities starts with `agentSpaceId`, so the new index
  is not redundant. The changelog did not say single-column, no model regeneration, nor the case of a host subclass
  that redeclares the property (added). No reference named how a host applies a release's schema change in the
  tables reference (added).

## Open points

Not doc fixes, for the maintainer:
- The schema diff of the integration suite was not run for this pass (no MariaDB / PostgreSQL run); the generator
  path is unchanged, so only the expected three `CREATE INDEX` statements should appear.
- `tests/Presentation/Api/Admin/AdminAgentOversightTraitsRefuseByDefaultTest.php:89` raises a PHP warning
  (`listAgentMandates()` argument must be passed by reference); unrelated to this release, existed before it.
