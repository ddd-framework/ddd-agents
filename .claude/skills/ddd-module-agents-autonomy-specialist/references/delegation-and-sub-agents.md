# Delegation and sub-agents

**Reader:** host developer and package maintainer

Contents: the model in short · the four tools · who can start a sub-agent · the spawn · model tiers of sub-agents · the advisor · admission and capacity · the run end · the notification · the short wait and parking · results, messages and continuations · background operations · deadlines, timeouts and lost notifications · what a host provides · tunables · traps

## The model in short

- A sub-agent is a **child `AIConversation`**: `delegatedFromMessageId` points at the `delegate` call row that started
  it, `rootConversationId` at the parent. The parent's loop and the child's loop are the same loop (why: the loop
  skill `ddd-module-agents-loop-specialist`, design decision "a sub-agent is a conversation").
- **One level only.** A child is never offered `delegate`; a child that still calls it gets
  `AIConversationDelegationSpawnService::ONE_LEVEL_REFUSAL`. A tool result inside a child starts no sub-agent and the
  platform's background requests are skipped for children. There is no depth setting.
- **One `delegate` row is one sub-agent.** A call starts one sub-agent; a call whose `parallelTasks` holds several
  items starts one per item — the call's own row carries the first item, every further item gets a `delegate` row of
  its own right after it (see "Parallel tasks of one call").
- The `delegate` row **is the sub-agent's record**: its `delegationResults` column holds one
  `DelegationSubAgentRecord` under `DelegationResults::SUB_AGENT_KEY`. Each change of state is one guarded write on one
  run of that record; after the spawn the parent never writes the column again.
- The call's answer is **final at the spawn** ("Sub-agent #3 … started (running). Its result arrives as a notification
  when it ends."). The parent's turn does not wait on the call.
- **Every run end becomes exactly one signal row in the parent** — `SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED` (resumes the
  parent) or `SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME` (rides the parent's next genuine turn). The text holds
  facts only; the model decides what to do with them. The one exception: a run cancelled together with its parent
  (`cancelledByOwner`) is stamped reported and writes no row — the parent is closed.

## The four tools

All four are built in `AgentOfferedTools` and dispatched by `AgentToolCallDispatchService`. The contract every meta
tool shares belongs to the tools skill `ddd-module-agents-tools-specialist`.

| Tool | Offered | Arguments and effect |
|---|---|---|
| `delegate` (`DelegateTool`) | every step of a root conversation | `label` (at most `AgentDelegationTask::LABEL_MAX_LENGTH` characters), and either `task` + `skill_names` (an agent task) or `toolName` + `toolArguments` (one tool run, no model). A call that names `toolName` is a tool run; its `task` text is ignored. Or `parallelTasks`: two or more items of that shape, one sub-agent each; the top-level task fields are then not read, one item is the call itself. |
| `check_delegations` (`CheckDelegationsTool`) | a follow-up of `delegate` (`AgentMetaToolFollowUps::GROUP_DELEGATION`): from the conversation's first `delegate` row on (loaded, else stored: `AIConversation::hasDelegationHistory()`, so a compacted or cold-started conversation keeps it), never in a child; under append-only it joins through the history (the `call_tool` text block "Tools added now", else an item) and stays | no argument: one line per sub-agent, the newest `DelegationStatusReport::RECORDS_IN_FULL_MAX`; `subAgent` (a number or "#3"): every run of that sub-agent, its full result and the child's newest `DelegationStatusReport::DRILL_DOWN_STEPS_MAX` steps |
| `message_sub_agent` (`MessageSubAgentTool`) | beside `check_delegations` | `subAgent`, `message` (cut to `MessageSubAgentArguments::MESSAGE_MAX_LENGTH`) — see "Results, messages and continuations" |
| `wait_for_sub_agents` (`WaitForSubAgentsTool`) | in every mode only on a root turn opened by ends of background work alone (run ends, job ends) while work that wakes the parent still runs (a sub-agent run or an unreported RESUME job) (under append-only it joins through the history at the first such turn and is never listed on the owner's turn of the `delegate` call); from the first call where the host offers the delegation follow-ups from the start | `reason`; a completed call ends the turn without text |

Background jobs share two of them: `check_delegations` is also opened by the root's first background job (group
`AgentMetaToolFollowUps::GROUP_BACKGROUND_WORK`, even without a `delegate` row) and lists the newest jobs after the
sub-agents; `wait_for_sub_agents` waits for sub-agents and unreported waking jobs alike, and its offer reads the shared
question `AgentWakingWorkService::hasUnfinishedWorkThatWakes()`. The "Still running:" line of a run-end notification
names both (`DelegationRunEndNotification::buildStillRunningLine()`). Background-jobs reference.

The follow-ups describe themselves; `delegate`'s own description no longer explains them. A host that wants them from
the first call sets `offersMetaToolFollowUpsFromTheStart: true` (`config/app/AI/agentModelInputOptions.php`, a purpose's
`modelInputOptions:`), or overrides `AIConversation::offersMetaToolFollowUpsFromTheStart(string $group)` /
`unlocksMetaToolFollowUps(string $group)` in its same-path subclass.

A call on a notification turn whose other sub-agents ended while the call was made is no refusal: it is COMPLETED
with `WaitForSubAgentsTool::ALL_ENDED_MEANWHILE_TEXT` ("every result is in the notifications, the newest follow this
call") and `WaitForSubAgentsTool::ALL_ENDED_MEANWHILE_NEXT_STEP_TEXT` (go on with the task with them; answer the owner
when the task is done or a decision is needed), does not end the turn (`isTurnEndAnswer()`,
`AIConversationMessage::isTurnEndWithoutTextCall()`) and keeps the next step's tools (or names a declared next step):
an "answer now" ended a turn after a picture set without the document the task asked for. No text the model reads at a
run or set end says "reply now" while the task may be unfinished: the set summary and the picture notes say to go on
with the task and how to report once it is done.

`wait_for_sub_agents` refuses when the owner wrote during the turn (forcing a step without tools) or when the turn was
not opened by notifications alone (the answer names the next move: answer, saying what still runs).
`message_sub_agent` refuses inside a sub-agent and refuses the same message to the same sub-agent twice in a turn.

## Parallel tasks of one call

`DelegateToolArguments::fromToolCallArguments()` reads `parallelTasks` (`DelegateToolArguments::PARALLEL_TASKS_ARGUMENT`)
into `DelegateToolParallelTaskArguments`, one `DelegateToolArguments` per item with its `parallelTaskItemNumber`.
`AIConversationDelegationSpawnService::spawnParallelTasksOfModelCall()` then:

- puts the first item on the call's own row and every further item on a `delegate` row appended after it
  (`call_fanout_` id, the item in the single-task shape, the call's `emittedBatchId` — set to the call's id when the
  step had one call, so the sync guard "a sub-agent of this step failed" spans the items);
- runs the model's guards per item: a refused item, or one without a task shape, is a `NOT_RUN` record on its own row
  and that row FAILED; the other items run. A call whose items name no task at all is rejected as a whole, no rows;
- async, queues every child and admits them together once every row exists (`promoteQueuedDelegations()` once); sync,
  runs them inline in item order;
- answers the call's row with the first item's answer plus `DelegateTool::buildParallelTasksAnswerTail()` (the other
  items started, the ones refused); every further row carries its own answer.

The name is not `tasks`: rows stored before one sub-agent per call carry `arguments.tasks[]`, and their readers
(`DelegationResults::buildSubAgentRecords()`, `getDelegationTaskCount()`, the activity line, the web's
`derive-agent-activity`) count those items as the row's sub-agents.

## Who can start a sub-agent

Three entries of `AIConversationDelegationSpawnService`, one body (`spawnSubAgent()`):

| Entry | Started by | Requested by (`AgentSubAgentRequest`) |
|---|---|---|
| `spawnSubAgentOfModelCall()` | the model's `delegate` call | `REQUESTED_BY_MODEL` |
| `spawnSubAgentsRequestedByToolResult()` | a completed tool whose structured result carries delegation keys | `REQUESTED_BY_TOOL_RESULT` |
| `spawnSubAgentsOfPlatformRequests()` | `backgroundOperations` of a tool result and the purpose's warm-ups | `REQUESTED_BY_PURPOSE_STEP` |

The last two write one synthetic `delegate` row per requested sub-agent, so every sub-agent has the same record no
matter who asked. A tool requests sub-agents through these keys of its structured result, parsed by
`AgentDelegationRequestFromToolResult::fromStructuredContent()`: `delegationTasks`, `delegationTaskLabels`,
`delegationSkillNames`, `delegationMaxStepsPerTurn` (clamped to `RunSettings::getMaxStepsPerTurnCeiling()`),
`delegationModelName`, `delegationNextStepWhenAllSubAgentsEnded`, `delegationAwaitedConversationIds`,
`delegationNotifiesParentWithoutResuming`. The shape of each field (a task as a string or an object, skills per task,
labels by position) is defined once, in the loop-control reference of the tools skill
`ddd-module-agents-tools-specialist`; this reference explains what the platform does with the sub-agents they start.

Three task kinds: an agent task (`AgentDelegationAgentTask`, a model loop), a tool run (`AgentDelegationToolRunTask`,
one tool call, no model) and an awaited run (`AgentDelegationAwaitedRunTask`: a conversation that already runs is
adopted as the child; nothing is seeded, it ends through the normal run end).

`delegationNextStepWhenAllSubAgentsEnded` is stored on every record of the request and rendered once, as a "NEXT"
line, in the notification of the run end that leaves no unfinished run in that request — only when every other record
of the request has ended and been reported (`DelegationSubAgentRecord::hasCurrentRunEndedAndBeenReported()`). A
request with a `superseded` run owes no next step (`DelegationRunEndNotification::buildRequestEndedLine()`).

The spawn does not de-duplicate requests of a tool result: a tool that starts sub-agents guards itself against a second
call in the same turn, for example by asking the turn's messages (`AIConversationMessages::buildCurrentTurn()`) for an
earlier completed call of itself (`AIConversationTurnMessages::hasCompletedToolCallNamed()`).

**Awaited conversations.** The child's anchor columns are stamped once, guarded
(`AIConversationRunClaimsService::stampAwaitedConversationAsSubAgentChild()`: only while the conversation has not ended
and belongs to no other row). A worker driving it mid-turn adopts the anchor at its turn end
(`AIConversationDelegationResultsService::adoptDelegationAnchorJoinedMidTurn()`). One that had already ended ends its
run COMPLETED at once; one that belongs to another request ends FAILED with the reason.

**Purpose warm-ups.** A warm operation with `awaitGraceSeconds` above zero (`AIConversationPurposeWarmOperation`, carried
on `AgentSubAgentRequest`) makes the purpose's next step wait up to that long for it
(`AIConversationPurposeBackgroundWorkService`).

## The spawn

Before any spawn, the dispatch refuses `delegate` under a purpose that seeds its task plan, unless the next plan item
is in the purpose's closing act (`AgentToolCallDispatchService::findSeededPlanRefusal()` →
`DelegateTool::findSeededPlanRefusal()`): the call is answered as completed with `DelegateTool::answerSeededPurposeRefusal()`,
in the words of `agentApplicationWording.php` — no record, no child, no `NOT_RUN`.

