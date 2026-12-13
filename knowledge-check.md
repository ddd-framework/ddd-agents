# Knowledge check 2.18.1

Version: 2.18.1
Since: v2.18.0

## Changelog entries

- **fix: the retry a busy service asks for is no longer blocked by the repeat guard.** A tool whose service refused with a retry time (a `ServiceUnavailableException` with `Retry-After` anywhere in the chain, e.g. a drive's 429) was answered "a service it needs is busy right now … retry the same call in about 24 s" but recorded as a plain failure, so its retries counted as identical calls: the third was refused with "the work IS done" and stored COMPLETED, and the model told the owner a PDF did not exist. Now: - such a failure is a TEMPORARY refusal (`MCPToolResponse::temporaryRefusal()`, `MCPToolExecutorService::isTransientServiceRefusalOfFailure()`), stored with `ToolCall::$wasRefusedTemporarily`, which the repeat guard never counts (as for `AgentToolCallRefusedTemporarilyException` and a busy shell); no plan note asks to hold it back, since its answer names the retry (`MCPToolExecutorService::TRANSIENT_SERVICE_REFUSAL_MARK`); - the repeat guard says "the work IS done" only when an identical call of the turn completed earlier (`AgentRepeatedToolCallCheck::REPEAT_AFTER_SUCCESS_CORRECTIVE`); otherwise it says none succeeded, nothing is done, and asks for something different (`REPEAT_WITHOUT_SUCCESS_CORRECTIVE`, `buildRepeatGuardCorrective()`, `hasEarlierSucceededIdenticalCallInTurn()`); - the guarded call is stored FAILED with `wasRefusedAsDuplicate` (nothing ran), not COMPLETED. — .claude/skills/ddd-module-agents-tools-specialist/references/results-and-their-size.md (Failures and refusals: the busy-service row is a temporary refusal, `isTransientServiceRefusalOfFailure()`, `TRANSIENT_SERVICE_REFUSAL_MARK`; the refusal-for-now row: no plan note for it, added in this pass); .claude/skills/ddd-module-agents-loop-specialist/references/stall-and-final-text.md (the third identical call FAILED with `wasRefusedAsDuplicate`, the two correctives, `buildRepeatGuardCorrective()`, `hasEarlierSucceededIdenticalCallInTurn()`, refusals for now never counted); .claude/skills/ddd-module-agents-loop-specialist/references/task-plan-and-long-tasks.md (the plan note after a call refused for now: none for a busy service that named its retry, added in this pass); .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md › "The repeat guard" (busy service not counted, FAILED at the cap, the corrective only says done after a success: added in this pass); .claude/skills/ddd-module-agents-specialist/references/override-points.md (`MCPToolExecutorService` row: the new hook and keeping the mark in an own text, added in this pass)
- No setting, wire field or schema change. A host that reads stored rows: a call the repeat guard answered at the cap is now FAILED (with `wasRefusedAsDuplicate`), and a busy service's refusal carries `wasRefusedTemporarily`. — the Host / operator part, rewritten in this pass: no public or protected signature changed (checked with `git diff v2.18.0..HEAD -- src web`: additions only), guard rows FAILED move dashboards and eval counts (`AgentEvalAnalyzeCase` reads the status), busy refusals flagged temporary and no longer bounded by the guard, an override of `buildTransientServiceRefusalText()` keeps the mark; .claude/skills/ddd-module-agents-loop-specialist/references/stall-and-final-text.md

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentRepeatedToolCallCheck::REPEAT_AFTER_SUCCESS_CORRECTIVE` | src/Domain/AI/Entities/Conversations/Agent/Turns/AgentRepeatedToolCallCheck.php | .claude/skills/ddd-module-agents-loop-specialist/references/stall-and-final-text.md |
| `AgentRepeatedToolCallCheck::REPEAT_WITHOUT_SUCCESS_CORRECTIVE` | src/Domain/AI/Entities/Conversations/Agent/Turns/AgentRepeatedToolCallCheck.php | .claude/skills/ddd-module-agents-loop-specialist/references/stall-and-final-text.md |
| `AgentRepeatedToolCallCheck::buildRepeatGuardCorrective()` | src/Domain/AI/Entities/Conversations/Agent/Turns/AgentRepeatedToolCallCheck.php | .claude/skills/ddd-module-agents-loop-specialist/references/stall-and-final-text.md |
| `AgentRepeatedToolCallCheck::hasEarlierSucceededIdenticalCallInTurn()` | src/Domain/AI/Entities/Conversations/Agent/Turns/AgentRepeatedToolCallCheck.php | .claude/skills/ddd-module-agents-loop-specialist/references/stall-and-final-text.md |
| `MCPToolExecutorService::TRANSIENT_SERVICE_REFUSAL_MARK` | src/Presentation/Mcp/Services/MCPToolExecutorService.php | .claude/skills/ddd-module-agents-tools-specialist/references/results-and-their-size.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.18.0..HEAD` (7133a168), `## Unreleased`, the
loop, tools, context and agents skills and their references, against `AgentRepeatedToolCallCheck`,
`AgentToolCallDispatchService`, `MCPToolExecutorService`, `AIConversationTaskPlanRecordService`,
`AIConversationToolCallHistory`, `AIConversationTurnMessages`, `AgentCheckedStopPolicy` and the eval and quality readers.

- Skills new or updated, their `description` triggers: no new skill, no description change (the three descriptions
  are at the length limit). Routing holds: the context skill's table sends "calls a tool three times" to
  tool-call-efficiency.md, which now points to stall-and-final-text.md; the tools skill routes "failures and refusal
  texts" to results-and-their-size.md; the loop skill routes stall shapes and the checked stop to
  stall-and-final-text.md. The five new public symbols are named (tool: 5 of 5).
- References and READMEs updated: stall-and-final-text.md and results-and-their-size.md (in the change);
  tool-call-efficiency.md, task-plan-and-long-tasks.md, results-and-their-size.md (refusal-for-now row),
  override-points.md and the CHANGELOG Host / operator part (this pass).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. Searched the docs for a guard row stored COMPLETED, for "the work IS done" said unconditionally, for the old
  corrective ("the result has not changed", "Do NOT call it again"), and for "a plan note says not to retry now"
  without the exception: the change rewrote stall-and-final-text.md; the refusal-for-now row of
  results-and-their-size.md and the plan-note paragraph of task-plan-and-long-tasks.md lacked the busy-service
  exception (fixed); tool-call-efficiency.md did not say what the guard answers or how the row is stored (added).
  `MCPToolRefreshesState`'s docblock quotes "the result has not changed" as the history of that attribute: true as
  history, left. The integration fixture with a COMPLETED guard row stands for a row stored before 2.18.1: true.
  `ddd-standards`: nothing concerned (no token, link, secret or setting).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The drive answered 429, the agent retried twice and then told the owner the file does not exist; why?" →
    `ddd-module-agents-tools-specialist` › results-and-their-size.md (busy service = temporary refusal, never counted)
    and `ddd-module-agents-loop-specialist` › stall-and-final-text.md (the guard's two correctives).
  - "Since the update our dashboard shows more failed tool calls with wasRefusedAsDuplicate; what changed?" →
    `ddd-module-agents-loop-specialist` › stall-and-final-text.md (guard rows stored FAILED); CHANGELOG › Host / operator.
- Review of the change (code, not knowledge), findings for the builders:
  - Nothing but the step and cost budgets bounds the retries of a refusal with a retry time: the guard, the failed-read
    streak (`countFailedCallsWithSignature()`) and the owner-visible failure count all skip temporary refusals, and the
    loop does not wait the `Retry-After` (the model is told "about N s" and calls again at once). A refusal that always
    carries a retry time while the cause is permanent is retried up to the working turn's step budget (80, ceiling 120)
    or cost brake: e.g. the drive server's `DriveTenantUnavailableException` (always `Retry-After` 10, also for "its
    secrets do not match its entry yet", a configuration fault), a rate-limit or quota refusal whose window outlasts
    the turn (the text caps the hint at 300 s). Before 2.18.1 the guard stopped such a call at the third. A cap on
    identical temporary refusals per turn (or per stretch) would bound it.
  - The plan-note skip applies only when a retry time was named: the mark is written only by
    `buildTransientServiceRefusalText()`, reached only through `findTransientServiceRefusal()` (retry-after set), and
    the skip also requires `isRefusedTemporarily()`. Other refusals for now keep their note. A subclass whose
    `buildToolFailureText()` / `buildTransientServiceRefusalText()` drops the mark gets the note back (documented).
  - The checked-stop bounce still names a busy-service refusal among the standing temporary refusals
    (`getToolNamesOfStandingTemporaryRefusals()`) and tells the model "do not repeat it — mark its item blocked",
    while the refusal's own answer said "retry … do not mark the work blocked for it". Only when the model tries to end
    with open items; contradictory wording, not a loop.
  - A guard row is now FAILED, so it counts in `countFailedCallsWithSignature()` (no `wasRefusedAsDuplicate`
    exclusion): a state-refreshing tool's exemption and the failed-read streak end one row earlier after a guarded
    repeat. Stricter, not looser.
