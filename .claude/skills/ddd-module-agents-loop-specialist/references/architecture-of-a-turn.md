# Architecture of a turn

**Reader:** host developer and package maintainer

Contents: 1. The conversation tree · 2. Entry points · 3. The drive · 4. The worker resume · 5. The step loop ·
6. Why the loop stopped · 7. Chunks, budgets and the yield · 8. After the loop · 9. Sync paths · 10. Cost of a turn ·
11. Changing the loop

## 1. The conversation tree

An `AIConversation` is one context window. A root conversation has a human (the owner) on the other side; a
delegation child is a conversation of its own whose "owner" is the orchestrating agent. A child carries
`delegatedFromMessageId` (the `delegate` call row that spawned it) and `rootConversationId` (null on a root;
`getTreeRootConversationId()` answers `rootConversationId ?? id`). The loop is the same for both: a child runs the
same `runConversationLoop()` on its own conversation, with delegation switched off (one level of delegation).
How children are spawned, admitted and reported: `ddd-module-agents-autonomy-specialist`.

A turn is not stored. `AgentTurn` and `AIConversationTurnMessages` are projections over the rows: a turn runs from one
initiator message (an owner row, a work signal, an orchestrator's task) to the next. The current turn is
`AIConversationMessages::buildCurrentTurn()`; its questions (`countModelCallSteps()`, `getCostInUSD()`, …) are asked
fresh at every step.

## 2. Entry points

| Entry | What it does |
|---|---|
| `AIConversationAgentService::driveConversation()` | the generic drive: find or create the conversation, append the owner's row (and an optional invisible start signal), then run the turn async or inline |
| `driveAdminConversation()` | `driveConversation()` with `AIConversationDriveScope::ADMIN` (impersonation, budget lift, model pick, truncate and branch, a sync turn on an IDLE conversation) |
| `startOrReopenConversationAtEntryPoint()` | a customer start that names a product entry point (`AIConversation::$entryPointKey`, checked against `ENTRY_POINT_KEY_PATTERN`); reopens the recent conversation of the same account, space and key instead of starting a new one |
| `startOrResumePurposedConversation()` / `getOrStartPurposedConversation()` | the purposed singleton per space and purpose; the agent speaks first off the purpose's kickoff signal (`ddd-module-agents-skills-and-purposes-specialist`) |
| `AIConversationTurnSignalsService::injectSignal()` | an inbound signal (a widget click, a fact of the host): a source a running turn picks up is written WAITING (merged into a waiting row of the same source while a claim is live), any other is appended index-safe; the conversation is then resumed, except when the source owes no work, or it is picked up by a running turn and a live claim exists; `resumesConversation: false` writes the row only (no running ping, no resume), for a caller that drives the next turn itself in its process (the evaluation runner's click on a shown step) |
| `resumeConversationIfReady()` | the single re-entry point of every worker, recovery pass and re-fire |

**The scope of a drive** (`AIConversationDriveScope`). CUSTOMER: the caller is the account, rights apply, the budget is
enforced, a model pick is honoured only when `getCustomerSelectableAgentModels()` lists it (otherwise ignored, never
rejected) or when it is the `preferredModelName` of the conversation's purpose (the host's choice, applied without the
list: `isModelPreferredByPurposeOfConversation()`), always async. ADMIN: the existing conversation's account (else `$runAsAccount`, else the owner of the space)
is impersonated for the drive and restored in a `finally`.

**The entry-point reopen.** `startOrReopenConversationAtEntryPoint()` takes a named lock per account, space and key
(`AIConversationsService::lockEntryPointStart()`, wait `ENTRY_POINT_START_LOCK_TIMEOUT_SECONDS`), asks
`findReopenableConversationForEntryPoint()` and returns `AIConversationEntryPointStart::reopened()` (nothing appended,
no turn) or drives a new conversation stamped with the key (`started()`). A reopenable conversation is the account's
own root customer dialog with the same key, no purpose, no initiator, not closed and not FAILED, active within
`ENTRY_POINT_REOPEN_WINDOW_SECONDS`. A lock not free in time is logged and the start runs unserialised.

## 3. The drive

`driveConversation()` in order:

1. `AIConversationDriveRequest::buildFor()` sanitises the owner text and the start signal; a customer drive with
   neither is refused. The client context of the drive (`AIConversationDriveRequest::$clientContext`) is refused over a
   cap (HTTP 400) before anything is resolved (`AgentClientContextService::prepareClientContextForStorage()`).
2. `AIConversationsService::findConversationToDrive()` decides the conversation, the space and the account. A new
   conversation is checked by `AgentSpacesService::requireAgentSpaceUsableByAccount()` (or
   `requireConversationStartWithoutAgentSpaceAllowed()` without a space). A customer continuing a closed conversation
   gets `ConversationClosedException`; a customer message on a FAILED root re-arms it
   (`AIConversationRunClaimsService::rearmRunForRetry()`).
3. A new conversation is validated before anything is stored (the wire configuration of its model,
   `resolveAgentWireConfigurationForNewConversation()`), then created (`findOrCreateConversationToDrive()`) and stamped
   once: initiator type, entry-point key, schedule, purpose, run settings, report channel, context retention.
4. The budget bypass is decided (`AIConversationDriveRequest::decideBudgetBypass()`) and persisted on the conversation,
   so the worker honours it; a plain customer drive resets it to false.
5. The start signal (if any) is written with `appendInboundSignal()`, then the owner's row with
   `persistInboundRowIndexSafe()` (carrying the client context; on a signal-only start the start signal carries it),
   then `recordInboundMessageActivity()` stamps `lastInboundMessageAt`. When a verified admin operates the session of
   the request (`AgentAdminOperatedOwnerInputService::findAdminAccountIdOfDriveOwnerInput()`, decided before the admin
   scope switches to the owner), the owner's row — on a signal-only start the start signal — is stamped with the
   admin's account id for the life of the turn (execution state in this process and the shared cache, never stored;
   `AgentWorkingState::$adminOperatedOwnerMessages`), read by a tool as
   `AgentToolCallProvenance::isCausedByAdmin()` (`ddd-module-agents-tools-specialist` ›
   call-context-and-agent-space-defaults.md).
