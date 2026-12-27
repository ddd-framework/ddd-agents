# Metrics and cost

**Reader:** host developer and package maintainer

Contents: what is stored per row · conversation metrics · tool failures and their kinds · cost reads · the scorecard worker · for the package maintainer · full class names

How long a run took and where the time went, which tools fail, and what a conversation cost — all derived from rows
the loop already writes. How a turn books its costs (usage envelopes, overhead recording, cost summaries) is the
loop's: `ddd-module-agents-loop-specialist`.

## What is stored per row

| Where | Field | Meaning |
|---|---|---|
| `AIConversationMessage` | `inputTokens`, `outputTokens`, `cachedInputTokens`, `cacheWriteTokens`, `costInUSD` | one model step |
| `ToolCall` | `durationSeconds`, `executionStartedAt`, `executionCosts`, `status` | one tool execution and the AI costs the tool booked (a search fee, a page reading) |
| `RequestSnapshot` | `loopStepOverheadMs` (`egress` = the whole provider call) | the loop's own time around a model call |
| `AIConversation` | `overheadCostsInUSD` | what a reply cost outside its rows: the decision calls, the activity lines, the sync compaction and summary |

`overheadCostsInUSD` and `executionCosts` are filled only when the host records booked costs
(`ddd-module-agents-loop-specialist`, overhead costs); with ddd-ai's defaults they stay 0. The message row's
`costInUSD` comes from the model response either way.

A tool run (a background tool call, an item of a picture set) has no model call: its executed call is written as a
completed tool-call row of the child before the verdict (`AIConversationDelegationToolRunService::runToolRunChildTurn()`;
both tries of a retried call summed). That row carries the call's `executionCosts`, so a picture's price counts once in
the child's stored cost, the sub-agent run's `costInUsd`, the parent's turn cost and the eval figures' `toolCostUsd`.

## Conversation metrics

`AIConversationMetricsService::buildMetricsForConversation($rootConversation)` reads the root's rows (at most
`MAX_ROWS`, truncated rows left out), the egress of its sub-agents' model calls and the intervals of the delegation
batches, and returns an `AIConversationMetrics` (null without rows) — the same numbers for an eval run and a real
owner. Every gap between two consecutive rows lands in exactly one bucket:

| Bucket | The gap ends with |
|---|---|
| `awaySeconds` | an owner row after more than `OWNER_ABSENCE_GAP_SECONDS` |
| `ownerSeconds` | an owner row within that limit, while the conversation was waiting for the owner |
| `idleSeconds` | a machine work initiator, or a long gap that neither comes from the owner nor continues the agent's work |
| `agentSeconds` | anything else: the platform was working |

Inside the agent seconds: `modelSeconds` (Σ egress of the root's calls), `toolWallSeconds` (merged blocking tool
intervals; `delegate` and `check_delegations` do not block), `delegationWaitSeconds` (merged batch intervals) and
`platformOverheadSeconds` (the rest — never negative). `childModelSeconds` is the sub-agents' cumulative model time and
may exceed the wall. Per run: `greetingLatencySeconds`, `executionTurns` with `p50TurnAgentSeconds` and
`p90TurnAgentSeconds`, `modelCalls` (and `modelCallsWithoutEgressStamp`), `toolCalls`, `toolFailures`,
`runFailures`, `pauseReports`, `checkedStopBounces`, `ownerTurns`, `ownerTextTurns`, `entryPoint`, and `toolStats`
per tool (calls, failures by kind, seconds, slowest). `upToMessageIndex` says how far the figures reach.

`AIConversationMetrics` is built through `newInstance()`: a host's same-path subclass can add its own figures.
`METRICS_VERSION` is stored with every figure set a host writes, so rows of different rules can be told apart.

## Tool failures and their kinds

A root tool call counts as failed when its own status is `FAILED`, the platform refused it (gate or duplicate) or
its result starts with one of `FAILED_TOOL_RESULT_PREFIXES`. `classifyToolCallFailure()` names the kind
(`FAILURE_KIND_*`): `loop_abort`, `repeat_corrective`, `gate_refusal`, `timeout`, `exception`, `external`,
`no_effect`, `validation`, `unknown`; `TECHNICAL_FAILURE_KINDS` are the platform's problems, the others the agent's or
by design. `external` needs the host: `EXTERNAL_PROVIDER_MARKERS` is empty in the package, and a host's same-path
subclass lists the provider names its tools put into a failure text.

## Cost reads

A run report reads the spend of a turn from the rows it already has: `AIConversationMessages::getTotalTokens()` and
`getTotalCostUsd()` before and after the turn, or per turn `AgentTurn::totalTokens()`, `totalCostUsd()` and `steps()`
of `AIConversation::buildAgentTurns()`; fleet figures come from the control panel reads
([control-panel-and-admin-drive](control-panel-and-admin-drive.md)). Per-tree cost sums and the rows behind them
(`AIConversationsService::sumConversationTreeCostsByRootConversationId()`, `findConversationTreeCostRows()`) are
explained in `ddd-module-agents-loop-specialist` (usage scopes and cost summaries).

