# Knowledge check 0.15.2

Version: 0.15.2
Since: v0.15.1

## Changelog entries

Paths: `entry` = `.claude/skills/ddd-module-agents-specialist/`, `tools` = `.claude/skills/ddd-module-agents-tools-specialist/`,
`observability` = `.claude/skills/ddd-module-agents-observability-specialist/`, `decisions-and-guards` =
`.claude/skills/ddd-module-agents-decisions-and-guards-specialist/`, `skills-and-purposes` =
`.claude/skills/ddd-module-agents-skills-and-purposes-specialist/`.

- **Added (web, `./admin`): tab "Worked records" in `AgentConversationDetailScreen`** (`WorkedRecordsPanel`): every record a writing call of the conversation changed or held, with kind, the describer's name and link, changed/held counts, first and last touch and a sub-agent's mark. `AgentInspectApi::useWorkedSubjectsQuery` (`GET /{id}/workedSubjects`, also in `createStaticAgentInspectApi`), `mapAgentInspectWorkedSubjects`, `mapAgentInspectWorkedSubject`, `shortAgentInspectSubjectClass`, types `AgentInspectWorkedSubject`, `AgentInspectWorkedSubjectsArg` (`afterId`, `limit`) and `AgentInspectWorkedSubjectsResponse` (`nextAfterId`). A host implementing `AgentInspectApi` itself adds the new hook. New prop `describeSubjectKind` (the host's label of a record's kind, e.g. "Order"; default the short class name, `subjectKindLabelOf`). "Show steps" on a row filters the conversation tab to the record's steps: URL key `subject` (`<class>#<id>`, `readSubjectFilter`/`writeSubjectFilter`, type `AgentInspectSubjectFilter`), trace arguments `onlySubjectEntityClass`/`onlySubjectEntityId` on `AgentInspectTraceArg`; a sub-agent's record opens the filter in the sub-agent's conversation. — tools references/worked-records.md ("Showing them: the admin tab": `useWorkedSubjectsQuery` of the inspect API, `describeSubjectKind`, `subjectKindLabelOf`, URL key `subject`, `readSubjectFilter` / `writeSubjectFilter`, the sub-agent's filter); entry references/admin-exports.md (every new `./admin` export, seven tabs of `AgentConversationDetailScreen`).
- **Added: worked records.** Every WRITE or DELETE tool call binds the records it worked on: new table `AIConversationWorkedSubjects` (`AIConversationWorkedSubject`, one row per conversation and record: `rootConversationId`, `accountId`, `agentSpaceId`, `writeCallCount`, `heldCallCount`, first and last tool-call id; foreign key to the conversation with cascade; DDL needed, a host without it keeps working), written by the one writer `AIConversationWorkedSubjectsService::recordWorkedSubjectsOfToolCall()` after the executor (atomic upsert, fail-open, at most 250 records per call, the rest counted on the call and in the trace, `workedSubjectsOmittedCount`, also the owned rows beyond 250 the read before the call skips (`AgentToolCallProvenance::$ownedRecordsOmittedCount`); nothing for a read, for an error or a throw without a write, for a direct call; a call that failed after it wrote binds; a write held for the owner counts as a try; the owner's click on a stored step, `AgentStepConfirmationsService::runStoredStep()`, binds as the change and lands on the row of the held try: on a conflict the first `accountId`, `rootConversationId` and `agentSpaceId` stay (`COALESCE`); the click's provenance carries the step's root and owner, `AgentToolCallProvenance::$conversationOwnerAccountId`; the click captures the record changes too). The recording after a throw runs in its own try, never masks the call's exception, and the call's clean-up always runs. On PostgreSQL the reads of owned rows inside an open transaction run in a savepoint. Declared with the repeatable `#[MCPToolWorksOnSubject(Class, argument: '…')]` (WRITE/DELETE tools only) or reported with `AgentToolCallProvenance::addWorkedSubject()`; a row that belongs to records implements `AIConversationOwnedSubjectInterface::findOwningAIConversationSubjects()` (read before the call, bound on success, an owner change after the call bound too). Stamp `ToolCall::$workedSubjects` → `AgentTraceStep::$workedSubjects` (also through the fork-join of parallel calls). Surface check `MCPToolWorksOnSubjectDeclarations::findViolations()`. — tools references/worked-records.md (rules, patterns 1–4, anti-example, surface check, costs), tools references/tool-attributes.md ("Worked records", `getAttributesOfToolName()`), tools SKILL.md (rule 11, routing row, description); observability references/turn-trace-and-inspect.md section 10; decisions-and-guards references/owner-consent.md (the click binds the change, `$conversationOwnerAccountId`); entry references/tables-and-persisted-names.md (table row, 38 entities), host-duties.md (duty row: additive DDL, fail-open without the table), installation-check.md (missing table is a WARNING); README "Worked records".
- **Added: reads of the worked records.** `findWorkedSubjectsOfConversation()`, `findWorkOnSubject()` (rights hook `AgentAccountRightsService::isAccountReaderOfWorkOnSubject()`, default false), `findWorkedSubjectsOfRun()` (keyset pages of at most 500 rows: `afterId`, `limit`), `findAllWorkedSubjectsOfRun()` (every page, for derivations), `describeWorkedSubjects()` → `AIConversationWorkedSubjectEntries`; routes `GET /{aiConversationId}/workedSubjects` in `AgentConversationTraceTrait` and `AdminAgentConversationsInspectTrait` (query `afterId`, `limit`; answer `nextAfterId`); trace query parameters `onlySubjectEntityClass` + `onlySubjectEntityId` (`AgentTraceOptions::$onlySubject`, ignored at level RESULT); `includeWorkedOn` on the conversations of a record (`AIConversationsService::findAllVisibleToCustomerOfSubject()`, `AIConversationSubjectBindingsService::buildSubjectBindingCondition()`). `MCPToolAttributeCatalog::getAttributesOfToolName()` reads a repeatable attribute. The installation check tolerates the missing table; the eval purge lists its columns. — observability references/turn-trace-and-inspect.md sections 9 and 10 (routes, `afterId` / `limit` / `nextAfterId`, `onlySubject` ignored at RESULT, `findAllWorkedSubjectsOfRun()`, `includeWorkedOn`), observability SKILL.md (routing row, description); skills-and-purposes references/purposes-seeded-plan-done-criteria.md (`includeWorkedOn=1` on `listConversationsOfSubject`); entry references/override-points.md (`isAccountReaderOfWorkOnSubject()`), installation-check.md.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationOwnedSubjectInterface` | src/Domain/AI/Entities/Conversations/Subjects/AIConversationOwnedSubjectInterface.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AIConversationSubjects` | src/Domain/AI/Entities/Conversations/Subjects/AIConversationSubjects.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationWorkedSubject` | src/Domain/AI/Entities/Conversations/Subjects/AIConversationWorkedSubject.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationWorkedSubjectEntries` | src/Domain/AI/Entities/Conversations/Subjects/AIConversationWorkedSubjectEntries.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AIConversationWorkedSubjectEntry` | src/Domain/AI/Entities/Conversations/Subjects/AIConversationWorkedSubjectEntry.php | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |
| `AIConversationWorkedSubjects` | src/Domain/AI/Entities/Conversations/Subjects/AIConversationWorkedSubjects.php | .claude/skills/ddd-module-agents-observability-specialist/SKILL.md |
| `AIConversationWorkedSubjectsGetRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationWorkedSubjectsGetRequestDto.php | left out: *RequestDto |
| `AIConversationWorkedSubjectsGetResponseDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationWorkedSubjectsGetResponseDto.php | left out: *ResponseDto |
| `AIConversationWorkedSubjectsService` | src/Domain/AI/Services/Conversations/AIConversationWorkedSubjectsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AdminAgentConversationWorkedSubjectsGetRequestDto` | src/Presentation/Api/Admin/Conversations/Dtos/AdminAgentConversationWorkedSubjectsGetRequestDto.php | left out: *RequestDto |
| `AdminAgentConversationWorkedSubjectsGetResponseDto` | src/Presentation/Api/Admin/Conversations/Dtos/AdminAgentConversationWorkedSubjectsGetResponseDto.php | left out: *ResponseDto |
| `AgentInspectSubjectFilter` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |
| `AgentInspectWorkedSubject` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |
| `AgentInspectWorkedSubjectsArg` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |
| `AgentInspectWorkedSubjectsResponse` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |
| `DBAIConversationWorkedSubject` | src/Domain/AI/Repo/DB/Conversations/Subjects/DBAIConversationWorkedSubject.php | left out: DB* |
| `DBAIConversationWorkedSubjectModel` | src/Domain/AI/Repo/DB/Conversations/Subjects/DBAIConversationWorkedSubjectModel.php | left out: DB*Model |
| `DBAIConversationWorkedSubjects` | src/Domain/AI/Repo/DB/Conversations/Subjects/DBAIConversationWorkedSubjects.php | left out: DB* |
| `MCPToolWorksOnSubject` | src/Domain/AI/Entities/MCPPackages/MCPToolWorksOnSubject.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `MCPToolWorksOnSubjectDeclarations` | src/Domain/AI/Entities/MCPPackages/MCPToolWorksOnSubjectDeclarations.php | .claude/skills/ddd-module-agents-tools-specialist/references/tool-attributes.md |
| `mapAgentInspectWorkedSubject` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |
| `mapAgentInspectWorkedSubjects` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |
| `readSubjectFilter` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |
| `shortAgentInspectSubjectClass` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |
| `subjectKindLabelOf` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |
| `writeSubjectFilter` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/worked-records.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change: commit ff631b5 read against the tools, observability, context,
decisions-and-guards, skills-and-purposes and entry skills with their references (worked-records.md, tool-attributes.md,
turn-trace-and-inspect.md, owner-consent.md, purposes-seeded-plan-done-criteria.md, host-duties.md,
tables-and-persisted-names.md, installation-check.md, override-points.md, admin-exports.md) and README.md.

- Skills new or updated, their `description` triggers: ddd-module-agents-tools-specialist (`MCPToolWorksOnSubject`,
  "worked records", trigger "a write must name its records"; 1,019 characters; compressed: "for the agent and MCP
  clients" dropped, "the MCPController mount" / "DTOs and the generated schema" / "external/ID references" shortened,
  "wiring a file store or connected drive into the file tools" → "wiring a file store or connected drive"),
  ddd-module-agents-observability-specialist ("worked records", trigger "which runs worked on a record or what a run
  changed"; 1,013; compressed: "tool-call comparison scripts" dropped (the command `app:mcp:compare-tool-calls` stays
  named), "override points" dropped from the command list, "an eval case is written, an eval suite runs" merged into
  "an eval case is written or run"). ddd-module-agents-specialist SKILL.md: routing row "Adopt worked records". No `#`
  in any description.