`spawnSubAgent()`:

1. **Refusals of a model call** (`findRefusalOfModelRequestedTask()`): no task shape; an agent task without
   `skill_names` while the purpose restricts the loadable skills; a tool run of a tool the model is not offered; a
   tool run repeating an identical completed write or a reusable read of this turn; on the synchronous path a call
   after an earlier sub-agent of the same step failed. A refusal writes a `NOT_RUN` record (reason `refused` or
   `earlierSubAgentFailed`), marks the call FAILED and answers with the correction. No child, no deadline.
2. **Deadline row** (asynchronous path only): one `AIConversationDelegationBatch` per run,
   `AIConversationDelegationBatchesService::createSubAgentRunDeadline()`, see "Deadlines".
3. **The child** — `AIConversationDelegationChildSeedService::createAndSeedDelegationChild()`: the child inherits
   account, agent space, `rootConversationId`, budget bypass, `scheduleId`, `initiatorType`, the frozen time zone
   and the model override from the parent; its first row is the task (role USER, author AGENT); its loaded skills are
   the requested ones that pass the parent's entitlement, vision and purpose gates. A tool run gets the skill that
   provides the tool and the purpose `Background.MechanicalOperation`.
4. **The record** — `DelegationSubAgentRecord::queued()` (run 1 QUEUED) is written into the parent's `delegate` row
   inside the parent's claim-fenced write. The number (`#3`) is one above the highest number of any `delegate` row of
   the parent, reduced rows included (`AIConversationMessagesService::findNextSubAgentNumber()`). A request of several
   platform rows is admitted only once all its rows exist
   (`AIConversationDelegationSpawnService::admitAndAnswerPlatformDelegateRows()`); until then each row answers with
   `DelegationSubAgentRecord::buildAnswerTextBeforeAdmission()`.
5. **Run it.** Asynchronous: the child goes QUEUED and is admitted against the capacity (below), then an
   `AIConversationResumeMessage` is dispatched for it — on the turn transport (`AgentMessengerTransports::TURN`); a
   host that does not route it runs it synchronously in the dispatching process. Synchronous (console, eval, a drive without a run claim): the
   child runs inline in this step through `AgentChildTurnRunnerInterface::runInlineChildTurn()` (implemented by the
   loop service itself and passed in — a host never implements it unless it replaces the loop) or
   `AIConversationDelegationToolRunService::runToolRunChildTurn()` for a tool run.

The child's system prompt carries the prompt `AgentAIPromptNames::APP_AI_AGENT_SUB_AGENT_DIRECTIVE`: one level, least
work, no writing tool unless the task asks for it, an `ORCHESTRATOR_MESSAGE` signal is the parent speaking, the answer
is plain facts. A host replaces the prompt file to change it.

## Model tiers of sub-agents

The strong model keeps the judgement and hands execution to cheaper, faster models itself: `delegate` (each item of
`parallelTasks` too; a `tier` beside `parallelTasks` is the tier of every item that names none) takes an optional
`tier` — `AgentDelegationModelTier::FAST`, `BALANCED` or `STRONG`, never a model name. The call's argument
(`DelegateToolArguments::MODEL_TIER_ARGUMENT`) is read into `DelegateToolArguments::$modelTier` and carried as
`AgentSubAgentRequest::$requestedModelTier`; the spawn's decision is `AgentSubAgentRequest::$modelChoice`, an
`AgentDelegationModelChoice` (requested tier, pinned model, model and tier it runs on, note).

