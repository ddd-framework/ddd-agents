# Knowledge check 2.8.1

Version: 2.8.1
Since: v2.8.0

## Changelog entries

- fix(security): a security fix of this patch release, no code API removed and no host change required (the commit is marked `!` for the changed behaviour of a reader). The write routes of a conversation checked only the read rights. Since 2.8.0 a member of a shared space reads the conversations of colleagues in that space, and with that could also write into them: post a message, inject a signal, retry, stop a turn or a background job, rename, delete, change the model, answer a client tool request or a step confirmation, and continue the conversation in a voice call. Every one of these paths now resolves the conversation under the write rights (the owner rule) before any model call or side effect, and answers 404 to a caller who may only read it (`AIConversationsService::findWritableByCustomer()`, `findUnderUpdateRights()`, the hook `findWritableConversation()` of the chat traits; the customer branch of `findConversationToDrive()`). Exposed: only installations with the shared kind of anchored spaces switched on (2.8.0), and only to members of its audience; conversations outside a shared space were never affected. Hosts need no action beyond the update; a host that overrode `findConversationOfInjectedSignal()` or another conversation lookup of a write route (e.g. a route of its own that resolves through `findVisibleConversation()` before writing) keeps its own rule and checks that it is no wider than the owner (`findWritableConversation()`). — `ddd-module-agents-specialist` › references/agent-space-anchors.md (Rights › "Write routes and drives"), references/agent-space.md (Read rights, by this pass), references/override-points.md (`findConversationOfInjectedSignal()`, `findWritableConversation()` rows), references/host-duties.md (stop takes the write rights, by this pass), SKILL.md routing row of the anchored spaces (by this pass); `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (model change answers 404 via `findWritableByCustomer()`).
- fix: `app:agent:check-installation` (`missingTables`) requires the table `AgentSpaceAnchors` only while a kind of `config/app/AI/agentSpaceAnchors.php` is switched on (`AgentFeatureTableConditionProviderService`): with every kind off a missing table is not named (it was BLOCKING), with a kind on it stays BLOCKING. — `ddd-module-agents-specialist` › references/installation-check.md (`missingTables`, not required while every kind is off), references/agent-space-anchors.md (`AgentFeatureTableConditionProviderService::AGENT_SPACE_ANCHORS_FEATURE_DESCRIPTION`).
- fix(web): the automatic icon-only mode of `AgentSpaceChip` measures the composer's whole row — the closest ancestor with `AGENTS_COMPOSER_ROW_ATTRIBUTE` (`data-agents-composer-row`, set by `ConversationMessageInput` on its bottom action row and its root), else the chip's parent — not the group of chips it sits in; a chip in a start group beside other chips no longer turns icon-only on a desktop. An explicit `isIconOnly` still wins. A host with a composer of its own sets the attribute on its toolbar. — `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (`isIconOnly`, `iconOnlyBelowRowWidth` row: `AGENTS_COMPOSER_ROW_ATTRIBUTE`); web README (chat parts table, space chip row).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENTS_COMPOSER_ROW_ATTRIBUTE` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AIConversationsService::findUnderUpdateRights()` | src/Domain/AI/Services/Conversations/AIConversationsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AIConversationsService::findWritableByCustomer()` | src/Domain/AI/Services/Conversations/AIConversationsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentFeatureTableConditionProviderService::AGENT_SPACE_ANCHORS_FEATURE_DESCRIPTION` | src/Domain/AI/Services/Installation/AgentFeatureTableConditionProviderService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `DBAIConversation::findUnderUpdateRights()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversation.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-specialist`: description
  unchanged (1014 of 1024 characters; "agent spaces (shared admin, personal, …)", "an owner deletes a conversation" and
  "checking an installation" already route the three questions); by this pass its routing row of the anchored spaces
  names who may write into or delete a conversation (the owner only; 404 for a reader).
  `ddd-module-agents-widgets-specialist`: description unchanged ("space chip" routes the chip question).
- References and READMEs updated: with the change — agent-space-anchors.md (Rights › "Write routes and drives";
  installation-check paragraph), installation-check.md (`missingTables`), override-points.md
  (`findConversationOfInjectedSignal()` default now `findWritableConversation()`, new row `findWritableConversation()`),
  chat-window-parts.md (model change 404 under `findWritableByCustomer()`; chip measures the composer row), web README.
  By this pass — agent-space.md, "Read rights": a pointer to the write rule; host-duties.md: the chat trait's stop
  takes the write rights (it said a reader may stop the running turn); SKILL.md routing row. CHANGELOG `## Unreleased`:
  the security entry stated as a security fix of a patch release with no host change (the commit's `!` names the
  changed behaviour of a reader), the host check widened to any overridden conversation lookup of a write route.
  Checked in the code: `DBAIConversation::findUnderUpdateRights()` sets the write-rights flag around `find()` and
  restores it in `finally`; `findWritableByCustomer()` also hides soft-deleted and customer-hidden rows (404);
  `findConversationToDrive()` customer branch, `stampUIClientOfConversationId()`, stop (`AgentConversationTraceTrait`),
  voice `findConversationOfVoiceRequest()` and the writes, model change, background job, step and agent-space traits
  resolve through the write lookup; `AgentFeatureTableConditionProviderService` adds the anchor table condition on
  `AgentSpaceAnchorsConfiguration::current()->isAnyKindEnabled()`; `ConversationMessageInput` sets
  `data-agents-composer-row` on its root and bottom action row, exported from `./chat`.
- `ddd-standards`: no own token or link format, no secret, no env variable, no new setting.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): nothing renamed or
  removed. Contradiction fixed: host-duties.md let a reader stop the running turn. Reads (trace, voice call reads,
  realtime credential) keep the read rights and their texts stay true. No other package links the changed sections.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "Can a shared-space member delete a
  colleague's conversation?" → `ddd-module-agents-specialist` (description "agent spaces (shared admin, …)", "an owner
  deletes a conversation"; routing row of the anchored spaces) › references/agent-space-anchors.md, Rights › "Write
  routes and drives" (no: 404, owner rule via `findWritableByCustomer()`). "My host overrides the signal lookup — is it
  still safe?" → same skill › references/override-points.md (`findConversationOfInjectedSignal()`,
  `findWritableConversation()`). "The space chip shows only an icon on desktop" → `ddd-module-agents-widgets-specialist`
  (description "space chip") › references/chat-window-parts.md (`iconOnlyBelowRowWidth` row: set
  `AGENTS_COMPOSER_ROW_ATTRIBUTE` on the host's composer toolbar). "check-installation blocks on AgentSpaceAnchors" →
  `ddd-module-agents-specialist` (description "app:agent:check-installation", "checking an installation") ›
  references/installation-check.md (`missingTables`: required only while a kind of `agentSpaceAnchors.php` is on;
  update, or create the table before switching a kind on).
