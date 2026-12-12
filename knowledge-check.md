# Knowledge check 2.8.0

Version: 2.8.0
Since: v2.7.0

## Changelog entries

- feat: anchored agent spaces — ONE shared space of an audience (e.g. the internal admins) and one personal space per account, opt-in per kind (`config/app/AI/agentSpaceAnchors.php`, both off). New table `AgentSpaceAnchors` (`AgentSpaceAnchor`, shipped `DBAgentSpaceAnchorModel`; record columns `recordKind` / `recordId` reserved for record spaces of a later release). `AgentSpaceAnchorsService` (host hooks: `isAccountMemberOfSharedAudience()` — default the readers of every row —, `isAccountAllowedToUsePersonalSpace()`, `findDefaultAgentSpaceKeyOfAccount()`, the builders and adopters of new spaces), `AgentSpaceKey` (`shared:<key>`, `personal`; `record:<kind>:<id>` reserved). The record kind (spaces anchored on a host record) is reserved for a later release: not configurable, a record key answers `403 feature_not_available`, a record row written by hand is refused, the list never offers it. — `ddd-module-agents-specialist` › references/agent-space-anchors.md (The pieces, Host hooks, Traps), references/config-map.md (`agentSpaceAnchors.php`), references/override-points.md (`AgentSpaceAnchorsService` row), references/tables-and-persisted-names.md; README › "Anchored spaces".
- feat: rights — members of the shared audience read the shared space and its conversations and messages (`AgentAccountRightsService::applyConversationReadRights()`); update and delete of a conversation, its messages and a space stay the owner's (`applyUpdateRightsQuery()` of `DBAIConversation`, `DBAIConversationMessage`, `DBAgentSpace`). `AgentSpacesService::requireAgentSpaceUsableByAccount()` decides an anchored space by its anchor first: another account's personal space is refused also to a reader of every row. — `ddd-module-agents-specialist` › references/agent-space-anchors.md (Rights); references/agent-space.md (Read rights: conversations and messages through `applyConversationReadRights()`, by this pass); references/override-points.md (`AgentAccountRightsService` row: a host with joins overrides `applyConversationReadRights()`, by this pass).
- feat: `AgentConversationAgentSpacesTrait` — `GET …/agentSpaces` (grouped, searchable, paged; `isAvailable`, the default key) and `POST …/{id}/moveToAgentSpace` (`AgentSpaceMovesService`: own root conversation only; personal → shared only with `confirmSharing`; 409 while a turn runs or is owed, a sub-agent runs, waking background work waits or a step waits for a click — re-checked under the move's own run claim). Start in a space by key: `AIConversationStartInAgentSpacePostRequestDto` + `findAnchoredAgentSpaceOfStartRequest()`. History filter on the conversations list: `agentSpaceId`, `agentSpaceKind`, reserved `recordKind`, `includeCountsByAgentSpace` (`countsByAgentSpace`); each row's space via `expand=agentSpace(expand=agentSpaceChoice)`. — `ddd-module-agents-specialist` › references/agent-space-anchors.md (Start, switch, history); README › "Anchored spaces".
- feat: work-time checks with the stored space and the owner, fresh at execution — the drive of an existing conversation (403), every turn start, every tool body (inline, background worker, evaluation, stored step; also refused after a move: the call was admitted for the old space) and every schedule firing (skip reason `AGENT_SPACE_NOT_USABLE`, occurrence refunded). Nothing changes while no kind is on and the table is missing. — `ddd-module-agents-specialist` › references/agent-space-anchors.md (Work checks).
- feat: data flow — in a shared space only that space's memories enter the conversation (also the memory tools); recall and connections treat a personal conversation as read by its owner alone. — `ddd-module-agents-specialist` › references/agent-space-anchors.md (Data flow between kinds).
- feat: commands `app:agent:space-anchors:ensure` (`--accountId`) and `app:agent:space-anchors:list` (`--format=json`). — `ddd-module-agents-specialist` › SKILL.md command table; references/agent-space-anchors.md (The pieces).
- feat(web): `listAgentSpaces` / `moveConversationToAgentSpace` on the conversation client (HTTP option `hasAgentSpacesRoutes`, in-memory `agentSpaces`), contract `ListedAgentSpace`, `ListedAgentSpacesPage`, `AgentSpaceKind`, `AgentSpacesQuery`, `ConversationAgentSpaceMove`; hook `useAgentSpaces` and `mapListedAgentSpacesToChoices` / `renderListedAgentSpaceIcon` in `./chat`. `AgentSpaceChip` groups by `groupLabel` and gets a search field (`isSearchable`, `onSearchTextChange`, `AGENT_SPACE_CHIP_SEARCH_FROM_SPACE_COUNT`); two text keys ("Search spaces", "No space matches."). — `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (space chip: groups, search, `useAgentSpaces`); web README (chat parts table, space chip section).
- Behaviour change (web, no code API removed): `AgentModelPicker` draws nothing with a single selectable model (one model is no choice). To keep showing it, pass the new prop `isShownWithSingleModel` (one line, the opt-back); with two or more models nothing changes. — `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (model picker props, `isShownWithSingleModel`); web README (space chip section, last line).
- Host steps (all optional): to use the anchored spaces, create the table `AgentSpaceAnchors` from the schema diff, switch the kinds on in the application's `config/app/AI/agentSpaceAnchors.php`, override `isAccountMemberOfSharedAudience()` when the audience is not "readers of every row", mount `AgentConversationAgentSpacesTrait` on the chat controller, start with `agentSpaceKey`, set `hasAgentSpacesRoutes` and mount `AgentSpaceChip` with `useAgentSpaces()`; run `app:agent:space-anchors:ensure` once. A host that overrides `applyNonAdminAccountCondition()` with joins adds the shared spaces in `applyConversationReadRights()`. Re-run the text export for the two new keys. — `ddd-module-agents-specialist` › references/agent-space-anchors.md (Host hooks, Start, switch, history, Web); README › "Anchored spaces"; web README.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENT_SPACE_CHIP_SEARCH_FROM_SPACE_COUNT` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AIConversationAgentSpaceMovePostRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationAgentSpaceMovePostRequestDto.php | left out: *RequestDto |
| `AIConversationAgentSpaceMovePostResponseDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationAgentSpaceMovePostResponseDto.php | left out: *ResponseDto |
| `AIConversationSchedulesService::OCCURRENCE_SKIP_REASON_AGENT_SPACE_NOT_USABLE` | src/Domain/AI/Services/Conversations/AIConversationSchedulesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AIConversationStartInAgentSpacePostRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStartInAgentSpacePostRequestDto.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AIConversationsGetRequestDto::$agentSpaceId` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationsGetRequestDto.php | left out: *RequestDto |
| `AIConversationsGetRequestDto::$agentSpaceKind` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationsGetRequestDto.php | left out: *RequestDto |
| `AIConversationsGetRequestDto::$includeCountsByAgentSpace` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationsGetRequestDto.php | left out: *RequestDto |
| `AIConversationsGetRequestDto::$recordKind` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationsGetRequestDto.php | left out: *RequestDto |
| `AIConversationsGetResponseDto::$countsByAgentSpace` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationsGetResponseDto.php | left out: *ResponseDto |
| `AIConversationsService::countVisibleToCustomerByAgentSpace()` | src/Domain/AI/Services/Conversations/AIConversationsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AIConversationsService::findAccountIdOfConversationId()` | src/Domain/AI/Services/Conversations/AIConversationsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AIConversationsService::findAgentSpaceIdOfConversationId()` | src/Domain/AI/Services/Conversations/AIConversationsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AIConversationsService::findAllVisibleToCustomerInAgentSpaces()` | src/Domain/AI/Services/Conversations/AIConversationsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentAccountRightsService::applyConversationReadRights()` | src/Domain/AI/Services/Conversations/Rights/AgentAccountRightsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentConversationAgentSpacesTrait` | src/Presentation/Api/Agents/Conversations/Controller/AgentConversationAgentSpacesTrait.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentMemoriesService::keepOnlyMemoriesFitForConversationSpaceId()` | src/Domain/AI/Services/Conversations/Memories/AgentMemoriesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpace::$agentSpaceChoice` | src/Domain/AI/Entities/AgentSpaces/AgentSpace.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpace::loadAgentSpaceChoice()` | src/Domain/AI/Entities/AgentSpaces/AgentSpace.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchor` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceAnchor.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchors` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceAnchors.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsConfiguration` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceAnchorsConfiguration.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsService` | src/Domain/AI/Services/AgentSpaces/AgentSpaceAnchorsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceChoice` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceChoice.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceChoiceGroup` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentSpaceChoices` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceChoices.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceChoicesPage` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceChoicesPage.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceConversationCount` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceConversationCount.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceConversationCounts` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceConversationCounts.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceConversationsFilter` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceConversationsFilter.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceKey` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceKey.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceKind` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentSpaceMovesService` | src/Domain/AI/Services/AgentSpaces/AgentSpaceMovesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpacesGetRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AgentSpacesGetRequestDto.php | left out: *RequestDto |
| `AgentSpacesGetResponseDto` | src/Presentation/Api/Agents/Conversations/Dtos/AgentSpacesGetResponseDto.php | left out: *ResponseDto |
| `AgentSpacesQuery` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `ConversationAgentSpaceMove` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `DBAIConversations::countVisibleToCustomerByAgentSpaceId()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversations.php | left out: DB* |
| `DBAIConversations::findAllVisibleToCustomerInAgentSpaces()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversations.php | left out: DB* |
| `DBAIConversations::restrictToAgentSpaces()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversations.php | left out: DB* |
| `DBAgentSpace::findSharedAgentSpaceIdsReadableByAccount()` | src/Domain/AI/Repo/DB/AgentSpaces/DBAgentSpace.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `DBAgentSpaceAnchor` | src/Domain/AI/Repo/DB/AgentSpaces/Anchors/DBAgentSpaceAnchor.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `DBAgentSpaceAnchorModel` | src/Domain/AI/Repo/DB/AgentSpaces/Anchors/DBAgentSpaceAnchorModel.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `DBAgentSpaceAnchors` | src/Domain/AI/Repo/DB/AgentSpaces/Anchors/DBAgentSpaceAnchors.php | left out: DB* |
| `ListedAgentSpace` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `ListedAgentSpacesPage` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `UseAgentSpacesOptions` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `UseAgentSpacesResult` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `WireAgentSpaceChoice` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `WireAgentSpacesResponse` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `WireConversationAgentSpaceMoveResponse` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `app:agent:space-anchors:ensure` | src/Symfony/Commands/Agents/AgentSpaceAnchorsEnsureCommand.php | .claude/skills/ddd-module-agents-specialist/SKILL.md |
| `app:agent:space-anchors:list` | src/Symfony/Commands/Agents/AgentSpaceAnchorsListCommand.php | .claude/skills/ddd-module-agents-specialist/SKILL.md |
| `filterAgentSpaceChoices` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `groupAgentSpaceChoices` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `mapListedAgentSpacesToChoices` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `mapWireAgentSpaceChoice` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `renderListedAgentSpaceIcon` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `useAgentSpaces` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-specialist`: with the feature
  a routing row (anchored spaces) and the two commands in the command table; by this pass its description (1014 of
  1024 characters, no `#`) says "agent spaces (shared admin, personal, move, history filter)" in place of "the agent
  space" (to make room: "the installation checklist" → "the installation", "; access hooks refuse by default" and
  "backfills" left the description; their rows and the trigger "an admin route answers 403" remain).
  `ddd-module-agents-widgets-specialist`: chat-window-parts.md gains the space chip's groups and search, `useAgentSpaces`
  and `isShownWithSingleModel` (its description already names the space chip and the model picker).