- **The host maps the tiers** to models of its own list in `config/app/AI/delegation.php`
  (`AgentDelegationModelTierSettings`, per key with `Config::getSetting()`): `AI.delegation.modelTiers`
  (`['FAST' => '<model>', 'BALANCED' => '<model>', 'STRONG' => '<model>']`, a tier left out is unmapped),
  `AI.delegation.defaultTier` (the tier of a sub-agent whose request names none; null = the parent's model) and
  `AI.delegation.subAgentStartSeconds` (the fixed start cost told to the model, default
  `AgentDelegationModelTierSettings::DEFAULT_SUB_AGENT_START_SECONDS` 8). Unmapped by default: no `tier` argument, no
  facts, every sub-agent on its parent's model — nothing changes. `app:agent:check-installation` (check
  `AgentInstallationCheckService::CHECK_DELEGATION_MODEL_TIERS`) warns about an unknown tier, a model the catalog does not know or offers to no
  agent, a lower tier priced above a higher one and an unmapped default tier
  (`AgentDelegationModelTiersService::findModelTierConfigurationProblems()`).
- **The choice** (`AgentDelegationModelTiersService::chooseModelOfSubAgent()`, called by
  `AIConversationDelegationSpawnService::chooseModelOfSubAgentRequest()` for an agent task before its child profile is
  built) pins the tier's model as the child's `aiModelNameOverride` through the profile's `modelName` — the same path a
  tool's `delegationModelName` takes, so the vision gate of the seed reads the child's model. It keeps the child on the
  parent's model, with a note, for: an unknown tier, an unmapped tier, a model the catalog does not know or offers to
  no agent (`agentEligible`), a tier above the parent's, and a blind model when a requested skill needs pictures. Above
  the parent: by rank when the parent's model is mapped to a tier, else by the blended catalog price
  (`AgentDelegationModelTiersService::findBlendedPricePerMillionTokens()`, ten input tokens per output token); a price
  that cannot be compared counts as above. The parent's model is the turn's override, else the conversation's, else the
  agent default (`AgentDelegationModelTiersService::findModelNameOfConversation()`). A model a requesting tool pinned
  (`delegationModelName`) wins over every tier. A tool run and an awaited run choose nothing.
- **Up is the advisor, not a sub-agent.** A sub-agent never runs above its parent; a stronger model is asked through
  `consultAdvisor` (see "The advisor" below). A model below the highest mapped tier reads
  `AgentDelegationModelTiersService::FINAL_CHECK_FACT` in the facts while the advisor has a model.
- **The record** (`DelegationSubAgentRecord::$modelName`, `DelegationSubAgentRecord::$modelTier`,
  `DelegationSubAgentRecord::$modelTierNote`, stored only when set) shows
  the model and tier the child runs on; the spawn answer ends with the note
  (`DelegationSubAgentRecord::buildModelTierNoteTail()`), the operator head line names model and tier, the trace event
  `turn.subAgent.modelTier` the choice. The child's rows carry their own `aiModelName` and cost, so the tree's sums
  (`AIConversationMessages::getTotalCostUsd()`, the run cost of a sub-agent) add each row at its own model's price.
- **What the model reads:** `delegate`'s description carries `DelegateTool::DIVISION_OF_WORK_RULE` always (judgement
  stays with the model; execution with a clear, complete specification goes to a sub-agent, started with the slow
  parts, when the saved work outweighs a start; cost is a valid reason), with tiers also `DelegateTool::TIER_RULE` and
  the facts of `AgentDelegationModelTiersService::buildModelTierFactsText()`: its own tier, each tier's price and speed
  against its own model, the default, the cap and the start cost. Rule 5 of `Agentic.md` and the skill `Agent.Model`
  say the same: cost is a reason to delegate, never to switch the own model. The tier enum and the facts are built per
  call from the configuration and the catalog, for the model the run runs on (`AIConversation::putDelegationModelTiersOfRunIntoOfferedToolsInputs()`: `AgentRun::$modelNameOverride`, else the conversation's model, else the agent default),
  `AgentOfferedToolsInputs::$delegationModelTierNames`, `AgentOfferedToolsInputs::$delegationModelTierFacts`,
  `DelegateTool::withModelTiers()`): stable bytes for a model.
- **Evaluation:** `AgentEvalRunFigures::countModelCostPerModelAndTier()` fills
  `AgentEvalRunFigures::$modelCostUsdByModelName`, `AgentEvalRunFigures::$modelCostUsdByTier` (a model mapped to no tier
  under `AgentEvalRunFigures::UNMAPPED_TIER_KEY`; amounts through `AgentEvalRunFigures::roundUsd()`) and
  `AgentEvalRunFigures::$topTierCostShare` (the share of the model cost spent on the root's model);
  `expect.performance.maxTopTierCostShare` bounds it.

## The advisor

`consultAdvisor` (package `AgentAdvisorMCPPackage`, skill Agent.Advisor, `AISkill::AGENT_ADVISOR`) asks a stronger
model ONCE: no tools, a system text (`AgentAIPromptNames::APP_AI_AGENT_ADVISOR_CONSULTATION`, file
`config/app/AI/Prompts/AI/Agent/AdvisorConsultation.md`), one user message of the brief and up to 8 pictures as
content parts. It is synchronous and its answer comes back whole as the tool's result, where `delegate` runs
asynchronously and cuts a verdict at 8,000 characters. For a hard decision, the plan or prompts of a large job, and the
final check of produced work (pages, picture sets) on a model below the advisor; how often follows the goals' advisor
line (below, "How often follows the goals"). The model never switches
its own root model; the advisor is how it reaches a stronger one.

- **Classes.** `AgentAdvisorConsultationsService` (limits, model, payer, the call: `consultAdvisor()`,
  `buildAdvisorConsultation()`, `refuseConsultationOutsideLimits()`, `countConsultationsOfCurrentTurn()`), the value
  object `AgentAdvisorConsultation` (`$brief`, `$pictureDataUrls`, `$answerText`, `$failureReason`, `$modelName`,
  `hasAnswer()`), its Argus loader `ArgusAgentAdvisorConsultation` (`useModel()`, OpenRouter chat completions, no cache),
  the request DTO `AgentAdvisorConsultRequestDto` (`brief`, `files`: references or drive paths, resolved like
  `viewImages`).
- **Workspace pictures.** A check render a shell step wrote a moment ago (`work/<conversation>/chk-1.png`, not saved to
  the drive yet) is read in the live workspace: `AgentWorkspacePicturesService` asks every `AgentWorkspacePictureReader`
  (tag `ai.agent_workspace_picture_reader`; the sandbox ships one) — first for `work/…`, `/workspace/…`,
  `drive/work/…` (`AgentWorkspacePicturesService::namesWorkspaceFileFirst()`), else when the drive does not hold the
  path. A read that fails for a passing reason (the workspace's shell still busy with a command of the same step: the
  sandbox answers `SHELL_BUSY`) is tried again a few times with a short pause
  (`AgentWorkspacePicturesService::WORKSPACE_BUSY_READ_ATTEMPTS`, `AgentWorkspacePicturesService::WORKSPACE_BUSY_RETRY_PAUSE_MILLISECONDS`,
  `AgentWorkspacePicturesService::readWorkspacePictureRetryingWhileBusy()`); a reader's 400 / 404 / 403 is final at once.
  Still failing: a temporary refusal (`AgentToolCallRefusedTemporarilyException`,
  `AgentWorkspacePicturesService::WORKSPACE_BUSY_REFUSAL`; `consultAdvisor` answers
  `AgentAdvisorMCPPackage::WORKSPACE_BUSY_REFUSAL`, "call consultAdvisor again"), never an internal error, and nothing
  was asked, so it does not count against the cap; a reader that keeps failing for another reason is logged once
  (`IssuesLogService`, warning). A reader may throw the temporary refusal itself for a known passing state.
- **Who is offered it.** Only a model below the advisor: never the advisor's own model, never a tier at or above the
  advisor's (`AgentAdvisorConsultationsService::isAdvisorOfferedToModel()`, `AgentAdvisorConsultationsService::isAdvisorOfferedToConversation()`). The
  model judged is the one the turn runs on: the run's override (`AgentRun::$modelNameOverride`: a per-turn pick,
  `app:agent:chat --model`, the eval suite's `--models`), else the conversation's model, else the agent default
  (`AgentAdvisorConsultationsService::isAdvisorOfferedToConversationOnModel()`). The
  offer leaves Agent.Advisor out for such a model (`AISkillOfferRestrictions::$modelWithheldSkillNames`, offer step
  `modelWithheld`) and `FINAL_CHECK_FACT` follows the same rule; the tier facts are those of the run's model too.
- **The call checks the caller.** `consultAdvisor` called by the advisor's model or a stronger one (the model stamped
  on the tool-call row that carries the call, `AIConversationMessage::$aiModelName`; a call without such a row, a
  direct call, is judged by the conversation's model, else the agent default) is refused right after the check for a
  configured advisor model, before the brief, picture and cap checks, with
  `AgentAdvisorConsultationsService::STRONGEST_MODEL_REFUSAL` ("you are the strongest model here … decide yourself";
  `AgentAdvisorConsultationsService::refuseConsultationOutsideLimitsOfCallingModel()`): nothing is called and it does not
  count against the turn's cap, so a stale offer costs no call.
- **The model.** `AI.advisor.modelName`, else the STRONG tier of `AI.delegation.modelTiers`
  (`AgentAdvisorConsultationsService::findAdvisorModelName()`); neither: the package is not offered
  (`AgentAdvisorMCPPackage::isAvailable()`) and a direct call is refused.
- **Limits** (`config/app/AI/advisor.php`): `maxPictures` 8, `maxConsultationsPerTurn` 3, `maxBriefCharacters` 12000.
  The count restarts at every turn start (`AgentAdvisorConsultationsService::findRowsOfCurrentConsultationTurn()`,
  `AgentAdvisorConsultationsService::restartsConsultationCount()`: the owner's message or form submit, a work order
  such as a purpose kickoff) EXCEPT a supervisor's correction, which corrects the running work, and the continuation of
  a model switch, which carries on the owner's request that asked for the switch; both stay in the count they continue)
  and takes its ANSWERED `consultAdvisor` rows: completed (only an answer completes the call) or carrying
  `AgentAdvisorConsultationsService::ANSWERED_CONSULTATION_MARK`; a refused, failed or busy-workspace call does not
  count. A delegation child counts its own consultations. When the conversation's MOST IMPORTANT goal is COST or SPEED
  the turn allows one (`AgentAdvisorConsultationsService::MAX_CONSULTATIONS_PER_TURN_BY_GOAL`,
  `AgentAdvisorConsultationsService::findGoalLimitingConsultations()`): the second call is refused with
  `AgentAdvisorConsultationsService::GOAL_LIMIT_REFUSAL` ("The cost goal allows one consultation per turn … check the
  fix yourself"), no model call, not counted; QUALITY and no goal keep the cap. A refusal names the limit and asks
  nothing.
- **Cost.** Booked under `AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR`, billed to the conversation's space payer.
  Inside the tool call the booking lands on `ToolCall::$executionCosts`, so it counts in the turn's cost and its cost
  brake; an evaluation run shows it as its own part (`AgentEvalRunCosts::$advisorCostUsd`, "+ advisor" in the total
  line): `AgentEvalRunCostsService` reads the advisor scope off the tool calls of the case's conversation tree (both
  stored forms of `ToolCall::$executionCosts`) and moves it out of the agent's part
  (`AgentEvalRunCosts::moveToolCallCostsOfOwnPartsOutOfAgentCost()`), counted once.
- **How often follows the goals.** The goals' advisor line (`AgentOptimisationGoalsService::ADVISOR_USE_FACTS_BY_GOAL`,
  optimisation-goals.md; the most important goal, as for the limit) says it: under SPEED the final check is the model's
  own look, one consultation only when unsure; under COST one consultation; both name that a second is refused. Under
  QUALITY every produced document or picture set is checked.
