# Knowledge check 3.6.0

Version: 3.6.0
Since: v3.5.2

## Changelog entries

- **The agent's chronicle**: one entry per area and period (day, ISO week, month, year) with numbers and records the host's area sources (`ChronicleAreaInterface`) read from the database, and the headline, prose, attention items and importance a model writes from them (`ChronicleWriterService`, prompt `AI.Chronicle.NodeText`); the overall entry across the areas; roll-ups from the shorter periods. The agent reads it with the skill `Agent.Chronicle` (`AgentChronicleMCPPackage`: `listChronicleNodes`, `getChronicleNode`, `writeDueChronicleNodes` in the scheduled run; new right `useAgentChronicle`, superadmins by default) and in the local situation, which now carries the chronicle block by default (`ChronicleSituationService`). Admin endpoints `ChronicleNodesControllerTrait` (`GET /areas`, `/list`, `/{chronicleNodeId}`), web screens `AgentChronicleScreen` / `AgentChronicleEntryScreen` on `createAgentChronicleApi()`, commands `app:agent:chronicle:write`, `:backfill`, `:install-schedule`, `:show-situation`, settings `config/app/AI/chronicle.php`, table `ChronicleNodes`. Read rights per area: `AgentAccountRightsService::isAccountReaderOfChronicleArea()` (default: the readers of every agent row). Off until the host registers an area source. — skill `ddd-module-agents-context-specialist` › references/chronicle.md (area sources, writer, settings, rights, tools and situation block, admin endpoints and screens, commands and the daily run, table, traps); SKILL.md service-map and routing rows; the commands in `ddd-module-agents-specialist` SKILL.md command table; the web exports in `ddd-module-agents-specialist` › references/admin-exports.md › Chronicle and the trait row in admin-views.md; settings row in config-map.md; table row in tables-and-persisted-names.md; README › "Chronicle: the agent's diary per area and period"; the agent-facing skill `config/app/AI/Skills/Agent/Chronicle.md`
- **The screen catalog of `Agent.UI` reads the host's table of screens** (`AI.agentUI.screenRoutes`, `screenRecordEntityClasses`): area key and name of a route, and the record of a record screen read with the caller's rights and described by its `name` or `title` (`AgentUIScreenRoute`, `AgentUIScreenRoutes`, `AgentUIScreenRecord`). Empty by default: a host that set nothing sees the route as the area, as before. — skill `ddd-module-agents-tools-specialist` › references/agent-ui-and-system-tools.md › "The host provides" item 2 (the table of screens, matching rules, record description, override points); SKILL.md routing row of Agent.UI (now names `screenRoutes` / `screenRecordEntityClasses`); README › Agent.UI bullet (added in this pass); the docblock of `config/app/AI/agentUI.php`
- **Audit of writing tool calls** (`AgentWriteToolCall`, table `AgentWriteToolCalls`): with `AI.writeToolCallAudit.enabled` (off by default) every finished write or delete call of an admin-audience tool leaves a row from the executor's hook; the capture of record changes leaves the table out. — skill `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md › "The audit of writing tool calls"; SKILL.md routing row (added in this pass); settings row in `ddd-module-agents-specialist` › references/config-map.md, table row in tables-and-persisted-names.md; README › "Audit of writing tool calls"
- **`app:agent:owner-facing-text-translations`** creates the app translations of the texts the package writes in the agent's name (`AgentOwnerFacingTextCatalog`) by key string; registered only beside `mgamadeus/ddd-common-translations`. — skill `ddd-module-agents-specialist` SKILL.md command table and references/host-duties.md (the stop-text row: the catalog, `VALUES`, `HINTS`, the registration condition); `ddd-module-agents-loop-specialist` › references/run-claims-release-and-recovery.md › "The stop text is the platform's" (pointer added in this pass); the suggestion in composer.json

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AISkill::AGENT_CHRONICLE` | src/Domain/AI/Entities/Skills/AISkill.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `AgentAIPromptNames::APP_AI_CHRONICLE_NODE_TEXT` | src/Domain/AI/Entities/Conversations/Agent/Prompts/AgentAIPromptNames.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `AgentAIUsageScope::AI_CHRONICLE_WRITE_NODE` | src/Domain/AI/Entities/Conversations/Usage/AgentAIUsageScope.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `AgentAIUsageScope::ENVELOPE_AI_CHRONICLE_WRITE` | src/Domain/AI/Entities/Conversations/Usage/AgentAIUsageScope.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `AgentAccountRights::USE_AGENT_CHRONICLE` | src/Domain/AI/Entities/Conversations/Entitlements/AgentAccountRights.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `AgentAccountRightsService::isAccountReaderOfChronicleArea()` | src/Domain/AI/Services/Conversations/Rights/AgentAccountRightsService.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `AgentChronicleMCPPackage` | src/Presentation/Mcp/Client/Agents/AgentChronicleMCPPackage.php | .claude/skills/ddd-module-agents-context-specialist/SKILL.md |
| `AgentOwnerFacingTextCatalog` | src/Domain/AI/Entities/Conversations/OwnerFacingTexts/AgentOwnerFacingTextCatalog.php | .claude/skills/ddd-module-agents-specialist/SKILL.md |
| `AgentUIScreenCatalogService::DISPLAY_NAME_PROPERTIES` | src/Domain/AI/Services/ClientTools/AgentUIScreenCatalogService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-ui-and-system-tools.md |
| `AgentUIScreenCatalogService::describeRecord()` | src/Domain/AI/Services/ClientTools/AgentUIScreenCatalogService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-ui-and-system-tools.md |
| `AgentUIScreenCatalogService::findEntityClassOfRecordKind()` | src/Domain/AI/Services/ClientTools/AgentUIScreenCatalogService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-ui-and-system-tools.md |
| `AgentUIScreenCatalogService::getScreenRoutes()` | src/Domain/AI/Services/ClientTools/AgentUIScreenCatalogService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-ui-and-system-tools.md |
| `AgentUIScreenRecord` | src/Domain/AI/Entities/ClientTools/AgentUIScreenRecord.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-ui-and-system-tools.md |
| `AgentUIScreenRoute` | src/Domain/AI/Entities/ClientTools/AgentUIScreenRoute.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-ui-and-system-tools.md |
| `AgentUIScreenRoutes` | src/Domain/AI/Entities/ClientTools/AgentUIScreenRoutes.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-ui-and-system-tools.md |
| `AgentWriteToolCall` | src/Domain/AI/Entities/Conversations/WriteToolCalls/AgentWriteToolCall.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentWriteToolCalls` | src/Domain/AI/Entities/Conversations/WriteToolCalls/AgentWriteToolCalls.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentWriteToolCallsService` | src/Domain/AI/Services/Conversations/WriteToolCalls/AgentWriteToolCallsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md |
| `AgentsModule::APP_TRANSLATIONS_COMMAND_NAMESPACE` | src/Modules/Agents/AgentsModule.php | .claude/skills/ddd-module-agents-specialist/references/host-duties.md |
| `AgentsModule::APP_TRANSLATIONS_LIBRARY_CLASS` | src/Modules/Agents/AgentsModule.php | .claude/skills/ddd-module-agents-specialist/references/host-duties.md |
| `ArgusChronicleNodeText` | src/Domain/AI/Repo/Argus/Chronicles/ArgusChronicleNodeText.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleArea` | src/Domain/AI/Entities/Chronicles/ChronicleArea.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleAreaInterface` | src/Domain/AI/Interfaces/ChronicleAreaInterface.php | .claude/skills/ddd-module-agents-context-specialist/SKILL.md |
| `ChronicleAreas` | src/Domain/AI/Entities/Chronicles/ChronicleAreas.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleAreasGetResponseDto` | src/Presentation/Api/Admin/Chronicles/Dtos/ChronicleAreasGetResponseDto.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleAreasService` | src/Domain/AI/Services/Chronicles/ChronicleAreasService.php | .claude/skills/ddd-module-agents-context-specialist/SKILL.md |
| `ChronicleAttention` | src/Domain/AI/Entities/Chronicles/ChronicleAttention.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleCommandTrait` | src/Symfony/Commands/Agents/Chronicles/ChronicleCommandTrait.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleFact` | src/Domain/AI/Entities/Chronicles/ChronicleFact.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleFactSheet` | src/Domain/AI/Entities/Chronicles/ChronicleFactSheet.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleFactSheetSection` | src/Domain/AI/Entities/Chronicles/ChronicleFactSheetSection.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleFactSheetSections` | src/Domain/AI/Entities/Chronicles/ChronicleFactSheetSections.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleFacts` | src/Domain/AI/Entities/Chronicles/ChronicleFacts.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNode` | src/Domain/AI/Entities/Chronicles/ChronicleNode.php | .claude/skills/ddd-module-agents-context-specialist/SKILL.md |
| `ChronicleNodeGetRequestDto` | src/Presentation/Api/Admin/Chronicles/Dtos/ChronicleNodeGetRequestDto.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNodeGetResponseDto` | src/Presentation/Api/Admin/Chronicles/Dtos/ChronicleNodeGetResponseDto.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNodeText` | src/Domain/AI/Entities/Chronicles/ChronicleNodeText.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNodeWriteResult` | src/Domain/AI/Entities/Chronicles/ChronicleNodeWriteResult.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNodeWriteResults` | src/Domain/AI/Entities/Chronicles/ChronicleNodeWriteResults.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNodes` | src/Domain/AI/Entities/Chronicles/ChronicleNodes.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNodesControllerTrait` | src/Presentation/Api/Admin/Chronicles/ChronicleNodesControllerTrait.php | .claude/skills/ddd-module-agents-context-specialist/SKILL.md |
| `ChronicleNodesGetRequestDto` | src/Presentation/Api/Admin/Chronicles/Dtos/ChronicleNodesGetRequestDto.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNodesGetResponseDto` | src/Presentation/Api/Admin/Chronicles/Dtos/ChronicleNodesGetResponseDto.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNodesListRequestDto` | src/Presentation/Mcp/Client/Agents/Dtos/ChronicleNodesListRequestDto.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNodesService` | src/Domain/AI/Services/Chronicles/ChronicleNodesService.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleNodesWriteDueRequestDto` | src/Presentation/Mcp/Client/Agents/Dtos/ChronicleNodesWriteDueRequestDto.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChroniclePeriod` | src/Domain/AI/Entities/Chronicles/ChroniclePeriod.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleReference` | src/Domain/AI/Entities/Chronicles/ChronicleReference.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleReferences` | src/Domain/AI/Entities/Chronicles/ChronicleReferences.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `ChronicleSituationService` | src/Domain/AI/Services/Chronicles/ChronicleSituationService.php | .claude/skills/ddd-module-agents-context-specialist/SKILL.md |
| `ChronicleWriterService` | src/Domain/AI/Services/Chronicles/ChronicleWriterService.php | .claude/skills/ddd-module-agents-context-specialist/SKILL.md |
| `DBAgentWriteToolCall` | src/Domain/AI/Repo/DB/Conversations/WriteToolCalls/DBAgentWriteToolCall.php | left out: DB* |
| `DBAgentWriteToolCallModel` | src/Domain/AI/Repo/DB/Conversations/WriteToolCalls/DBAgentWriteToolCallModel.php | left out: DB*Model |
| `DBAgentWriteToolCalls` | src/Domain/AI/Repo/DB/Conversations/WriteToolCalls/DBAgentWriteToolCalls.php | left out: DB* |
| `DBChronicleNode` | src/Domain/AI/Repo/DB/Chronicles/DBChronicleNode.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `DBChronicleNodeModel` | src/Domain/AI/Repo/DB/Chronicles/DBChronicleNodeModel.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `DBChronicleNodes` | src/Domain/AI/Repo/DB/Chronicles/DBChronicleNodes.php | left out: DB* |
| `app:agent:chronicle:backfill` | src/Symfony/Commands/Agents/Chronicles/AgentChronicleBackfillCommand.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `app:agent:chronicle:install-schedule` | src/Symfony/Commands/Agents/Chronicles/AgentChronicleInstallScheduleCommand.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `app:agent:chronicle:show-situation` | src/Symfony/Commands/Agents/Chronicles/AgentChronicleShowSituationCommand.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `app:agent:chronicle:write` | src/Symfony/Commands/Agents/Chronicles/AgentChronicleWriteCommand.php | .claude/skills/ddd-module-agents-context-specialist/references/chronicle.md |
| `app:agent:owner-facing-text-translations` | src/Symfony/Commands/Agents/Translations/AgentOwnerFacingTextTranslationsCommand.php | .claude/skills/ddd-module-agents-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. Descriptions checked (all ≤ 1024 characters, no
  `#`):
  - `ddd-module-agents-context-specialist`: already names "a host adds memory, goals or a chronicle (daily diary per
    area)"; SKILL.md routes to references/chronicle.md. No change.
  - `ddd-module-agents-tools-specialist`: did not surface the screen catalog. Added "Agent.UI screen catalog
    (screenRoutes)" and the trigger "the agent names the wrong screen or record"; the Agent.UI routing row now names
    the table of screens (`AI.agentUI.screenRoutes`, `screenRecordEntityClasses`).
  - `ddd-module-agents-observability-specialist`: did not surface the audit. Added "the write tool-call audit
    (AgentWriteToolCalls)" and the trigger "which writes the agent made (audit)"; new routing row to
    turn-trace-and-inspect.md › The audit of writing tool calls.
  - `ddd-module-agents-specialist`: added "chronicle" to the ./admin screens, "owner-facing text translations" to the
    commands and the trigger "the stop text stays English". To stay under the limit, shortened wording only (agent
    spaces detail list, "event or file-change tables grow" → "tables grow", tools: "mail attachment" / "where generated
    images land" dropped, observability: "file counts do not add up", "its judge costs a lot", "a host pins" dropped;
    those topics stay in the bodies and their routing rows).