- References and READMEs updated: with the feature — `ddd-module-agents-specialist` › references/agent-space-anchors.md
  (new: pieces, rights, host hooks, start/switch/history, work checks, data flow, web, traps), config-map.md,
  override-points.md (`AgentSpaceAnchorsService`), tables-and-persisted-names.md, source-ownership.tsv;
  `ddd-module-agents-widgets-specialist` › chat-window-parts.md; README › "Anchored spaces"; web README. By this pass —
  references/agent-space.md, "Read rights": the conversation and message read rule
  `AgentAccountRightsService::applyConversationReadRights()` (owner rule OR a shared space of the account's audience),
  writes keep the owner rule, the override for hosts with joins; override-points.md, `AgentAccountRightsService` row:
  the same override. CHANGELOG `## Unreleased`: the model-picker entry reworded from `feat(web)!` to a behaviour change of a
  minor release (no code API removed) with the one-line opt-back `isShownWithSingleModel`; the record kind stated as
  reserved (not configurable, a record key answers `403 feature_not_available`, a hand-written record row is refused,
  never listed). Checked against the diff since v2.7.0: host steps complete (table from the schema diff, kinds in
  `config/app/AI/agentSpaceAnchors.php`, `isAccountMemberOfSharedAudience()` override, `AgentConversationAgentSpacesTrait`
  mount, start with `agentSpaceKey`, web `hasAgentSpacesRoutes` + `AgentSpaceChip` with `useAgentSpaces()`,
  `app:agent:space-anchors:ensure`, text export of the two new keys "Search spaces" / "No space matches."); checked in the
  code: `DBAIConversation::applyUpdateRightsQuery()` switches to `applyAccountReadRights()` (owner rule) for writes;
  `applyConversationReadRights()` falls back to the owner rule when the host's account condition joins tables;
  `AgentSpaceMovesService` refuses a record target with `feature_not_available`.
- `ddd-standards`: no own token or link format, no secret, no env variable; the new settings are the config file
  `AI.agentSpaceAnchors` (read through `AgentSpaceAnchorsConfiguration::current()`).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): nothing renamed or
  removed. The model picker's former "always drawn" behaviour was not stated elsewhere; agent-space.md's read-rights
  section described the owner rule only for spaces and now names the conversation rule. No other package links the
  changed sections.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "Give admins a shared team space for the
  agent" → `ddd-module-agents-specialist` (description "agent spaces (shared admin, personal, …)", routing row "A shared
  admin space and personal spaces") › references/agent-space-anchors.md, The pieces and Host hooks. "Filter the
  conversation history by space" → same skill ("history filter") › agent-space-anchors.md, Start, switch, history
  (`agentSpaceId`, `agentSpaceKind`, `includeCountsByAgentSpace`). "Move a conversation to another space" → same skill
  ("move") › agent-space-anchors.md, Start, switch, history (`moveToAgentSpace`, `confirmSharing`, 409); web side
  `ddd-module-agents-widgets-specialist` › chat-window-parts.md (`useAgentSpaces().moveConversation`). "Can a colleague
  in the shared space read my conversation, and can a host with an account hierarchy keep that?" → same skill ›
  agent-space-anchors.md, Rights; agent-space.md, Read rights (`applyConversationReadRights()`). "The model picker
  disappeared after the update" → `ddd-module-agents-widgets-specialist` › chat-window-parts.md
  (`isShownWithSingleModel`).