5a. The host's hook `beforeTurnOfDriveIsDispatched($conversation, $driveRequest, $isNewConversation)` (a same-path
   subclass of `AIConversationAgentService`; default nothing) writes the host's own data onto the conversation before
   the turn is dispatched; a throw ends the drive before any turn runs.
6. Async (always for CUSTOMER, for ADMIN when not IDLE or a delegation child): `resumeConversationIfReady($conversation,
   async: true)` dispatches `AIConversationResumeMessage` FIRST, then the realtime status `running` is published.
   Sync (ADMIN on an IDLE root): an envelope `ENVELOPE_AI_CONVERSATION_TURN` is opened and `generateAgentReply()` runs
   inline, without a claim.

## 4. The worker resume

`AIConversationResumeHandler` (transport `ai_conversation_turn`, a CPU time limit of 1,800 s): load the conversation
fresh (a load failure is rethrown so Messenger retries), then `resumeConversationIfReady($conversation, async: false)`;
a drive failure is only logged — the release has already decided its outcome. Without an open envelope the handler
opens `ENVELOPE_AI_CONVERSATION_TURN` itself.

`resumeConversationIfReady()` (inline):

1. `AgentRun::forWorkerResume()`; `mintRunToken()` + `claimRun()`. Lost → return (a live worker drives).
2. `releaseRunOfIneligibleScope()`: a space or account that no longer permits automated work is released through
   `AgentRunRelease::afterScopeNotEligible()` before anything is loaded. Every release without a usable scope (not
   eligible at the claim or mid-turn, space not usable) also writes one info line to the application log with
   conversation, space and reason, beside the trace line that only a trace-enabled process writes.
3. The chunk event is recorded (`ddd-module-agents-observability-specialist`).
4. Pre-drive, inside a catch that releases with `afterPreDriveFailure()` and rethrows: attach the space's relations
   (`loadAgentSpaceRelationsIfMissing()`), load the compaction cover (`findCompactionCoverNodes()`) and the bounded tail
   (`AIConversationMessagesService::findContextTailMessages()`), materialise supervisor steers, derive:
   `hasUnansweredInboundMessage()` (an owner row or an owed signal) and an unread settled delegation batch.
5. A supervisor tandem runs its checkpoint and releases (`afterSupervisorTandemTurn()`).
6. Nothing owed → reload, re-derive, `afterNoWork()` (re-fires when work landed meanwhile).
7. A root first delivers its lost background-job reports (`AgentBackgroundJobNotificationsService::deliverLostNotificationsOfRoot()`).
   A turn that ends of background work alone opened (sub-agent run ends, job ends) waits briefly for close ends (the
   claim held, `waitForCloseBackgroundWorkEndsBeforeTheFirstModelCall()`).