## The whole cost of an evaluation run

An evaluation run pays more than its agent: the decision model (`AI.AGENT.DECIDE.TURN`), the simulated owner
(`AI.AGENT.SIMULATE.OWNER`), the judge (`AI.AGENT.JUDGE.EVALUATION`) and summaries cost too, and a judged run's judge
alone can cost many times the agent. `AgentEvalRunCostsService` measures each case in the process that runs it:

- an outer booked-cost recording (`AIUsageEnvelopesService::startRecordingBookedCosts()`) around the case takes every
  booking that is not nested deeper — the judge, the driver, a decision call outside a turn — by usage scope;
- the overhead the conversation tree stored per scope (`AIConversation::$overheadBookedCosts`: the reply's and turn's
  decision and summary calls, nested recordings the outer one never sees);
- the supervisor's checkpoint calls: the messages of the conversation that supervises the case's root
  (`AIConversation::$supervisedConversationId`), counted as "other" — with and without the usage log;
- the agent's part is the row's `costUsd` (messages and tool execution), never the `AI.CONVERSATION.SEND.MESSAGE`
  bookings a second time;
- a case that drives several conversations (a case of an application's own shape, `runCaseOfOwnShape()`) names every
  one on its row: `conversationId` the one its `costUsd` measures, the others with
  `AgentEvalCaseRow::addConversationIdOfCase()` (key `conversationIds`, `AgentEvalCaseRow::CONVERSATION_IDS_KEY`;
  read with `AgentEvalCaseRow::getConversationIdsOfCase()`).
  The measurement then adds the agent's steps of every further tree (`findAgentCostOfConversationTrees()`, the
  supervisor's conversations left out) to the row's `costUsd` (`AgentEvalCaseRow::applyAgentCostOfEveryConversation()`,
  also the `costUsd` of its `performance` block: the stored case and later estimates read it), and the overhead, the
  supervisor and the tool call bookings of every tree, so the cost cap counts them. A row that names only
  `conversationId` is measured as before.

The split (`AgentEvalRunCosts`: agent, decision model, simulated owner, judge, other; `addCostOfUsageScope()` maps a
scope to its part) is stamped on the row as `runCosts`, summed per run (`AgentEvalRunCosts::fromCaseRows()`) into
`metrics.runCosts` (`AgentEvalRunSummary::$runCosts`), the stored run's `AgentEvalSuiteRun::$runCosts` and
`AgentEvalSuiteRun::$totalCostInUSD`, and printed first as `TOTAL cost of the run: …`. A retried case's first attempt
keeps its own block (`AgentEvalFirstAttempt::$runCosts`), and the sum counts it.
`metrics.performance.totalCostUsd` stays the agent's figure (baselines compare it).

The decision and other parts need the AI usage log on (`AI.usageLog.enabled`): without it a case counts the row's own
figures (`costUsd`, `judgeCostUsd`, `driverCostUsd`), is counted in `casesWithoutUsageLog`, and the line says `at
least`. Rows written before 2.4.0 and a selection or recall case carry no block and are counted the same way.

A case whose child left no result — killed at its ceiling, crashed, no parseable document — has an unknown
cost, never $0: the command charges it (`AgentEvalRunCostsService::chargeCaseWithoutMeasuredCost()`) the higher of
`AI.evalSuite.unmeasuredCaseCostInUSD` (default 1.0, `DEFAULT_UNMEASURED_CASE_COST_IN_USD`) and the mean cost of the
run's measured cases (`AgentEvalRunCosts::findMeanCostPerMeasuredCaseUsd()`), as the row's `runCosts` with
`chargedCostUsd` and `chargedCases` = 1. The charge counts toward the cost limit, so runaway cases trip it; the line
reads `+ charged $X (estimated: N case(s) ended without a result …)` and `AgentEvalRunCosts::isComplete()` is false —
also for a retried case whose charged first attempt counts no case (`AgentEvalRunCosts::hasChargedCost()`; the
measured part alone: `AgentEvalRunCosts::getMeasuredCostUsd()`). A child that crashed at boot is charged the same; the budget line names the charge apart (`measured $X + charged $Y`).
A case whose child the stop ended before it left a result (a stop on the run, a signal, the time limit; not its own
ceiling) did not run: its row is NOT_RUN with the reason "run stopped" (`AgentEvalCaseRow::isNotRunForStop()`, built by
`AgentEvalSuiteCommand::collectRowOfCaseEndedByStop()`), it is not charged (its cost was never measured), it is no
error and a rest run of the run (`REST`) runs it again.
While a retried case's second attempt is queued or running, its paid first attempt counts toward the limit too. The cost limit and the estimate read these figures ([console-commands](console-commands.md#the-cost-limit-of-an-evaluation-run)).

**While the run goes on** (the live record, 3.19.0): every 5 s the suite command writes the cost so far on the run's
row (`AgentEvalSuiteRun::$progress`, `AgentEvalSuiteRunProgress`): `costSoFarInUSD` (measured plus charged — the
amount the cap is checked against; it already holds the charged amount, as the stored `totalCostInUSD` does: a reader
never adds `chargedCostInUSD` to either), `chargedCostInUSD` (of it, the charged part), `runCosts` (by part) and `projectedCostInUSD` (the cost so far
plus the mean unit of the estimate the run started with for every case run not finished). A run the reaper ends after
its process was lost charges each case that was running the default unit (`AI.evalSuite.unmeasuredCaseCostInUSD`) on
top of the last cost so far.

**Before a run** the estimate (`AgentEvalRunEstimateService`, `AgentEvalRunEstimate`) prices the selection by part:
the agent per case run from its own history (MEASURED: the mean `costUsd` of its newest 20 stored cases of the same
model and flavor), else the model's mean in the flavor (ASSUMED), else the default unit (DEFAULT); the judge and the
simulated owner per judged case run, the decision model, the advisor (only when it ever cost anything) and the rest per
case run from the newest stored runs' `runCosts` (`AgentEvalRunCostsService::findSummedCostsOfNewestStoredRuns()`;
without them the judge takes `FALLBACK_JUDGE_COST_PER_CASE_IN_USD`). The range is the smallest and largest
`totalCostInUSD` of the finished, completed former runs of the same selection signature. The stored case's `costUsd` is
the agent's cost only, so the per-case units of the other parts are run means (case-level parts follow in a later
release).

