# Knowledge check 2.2.0

Version: 2.2.0
Since: v2.1.0

## Changelog entries

- fix(eval): the `tool` gate checks the call the case is about. With `argsContain`, the calls carrying the texts come first whatever their status (the first with the expected `status`, else the first of them); before, a COMPLETED call was always preferred, so a not-found case (`status: FAILED`, `argsContain` with the id, `resultContains` with the refusal) failed in a judged run once a later owner turn completed the same tool on a real record. Without `argsContain` a stated `status` now picks a call with that status first, then the first COMPLETED call, then the first call. A case without `status` and with a carrying COMPLETED call is checked as before. Host step: none; a case that passed only because a later COMPLETED call stood in for a call with another status or other arguments now reports that call. — `ddd-module-agents-observability-specialist` › references/evaluation-fixtures.md (`tool` row: the order of the checked call, `findExpectedToolCallRow()`, `getExpectedToolStatus()`, the not-found example); SKILL.md routing row (added by this pass); docblock of `AgentEvalExpectation::findExpectedToolCallRow()`.
- feat(eval): `expect.toolInFirstTurn: true` binds the `tool` gate (status, argument and result checks) to the first owner turn, and `expect.firstTurnForbiddenTools` (a name or a list) fails a case whose first owner turn called one of them, while a later turn may (`forbiddenTools` stays conversation-wide). Both hold in the judged run's deterministic gates. New: `AgentEvalExpectation::KEY_TOOL_IN_FIRST_TURN`, `KEY_FIRST_TURN_FORBIDDEN_TOOLS`, `buildFirstOwnerTurnMessages()`, `isOwnerTurnStartRow()`, `buildFirstTurnForbiddenToolFailures()`, `getExpectedToolStatus()`, `isToolGateBoundToFirstOwnerTurn()`. — `ddd-module-agents-observability-specialist` › references/evaluation-fixtures.md (rows `toolInFirstTurn`, `firstTurnForbiddenTools`, `forbiddenTools` conversation-wide; the judged-run gates paragraph); references/building-evaluation-in-the-host.md (`applyDeterministicGatesToRunResult` row); SKILL.md routing row (added by this pass); class docblock of `AgentEvalExpectation`.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentEvalExpectation::KEY_FIRST_TURN_FORBIDDEN_TOOLS` | src/Domain/AI/Entities/Evals/AgentEvalExpectation.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalExpectation::KEY_TOOL_IN_FIRST_TURN` | src/Domain/AI/Entities/Evals/AgentEvalExpectation.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalExpectation::buildFirstOwnerTurnMessages()` | src/Domain/AI/Entities/Evals/AgentEvalExpectation.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalExpectation::buildFirstTurnForbiddenToolFailures()` | src/Domain/AI/Entities/Evals/AgentEvalExpectation.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalExpectation::getExpectedToolStatus()` | src/Domain/AI/Entities/Evals/AgentEvalExpectation.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalExpectation::isOwnerTurnStartRow()` | src/Domain/AI/Entities/Evals/AgentEvalExpectation.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalExpectation::isToolGateBoundToFirstOwnerTurn()` | src/Domain/AI/Entities/Evals/AgentEvalExpectation.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-observability-specialist`: the description already routes the question ("eval fixtures (case keys, expect)", "an eval case is written or run"; 1017 characters, no `#`, no room for more); the routing row for evaluation cases now names the checked call of `tool` and the first-turn keys (by this pass).
- References and READMEs updated: evaluation-fixtures.md (`tool`, `toolInFirstTurn`, `firstTurnForbiddenTools`, `forbiddenTools`, judged-run gates) and building-evaluation-in-the-host.md (deterministic gates row), both with the change; checked against the code: the call order (carrying calls with the expected status, else the first carrying one, else expected status, else first COMPLETED, else first), `toolInFirstTurn` strictly `true`, the first owner turn ends at the owner's second text or form submit (a delegation task and a step click open no turn), both new keys in `evaluateConversation()` and `evaluateConversationForJudgedRun()`, the failure texts. README names no expect keys, no change.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or removed; the old wording "a COMPLETED one carrying every `argsContain` text, else any COMPLETED one" is gone from the skills (the `tool` of `argsFromResult`, the LAST COMPLETED call, is another rule and unchanged). No settings, env variables, tokens or secrets in the diff (`ddd-standards`: nothing applies).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "My not-found eval case (`status: FAILED`, `argsContain` with the id) fails in the judged run because a later turn completed the same tool on another record — which call does the `tool` gate check?" → `ddd-module-agents-observability-specialist` (evaluation-fixtures, `tool` row).
  - "How do I require that the agent calls a tool in its first answer, and forbid a neighbour tool only as the first move?" → `ddd-module-agents-observability-specialist` (evaluation-fixtures, `toolInFirstTurn`, `firstTurnForbiddenTools`).