- References and READMEs updated: entry tables-and-persisted-names.md (row `AIConversationWorkedSubject`, count 38),
  host-duties.md (duty row: additive DDL, what happens without it, declarations, surface check, rights hook),
  installation-check.md (`missingTables`: the tolerated tables are a WARNING, `getEntityClassesWhoseMissingTableTheCodeTolerates()`),
  override-points.md (`isAccountReaderOfWorkOnSubject()`), admin-exports.md (nine new `./admin` exports, seven tabs);
  observability turn-trace-and-inspect.md (paging, RESULT, DDL and fail-open, route name); tools tool-attributes.md
  (`getAttributesOfToolName()`), worked-records.md (`$ownedRecordsOmittedCount`); decisions-and-guards owner-consent.md
  (the click binds worked records); skills-and-purposes purposes-seeded-plan-done-criteria.md (`includeWorkedOn`);
  README.md (DDL, fail-open, admin tab).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): turn-trace-and-inspect.md
  pointed the trace filter at "section 11" (it is section 10) and named a route `…/ofSubject` that does not exist (the
  route is `listConversationsOfSubject`); tables-and-persisted-names.md said thirty-seven entities; admin-exports.md said
  six tabs. No renamed or removed symbol; no other package links here.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Our updateOrder tool changes orders; the customer page should list which agent runs changed that customer" ->
    ddd-module-agents-tools-specialist -> worked-records.md (pattern 4, `AIConversationOwnedSubjectInterface`).
  - "My new closeCases tool takes caseIds; how do I make each case show the run?" -> ddd-module-agents-tools-specialist
    -> worked-records.md (pattern 2, `MCPToolWorksOnSubject`).
  - "Which runs worked on this record, and what did a run change?" -> ddd-module-agents-observability-specialist ->
    turn-trace-and-inspect.md section 10 (`findWorkOnSubject()`, `GET /{aiConversationId}/workedSubjects`).
  - "The service desk should see every agent's work on a case, not only their own runs" ->
    ddd-module-agents-specialist -> override-points.md / host-duties.md (`isAccountReaderOfWorkOnSubject()`).
  - "We updated to 0.15.2; do we need a schema change, and what breaks without it?" -> ddd-module-agents-specialist ->
    host-duties.md (worked records row: additive DDL, fail-open), installation-check.md (WARNING).
  - "The admin conversation screen should label records as 'Order' and filter steps by one record" ->
    ddd-module-agents-specialist -> admin-exports.md, then tools worked-records.md (`describeSubjectKind`, URL key `subject`).
- Findings and fixes:
  - The new table was missing from the table list and from the host duties (DDL, behaviour without the table): added.
  - The installation check's tolerated tables were undocumented: named in installation-check.md.
  - The new `./admin` exports were missing from admin-exports.md: added.
  - The rights hook `isAccountReaderOfWorkOnSubject()` was missing from override-points.md: added.
  - `getAttributesOfToolName()`, `$conversationOwnerAccountId`, `$ownedRecordsOmittedCount` named by no knowledge: named.
  - Two skill descriptions had no trigger for worked records: added within 1,024 characters.
- Open points: none.