8. A tool-run delegation child runs its one call without a model and finishes into its batch.
9. The conversation's `budgetBypass` becomes a grant (`AIBudgetBypassGrant::REASON_CONVERSATION_BYPASS`) on the open
   envelope for this turn only; the support override of eligibility is activated when the run settings carry it.
10. `generateAgentReply(…, asyncDelegations: true, runToken: $runToken, compactAsync: true, agentRun: $agentRun)`.
11. Branch on what the turn produced and release (section 6 and [run-claims-release-and-recovery](run-claims-release-and-recovery.md)).

## 5. The step loop

`generateAgentReply()` preloads the skills that a composed widget of the inbound and the initiator type name, then
calls `runConversationLoop()`, which records the turn's overhead costs around `runConversationLoopSteps()`.

**Before the first step:** the unused speculative capabilities are cleaned up; the base system prompt is resolved once
per run (`AIConversationModelCallsService::resolveBaseSystemPrompt()`); the run's wire configuration is resolved and
validated once (`resolveAgentWireConfiguration()` — a rejected combination ends the run with its reason); the turn-start
decisions are sent and applied (`ddd-module-agents-decisions-and-guards-specialist`); the step budget is derived;
earlier one-instruction mandates are closed; variants are resolved; the turn-start signals are appended (plan
bookkeeping, owner-question picks, owner widget edits, the purpose widget, continue-after-pause).

**Each step** (`for` header re-derives `invocationStepLimit` from `AIConversationTurnBudget`):

1. Heartbeat (worker path) — false → `AgentRunClaimLostException`.
2. Cost cap (only with a cap): the current turn's cost ≥ `maxTurnCostUsd` → `AgentLoopStopReason::costCapReached()`
   (the hard stop). Below the cap the loop counts the step's estimate too
   (`AIConversationAgentService::findWorstCaseCostOfNextStepInUsd()` →
   `AIConversationTurnBudget::estimateNextStepCostInUsd()`): spend + estimate ≥ cap makes this step the
   tool-less closing step (`AIConversationTurnBudget::isCostClosingStepDue()`, step 4), or, once a closing step was
   granted in this owner turn (`AIConversationTurnBudget::isClosingStepGrantedInCurrentTurn()`), the hard stop
   (`AIConversationTurnBudget::wouldStepCrossTheCostCap()`). From the reserve share of the cap
   (`AIConversationTurnBudget::isCostReserveReached()`) the model gets the wrap-up note once
   (`AIConversationTurnSignalsService::appendCostReserveSignalOncePerTurn()`). Details: section 7, "Cost cap: reserve,
   estimate, closing step".
3. Boundary work: the bounded wait for a platform sub-agent run the purpose asked for, the hand-over of signals that
   arrived during the turn (`appendSignalsThatArrivedDuringTheTurn()`), then the result rows of background tool calls
   whose notification this turn read (`AgentToolCallBackgroundJobsService::appendResultRowsOfReadJobEnds()`, one
   `bgjob-<job>` row each; nothing while a signal still waits for the hand-over), supervisor steers of a step beat,
   capability cleanup and unloading, the plan item's skill preload.
4. The offer: `AIConversationModelCallsService::buildOfferedToolSchemas()` → `AIConversation::buildOfferedTools()`,
   then the step's narrowing (a seeded plan drops `delegate` outside its closing act, a forced first step, the
   rejected-plan-tick brake `MAX_CONSECUTIVE_REJECTED_PLAN_TICKS` / `MAX_REJECTED_PLAN_TICKS_PER_TURN`, the budget
   closing step) into `AgentStepToolChoice` and `AgentStepToolRestriction`.
5. The model call: `performModelCallOfStep()` → `ModelResponse` (text, `ToolCalls`, usage, `RequestSnapshot`,
   `providerError`). A response written on a tool result the background screening removed is discarded and the step
   re-run once.
6. Provider error → `failFastOnProviderError()` (an ERROR row, then `AIModelCallFailedException`).
7. Stall classification and recovery; the checked stop; open tool obligations; the freshness retry; the render-report
   retry
   ([stall-and-final-text](stall-and-final-text.md)).