- References and READMEs updated: README.md (Agent.UI bullet: the table of screens);
  `ddd-module-agents-loop-specialist` › references/run-claims-release-and-recovery.md (the stop text: the translations
  command). The builder's commit already added chronicle.md, the audit section, the agent-ui catalog item, the admin
  exports/views, config-map, tables, host-duties, source-ownership rows and the README sections.
- Checked against the code: the command options in chronicle.md and the command table match the `addOption()` calls
  (`--due`, `--interval`, `--date`, `--areas`, `--rewrite`, `--model`; backfill `--from`, `--to`, `--rollupsOnly`,
  `--noRollups`; install-schedule `--accountId`, `--approvedByAccountId`, `--fireNow`; translations `--dryRun`,
  `--expectDatabase`); `useAgentChronicle` is mapped to `Role::SUPERADMIN` in `config/app/AI/accountRights.php`;
  `writeDueChronicleNodes` requires `operatePlatform` and runs as a background job; the trait's access hook is
  `throwForbiddenUnlessChronicleAccessAllowed()`; the screen table matches numeric ids only (`[1-9][0-9]*`, capped
  digits) and the longest pattern wins; the audit skips READ and WORKSPACE effects only (a tool without a declared
  effect is audited), arguments cut at 120 / 2,000 characters. All as documented.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed in the diff. The earlier wording "a same-path subclass of `describeScreen()` maps a route to an area" was
  replaced in the builder's commit; `describeScreen` is named nowhere else. "Chronicle" elsewhere in the skills means
  the sandbox chronicle of the inspect view (`AgentInspectSandboxChronicle`), a different thing; no contradiction.
