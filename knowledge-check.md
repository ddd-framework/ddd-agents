# Knowledge check 2.21.0

Version: 2.21.0
Since: v2.20.0

## Changelog entries

- **feat: every picture result names the turn's picture count and cost.** Under COST a model wrote a picture total of its own and invented calls to explain it: eight results named single costs, none the sum. Now the last line of every picture result is "Pictures of this turn so far: 8, $0.204 …" (`AgentImageGenerationMCPPackage::TURN_PICTURE_TOTALS_LINE`, `AgentImageGenerationMCPPackage::buildTurnPictureTotalsLine()`): `generateImages`, `editImage`, `enhanceImage`, `removeBackground`, the `generateImageSet` start, a set's summary, the end of an item that wakes the model per picture and of a `delegate` tool run of a picture tool. The figures come from the turn's own rows, the bookkeeping the cost brake reads (`AIConversationTurnMessages::buildPictureTotalsOfToolNames()` → `AIConversationTurnPictureTotals`): the booked cost and the listed files of each picture call (`ToolCall::countResultFileLines()`), the cost and the named pictures of each ended picture run, children included; `delegate` tool runs of `generateImages` (`DelegationSubAgentRecord::isToolRunOfToolNames()`) now count toward `getCostInUSDOfToolNames()` too. Calls forked beside each other get the line at the join (`AgentToolCallForkJoinService::addTurnPictureTotalsToForkedResult()`), a running total whose last names the whole. The amount-only `buildTurnPictureCostLine()` stays; no result carries it. — .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md › "Picture totals of a turn" (the fold, where the line stands, the fork join, the run ends) and the set summary paragraph; .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md › "Picture totals"; .claude/skills/ddd-module-agents-tools-specialist/SKILL.md (question table row of AI images, added in this pass); config/app/AI/Skills/Agent/ImageGeneration.md (the model names the newest totals line)
- **feat: under a cost goal the model names only cost figures it read.** When the goals name COST, the goals tail adds `AgentOptimisationGoalsService::COST_FIGURES_RULE` (`buildCostFiguresRuleLine()`): name only figures read in a result or a fact, never add costs up or multiply a price, say there is no figure instead of estimating. The picture prices stay for choosing a quality. — .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md (the goals tail: `COST_FIGURES_RULE` before the prices, at any rank of COST); .claude/skills/ddd-module-agents-autonomy-specialist/SKILL.md (question table row of optimisation goals, added in this pass)
- No public or protected signature changed (`git diff v2.20.0 -- src`: additions only); the cost brake reads `getCostInUSD()` and is unchanged, only `getCostInUSDOfToolNames()` now adds `delegate` tool runs of the named tools; the picture results gain a last line; model sub-agents' pictures are not in the parent's totals. — CHANGELOG › Unreleased › Host / operator (written in this pass)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationTurnMessages::buildPictureTotalsOfToolNames()` | src/Domain/AI/Entities/Conversations/Messages/AIConversationTurnMessages.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AIConversationTurnPictureTotals` | src/Domain/AI/Entities/Conversations/Messages/AIConversationTurnPictureTotals.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentImageGenerationMCPPackage::TURN_PICTURE_TOTALS_LINE` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentImageGenerationMCPPackage::TURN_PICTURE_TOTALS_LINE_PREFIX` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentImageGenerationMCPPackage::buildTurnPictureTotalsLine()` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentImageGenerationMCPPackage::replaceTurnPictureTotalsLine()` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentOptimisationGoalsService::COST_FIGURES_RULE` | src/Domain/AI/Services/Conversations/Agent/AgentOptimisationGoalsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md |
| `AgentOptimisationGoalsService::buildCostFiguresRuleLine()` | src/Domain/AI/Services/Conversations/Agent/AgentOptimisationGoalsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md |
| `DelegationSubAgentRecord::isToolRunOfToolNames()` | src/Domain/AI/Entities/Conversations/Messages/Delegation/DelegationSubAgentRecord.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `ToolCall::RESULT_FILE_LINE_PREFIX` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `ToolCall::countResultFileLines()` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.20.0..HEAD` (ea039cec), `## Unreleased`, the
autonomy and tools skills and their references, `config/app/AI/Skills/Agent/ImageGeneration.md`, against
`AIConversationTurnMessages` (`getCostInUSD()`, `buildPictureTotalsOfToolNames()`), `DelegationSubAgentRecord`
(`findPictureReferencesOfCurrentRun()`, `findFilesInTheScanOfCurrentRun()`), `AgentImageGenerationMCPPackage`
(`buildResponse()`, the set start text, `findTurnPictureTotalsWithCall()`, `findTurnCostLeftInUSD()`),
`AIConversationDelegationNotificationsService`, `AgentToolCallForkJoinService::adoptForkedToolCallOutcome()` and its
caller in `AIConversationAgentService`, `AIConversationDelegationSpawnService` (the platform `delegate` row of a
tool-result sub-agent), `AIConversationDelegationToolRunService` and `AgentOptimisationGoalsService`.

