# Knowledge check 2.16.0

Version: 2.16.0
Since: v2.15.1

## Changelog entries

- **fix: `consultAdvisor` no longer fails with an internal error while the workspace is busy.** A check render named in `files` right after a `shell` or `viewWorkspaceImages` of the same step met the sandbox's busy shell (`SHELL_BUSY`, 409) and ended the call as an internal error. `AgentWorkspacePicturesService` now tries a failing workspace read again a few times with a short pause (`WORKSPACE_BUSY_READ_ATTEMPTS`, `WORKSPACE_BUSY_RETRY_PAUSE_MILLISECONDS`); still failing, the call is refused temporarily (`AgentAdvisorMCPPackage::WORKSPACE_BUSY_REFUSAL`: "call consultAdvisor again"), asks nothing and does not count against the turn's cap. A reader's 400 / 404 / 403 is final at once; a reader that keeps failing for another reason is logged once. — `ddd-module-agents-autonomy-specialist` › `references/delegation-and-sub-agents.md` › "The advisor" ("Workspace pictures": the retry, the 400 / 404 / 403 that is final, the temporary refusal, not counted, logged once)
- **fix(eval): the advisor's cost is its own part.** The consultations are booked on the `consultAdvisor` call (`ToolCall::$executionCosts`), so they sat in the agent's part and `toolCostUsd` beside the pictures and `AgentEvalRunCosts::$advisorCostUsd` stayed 0. The case's costs now read the advisor scope off the tool calls of its conversation tree and move it to the advisor's part (`AgentEvalRunCosts::moveToolCallCostsOfOwnPartsOutOfAgentCost()`), counted once; the total is unchanged. — `ddd-module-agents-autonomy-specialist` › `references/delegation-and-sub-agents.md` › "The advisor" ("Cost": `AgentEvalRunCostsService` reads the advisor scope off the tool calls of the conversation tree, both stored forms)
- **feat: the goals steer how often the advisor is asked.** The goals' facts carry an advisor line while an advisor model is configured (`AgentOptimisationGoalsService::ADVISOR_USE_FACTS_BY_GOAL`, `AgentOptimisationGoalsService::buildAdvisorUseFactLine()`; the most important goal that names one): under SPEED the final check is the model's own look, a consultation only when unsure; under COST at most one consultation; under QUALITY as before. The skill Agent.Advisor and `FINAL_CHECK_FACT` point to that line instead of "always on a cheap model or under cost". — `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (the advisor line under the goals rule, per goal) and `references/delegation-and-sub-agents.md` › "The advisor" ("How often follows the goals"; this pass: the opening paragraph still said "on a cheap model or under the goal COST", now points to the goals' line); the agent skills Agent.Advisor and Agent.ImageGeneration (`config/app/AI/Skills/Agent/`)
- **feat: the last picture result of a turn names the turn's picture total.** A picture call's result and a picture set's summary carry "Pictures of this turn so far: $… in all" (`AgentImageGenerationMCPPackage::buildTurnPictureCostLine()`, `AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES`, `AIConversationTurnMessages::getCostInUSDOfToolNames()`): every single picture call and every set's ended runs of the turn, so the model reports a grounded sum. — `ddd-module-agents-autonomy-specialist` › `references/delegation-and-sub-agents.md` (the set summary paragraph: the turn's picture total, the fold over `PICTURE_TOOL_NAMES`, `DelegationRunEndNotification::appendLine()`); the agent skill Agent.ImageGeneration ("Price per quality": report that sum)
- Nothing to do. A host's own `AgentWorkspacePictureReader` may throw `AgentToolCallRefusedTemporarilyException` for a passing state; any other exception is now tried again before the call is refused. Eval runs written before this version keep the advisor's cost inside the agent's part. The sandbox's workspace reader and `viewWorkspaceImages` checked a file through the shared files shell before ddd-agent-sandbox 3.4.1, so they could meet the same busy shell; this package absorbs it for the advisor with any sandbox version. — CHANGELOG › Host / operator; the port's contract in `AgentWorkspacePictureReader` (`@throws AgentToolCallRefusedTemporarilyException`) and delegation-and-sub-agents.md ("A reader may throw the temporary refusal itself")

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationTurnMessages::getCostInUSDOfToolNames()` | src/Domain/AI/Entities/Conversations/Messages/AIConversationTurnMessages.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentAdvisorMCPPackage::WORKSPACE_BUSY_REFUSAL` | src/Presentation/Mcp/Client/Agents/AgentAdvisorMCPPackage.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentEvalRunCosts::moveToolCallCostsOfOwnPartsOutOfAgentCost()` | src/Domain/AI/Entities/Evals/AgentEvalRunCosts.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentImageGenerationMCPPackage::TURN_PICTURE_COST_LINE` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentImageGenerationMCPPackage::buildTurnPictureCostLine()` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentOptimisationGoalsService::ADVISOR_USE_FACTS_BY_GOAL` | src/Domain/AI/Services/Conversations/Agent/AgentOptimisationGoalsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentOptimisationGoalsService::buildAdvisorUseFactLine()` | src/Domain/AI/Services/Conversations/Agent/AgentOptimisationGoalsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md |
| `AgentWorkspacePicturesService::WORKSPACE_BUSY_READ_ATTEMPTS` | src/Domain/AI/Services/Drives/AgentWorkspacePicturesService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentWorkspacePicturesService::WORKSPACE_BUSY_REFUSAL` | src/Domain/AI/Services/Drives/AgentWorkspacePicturesService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentWorkspacePicturesService::WORKSPACE_BUSY_RETRY_PAUSE_MILLISECONDS` | src/Domain/AI/Services/Drives/AgentWorkspacePicturesService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `DBAIConversationMessage::TOOL_CALL_EXECUTION_COSTS_JSON_KEY` | src/Domain/AI/Repo/DB/Conversations/Messages/DBAIConversationMessage.php | left out: DB* |
| `DelegationRunEndNotification::$carriesSetSummary` | src/Domain/AI/Entities/Conversations/Messages/Delegation/DelegationRunEndNotification.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `DelegationRunEndNotification::appendLine()` | src/Domain/AI/Entities/Conversations/Messages/Delegation/DelegationRunEndNotification.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.15.1..HEAD` (e073e412), `## Unreleased`, the
skills, their references, README.md and the agent skills `config/app/AI/Skills/Agent/*.md`, against the code of
`AgentWorkspacePicturesService`, `AgentAdvisorMCPPackage`, `AgentEvalRunCosts`, `AgentEvalRunCostsService`,
`AgentOptimisationGoalsService`, `AgentDelegationModelTiersService::FINAL_CHECK_FACT`,
`AgentImageGenerationMCPPackage`, `AIConversationTurnMessages`, `DelegationRunEndNotification` and
`AIConversationDelegationNotificationsService`.