- ddd-standards: no token, link or HMAC format (the only hash is `md5` inside `ArgusChronicleNodeText::uniqueKey()`, a
  cache key); no secret, no env variable; the new settings (`AI.chronicle`, `AI.writeToolCallAudit`,
  `AI.agentUI.screenRoutes` / `screenRecordEntityClasses`) are config files read with `Config::getSetting()`.
  No violation found.
- Trigger questions (a fresh session picks the right skill):
  - Chronicle: "The agent should keep a daily diary of what happened on the platform per area and read it each
    morning — how do we register our areas?" → `ddd-module-agents-context-specialist` (references/chronicle.md ›
    area sources). "The chronicle tab shows no entries for our support team lead." →
    same skill, chronicle.md › Rights (`isAccountReaderOfChronicleArea()`).
  - Screen catalog: "The agent says the owner is on `/orders/812` instead of naming the order screen and the order."
    → `ddd-module-agents-tools-specialist` (references/agent-ui-and-system-tools.md › the table of screens
    `AI.agentUI.screenRoutes`, `screenRecordEntityClasses`).
  - Write audit: "We need a list of every write the agent made through admin tools, also refused ones." →
    `ddd-module-agents-observability-specialist` (turn-trace-and-inspect.md › The audit of writing tool calls,
    `AI.writeToolCallAudit.enabled`).
  - Translations command: "After the owner stops a turn the agent's stop message is English in a German app." →
    `ddd-module-agents-specialist` (command table, host-duties.md stop-text row:
    `app:agent:owner-facing-text-translations` beside mgamadeus/ddd-common-translations).