- Skills new or updated, their `description` triggers: no new skill, no description change (the tools description is
  at its limit and routes "the agent should create or edit an image"; the autonomy description routes "optimise cost").
  The question tables now name the symptoms: the tools row of AI images "the agent reports a picture count or total of
  its own", the autonomy row of optimisation goals "under cost the model adds prices up" (added in this pass).
- References and READMEs updated: delegation-and-sub-agents.md (new section "Picture totals of a turn", the set summary
  paragraph shortened to point at it), optimisation-goals.md (`COST_FIGURES_RULE`), image-generation.md ("Picture
  totals"), the skill `Agent.ImageGeneration` (in the change); in this pass the two question-table rows, the
  CHANGELOG Host / operator part and the knowledge column of `COST_FIGURES_RULE` (optimisation-goals.md, where it is
  taught). All 11 new public symbols are named.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. The old text "a single picture call's result carries the same line" and "the last picture result of a turn
  names the turn's picture total" are gone (reference and skill `Agent.ImageGeneration`); `TURN_PICTURE_COST_LINE` /
  `buildTurnPictureCostLine()` are named only as kept for hosts. A repo-wide search finds no other text on the picture
  total. `ddd-standards`: nothing concerned (no token, link, secret or setting).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The agent told the owner it made 9 pictures for $0.38, but it made 8 — where does the agent get the picture count
    and cost of a turn, and how do parallel calls and picture sets count?" → `ddd-module-agents-tools-specialist` ›
    SKILL.md question table (AI images) → image-generation.md › "Picture totals" → `ddd-module-agents-autonomy-specialist`
    › delegation-and-sub-agents.md › "Picture totals of a turn".
  - "Under a cost goal the agent multiplies the price per picture and reports an estimate as the cost — what stops
    it?" → `ddd-module-agents-autonomy-specialist` › SKILL.md question table → optimisation-goals.md
    (`COST_FIGURES_RULE`, `buildCostFiguresRuleLine()`).
- Review of the change (code, not knowledge), findings for the builders:
  - Double counting: none found. A set item is one sub-agent record on its own platform `delegate` row (tool name
    `delegate`, not a picture tool), counted once (the `isToolRunOfToolNames()` / `requestedByToolName` conditions are
    OR-ed); its child's picture call row lives in the child conversation, not in the parent's turn. A forked call has
    one row (the child writes the row, the parent adopts the outcome into the same `ToolCall`). A `delegate` tool run's
    picture call is recorded in the tool-run child; the parent counts only the run's cost and verdict. The set's start
    result lists its paths comma-separated, so `countResultFileLines()` finds none there. In the call path the row is
    still PENDING without `executionCosts` (they are applied after the tool returns), so `withCall()` adds the call once.
  - Refused or failed calls: no pictures (COMPLETED and not an error only); a booked cost still counts (paid). A call
    whose pictures all failed to save throws, so it counts its cost but no picture, while a call with some unsaved
    pictures counts them (listed with `- `) — and a run's verdict counts only the pictures line and the files in the
    scan, so an unsaved picture of a set item or tool run is not counted. Minor understatement against the docblock of
    `AIConversationTurnPictureTotals::$pictureCount` ("a picture that could not be saved counts"). FIXED after 2.21.0:
    the count is of saved pictures on every path (docblock changed; the direct call counts its saved file lines and
    written files, a run its saved file lines or pictures line plus scan); a paid unsaved picture is in the cost only.
  - A sub-agent with several runs: cost sums every run (`getSubAgentRunsCostInUsd()`), pictures only the current run's.
    Minor. FIXED after 2.21.0: `DelegationSubAgentRecord::countPicturesOfRuns()` counts every run.
  - Fork join order: right. Calls are adopted in the processing order (inline first, then forked in emitted order);
    outcomes are read fresh per call while the parent's copy of later siblings stays PENDING, so each join names the
    calls adopted so far and the last the whole.
  - Cost brake: no earlier stop. The brake and the set's budget check read `getCostInUSD()` (unchanged; it already
    carried `delegate` run spend); `getCostInUSDOfToolNames()` has no package reader left (only the kept protected
    `findTurnPictureCostInUSDWithCall()`). Noted in Host / operator.
  - Pictures of a model sub-agent (agent task) are not in the parent's totals (neither count nor cost) — as before for
    the cost; noted in Host / operator.
  - `COST_FIGURES_RULE` stands only when the goals contain COST (at any rank); tests cover COST first, after SPEED,
    and absent.
