# Knowledge check 3.12.0

Version: 3.12.0
Since: v3.11.0

## Changelog entries

- **The personal space beside an application's own spaces, with a working context.** An application whose agent spaces are anchored on an entity of its own (projects, locations) switches the PERSONAL kind on next to them with the new setting `personal.besideApplicationSpaces` of `AI.agentSpaceAnchors` (default false; `AgentSpaceAnchorsConfiguration::isPersonalBesideApplicationSpaces()`). The shared kind stays off. With it: - a start without a key stays in the application's own space (`AgentSpaceAnchorsService::findDefaultAgentSpaceKeyOfAccount()` answers null; the personal space only with `agentSpaceKey=personal`); - a conversation of the personal space may carry a WORKING CONTEXT, one of the application's spaces the owner is looking at: `AIConversation::$workingContextAgentSpaceId` (new nullable column). It is set at the start (`workingContextAgentSpaceId` of `AIConversationStartWithMessagePostRequestDto`, query), by the new route `POST …/{id}/workingContext?workingContextAgentSpaceId=` of `AgentConversationAgentSpacesTrait` (`changeAIConversationWorkingContext()`, `AIConversationWorkingContextPostRequestDto` / `AIConversationWorkingContextPostResponseDto`; without the id it clears) and by a move from an application space; refused with 403 `feature_not_available`, 409 before the column exists, 400 for a conversation outside its owner's personal space or a shared / personal space as context, 403 for a space the owner may not use; - the new `AgentWorkingContextsService` checks the context for the conversation's owner at EVERY use, through the application's own space-access hook `AgentSpacesService::requireAgentSpaceUsableByAccount()`, fail closed (`AgentWorkingContext`: `NONE` / `AVAILABLE` / `UNAVAILABLE`). Available: the application's tools whose request declares the space argument default to it (`findAgentSpaceFillingToolArgumentsOfCall()`, asked by the executor); the package's own tools (memories, schedules, tasks, goals, mandates) keep the personal space (`isToolArgumentDefaultKeptOnConversationAgentSpace()`). Unavailable: no default. The model reads one tail line `[SIGNAL:working-context]` (`AgentModelInputTailEntry::KIND_WORKING_CONTEXT`, `buildWorkingContextTailText()`, `describeWorkingContextAgentSpaceForTheModel()`): the space's label, or that it is unavailable (without its name); - memories, recall, files, connections and the read rights follow the personal space; with the setting on, `AgentAccountRightsService::applyConversationReadRights()` also keeps the conversations of OTHER accounts' personal spaces out of every reader's rule but a reader of every row, whatever the application's `applyNonAdminAccountCondition()` adds; - a conversation of an application space the owner may still use moves into the personal space (`moveToAgentSpace?agentSpaceKey=personal`); that space becomes its working context (`AIConversationAgentSpaceMovePostResponseDto::$workingContextAgentSpaceId`). Nothing moves from the personal space into an application space; - `ContinueInPersonalSpace` (offered in an application space, which others read) carries `workingContextAgentSpaceId`; the web hook `startConversationInPersonalSpace(ownerText, options)` receives it (`AgentsPersonalSpaceStartOptions`). — `ddd-module-agents-specialist` › references/agent-space-anchors.md (section "The personal space beside the host's own spaces (working context)", the pieces table, host hooks, rights), config-map.md, agent-space.md (`requireAgentSpaceUsableByAccount()` as the working-context check), override-points.md (`AgentWorkingContextsService`); the model line: `ddd-module-agents-context-specialist` › references/what-the-model-sees.md; the widget field: `ddd-module-agents-widgets-specialist` › references/widget-classes-and-wire-names.md
- Web: `AgentsConversation.workingContextAgentSpaceId`, `startConversation({ …, workingContextAgentSpaceId })`, the optional `changeConversationWorkingContext()` (HTTP binding: with `hasAgentSpacesRoutes`), `ConversationWorkingContextChange`, `ConversationAgentSpaceMove.workingContextAgentSpaceId`, the widget field `workingContextAgentSpaceId`. All optional: a host that builds these objects itself is unchanged. — web/README.md (agent spaces section, the working-context paragraph); `ddd-module-agents-specialist` › references/agent-space-anchors.md; widget docs web/src/…/ContinueInPersonalSpaceConversationWidget.md

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversation::$workingContextAgentSpaceId` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AIConversationAgentSpaceMovePostResponseDto::$workingContextAgentSpaceId` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationAgentSpaceMovePostResponseDto.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AIConversationStartWithMessagePostRequestDto::$workingContextAgentSpaceId` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStartWithMessagePostRequestDto.php | left out: *RequestDto |
| `AIConversationWorkingContextPostRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationWorkingContextPostRequestDto.php | left out: *RequestDto |
| `AIConversationWorkingContextPostResponseDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationWorkingContextPostResponseDto.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentConversationAgentSpacesTrait::changeAIConversationWorkingContext()` | src/Presentation/Api/Agents/Conversations/Controller/AgentConversationAgentSpacesTrait.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentModelInput::$workingContextTailText` | src/Domain/AI/Entities/Conversations/Agent/AgentModelInput.php | .claude/skills/ddd-module-agents-context-specialist/references/what-the-model-sees.md |
| `AgentModelInput::workingContextTailHint()` | src/Domain/AI/Entities/Conversations/Agent/AgentModelInput.php | .claude/skills/ddd-module-agents-context-specialist/references/what-the-model-sees.md |
| `AgentModelInputTailEntry::KIND_WORKING_CONTEXT` | src/Domain/AI/Entities/Conversations/Agent/Context/AgentModelInputTailEntry.php | .claude/skills/ddd-module-agents-context-specialist/references/what-the-model-sees.md |
| `AgentSpaceAnchorsConfiguration::isPersonalBesideApplicationSpaces()` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceAnchorsConfiguration.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentWorkingContext` | src/Domain/AI/Entities/AgentSpaces/WorkingContexts/AgentWorkingContext.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentWorkingContextSchemaService` | src/Domain/AI/Services/AgentSpaces/AgentWorkingContextSchemaService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentWorkingContextsService` | src/Domain/AI/Services/AgentSpaces/AgentWorkingContextsService.php | .claude/skills/ddd-module-agents-context-specialist/references/what-the-model-sees.md |
| `ContinueInPersonalSpaceConversationWidget::$workingContextAgentSpaceId` | src/Domain/AI/Entities/Conversations/Widgets/ContinueInPersonalSpaceConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `DBAIConversation::getAddedColumnsSchemaService()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversation.php | left out: DB* |
| `DBAIConversationModel::$workingContextAgentSpaceId` | src/Domain/AI/Repo/DB/Conversations/DBAIConversationModel.php | left out: DB* |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-specialist` updated: the
  description already named "working context"; this pass added "personal beside host project spaces" (and shortened
  three phrases to stay at 1,024 characters, strict YAML parse checked), so a host developer asking for a personal chat
  next to the application's project spaces routes there; the routing table row (SKILL.md) points at
  agent-space-anchors.md. `ddd-module-agents-context-specialist` (what-the-model-sees.md) and
  `ddd-module-agents-widgets-specialist` (widget-classes-and-wire-names.md) updated by the change; their descriptions
  need no new trigger (one tail line, one widget field).