- **Version:** 2.16.0, a minor: a new fact line under the goals (behaviour the model reads) and new public members;
  no breaking change (no public or protected signature removed or changed).
- **Code against docs (checked):** the busy retry takes 4 tries with 3 pauses of 750 ms, rethrows
  `BadRequestException` / `NotFoundException` / `ForbiddenException` at once, retries every other failure (a reader's
  own `AgentToolCallRefusedTemporarilyException` included) and logs only a failure that is not a temporary refusal;
  `consultAdvisor` turns it into `AgentAdvisorMCPPackage::WORKSPACE_BUSY_REFUSAL` before anything is asked, and the
  cap counts answered rows only, so it does not count. The eval move only takes the scope `AI.AGENT.CONSULT.ADVISOR`,
  never lets the agent's part go below 0 and leaves the total unchanged. The advisor line appears only while
  `AgentAdvisorConsultationsService::findAdvisorModelName()` answers a model; the most important goal that names one
  wins. The picture total is null in a set's own tool runs (the set's end names it) and is added to the set summary
  only while the notification still carries the summary (`DelegationRunEndNotification::$carriesSetSummary`, reset
  when the summary is dropped).
- **Standards:** no own token, secret, setting or env variable in the diff.
- **Code note (not fixed, code outside this pass):** in `AgentAdvisorMCPPackage` the new constant was inserted between
  the doc comment "The line that heads every answer." and `ANSWER_HEAD_LINE`, so that comment now sits orphaned above
  the doc comment of `WORKSPACE_BUSY_REFUSAL` and `ANSWER_HEAD_LINE` has none. Cosmetic.
- Skills new or updated, their `description` triggers: no description changed; the entries route through the
  autonomy skill ("the advisor consultAdvisor, optimisation goals", "ask a stronger model, optimise cost or speed").
  Its description is at 1,020 characters; not extended. No new skill.
- References and READMEs updated: with the change delegation-and-sub-agents.md, optimisation-goals.md and the agent
  skills Agent.Advisor and Agent.ImageGeneration. Fixed in this pass:
  - delegation-and-sub-agents.md, "The advisor" opening: "the final check of produced work … on a cheap model or
    under the goal COST" contradicted the new goal line (SPEED: own look; COST: at most one); now "on a model below the
    advisor; how often follows the goals' advisor line";
  - CHANGELOG.md, Host / operator: said the sandbox's reader and `viewWorkspaceImages` still use the shared files shell;
    ddd-agent-sandbox 3.4.1 reads the pictures without it, so the sentence now says "before ddd-agent-sandbox 3.4.1".
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no doc, agent skill,
  prompt or tool description still tells a cheap model to always consult the advisor (searched for "cheap model",
  "cost comes first", "under cost" in the skills, references, README.md, `config/app/AI/Skills`, `config/app/AI/Prompts`
  and `src/`; the `consultAdvisor` tool text and `AISkill::AGENT_ADVISOR` say only "final check", which still holds);
  no symbol renamed or removed.

## Trigger questions

| Question | Skill picked |
|---|---|
| "consultAdvisor ended with an internal error right after a shell step rendered the check page; what does it do now?" | `ddd-module-agents-autonomy-specialist` ("the advisor consultAdvisor" → delegation-and-sub-agents.md › The advisor, Workspace pictures: retried, then `WORKSPACE_BUSY_REFUSAL`, not counted) |
| "Our eval report shows advisorCostUsd 0 although the agent consulted the advisor three times" | `ddd-module-agents-autonomy-specialist` (The advisor › Cost: `AgentEvalRunCosts::moveToolCallCostsOfOwnPartsOutOfAgentCost()`; runs before 2.16.0 keep it in the agent's part) |
| "On the cheap model under the goal SPEED the agent calls consultAdvisor for every page; how do we make it look itself?" | `ddd-module-agents-autonomy-specialist` ("optimisation goals" → optimisation-goals.md: the advisor line, `ADVISOR_USE_FACTS_BY_GOAL`) |
| "Under COST the agent asks the advisor three times per turn" | `ddd-module-agents-autonomy-specialist` (optimisation-goals.md: COST allows at most one consultation, the final check) |
| "The agent reported a wrong total for the pictures of this turn" | `ddd-module-agents-autonomy-specialist` (delegation-and-sub-agents.md, set summary: the turn's picture total line, `buildTurnPictureCostLine()`) |
