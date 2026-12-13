# Knowledge check 2.20.0

Version: 2.20.0
Since: v2.19.0

## Changelog entries

- **fix: under COST the picture tools keep the goal's quality.** The skill `Agent.ImageGeneration` and the `listImageModels` closing line said "`medium` unless the owner asks for print quality", so some models passed `quality: "medium"` under COST and overrode the goal's `low`. The text now says to leave `quality` out (its default follows the conversation's goals, `medium` without goals) and to name one only when the owner asks for a quality or the goals fact says so. A fence holds it: when `COST` is the most important goal, `generateImages`, `editImage` and `generateImageSet` lower a named quality above the goals' pick to that pick (`AgentImageGenerationMCPPackage::findPictureQualityLoweredByCostGoal()`), unless the row that opened the owner's turn (message or form submit) asks for a quality — the overridable hook `AgentImageGenerationMCPPackage::doesOwnerTextAskForPictureQuality()`, by default a word check over the protected constant `OWNER_PICTURE_QUALITY_TERMS` (by language: EN, DE, FR, ES, IT, NL, PT, PL, RO, TR — the quality words such as qualité, calidad, qualità, kwaliteit, qualidade, jakość, calitate, kalite; high-resolution, print, poster and big-screen terms; 4k / hd / hq; the high / best / maximum forms), case- and accent-insensitive (`AgentImageGenerationMCPPackage::foldTextForPictureQualityTerms()`); a host adds languages by extending the constant. The result says so in one line (`QUALITY_LOWERED_BY_COST_GOAL_LINE`); a set prices and runs every picture at the lowered quality. — .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md › "The cost fence on quality" (the fence, its hook, the constant, the fold, the line; limits added in this pass); .claude/skills/ddd-module-agents-tools-specialist/SKILL.md (question table row, added in this pass); config/app/AI/Skills/Agent/ImageGeneration.md ("leave `quality` OUT"); the `listImageModels` closing line and the `generateImages` docblock (code text); .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md (`pictureQuality` row names the fence, added in this pass)
- **fix: the outside calls of a turn driven inline are recorded.** `app:agent:chat`, evaluations and the HTTP sync drive write no `turnEnd` (that terminal is the worker release's; its readers — decision statistics by outcome and arm, quality failure groups, the A2A failed-turn read, the voice trace — count worker turns only, so these turns keep writing none), so `app:agent:inspect --outbound-calls` found nothing there. Such a turn now writes an `outboundCalls` turn event (`AIConversationTurnEvent::KIND_OUTBOUND_CALLS`, always on, subject `sync`) with the same payload when it called an outside service (`AIConversationTurnEventsService::recordOutboundCallsEventOfSyncRun()`); inspect prints it as `(inline)` beside the worker turns' `turnEnd`. — .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md (kind table row `outboundCalls`, `ALWAYS_ON_KINDS`, "The outbound calls of a turn"); .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md › `app:agent:inspect` (`--outbound-calls`, `(inline)`); .claude/skills/ddd-module-agents-observability-specialist/SKILL.md (question table row)
- A host whose owners write in a language the default terms do not cover (other than EN, DE, FR, ES, IT, NL, PT, PL, RO, TR) extends `OWNER_PICTURE_QUALITY_TERMS` in a subclass of `AgentImageGenerationMCPPackage` (or overrides `doesOwnerTextAskForPictureQuality()`), else an owner's own quality request in that language is lowered under COST. — CHANGELOG › Unreleased › Host / operator; .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md (subclass example `[...parent::OWNER_PICTURE_QUALITY_TERMS, 'sv' => …]`)
- No public or protected signature changed (`git diff v2.19.0 -- src`: additions only); `KINDS` / `ALWAYS_ON_KINDS` gain `outboundCalls`; no setting, no schema change. — CHANGELOG › Unreleased › Host / operator (written in this pass)
- FIXED after this pass: the cost fence now lowers `delegate` tool-run items (a sub-agent of any kind reads its root's owner turn), calls run side by side reserve the executed quality, and bare content words no longer keep a quality. — CHANGELOG › Unreleased (three sub-points of the cost-fence entry; Host / operator names `MCPToolCallCostArgumentsResolver`); .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md › "The cost fence on quality"; .claude/skills/ddd-module-agents-tools-specialist/references/time-limits-and-parallel-calls.md › "Cost reservation"

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationTurnEvent::KIND_OUTBOUND_CALLS` | src/Domain/AI/Entities/Conversations/TurnEvents/AIConversationTurnEvent.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `AIConversationTurnEventsService::recordOutboundCallsEventOfSyncRun()` | src/Domain/AI/Services/Conversations/TurnEvents/AIConversationTurnEventsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `AgentImageGenerationMCPPackage::PICTURE_QUALITY_RANKS` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationMCPPackage::QUALITY_LOWERED_BY_COST_GOAL_LINE` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationMCPPackage::foldTextForPictureQualityTerms()` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationMCPPackage::resolvePictureQualityOfCall()` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationMCPPackage::findLoweredQualityOfCall()` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationMCPPackage::resolveArgumentsOfCostEstimate()` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `MCPToolCallCostArgumentsResolver` | src/Domain/AI/Entities/MCPPackages/MCPToolCallCostArgumentsResolver.php | .claude/skills/ddd-module-agents-tools-specialist/references/time-limits-and-parallel-calls.md |
| `AgentToolCallFork::$conversation` | src/Domain/AI/Entities/Conversations/Agent/Turns/AgentToolCallFork.php | .claude/skills/ddd-module-agents-tools-specialist/references/time-limits-and-parallel-calls.md |
| `AIConversationMessagesService::findTextOfNewestOwnerTurnStart()` | src/Domain/AI/Services/Conversations/AIConversationMessagesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AIConversationMessages::findTextOfNewestOwnerTurnStart()` | src/Domain/AI/Entities/Conversations/Messages/AIConversationMessages.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.19.0..HEAD` (64607395), `## Unreleased`, the
tools, observability and autonomy skills and their references, `config/app/AI/Skills/Agent/ImageGeneration.md`,
against `AgentImageGenerationMCPPackage`, `AgentImageGenerationService` (call ahead of a tool run),
`AgentToolRunSetsService`, `AgentDelegationToolRunTask` / `BackgroundMechanicalOperationPurpose` (the tool-run seed),
`AIConversationMessages` (`getNewestOwnerTurnStartIndex()`, `getNewestUserAuthoredRow()`), `AgentToolCallForkJoinService`
(the side-by-side reservation), `AIConversationAgentService::generateAgentReply()` and its callers,
`AIConversationTurnEventsService` and every reader of turn events by kind.

- Skills new or updated, their `description` triggers: no new skill, no description change. The tools description is
  at 1022 of 1024 characters and already routes "the agent should create or edit an image"; the question table of
  `ddd-module-agents-tools-specialist` › SKILL.md now names the cost fence and its hook (added in this pass). The
  observability description (unchanged) already routes turn events and the command reference; its question table
  names the inline `outboundCalls` event (in the change).
- References and READMEs updated: image-generation.md, trace-and-turn-events.md, console-commands.md, the
  observability SKILL.md and the skill `Agent.ImageGeneration` (in the change); in this pass the tools SKILL.md row,
  the `pictureQuality` row of optimisation-goals.md (it said only "when the call names no quality"), the limits of the
  fence in image-generation.md and the CHANGELOG Host / operator part (signature check, the new kind in `KINDS` /
  `ALWAYS_ON_KINDS`, the tool-run items limit). All 5 new public symbols are named.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. "`medium` unless the owner asks for print quality" and "Pick `medium`" are gone from the skill, the
  reference, the tool docblock and the `listImageModels` line (a repo-wide search finds them only in the guidance
  test's negative assertions). optimisation-goals.md contradicted nothing but left the fence out (fixed).
  `ddd-standards`: nothing concerned (no token, link, secret or setting).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Our conversation is optimised for cost but the agent still painted at medium quality — why, and how do we keep
    a French owner's "haute qualité" request?" → `ddd-module-agents-tools-specialist` › SKILL.md question table →
    image-generation.md › "The cost fence on quality" (`findPictureQualityLoweredByCostGoal()`,
    `OWNER_PICTURE_QUALITY_TERMS`, FR covered; other languages: extend the constant); the goals map in
    `ddd-module-agents-autonomy-specialist` › optimisation-goals.md.
  - "`app:agent:chat` called the drive 40 times but `app:agent:inspect --outbound-calls` shows nothing — where are the
    counts of a CLI turn?" → `ddd-module-agents-observability-specialist` › SKILL.md question table →
    trace-and-turn-events.md (`outboundCalls` event, subject `sync`, written since 2.20.0) and console-commands.md
    › `app:agent:inspect` (`(inline)`).
- Review of the change (code, not knowledge), findings for the builders:
  - BUG (FIXED after this pass: a sub-agent of any kind reads its root conversation's owner turn; test
    `AgentImageQualityCostFenceTest::testAToolRunChildUnderCostWithANamedMediumGetsLow`): the fence never lowers a `delegate` tool-run item. A tool-run child's "owner text" is its seed (index 0,
    `isOrchestratorTaskText()`), and the seed is `Background job: run tool generateImages` plus the tool arguments as
    JSON (`BackgroundMechanicalOperationPurpose::buildOperationSeedText()`). A named quality puts the key `"quality"`
    into that text, which matches the EN term `quality` → `doesOwnerTextAskForPictureQuality()` is always true there
    (checked with a probe). That is the path the skill sends picture lists through (one tool-run item per picture), so
    under COST a list of `medium` pictures stays `medium`. Fix direction: in a tool-run child read the root's owner
    turn (or skip the owner check and trust only the root's decision); the set path is not affected (the set is fenced
    in the root, its items carry the lowered or kept quality).
  - (FIXED after this pass, same change: every child reads the root's owner turn.) The owner check of a model sub-agent reads its task, written by the parent model: a task that says "high quality"
    keeps the quality, and an owner's own request in the root does not reach it unless the parent repeats it.
  - (FIXED after this pass: one shared `resolvePictureQualityOfCall()`, reached through `MCPToolCallCostArgumentsResolver`;
    test `testTheReservationOfACallRunSideBySideEqualsTheExecutedPrice`.) `AgentToolCallForkJoinService` reserves calls side by side with the static `estimateToolCallCostInUSD()` at the
    NAMED quality: under COST a `high` call is reserved (and may be refused for the budget) at `high` though it runs at
    the goal's quality. Conservative, not a spend leak.
  - (FIXED after this pass: bare content words dropped, phrases kept; test `testABareContentWordKeepsNoQuality`.) The default terms include common content words (`high`, `best`, `sharp`, `detailed`, `max`, `poster`): "a sharp
    knife" or "the highest mountain" in the owner's message keeps a named quality. A false keep costs money, never a
    picture; acceptable for a heuristic hook, worth a note if field cases show it.
  - Checked and holding: the goal order (`goals[0]` must be `COST`; a goal pick of the same or a higher rank is never
    lowered, so the fence cannot lower a quality the goals chose); the owner turn start includes a form submit
    (`isOwnerFormSubmitInitiator()`); a set prices the budget check at the lowered quality (`requestDto->quality` is
    set before `buildToolRunTasksOfImageSet()` and the estimate reads the first task); the call started ahead of an
    item's turn keeps the item's argument quality, so its fingerprint matches.
  - `outboundCalls` event: written in the `finally` of `generateAgentReply()` whenever no run token is held, so once per
    inline drive and also on a failed turn; skipped for transient and delegation conversations and when nothing was
    counted; fail-open twice. Every package reader counts by kind (`AgentDecisionStatisticsService`, `AgentQualityService`,
    `AISkillCatalogUsageService`, `AgentVoiceCallTraceEventsService`, `AIConversationRunClaimsService`, the trace's kind
    lists); the integrity read collects only initiator indexes. No leak found. `app:agent:diagnose` (its inline resume)
    writes the event too, beside the three drives the docs name.