- **Not built:** a platform-forced consultation on objective trouble (a second stall, repeated failed calls, a final
  text with owed plan items); today the model decides when to ask.

## Admission and capacity

`AIConversationRunClaimsService::admitQueuedDelegationChildren()` admits QUEUED children of one tree under a named lock
(`DELEGATION_CAPACITY_LOCK_PREFIX` + root id) in two pools, each against its own cap: the sub-agents with a model until `getDelegationConcurrencyCap()` slots are
occupied (setting `AI.concurrency.maxConcurrentSubAgents` in `config/app/AI/concurrency.php`, default
`DELEGATION_CONCURRENCY_CAP` 5), the model-less tool runs (children of the purpose `Background.MechanicalOperation`)
until `getToolRunConcurrencyCap()` slots are (setting `AI.concurrency.maxConcurrentToolRuns`, default
`AIConversationRunClaimsService::TOOL_RUN_CONCURRENCY_CAP` 12): a picture set no longer waits behind the model sub-agents, nor they behind it.
`countOccupiedDelegationSlotsUnderRoot()` counts one pool (`$toolRunPool` true / false) or both (null); the admission
(`AgentDelegationAdmission`) carries both counts and caps (`AgentDelegationAdmission::$occupiedToolRunSlotCount`,
`AgentDelegationAdmission::$toolRunConcurrencyCap`; 0 = one shared pool, `AgentDelegationAdmission::hasToolRunPool()`),
`AgentDelegationAdmission::$toolRunChildIds` names the tool runs it read (`AgentDelegationAdmission::isToolRunChild()`),
`AgentDelegationAdmission::getTakenToolRunSlotCountAfterAdmission()` and
`AgentDelegationAdmission::hasFreeToolRunSlotAfterAdmission()` answer for that pool, and a queued tool run's answer
names the tool-run slots (`buildQueuedReasonText()` with the child's id). There is no limit
on how many sub-agents wait; the bound is the queue wait of the deadline.

- **One READ COMMITTED transaction** holds the lock, the count, the queued read and the `QUEUED → IDLE` stamps; the
  lock is released after the commit. Behind a pooler that splits reads from writes (ProxySQL over Galera) a transaction
  stays on the writer, so the admission sees the child row the spawn wrote a moment before. Inside an open transaction
  it nests.
- **Lock outcome** (`AgentDelegationAdmission::LOCK_*`): an attempt that answers at once without the lock (`GET_LOCK`
  NULL, or 0 without waiting) is repeated within `DELEGATION_CAPACITY_LOCK_TIMEOUT_SECONDS`; `LOCK_TIMED_OUT` means
  another admission held it the whole wait. Without the lock nothing is admitted.
- **The spawn's answer** comes from the admission (`admitQueuedDelegationChildrenAndDescribeAdmission()`): started, or
  queued with the real taken count of the cap and the reason (no free slot, lock not obtained, next admission). A
  spawned child left queued while it could have run (lock not obtained, or a slot still free) is admitted once more
  before the answer (`AIConversationDelegationSpawnService::admitSpawnedChildrenAndRecordAdmission()`).
- **Diagnosis:** each spawn's admission is the turn event `delegationAdmission` of the parent (observability skill,
  trace and turn events): lock outcome and attempts, occupied count, queued ids read, admitted ids, retried. How the child's run is claimed and released
belongs to the loop skill `ddd-module-agents-loop-specialist`.

## The run end

The child's worker ends through `AIConversationAgentService::finishDelegationChild()` →
`AIConversationDelegationResultsService::recordSubAgentRunEnd()`, one transaction:

1. the `delegate` row locked first;
2. the child's terminal update, guarded by its run token and by the accepted-input fence: an owner row or signal newer
   than the worker's last look, or (on a completed, answered end) a waiting orchestrator message, makes the child
   yield instead of ending — it is released idle and resumed;