## The scorecard worker

The chain: the package's command `app:agent:mark-finalized-conversations` marks idle conversations finalized
(`AIConversationsService::markIdleConversationsFinalized()`) and `app:agent:compact-finalized-conversations` dispatches an
`AIConversationFinalizeMessage` per conversation (the mark and the completion compaction:
`ddd-module-agents-context-specialist`); `AIConversationFinalizeHandler` runs the completion compaction and, in a
`finally` — whether the compaction succeeded or not — dispatches an `AIConversationScorecardMessage` for a root
conversation (transport `ai_conversation_scorecard`, `AgentMessengerTransports::SCORECARD`). No cron line for the two
commands, no scorecard.
`AIConversationScorecardHandler` restores the account, loads the conversation, skips an account whose AI data was
erased, and calls `AgentConversationScorecardsService::writeScorecardOfFinalizedConversation($conversation,
$forceAnalysis)`; a failure is logged, never rethrown.

| Point | Contract |
|---|---|
| Default | writes nothing, returns null |
| The host overrides it to | store the metrics (`buildMetricsForConversation()`) and its own quality assessment, keyed by the covered message index so a redelivered message writes nothing new |
| Envelope | the message declares `ENVELOPE_AI_CONVERSATION_COMPACTION`; the host's envelope middleware opens it (`ddd-module-agents-specialist`), and an assessment that calls a model runs inside it |
| `$forceAnalysis` | analyse again although the stored analysis covers the newest message (after a prompt change) |
| Without it | the worker runs and traces `scorecard.done` with nothing behind it |

A host that re-scores missed conversations dispatches the same message from a console command of its own.

A private conversation (`ddd-module-agents-context-specialist` › private-conversations) is never scored
(`AIConversationScorecardHandler` skips it with the trace line `privacy.skipped`,
`AgentConversationScorecardsService::findConversationIdsForSelection()` leaves it out) and its quality findings are
not reported; its rows keep their tokens and costs, so every cost read and metric counts it.

## For the package maintainer

- A change of a bucket rule, a failure kind or a counted row raises `AIConversationMetrics::METRICS_VERSION`.
- A row key the metrics read is selected by `AIConversationMetricsService::findMessageRowsForConversation()`; the
  pure builder `buildFromRows()` stays free of reads so it can be tested on arrays.
- A new message type that marks owner activity or machine work belongs in `isOwnerOriginRow()` or
  `isWorkInitiatorRow()`, or the time lands in the wrong bucket.

## Full class names

The classes this reference names, with their namespace (for the `use` lines of a host's code):
`DDD\Domain\AI\Entities\Conversations\AIConversation` · `DDD\Domain\AI\MessageHandlers\AIConversationFinalizeHandler`
· `DDD\Domain\AI\MessageHandlers\AIConversationFinalizeMessage` ·
`DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage` ·
`DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages` ·
`DDD\Domain\AI\Entities\Conversations\Metrics\AIConversationMetrics` ·
`DDD\Domain\AI\Services\Conversations\Metrics\AIConversationMetricsService` ·
`DDD\Domain\AI\MessageHandlers\AIConversationScorecardHandler` ·
`DDD\Domain\AI\MessageHandlers\AIConversationScorecardMessage` ·
`DDD\Domain\AI\Services\Conversations\AIConversationsService` ·
`DDD\Domain\AI\Services\Conversations\Quality\AgentConversationScorecardsService` ·
`DDD\Domain\AI\MessageHandlers\AgentMessengerTransports` · `DDD\Domain\AI\Entities\Conversations\Agent\AgentTurn` ·
`DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot` ·
`DDD\Domain\AI\Entities\Conversations\Messages\ToolCall`