- References and READMEs updated: agent-space-anchors.md (new section, pieces table, host hooks; this pass: the Rights
  section states that the exclusion of other accounts' personal spaces is part of `applyConversationReadRights()` only,
  not of `applyConversationReadRightsOfReader()`, and the section "What stays personal" says what the search and the
  recall across spaces rely on: the host's `findSearchableAgentSpaceIds()` never listing another account's personal
  space), config-map.md, agent-space.md, override-points.md (this pass: `AgentSpaceAnchorsService` default space is
  none with `personal.besideApplicationSpaces`), what-the-model-sees.md, widget-classes-and-wire-names.md, web/README.md,
  the widget's .md, CHANGELOG `## Unreleased` with adoption steps (the DDL column named with type, null, no index, no
  foreign key; code before schema).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. Checked with grep -R over .claude/skills, web/README.md and the web docs: "a host with anchored spaces of its
  own keeps the kinds off" no longer stands alone — agent-space-anchors.md intro now says such a host keeps the SHARED
  kind off and may switch PERSONAL on beside its spaces; `findDefaultAgentSpaceKeyOfAccount()` is documented with the
  null answer in the hooks table and (this pass) override-points.md; the move rule "only between anchored spaces" is
  extended in agent-space-anchors.md ("Moves"). The rights statement "the rule also holds on the reader path of the
  search and the recall" was true only for the base rule; corrected (see References). ddd-standards: the new key
  `personal.besideApplicationSpaces` is read through `AgentSpaceAnchorsConfiguration::current()` = `Config::get('AI.agentSpaceAnchors')`
  like its sibling keys (`enabled`, `name`, `icon`, `audienceKey`); it is a config-file setting, never env, so the
  hard part of the standard holds and it matches the existing file. The standard's reader is `Config::getSetting()`
  (per-key merge of application over package default); with `Config::get()` the whole-file rule applies: a host file
  copied before 3.12.0 lacks the key and gets false (the documented default), which is the intended behaviour. Moving
  the whole class to `getSetting()` is a separate follow-up (it changes the defaults of a host's partial file for all
  keys), not a blocker for this release. No own token, HMAC or secret format in the diff.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  1. "We have project spaces of our own; how do we give each person a personal chat next to them, with the project
     they are looking at as context?" → `ddd-module-agents-specialist` (description: "personal beside host project
     spaces, working context") › agent-space-anchors.md, "The personal space beside the host's own spaces".
  2. "Why does the agent in a personal conversation suddenly default its tool calls to project 61, and where does the
     [SIGNAL:working-context] line come from?" → `ddd-module-agents-specialist` (working context) › agent-space-anchors.md;
     the tail line in `ddd-module-agents-context-specialist` › what-the-model-sees.md.