8. `appendTurn()`: a final text becomes the assistant TEXT row; a tool step writes its prose head (only when not
   empty — a tool call the model echoed as text beside the same real call is removed first, so an echo-only prose
   writes no row; [stall-and-final-text](stall-and-final-text.md) section 6a), then one PENDING call row per call, persisted before its execution, the database connection renewed
   (`AppMessageHandler::renewDatabaseConnection()`) and the entities earlier calls loaded forgotten
   (`forgetLoadedEntitiesBeforeToolCall()`: the Doctrine and virtual entity registries emptied and every entity
   manager of the process cleared, stamped `forgetLoaded` in the call's `loopOverheadMs`), so each call reads rows as
   stored and no tool saves back a copy an earlier call loaded; what the loop holds itself (the conversation, the run,
   the messages, the owner's account) are its own instances and stay;
   `AgentToolCallDispatchService::dispatchToolCall()` (or the fork-join
   of parallel-safe calls), the follow-ups, and the call row again with its result
   (`ddd-module-agents-tools-specialist`). A forked call executes in its own process (`AgentExecuteToolCallCommand`),
   which starts with empty registries; the parent renews and forgets again when it reaches the forked call to join it,
   so a forked call's `renew` and `forgetLoaded` stamps measure the parent's join, not the child. An inline (sync)
   sub-agent turn runs this loop in the same process and forgets before each of its own calls, inside the delegating
   call; an async sub-agent runs as its own worker job (the framework's reset before every job). Exactly one row per
   step carries the step's usage stamp: the prose head, or
   the first call row.
   A call of a tool that declares `MCPToolRunsAsBackgroundJob` may run in a worker of its own and come back after the
   step's detach window as "Still running in the background as job #N"; a provider (a sandbox command, a download)
   detaches the same way. After a step in which a call started a background job or a sub-agent
   (`AIConversation::hasStartedBackgroundJobInThisStep()`, cleared at the step head) the loop reads
   `AgentRun::$hasUnfinishedWorkThatWakes` again, which decides the offer of `wait_for_sub_agents`. On the synchronous
   drive (no run token) a root waits at the end of the step for its unreported jobs and writes their notifications as
   rows of this turn (`AgentBackgroundJobNotificationsService::appendNotificationsOfJobsEndedInSynchronousStep()`).
9. Background screening of the step's untrusted results; eviction under tool granularity.
10. Exit or continue on the `AgentTurnOutcome`: final text, the text-less end of `wait_for_sub_agents`, awaiting
    delegates (the platform writes its own `wait_for_sub_agents` row), a repeat abort, or a forced tool-less next step.

## 6. Why the loop stopped

`runConversationLoopSteps()` sets one `AgentLoopStopReason` and returns it on `AgentReply::$loopStopReason`;
`generateAgentReply()` copies it to `AgentRun::$lastLoopStopReason`, which the release reads.

| Reason | Set when | Terminal report |
|---|---|---|
| `ANSWERED` | a final text with content, or a delivered owner report as the answer | no |
| `EMPTY_FINAL_TEXT` | a final step without text | yes (may yield) |
| `PARKED_FOR_DELEGATES` | a tool result started sub-agents whose ends resume the parent | no |
| `WAITING_FOR_SUB_AGENTS` | a completed `wait_for_sub_agents` call | no |
| `CLAIM_LOST` | heartbeat, a fenced write or a duplicate index under a claim (`claimLostAfter()` keeps an earlier answer) | no |
| `REPEATED_CALL_ABORTED` | the repeat guard | yes |
| `COST_CAP_REACHED` | the turn's cost cap: spent at a step head, or a step after the cost closing step would cross it (below it the turn ends with the closing step's report, section 7) | yes |
| `BUDGET_CLOSING_STALLED` | the budget closing step produced no owner message | yes (may yield) |
| `STEP_BUDGET_REACHED` | the loop ran out of steps without another reason | yes (may yield) |

A reason with a terminal report appends an ERROR row (`terminalErrorText()`) and delivers the run report with the stop
reason of `terminalReportStopReason()`: its own text for the repeat abort, the cost cap and the empty final text
(`AgentRunReport::STOP_REASON_MODEL_GAVE_NO_ANSWER`: the model gave no answer, the step limit is not named), the step
budget for the rest. The texts are English translation keys (`AgentOwnerFacingTextTranslationService`); a host with
its own translations adds a new key. The report goes out through
`AIConversationOwnerReportDeliveryService::deliverRunReportNow()` (`ddd-module-agents-autonomy-specialist`); the loop
then marks the waiting resuming ends of background work read (sub-agent run ends and job ends,
`AIConversationMessagesService::markWaitingBackgroundWorkEndsReadAtTerminalTurnEnd()`).

## 7. Chunks, budgets and the yield

`AIConversationTurnBudget` is pure over the loaded conversation and rebuilt per question:

- Steps: an explicit `RunSettings::$maxStepsPerTurn` wins (clamped to `RunSettings::getMaxStepsPerTurnCeiling()` (`AI.contextRetention.maxStepsPerTurnCeiling`, default 120)); else a turn whose
  task plan was touched in this turn (or a work-signal turn of an autonomous purpose with an open plan) gets
  `PLANNED_TURN_BASE_STEPS` + `PLANNED_TURN_STEPS_PER_ITEM` × leaf count, at least `MAX_STEPS` and with NO step
  ceiling (the cost cap is the brake); else `MAX_STEPS`. The purpose's `stepsPerPlanItem` replaces the per-leaf steps;
  its optional `plannedTurnMaxStepsCeiling` (at most `RunSettings::getMaxStepsPerTurnCeiling()` (`AI.contextRetention.maxStepsPerTurnCeiling`, default 120)) caps the plan's steps. A tool-declared floor (`AgentWorkingState::$turnMinimumSteps`)
  and the floor of the skills loaded now (`turnMinimumSteps` in a skill file, the highest one counts;
  `AIConversationAgentService::findTurnMinimumStepsOfLoadedSkills()`) raise it, capped at
  `PLANNED_TURN_MAX_STEPS_CEILING` (or the purpose's ceiling). So do the sub-agents the turn started, whatever the model
  planned (`AIConversationTurnBudget::findSubAgentsStepFloorOfCurrentTurn()`: `PLANNED_TURN_BASE_STEPS` + the steps per
  plan item × `AIConversationTurnMessages::countSubAgentsStarted()`, the completed `delegate` rows of the turn).
  A WORKING turn (`AIConversationTurnBudget::isWorkingTurn()`: the plan touched in this turn, the open plan of an
  autonomous work signal, or sub-agents it started) gets at least `AIConversationTurnBudget::getWorkingTurnMaxSteps()`
  (setting `AgentLimitSettings::WORKING_TURN_MAX_STEPS`, default `AIConversationTurnBudget::WORKING_TURN_DEFAULT_MAX_STEPS` 80, under the ceiling)
  unless its purpose sets its own step budget (`stepsPerPlanItem` or a ceiling): cheap cached steps of a long job are no
  reason to stop it — its cost brake is.
- Cost: an explicit `maxTurnCostUsd` wins, then the purpose's `maxTurnCostUsd` (every turn of it). A working turn without
  `maxStepsPerTurn` gets `AIConversationTurnBudget::getWorkingTurnMaxCostUsd()` (setting
  `AgentLimitSettings::WORKING_TURN_MAX_COST_USD`, default `AIConversationTurnBudget::WORKING_TURN_DEFAULT_MAX_COST_USD` 4.00, read with
  `AgentLimitSettings::readFloat()`; the sub-agents' spend counts into it). Otherwise `PLANNED_TURN_DEFAULT_COST_CAP_USD` applies when
  `maxStepsPerTurn` is set, the plan was touched in this turn or a tool or a loaded skill declared a step floor. Any other turn — an
  autonomous work-signal turn on an untouched plan included — has no cost cap.
- `deriveInvocationStepLimit()`: a worker invocation runs at most `MAX_STEPS` steps; a sync path runs the remainder.
- `isClosingStepDue()`: one step before the budget, once per owner turn, the last call runs without tools.
- **Cost cap: reserve, estimate, closing step.** A cap checked only at the step head let one expensive step overshoot
  it and end the turn with the template pause text (measured: a cap of 8 USD, 7.57 spent at the head of the last step,
  that step 3.17 — a prompt-cache rewrite of a 416k context — 10.74 and no report of the work). Now, with a cap:
  1. **Reserve.** From `AI.contextRetention.turnCostReserveShare` (default
     `AIConversationTurnBudget::DEFAULT_COST_RESERVE_SHARE` 0.8, `AgentLimitSettings::TURN_COST_RESERVE_SHARE`; a value
     outside 0 … 1 switches it off) of the cap the loop appends ONE signal row `COST_RESERVE`
     (`AIConversationMessage::SIGNAL_SOURCE_COST_RESERVE`, `AIConversationSignalSource::COST_RESERVE`, text `AIConversationTurnSignalsService::COST_RESERVE_NOTE`):
     wrap up, finish the step under way, then write the owner's message. The tools stay offered. Once per owner turn,
     derived from the turn's rows (chunk-proof).
  2. **Estimate.** Before each step (`AIConversationTurnBudget::estimateNextStepCostInUsd()`): the cost of the newest
     measured step — the newest row stamped with its usage (`AIConversationTurnBudget::findNewestRowStampedWithUsage()`),
     its `costInUSD`, else its tokens at the catalog prices —
     times the margin `AI.contextRetention.turnCostStepEstimateMargin` (default
     `AIConversationTurnBudget::DEFAULT_STEP_COST_ESTIMATE_MARGIN` 1.5, `AgentLimitSettings::TURN_COST_STEP_ESTIMATE_MARGIN`,
     below 1 counts as 1), plus the text of the rows after that call written to the cache (characters / 4, pictures
     not counted). The whole context written to the prompt cache again (`AIConversationTurnBudget::estimateWorstCaseStepCostInUsd()`:
     the input of the newest stamped call, its output and the text after it, every token at the write price, plus the
     output once more) counts — when it is larger — only where the cache really is rewritten: the cache may have expired
     (more time since the newest model call, its request snapshot's `sentAt`, than the lifetime recorded for the turn:
     `AIConversationModelCallsService::findPromptCacheWriteTtlRecordedInCurrentTurn()`, 5 minutes or 1 hour,
     `AIConversationTurnBudget::PROMPT_CACHE_LIFETIME_SECONDS`, `AIConversationTurnBudget::findPromptCacheLifetimeSeconds()`,
     `AIConversationTurnBudget::isPromptCacheExpiredBeforeNextStep()`), or a picture step cut is due on this call while the
     picture anchor is off (known before it: `AgentModelInput::isPictureStepCutDueOnNextCall()`; with
     `AI.toolCallImageStore.retention.promptCacheAnchor` on, the default, the cut call writes only what follows the
     anchor and the step margin covers it). It is priced at the lifetime the turn uses
     (`AIModel::calculateEstimatedCostAmount()` of ddd-ai's catalog prices). Null (no brake from it) without a stamped
     call, or without a measured cost and a priced model. Measured with the whole context counted on every step (the
     rule of 3.31.0): a cap of 0.24 USD ended at 0.097 with about 44k tokens of context, and on Opus at 420k tokens the
     rewrite alone is about 3.40 USD, so an 8 USD cap closed at about 4.60. When spend + estimate reaches the cap, the
     step is the closing step (`AIConversationTurnBudget::isCostClosingStepDue()`; never the turn's first step, once per
     owner turn, the same working-state stamp as the step budget's closing step): it runs without tools behind
     `AIConversationTurnSignalsService::COST_CLOSING_NOTE` (the instructions
     `AIConversationTurnSignalsService::CLOSING_NOTE_INSTRUCTIONS` of `BUDGET_CLOSING_NOTE`, signal source
     `BUDGET_CLOSING`), and its text is the owner's message — with the pause footer of the spending limit
     (`AgentRunReport::STOP_REASON_COST_BUDGET_USED_UP`) when work remains. A stalled cost closing step ends as
     `costCapReached()` (the cost report), not as `budgetClosingStalled()`. The trace line
     `turn.costCap.fullContextRewriteCounted` names a step whose estimate counted the rewrite and why. A host changes the
     inputs through a same-path subclass of `AIConversationAgentService` (protected: `findAIModelForStepCostEstimate()`,
     `findCurrentUnixSecondsForStepCostEstimate()`, `isPictureStepCutDueOnNextCall()`).
  3. **Hard stop.** A spent cap at the step head, and a step whose estimate reaches the cap after the closing step
     was granted, stop the turn with `costCapReached()` and the template report. The closing step itself may cost more
     than its estimate (a rewrite the estimate did not foresee); nothing else runs past the cap.
- A notification is no turn initiator, so the strand a background-work end opens belongs to the owner's turn before
  it. On a strand opened by such ends alone the budget counts only the steps since the newest turn end
  (`AIConversationTurnMessages::countModelCallStepsAgainstTheBudget()`; a turn end is a completed
  `wait_for_sub_agents` or an assistant text no call row of its step follows), so an end after a spent turn still gets
  steps. What bounds a chain of such strands is the cap of jobs since the owner's newest message
  (`AI.backgroundJobs.maxJobsPerOwnerTurn`) and, in a scheduled run, `scheduledRun.maxJobsPerRun`.
- A step that only follows up running work (`check_delegations`, `wait_for_sub_agents`;
  `AIConversationTurnMessages::DELEGATION_FOLLOW_UP_TOOL_NAMES`, `AIConversationTurnMessages::findDelegationFollowUpOnlyStepPositions()`)
  is free of the budget, up to `AIConversationTurnMessages::FREE_DELEGATION_FOLLOW_UP_STEPS_PER_TURN` (6) per stretch;
  beyond that it counts, so a polling loop still ends. A `check_delegations` overview without news since the previous
  one (no signal, no owner row in between, work still running: `DelegationStatusReport::$hasWorkStillRunning`,
  `CheckDelegationsTool::isRepeatWithoutNews()`, looking back at most `CheckDelegationsTool::PREVIOUS_CHECK_LOOK_BACK_ROWS` rows) is answered with `CheckDelegationsTool::NOTHING_NEW_ANSWER`
  (`CheckDelegationsTool::answerNothingNewSinceTheLastCheck()`), which points to `wait_for_sub_agents`.

After the loop, `shouldYieldInvocationForContinuation()` decides the chunk yield: only a worker invocation, only for
`STEP_BUDGET_REACHED`, `BUDGET_CLOSING_STALLED` or `EMPTY_FINAL_TEXT`, only when the batch was used up and the turn's
budget is not. The yield appends a `SIGNAL_SOURCE_TURN_CONTINUATION` signal, stamps `agentTurnOwedAt`
(`recordInboundMessageActivity(…, stampAgentTurnOwed: true)`) and marks the reason `withYieldForContinuation()`. The
release then re-fires; the next invocation re-claims, reloads the cover and tail, and continues the same turn.

## 8. After the loop

In `generateAgentReply()`, best-effort and never for a delegation child: compaction when due
(`AIConversationCompactionService::compactConversationIfDue()`, logged at error level when it fails —
`ddd-module-agents-context-specialist`), then the display summary when stale
(`AIConversation::isDisplaySummaryStale()` → `AIConversationsService::generateAndPersistSummary()`, async through
`AIConversationSummarizeMessage` on the worker path; `refreshDisplaySummaryWhenStale()`). The summary writes the
`summary` column alone. A turn whose loop THROWS asks for the summary too, before the error goes on: the owner's
message stays in the history and its card needs a title.

The display summary, in full (`AIConversationsService::generateAndPersistSummary()`):

- **Nothing to describe, no call.** A conversation without a TEXT row of the owner or the assistant and without a
  compaction cover (`AIConversation::hasContentForDisplaySummary()`) gets no summary and costs no model call; the web
  client lists only conversations with a title.
- **Never an empty card after a call.** When the model answers without title or text, its call fails (provider,
  budget), the scope refuses automation or the summarize job fails anywhere else (loading, preload: the summarize
  worker), a conversation without a stored summary gets the
  fallback title from the owner's first words (`AIConversation::buildFallbackDisplaySummary()`,
  `AIConversationsService::persistFallbackSummaryWhenNoneIsStored()`; no model call; title at most
  `AIConversation::FALLBACK_DISPLAY_SUMMARY_TITLE_MAX_CHARACTERS`, text at most
  `AIConversation::FALLBACK_DISPLAY_SUMMARY_TEXT_MAX_CHARACTERS` characters). It carries no `coveredUpToMessageIndex`, so the
  conversation stays stale and the next settle asks the model again. A stored summary and a title edited by hand are
  never replaced by a fallback.
- **The reader's language.** Title, text and outcome are written in the user's interface language
  (`AgentSpacesService::findKnownUserLanguageCode()`: the language the conversation confirmed, else the space's
  `AgentSpace::findLanguageCode()`), passed as `{%SUMMARY_LANGUAGE%}` of the prompt `AI.Conversation.Summary`
  (`ArgusAIConversationSummary::buildSummaryLanguageInstruction()`); only when neither is known, the conversation's
  own language (`ArgusAIConversationSummary::SUMMARY_LANGUAGE_OF_THE_CONVERSATION`). A host that keeps the interface
  language elsewhere (on the account) overrides
  `findKnownUserLanguageCode()`; `resolveUserLanguageCode()` follows it. A host that replaced the prompt file whole
  writes the placeholder into its own copy.
- **Every kind of conversation.** A chat or scheduled turn settles through this path; a voice call's sentences are
  written by its session worker, so the end of an answered call asks for the summary
  (`AgentVoiceCallsService::persistCallEnd()`). What still did not land is caught by the reaper's missing-summary
  pass (`app:agent:reap`: root conversations of the last two days, older than ten minutes, with text and no summary,
  at most 50 per run), and old rows by `app:agent:backfill-conversation-summaries` (the selection
  `AIConversationsService::findConversationIdsForDisplaySummaryBackfill()` over an `AIConversationSummaryBackfillScope`:
  space, account, ids, creation window, limit, rebuild). Delegation children get no
  summary (no history card).

`AIConversation::$summary` is a lazy-loaded value object of the Argus repository backed by that column: reading the
property when no summary is stored GENERATES one with a model call. A reader that only shows the summary uses
`AIConversation::getSummaryWithoutGenerating()`; the staleness check tests the property with a single-level `isset`,
which never fires the load.

After an answered root turn that re-fired nothing, `AIConversationTurnEndFollowUpsService::runFollowUpsOfAnsweredTurn()`
runs: the schedule's completed firing (not caught), memory curation, the supervisor checkpoint, the purpose-goal close
and the `AIConversationSettledOwnerTurnListener` services — each best-effort.

Before the first model call, the `AIConversationTurnStartListener` services may write rows the turn must read; the
loop reloads the tail when one answers true. Both listener interfaces are autoconfigured by tag
(`ddd-module-agents-specialist`).

## 9. Sync paths

The console, an evaluation harness and the ADMIN "wait for the reply" call `generateAgentReply()` directly: no claim,
`runToken` null, the whole remainder inline, compaction inline unless `compactAsync`. On a persisted conversation the
writes still take the index lock and the transaction; only the claim check is skipped. A conversation without an id
(an ephemeral evaluation run) is written in memory only, with transient ids from `AgentTransientMessageIds`.
Without a run token nothing is detached into a background job (`AgentBackgroundJobAdmission::REFUSAL_REASON_SYNCHRONOUS_DRIVE`):
the call runs under its own limit; an explicit start (`wake_me`, a provider's `background: true`) is admitted and the
loop waits for it at the end of the step (step 8 above).

Two pieces of process state still sit outside `AgentRun`: a resume the handler did not start (a `sync://` job, an
inline evaluation drive) reads the receipt of the LAST job the handler received in the process
(`AIConversationAgentService::$lastWorkerJobReceipt`), and the options for rows written outside a run stay on the
service instance (`turnOptionsOutsideARun()`) — the last entry's options, sticky for the life of the instance. Do not
build on either.

## 10. Cost of a turn

N = messages of the conversation, S = steps of the turn, C = loaded skills, T = tools offered in a step, K = nodes per
compaction roll-up.

| Phase | Method | Cost |
|---|---|---|
| Cover load (once per invocation) | `AIConversation::findCompactionCoverNodes()` → `ConversationCompactionNodesService::findCoverNodesForConversation()` | O(log_K N) indexed reads: the recency-graded cover, never every node |
| Tail load (once per invocation) | `AIConversationMessagesService::findContextTailMessages()` | one query: the raw tail past the cover edge |
| Memory directives | `AIConversation::findMemoryDirectivesBlock()` | one indexed query per memo key, again only after a memory write |
| Context build | `AgentModelInput::buildSystemSegments()` / `buildTailEntries()` | O(segments + C + tail), in memory |
| Offer | `AIConversation::buildOfferedTools()` → `AgentOfferedTools::buildFor()` | O(T), every step |
| Model call | `AIConversationModelCallsService::performModelCallOfStep()` | one model call (two with a forced re-drive) |
| Tool calls | `appendTurn()` → dispatch or fork-join | per call one execution and two persists |

A turn costs a few indexed queries, S model calls and its tool work; the model input is bounded by the cover and the
tail, not by N. The resume's claim is one conditional UPDATE and the derive walks the loaded tail from its end, both
independent of N. A sub-agent run end is one transaction over three rows; its notifier reads the parent's sub-agent
records once (`AIConversationMessagesService::findSubAgentRecordsOfConversation()`, default limit
`SUB_AGENT_RECORDS_DEFAULT_LIMIT`). Each background dispatch carries an id only; nothing in the background scales with N
on the turn's thread.

## 11. Changing the loop

- A new step concern goes into its own service, called with the `AgentRun` as a parameter; the agent service keeps the
  drive, the worker entry, the loop and the release ([service-map](service-map.md)).
- A new way out of the loop is a new `AgentLoopStopReason` constant and factory; decide `mayYieldForContinuation()`
  and `endsWithATerminalReport()` for it.
- State a later step needs is derived from rows or carried on `AgentLoopCorrectionState` (one invocation) — never a
  property of a service.
- Every arrow across a worker boundary carries an id; the handler loads the entity fresh.