3. the run's end on the record: verdict (the child's last assistant text, `AIConversation::buildDelegationResultSlice()`),
   status, `childFailed` on a failed end, this run's cost;
4. the deadline row ended.

Then the freed slot is filled and the parent is notified. On the synchronous path the child ends in the same step and
the notifications are appended after the step's call rows
(`AIConversationDelegationNotificationsService::appendNotificationsOfRunsEndedInThisStep()`).

The transaction runs at READ COMMITTED; an orchestrator message the child never read is named in the run's end. On
the synchronous path a child that throws ends FAILED with `budgetReached`, `providerError` or `childFailed`, and
`reportedToParentAt` is stamped only after the notification row is stored.

**The writers.** Each state change of the record has one guarded writer on `AIConversationMessagesService`:

| Change | Writer | Guard |
|---|---|---|
| none → run 1 QUEUED, or `NOT_RUN` | `writeSubAgentRecordOfSpawn()` | the column is empty — the parent's only write |
| QUEUED → RUNNING | `writeSubAgentRunStarted()` | run k is QUEUED |
| → COMPLETED, FAILED, TIMED_OUT, CANCELLED | `writeSubAgentRunEnded()` | run k is QUEUED or RUNNING |
| → `reportedToParentAt` | `stampSubAgentRunReportedToParent()` | run k ended, not yet stamped (the exactly-once gate) |
| ended → run k+1 QUEUED | `openSubAgentContinuationRunRecord()` | run k recorded an end, run k+1 absent |

The parent never rewrites the record: `writeExistingMessageRow()` unsets `delegationResults` when it rewrites a
`delegate` row that carries a record, and restores it after the write. Readers of the current state read past the
entity registry: `findSubAgentRecordsOfConversation()` (the newest rows), `findStoredDelegateCallRow()`,
`lockStoredDelegateCallRow()` (a row lock). A run carries `failureDetail` (cut to
`DelegationSubAgentRun::FAILURE_DETAIL_MAX_LENGTH`) and `costInUsd`, this run's spend only
(`DelegationSubAgentRecord::buildCostOfCurrentRun()`).

Run statuses (`DelegationSubAgentRun`): `QUEUED`, `RUNNING`, `COMPLETED`, `FAILED`, `CANCELLED`, `TIMED_OUT`,
`NOT_RUN`; the model sees `TIMED_OUT` as FAILED. Failure reasons: `DelegationSubAgentRun::FAILURE_REASONS`.
`cancelledByOwner` has two writers, both in `AIConversationRunClaimsService`: `cancelLiveRun()` (the conversation is
closed) and `stopLiveTurn()` (the owner stopped the running turn, the conversation stays open). Both end every
unfinished sub-agent run of the tree CANCELLED, stamp it reported and write no notification. The package's admin drive
trait calls both, the chat's trace trait the stop; a host's own endpoint may call them as well.

After a stop the parent is at rest and open, so three more things hold for its sub-agents:

- every group of sub-agents that would still resume the parent counts as ended and read — no deadline sweep and no
  settled group wakes the stopped parent;
- a run-end notification that waited for the running turn is marked read where it stands; one that was written for the
  owner's next turn keeps waiting and is read then;
- the `delegate` call rows without an outcome end CANCELLED like every tool call of the stopped turn. A sub-agent
  that had already ended keeps its record: the owner's next turn can still read its result with `check_delegations`.

The conversation of a sub-agent is never stopped on its own: the stop of its parent ends it.

## The notification

`AIConversationDelegationNotificationsService::notifyParentOfSubAgentRunEnd()`:

- in a fenced write on the parent without a run token (`AIConversationMessagesService::openClaimFencedWrite()`: the
  parent's message-index lock, then one transaction whose first statement locks the parent's conversation row, so a
  concurrent change of that row cannot fail the INSERT with MariaDB's error 1020): the compare-and-set on the run's `reportedToParentAt`
  (already set = already reported, nothing written), the record re-read, the text rendered by
  `DelegationRunEndNotification::buildFor()`, the signal row written WAITING;
- after the commit, for a notification that resumes: one `AIConversationResumeMessage` when the parent is not terminal
  and holds no live claim (`resumeParentForNotification()`); a running parent reads the row at its next model call.

The text: status line, the verdict cut at `DelegationRunEndNotification::VERDICT_MAX_LENGTH` with a pointer to
`check_delegations`, "Still running: …" naming at most `DelegationRunEndNotification::STILL_RUNNING_NAMED_MAX` other
sub-agents, and the request's next step on its last run end. A failed tool run reads "FAILED: <tool> — … Nothing was
saved by it.". A record that notifies without resuming, or a run that ended `superseded`, writes the WITHOUT_RESUME
source. So does an end of a request that resumes only when all its runs ended (the tool-result key
`delegationResumesParentOnlyWhenAllEnded`, `AgentDelegationRequestFromToolResult::$resumesParentOnlyWhenAllEnded`,
`AgentSubAgentRequest::$resumesParentOnlyWhenRequestEnded`, `DelegationSubAgentRecord::$resumesParentOnlyWhenRequestEnded`)
while another run of the request is unfinished (`DelegationSubAgentRecord::hasUnfinishedSiblingOfRequest()`): only the
last end resumes, and the turn it opens reads every end of the request at once. A picture set asks for it
(`AgentImageGenerationMCPPackage::buildImageSetStructuredContent()`), so a 2-picture set wakes the model once, not once
per picture with an interim reply in between; `AI.agentImageGeneration.wakesModelPerPictureOfSet` (default false,
`AgentImageGenerationSettings::$wakesModelPerPictureOfSet`) restores one wake per picture. The runs' progress stays on
their records (the chat's sub-agent view, `check_delegations`).

**A set of tool runs is told in one line per end.** A request with `delegationReportsRunEndsInOneLine`
(`AgentDelegationRequestFromToolResult::$reportsRunEndsInOneLine`, `AgentSubAgentRequest::$reportsRunEndInOneLine`)
marks its tool-run records `DelegationSubAgentRecord::$reportsRunEndInOneLine`. Their notification is ONE line
(`DelegationRunEndNotification::buildSetItemLine()`: `#7 «lion» done (31 s): drive/812 · $0.042`, or `#7 «lion» FAILED:
<reason>. Nothing was saved by it.`, the reason cut to `DelegationRunEndNotification::SET_ITEM_FAILURE_MAX_LENGTH`), never the tool's whole result and no "Still
running" list; a picture still in the drive's malware scan is named by its id at once,
`drive/29171 (in the scan, readable in a moment)` (`DelegationRunEndNotification::IN_THE_SCAN_NOTE`,
`DelegationSubAgentRecord::findFilesInTheScanOfCurrentRun()` reads the result lines ending in
`AgentStoredFile::SCAN_PENDING_LINE_SUFFIX`), never "nothing to show yet"; the set's last end (`DelegationRunEndNotification::isLastEndOfSet()`) adds the summary
(`DelegationRunEndNotification::buildSetSummary()`: made and failed counts, at most
`DelegationRunEndNotification::SET_SUMMARY_FAILED_NAMED_MAX` failed items named, the total cost, under it the turn's
picture totals so far, count and cost (see "Picture totals of a turn" below), the results' folder read from the verdicts with the exact `copyFiles` call that brings them into the work folder
(`work/<task>/`) for the sandbox or a document tool, `DelegationRunEndNotification::buildCopyIntoWorkspaceLine()` — the
results live in the drive, a search of the workspace does not find them, and only the finished document goes to
`out/`; the picture tools' results say the same, `AgentImageGenerationMCPPackage::USE_IN_A_DOCUMENT_NOTE`; a set in a
`folder` the model named ends with `DelegationRunEndNotification::NAMED_FOLDER_PATHS_LINE` instead: its pictures are at
the paths the set's start listed, in the own drive, no copy). Their synthetic `delegate` rows carry
only `{label, toolName, itemOf}` (`AgentSubAgentRequest::buildDelegateCallArguments()`: the producing call holds the
arguments once, the record keeps the task) and answer `#7 «lion» started (running): an item of the generateImageSet
call you made, not a further order.` / `queued: …` (`DelegationSubAgentRecord::SET_ITEM_ANSWER_TAIL`,
`DelegationSubAgentRecord::buildSetItemAnswerTail()`), so the model never reads the set's own rows as extra jobs. The verdicts stay
whole on the records (`check_delegations` shows them). `generateImageSet` asks for it: a 38-picture set grew the history by about 1,400 tokens per
picture before (measured: the row's arguments with the shared description, the answer, the whole result and the "Still
running" list per end); the row, its answer and the one line come to about 40.
The sub-agent is told that length: `SubAgentDirective.md` names it through `{%VERDICT_MAX_LENGTH%}` and `{%VERDICT_MAX_WORDS%}` (a
eighth of it), filled from the constant (`AIConversation::findSubAgentDirectiveText()`), so a result fits and the parent needs no `check_delegations`
read. A host's own copy of the directive keeps the placeholder or writes the number itself.

After the commit a notification that resumes also stamps the parent's inbound activity and sends the realtime running
signal. The row is never merged into another row, and every release probes for waiting rows afterwards; that probe
(`AIConversationMessagesService::hasSignalWaitingThatResumesTheConversation()`) skips the WITHOUT_RESUME source.

**Hand-over and replay.** Before the next model call the loop marks waiting rows read. Run ends of one source that
landed below model output are replayed as one row, combined in index order
(`AIConversationMessages::buildCombinedBackgroundWorkEndText()`). The replay keeps the meaning of what it replays
(`AIConversationSignalSource::replaySourceFor()`): `SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_REPLAY` and
`SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME_REPLAY` for run ends, `SIGNAL_SOURCE_MID_TURN_SIGNAL_REPLAY` for every
other source, owner rows included. `AIConversationTurnMessages::isOpenedByBackgroundWorkEndsOnly()` reads a run-end
replay as a run end, so a run end that landed while the model call of a `wait_for_sub_agents` ran opens a notification
turn that may wait again; the loop reads its wait flag after the first step's hand-over
(`AgentWakingWorkService::findWakingWork()`: a running sub-agent run or an unreported background job).

**A turn that ends on its terminal report** (budget, step or cost stop) marks the waiting run-end rows read where they
stand (`AIConversationMessagesService::markWaitingBackgroundWorkEndsReadAtTerminalTurnEnd()`, fenced on the
process's claim); the results stay on the records for `check_delegations`.

**Ends of background jobs ride the same rules.** Every rule above that names a run end holds for every source whose
`ConversationSignalSource::getBackgroundWorkEndRole()` answers a role (`ConversationSignalSources::getValuesOfBackgroundWorkEndRole()`):
the sub-agent run ends and the four `BACKGROUND_JOB_ENDED*` sources. The predicates say so by their names:
`AIConversationTurnMessages::readsBackgroundWorkResults()` (stall recovery, checked stop and turn-closing decision),
`AIConversationMessage::isBackgroundWorkEndWaitingForAModelCall()` / `isBackgroundWorkEndThatWaitsForTheNextTurn()` and
`AIConversationMessages::hasBackgroundWorkEndWaitingForAModelCall()` (the park race below a `wait_for_sub_agents` row).

## The short wait and parking

- A root turn opened by ends of background work alone waits before its first model call so that ends close together
  are read in one call: `waitForCloseBackgroundWorkEndsBeforeTheFirstModelCall()` polls every
  `AgentSubAgentRunEndQuietWait::POLL_MICROSECONDS` (counting with
  `AIConversationMessagesService::countSignalsWaitingForRunningTurnOfSources()` over the end sources) until no new end
  for `QUIET_MILLISECONDS`, `CAP_MILLISECONDS` passed, no waking work runs or the claim was lost. Never on an owner's turn, and only when no model call ran since
  the newest turn end (`AIConversationTurnMessages::hasModelCallSinceTheNewestTurnEnd()`); it also beats the claim's
  heartbeat, and the loop reloads the rows after any wait.
- A completed `wait_for_sub_agents` is no stall, is never bounced and is not judged by the turn-closing decision;
  `AIConversationMessage::isTurnEndWithoutTextCall()` makes the walks over owed work read it as the turn's end.
- When a tool started sub-agents that resume the parent, the platform writes a completed `wait_for_sub_agents` row
  itself (`appendPlatformWaitForSubAgentsRow()`), and each later run end opens a notification turn of its own.
  Not for a root's set of model-less tool runs (a picture set,
  `AIConversationDelegationSpawnService::runsToolRunSetWithoutParking()`): the turn goes on, the model ends the wave
  with `wait_for_sub_agents` (offered from that step, `AgentRun::$startedToolRunSetInThisTurn`; accepted on the
  owner's turn while such a set runs) or with its answer; the set's end reaches the running turn as a waiting signal.

## Pictures of a wave of tool runs: one gallery

A tool run writes no chat row. A picture tool there (`AgentImageGenerationMCPPackage`, note
`GALLERY_OF_WAVE_NOTE`) hands its pictures over (`MCPToolResponse::setGalleryContribution()` →
`ToolResult::$galleryFileReferences`); `AIConversationDelegationToolRunService` appends them to the verdict on its own
line (`DelegationSubAgentRecord::buildPicturesLine()`, prefix `PICTURES_LINE_PREFIX`;
`findPictureReferencesOfCurrentRun()` reads it back). At every step head and after the inline runs of a step the
parent's loop asks `AIConversationSubAgentPicturesGalleryService::appendGalleryWhenThePictureRunsEnded()`: once no tool
run of the parent is QUEUED or RUNNING it writes ONE `ImageGallery` (platform reason `GALLERY_REASON`) of every picture
the runs named that no gallery of the parent shows yet (`findReferencesShownInGalleries()`,
`buildGalleryOfEndedPictureRuns()`), the failed picture runs named in its title. The row holds references only and
never reaches the model's wire (tool-message rows are no wire messages).

**A set's own gallery.** The records of a set (`DelegationSubAgentRecord::$reportsRunEndInOneLine`, the items of
`generateImageSet`) are left out of that wave gallery. The notifier of the set's last told end
(`DelegationRunEndNotification::isLastEndOfSet()`: every other item ended and was told, so of two ends close together
only the later one) writes the set's gallery FIRST
(`AIConversationSubAgentPicturesGalleryService::writeGalleryOfEndedSet()`, named
`AIConversationSubAgentPicturesGalleryService::buildSetGalleryName()` =
`AIConversationSubAgentPicturesGalleryService::SET_GALLERY_NAME_PREFIX` + the producing call's id, cut to
`AIConversationSubAgentPicturesGalleryService::GALLERY_NAME_MAX_LENGTH`; in the async notifier as an inbound writer, `AIConversationMessagesService::appendPlatformWidgetAsInboundWriter()`)
and only then the summary, which says "The gallery with N pictures is ALREADY shown to the owner: do not promise it"
(`DelegationRunEndNotification::buildFor()` with the count of the set's pictures a gallery shows). A picture of a late
run is added to that same gallery in place (`AIConversationSubAgentPicturesGalleryService::buildGalleryOfEndedSet()`,
`AIConversationSubAgentPicturesGalleryService::findGalleryRowNamed()`, `AIConversationMessagesService::rewriteWidgetRowText()`),
never a second one. The per-picture note `GALLERY_OF_WAVE_NOTE` ("… once every picture run ended") stays in the
verdicts on the records and never reaches the model through a set's one-line ends.

Symbols: `AgentImageGenerationMCPPackage::GALLERY_OF_WAVE_NOTE`, `DelegationSubAgentRecord::PICTURES_LINE_PREFIX`,
`DelegationSubAgentRecord::findPictureReferencesOfCurrentRun()`, `MCPToolResponse::getGalleryFileReferences()`,
`MCPToolResponse::getGalleryTitle()`, `ToolResult::$galleryTitle`, `ToolCall::$galleryFileReferences`,
`ToolCall::$galleryTitle` (a platform fact for a later call path, hidden from the model),
`ImageGalleryConversationWidget::MAX_FILES_WITHOUT_SELECTION` and `ImageGalleryConversationWidget::findMaxFiles()` (36
pictures without a pick, 12 with one), `WakeMeTool::REFUSAL_BESIDE_RUNNING_SUB_AGENTS_START`.

**A picture set in one call.** `AgentImageGenerationMCPPackage::generateImageSet()` (`AgentImageSetGenerateRequestDto`: `sharedDescription` once, `items`
of `AgentImageSetItem` with `label` and `prompt`, `AgentImageSetItem::LABEL_MAX_LENGTH`) answers with `delegationTasks`
of one `generateImages` tool run per item (`AgentImageGenerationMCPPackage::buildToolRunTasksOfImageSet()`: prompt =
shared description + the item's text; `AgentImageGenerationMCPPackage::IMAGE_SET_MIN_ITEMS` to
`AgentImageGenerationMCPPackage::IMAGE_SET_MAX_ITEMS`, `AgentImageGenerationMCPPackage::IMAGE_SET_SHARED_DESCRIPTION_MAX_LENGTH`,
`AgentImageGenerationMCPPackage::IMAGE_SET_ITEM_PROMPT_MAX_LENGTH`). The wave above does the rest: the
tool-run cap (`maxConcurrentToolRuns`), one model wake when the whole set ended, the one gallery. The model's row holds the shared
text once and short items. The set's items run in ONE worker message and its helper runners (several processes
drive the item turns at once, `AI.concurrency.maxConcurrentToolRunSetRunners`), their provider calls side by side
(`AgentToolRunSetsService`, tools skill › image-generation.md "The set run", "Several runners per set"); a sub-agent may start a set (the one
exception to one level: model-less tool runs only, `AIConversationDelegationSpawnService::allowsDelegationChildToStartToolRunSet()`),
it gets the set's end as a root does, the gallery shows in the owner's chat. Before the wave starts the whole set is
priced against what the turn has left (`AgentImageGenerationMCPPackage::findRefusalOfImageSetCost()`: pictures × the
estimated price of one, against `AIConversationTurnBudget::findCostCapOfWorkingTurn()` minus the turn's spend): a set
the rest does not cover is refused, nothing generated, the refusal naming how many pictures fit.

**One more try of a failed run.** A tool with `#[MCPToolRetriedOnceInToolRun(pauseSeconds, reason)]` (`generateImages`,
`AgentImageGenerationMCPPackage::RETRY_ONCE_REASON`) that fails in a tool run is called once more after the pause, when
most of the wave has ended (lower concurrency):
`AIConversationDelegationToolRunService::findRetryPauseSecondsOfFailedToolRun()` /
`AIConversationDelegationToolRunService::findRetryPauseSecondsWithinTheTimeLimit()` allow it only while the run's limit
(`TOOL_RUN_TIMEOUT_SECONDS`) still has the pause plus `AIConversationDelegationToolRunService::RETRY_MINIMUM_SECONDS_LEFT`
— a first try that ran into a timeout is not repeated.

## Results, messages and continuations

- **Reading.** `check_delegations` renders `DelegationStatusReport::buildFor()` over the stored records plus the live
  activity of running children (`AgentSubAgentLiveActivity`).
- **`message_sub_agent`** (`AIConversationDelegationSpawnService::messageSubAgent()`): refused for an unknown number, a
  `NOT_RUN` record, a tool run, an awaited run or a record stored before one sub-agent per call
  (`DelegationSubAgentRecord::findRefusalOfMessage()`). Otherwise the message is first written into the child as an
  `ORCHESTRATOR_MESSAGE` signal (`AIConversationMessagesService::appendOrchestratorMessageToSubAgent()`), then the
  record is read under its row lock: an unfinished run reads it at its next step (an idle child is resumed); an ended
  run **continues** — `openContinuationRunOfRecord()` opens run k+1 with a new deadline, re-arms the child QUEUED
  (`AIConversationRunClaimsService::rearmTerminalDelegationChild()`) and admits it. The synchronous path continues
  inline (`continueSubAgentInline()`). There is no limit on runs per sub-agent.
- **Operators** continue a child through the same path, `openSubAgentContinuationRun()`, with `continuedBy` from the
  `DelegationSubAgentRun` `CONTINUED_BY_*` constants: `driveConversation()` reaches it for an admin's continue or edit
  and for an owner's drive of a child; a console command of the host passes its own value.

## Background operations

A completed tool may return `backgroundOperations` items (their shape: the tools skill's loop-control reference); the purpose may warm work after a step
(`AIConversationPurposeBackgroundWorkService`). Each becomes a tool-run sub-agent with the purpose
`Background.MechanicalOperation` that notifies without resuming (`AIConversationDelegationResumeCondition::BACKGROUND`
on its deadline). An operation is either `BackgroundMechanicalOperationPurpose::OPERATION_EXECUTE_TOOL` (one tool call)
or a name the host declares: override `AgentBackgroundOperationsService::getSupportedOperationNames()` and
`runMechanicalOperation()`, which returns an `AgentBackgroundOperationOutcome`, and optionally `getOperationLabel()`
(the label of the child's seed). The default supports none. Requests
are honoured only on the asynchronous path and never from inside a sub-agent.

## Deadlines, timeouts and lost notifications

- Every asynchronous run has one deadline row: timeout `AIConversationDelegationSpawnService::SUB_AGENT_RUN_TIMEOUT_SECONDS`,
  for a tool run `AIConversationDelegationToolRunService::TOOL_RUN_TIMEOUT_SECONDS` plus a minute. The child's
  `delegationBatchId` points at the row of its current run; a continuation gets a new row. The row carries
  `expectedDelegationCount` 1 and `spawnedByMessageId` = the `delegate` row; its condition is `ALL`, or
  `AIConversationDelegationResumeCondition::BACKGROUND` for a run that notifies without resuming, so
  `hasUnfinishedBatchForParent()` never counts platform work. Its end stamps `settledAt` and `foldedAt` in one
  statement, so no reader of the older group model takes it for a group with unread results. An admitted child gets a
  full window from its admission (`AIConversationRunClaimsService::extendDeadlineOfAdmittedChild()`).
- The deadline is extended while a running child's heartbeat is fresh, and while it is still queued for at most
  `AIConversationDelegationBatchesService::SUB_AGENT_QUEUED_MAX_WAIT_SECONDS`; then `timeOutSubAgentRun()` ends the
  run TIMED_OUT and notifies — one transaction, the `delegate` row locked first and the deadline re-read under the
  lock.
- `cancelQueuedSubAgentRunsOfDeadlines()` cancels runs that have not started (reason `superseded`); a host calls it
  when a newer request makes queued work pointless.
- Lost notifications (a crash between the run end and the notifier): the parent's turn head re-sends them
  (`deliverLostNotificationsOfParent()`), and a sweep finds them with `findEndedUnreportedSubAgentRunDeadlineIds()` and
  `notifyParentOfSubAgentRunEndOfDeadline()`.
- **The timeout and the lost-notification sweep run only when a console command of the host calls them**:
  `findTimedOutUnfinishedBatchIds()` → `timeoutBatch()`, and the two calls above. This is part of the host's duty to
  reap runs whose worker died (entry skill `ddd-module-agents-specialist`, host duties).
- The same reaper also re-fires parents of delegation groups stored before one sub-agent per call: `timeoutBatch()`
  returns the parent id of such a group, and `findParentConversationIdsWithUnreadChildResults()` finds parents whose
  wake was lost; the reaper dispatches a resume for each, with rights deactivated and as the parent's account.
  `AIConversationStuckRunsReadService::findStuckRuns()` shows, read-only, what each pass would act on.

## What a host provides

Full class names of what a host extends or calls here: `DDD\Domain\AI\Services\Conversations\Agent\AgentBackgroundOperationsService`, `DDD\Domain\AI\Services\Conversations\AIConversationDelegationBatchesService`, `DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationNotificationsService`, `DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService`.

- Workers for the turn transport — a sub-agent runs as its own turn (entry skill).
- The cron line of the package's reaper (`app:agent:reap`), which times out deadlines, re-sends lost notifications and re-fires parents of old-style groups.
- A stop or cancel endpoint, if the owner may stop a running tree: mount the package's traits or call `stopLiveTurn()` / `cancelLiveRun()` from its own route.
- Optionally the background operations of its own (`AgentBackgroundOperationsService` subclass at the same path).
- Optionally tools that request sub-agents through the structured-result keys above.

## Tunables

The model tiers of sub-agents are settings (`AI.delegation.*`, above). The concurrency caps are settings: `AI.concurrency.maxConcurrentSubAgents` (`AIConversationRunClaimsService::getDelegationConcurrencyCap()`,
default `DELEGATION_CONCURRENCY_CAP` 5) for the sub-agents with a model, `AI.concurrency.maxConcurrentToolRuns`
(`AIConversationRunClaimsService::getToolRunConcurrencyCap()`, `TOOL_RUN_CONCURRENCY_CAP_SETTING`, default
`TOOL_RUN_CONCURRENCY_CAP` 12) for the model-less tool runs. The rest are constants (no config key):
`AIConversationDelegationSpawnService::SUB_AGENT_RUN_TIMEOUT_SECONDS`,
`AIConversationDelegationBatchesService::SUB_AGENT_QUEUED_MAX_WAIT_SECONDS`,
`SUB_AGENT_RUN_NOTIFICATION_RECOVERY_DELAY_SECONDS`, `SUB_AGENT_RUN_NOTIFICATION_RECOVERY_LOOKBACK_SECONDS`, the quiet
wait of `AgentSubAgentRunEndQuietWait`, and the text limits named above. The words in the `delegate` refusal of a
seeded-plan purpose come from `agentApplicationWording.php`.

## Traps

- Expecting the result in the `delegate` call's answer. It is in a later signal row; a test that reads the call row
  reads "started".
- Writing `delegationResults` from host code. Every transition has one guarded writer in the package.
- A host that never runs the reaper: a child whose worker died never ends, its deadline never fires, and the parent
  waits until the owner writes again.
- `AIConversationDelegationResumeCondition` values `QUORUM` and `ANY` and the `SIGNAL_SOURCE_DELEGATIONS_SETTLED` path
  serve rows stored before one sub-agent per call; new code never creates them. Such a row (a `delegationResults` map
  without the `subAgent` key, `DelegationResults::isLegacyMap()`) keeps its bytes, and its child ends through the older
  path: `AIConversationDelegationResultsService::recordDelegationChildTerminal()` →
  `AIConversationDelegationBatchesService::claimParentResumeOnChildTerminal()` →
  `resumeParentAfterChildTerminal()`, without cancelling the losers of a quorum. Only that path uses the last two.

## Picture totals of a turn

Every picture result ends with the turn's picture count and cost so far, "Pictures of this turn so far: 8, $0.204 …"
(`AgentImageGenerationMCPPackage::TURN_PICTURE_TOTALS_LINE`, `AgentImageGenerationMCPPackage::buildTurnPictureTotalsLine()`),
so the model names a figure the platform counted and never adds single costs up. The figures come from the turn's own
rows, the bookkeeping the cost brake reads, never from a counter of their own:
`AIConversationTurnMessages::buildPictureTotalsOfToolNames()` over `AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES`
returns an `AIConversationTurnPictureTotals` (`$pictureCount`, `$costInUSD`). The count is of SAVED pictures (stored
or still in the malware scan); a picture that was paid but not saved or quarantined is in the cost only, on every path.
Per picture call: its `ToolCall::$executionCosts` and, when it completed, the saved files its result lists
(`ToolCall::countResultSavedFileLines()`, `ToolCall::countSavedFileLinesOfText()`: lines starting with
`ToolCall::RESULT_FILE_LINE_PREFIX` except `ToolCall::RESULT_UNREADABLE_FILE_LINE_PREFIX`; a call beside others counts
its `ToolCall::$galleryFileReferences`); a call whose saves all failed throws, so its row is FAILED: cost, no picture.
Per sub-agent that ran a picture tool as a tool run (a set's item, or a `delegate` tool run of `generateImages`,
`DelegationSubAgentRecord::isToolRunOfToolNames()`): the cost and the saved pictures of EVERY run, a continued
sub-agent's earlier runs too (`DelegationSubAgentRecord::countPicturesOfRuns()`: per run the saved file lines of its
verdict, or its pictures line plus the files in the scan, `DelegationSubAgentRecord::findPictureReferencesOfVerdict()`,
`DelegationSubAgentRecord::findFilesInTheScanOfVerdict()`). A sub-agent with an agent task that made pictures is in
neither figure: its runs' cost holds its model and its pictures as one sum, and its picture rows live in its own
conversation (reading them would cost a query per child on every result). `AIConversationTurnMessages::getCostInUSDOfToolNames()`
is the same fold's cost.

Where the line stands:

- `generateImages`, `editImage`, `enhanceImage`, `removeBackground`: the last line of the result, the call's own files
  and cost on top (`AgentImageGenerationMCPPackage::findTurnPictureTotalsWithCall()`,
  `AgentImageGenerationMCPPackage::addTurnPictureTotalsLine()`); the `generateImageSet` start result names the totals
  before the set's pictures.
- A call forked beside others names none in its child (it sees no sibling): the join puts the line on it
  (`AgentToolCallForkJoinService::addTurnPictureTotalsToForkedResult()`, via
  `AgentImageGenerationMCPPackage::replaceTurnPictureTotalsLine()`, which drops a line starting with
  `AgentImageGenerationMCPPackage::TURN_PICTURE_TOTALS_LINE_PREFIX`), counted over every call adopted so far, so the
  calls of one response name a running total and the last the whole.
- A picture run's end notification: the set's summary, an item of a set that wakes the model per picture, a `delegate`
  tool run of a picture tool (`AIConversationDelegationNotificationsService::namesTurnPictureTotals()`); the one-line
  item of a set that wakes once names none, its summary does.
- A tool run of a set or of `delegate` names none in its own result: the run's end does.

The older amount-only line (`AgentImageGenerationMCPPackage::TURN_PICTURE_COST_LINE`,
`AgentImageGenerationMCPPackage::buildTurnPictureCostLine()`) stays for hosts that print it; no result carries it.
Under a cost goal the tail says the same from the other side: `AgentOptimisationGoalsService::COST_FIGURES_RULE`.
