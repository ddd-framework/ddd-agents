# Trace and turn events

**Reader:** host developer and package maintainer

Contents: three records · turn events · the kinds · the turn-start timings · reading turn events · trace events · who wrote a row · retention · for the package maintainer · full class names

What happened around a turn that the message rows do not hold: the decisions taken, a chunk that ran, how a turn
ended, a voice call's events. The task plan's own trace is read with the plan: `ddd-module-agents-loop-specialist`.
The value objects of the turn trace and the inspection answers (steps, loads, sub-agents, the inspection, record and
file changes, the text diff): [trace-value-objects](trace-value-objects.md). The browser side of the turn trace (the
blocks, hooks, loader and labels of `./chat`, the contract types of `./contract`, the wire shapes and mappers of
`./client`): [web-trace-exports](web-trace-exports.md).

## Three records

| Record | Persisted | Written by | Read by |
|---|---|---|---|
| trace log lines (`AITraceLogTrait`) | no, the logger at INFO, only with `DEV_AI_AGENT_TRACE_ENABLED` on | every service and handler at its async boundaries | a developer running a worker in the foreground ([debugging-a-turn](debugging-a-turn.md)) |
| turn events (`AIConversationTurnEvent`) | yes, always | the loop, the decision sites, the release | the admin inspector, the decision statistics, the integrity report |
| trace events (`AIConversationTraceEvent`) | yes | the voice channel (its routes, its ring and its session worker; the events are built by `AgentVoiceCallTraceEventsService`) and a host's own voice worker, voice controller or device endpoint; never the turn path | the admin inspector, the writer of each row |

A private conversation (`ddd-module-agents-context-specialist` › private-conversations) writes no trace events (a
call's events not linked yet are deleted instead of linked); its turn events are written with the payload encoded (the
states, names and numbers the readers select by path stay plain), the subject encoded and the event key built from a
keyed hash of the subject (a report column `subject` shows the stored form). A failed write is logged with its class and place
only.

## Turn events

One append-only row per event of a turn. `AIConversationTurnEventsService` is its only writer, by raw SQL:

- **idempotent** on `eventKey` (`AIConversationTurnEvent::buildEventKey()` from conversation, initiator index,
  evaluation index, kind, site and subject): a replayed write lands nothing;
- **fenced** by the run claim when the writer holds a token: a worker whose claim was taken over inserts nothing;
  the synchronous console and eval path write unfenced;
- **fail-open**: a missing table or a refused insert is logged and swallowed — except a database error inside an
  open claim-fenced message write, which must fail that write.

Columns hold what readers filter on: `aiConversationId`, `initiatorMessageIndex` (the owner message that started the
turn), `evaluationMessageIndex`, `kind`, `site`, `subject`, `requestId`, `runToken`, `arm`, `evalRun`,
`overrideSource`, `catalogSnapshotHash`, `elapsedMs`; the facts of each kind are JSON in `payload`
(`getPayloadArray()`). A decision that stores the catalog it chose from stores it once by hash
(`storeCatalogSnapshot()`, table of `AIConversationTurnEventSnapshot`).

## The kinds

| Kind | Written | Payload tells |
|---|---|---|
| `request` | per decision request at the turn start: the primary batch and every skill-preload follow-up or sub-skill pass | the sites asked, `batchId`, `decidedBy`, `transportFailureReason`, `modelVersion`; a preload pass adds `pass`, `unlockedByRootSkillName` (and the sub-skill subject). The latency is the `elapsedMs` column; no cost is written |
| `chunk` | once per invocation, right after the claim (or with the envelope id on the claim-less path) | envelope id, whether the run was claimed, whether it is a sub-agent |
| `decision` | per decision site and turn | the site's verdict; the site and its modes: `ddd-module-agents-decisions-and-guards-specialist` |
| `preloadOutcome` | once at the end of a turn whose skill preload was applied (`AgentPreloadOutcomeRecorderService::recordPreloadOutcomeOfCurrentTurn()`); a shadow decision, a skipped preload or a turn without an owner initiator writes none; fail-open | `AgentSkillPreloadOutcome::toEventPayload()`: `outcome` (`used` when the turn called a tool of a preloaded skill, else `unused`), `preloadedSkillNames`, `usedToolNames`, `calledToolCount`, `pass`; what a preload admitted is on the `decision` event of the site `skillPreload` (`pass`, `applied`, `skipReason`, `admittedSkillNames`) |
| `eviction` | when a skill or tool leaves the offer | the evicted subject |
| `forcedReDrive` | each forced tool-choice call of the stall recovery; site `stallRecovery` when the stall decision forced it, none when the ladder did; subject `step:<n>:<run token>` | `succeeded` (it produced a tool call), `forcedBy` (`stallDecision` or `ladder`), `modelName`, `toolCallCount`, its tokens, and the tokens and cost of the stalled call it replaced |
| `turnEnd` | before the release clears the token | `outcome` (`answered`, `gaveUp`, `waitingForSubAgents`, `cancelled`; `failed` only when the run ends `FAILED`; `expired` from the sweeps; `stoppedByOwner` written by the owner's stop of a running turn, after its commit — no error outcome: the statistics of failed turns count `failed`, `gaveUp` and `expired` only; `superseded` is derived on read, never stored), model calls, skill loads, nudges, the turn's cost, the turn-start timings |
| `delegationAdmission` | at a spawn's admission of its queued sub-agents, on the parent; subject `children:<ids>` | `lockOutcome` (`obtained`, `obtainedAfterRetry`, `timedOut`, `refused`), `lockAttempts`, `occupiedSlotCount` (before admitting), `queuedChildIds` (read), `admittedChildIds`, `retried`, `spawnedChildIds`, `concurrencyCap` |
| `echoedToolCallText` | per step whose text held a tool call written as text (`AIConversationAgentService::removeToolCallsEchoedInText()`); subject `step:<n>:<run token>` (`sync` without a token) | `removedCharacterCount` (the stored text is that much shorter), `textEmptied`, `warning` (an echo was kept: no call of its name in the response, or other arguments — nothing of it ran), `echoes`: per echo `toolName`, `outcome` (`removed`, `keptNotCalled`, `keptArgumentsDiffer`), `removedCharacterCount`, `removedWithFence`, `removedWithCommentary`. What is removed: `ddd-module-agents-loop-specialist` › stall-and-final-text, section 6a |
| `doneCriterionRecheck` | after a completed tool re-read the open done criteria (and at the turn start of an owner's typed message); subject `after:<tool>`, or `after:` followed by `turnStart` without a tool | `completedToolName`, `resolvedLeafCount`, `criteria`: per criterion leaf `itemKey`, `doneCriterion`, `statusBefore`, `statusAfter` — a leaf still open after the tool's write is a re-check that did not see it |
| `outboundCalls` | at the end of a turn driven inline without a worker claim (`app:agent:chat`, an evaluation, the HTTP sync drive), only when it called an outside service; subject `sync` (`AIConversationTurnEventsService::recordOutboundCallsEventOfSyncRun()`, `AIConversationTurnEvent::KIND_OUTBOUND_CALLS`) | `outboundCalls` as the `turnEnd` carries it. Such turns write no `turnEnd`: that terminal is the worker release's (token-fenced, one row per attempt) and its readers — the decision statistics by outcome and arm, the quality failure groups, the A2A failed-turn read, the voice trace, the preload outcomes — count worker turns only |

`ALWAYS_ON_KINDS` (`eviction`, `forcedReDrive`, `turnEnd`, `chunk`, `delegationAdmission`, `doneCriterionRecheck`,
`echoedToolCallText`, `outboundCalls`) are written with every decision site off. A
`turnEnd` row exists only for a turn started by the owner's text or a submitted form in a root conversation — a turn
started by a signal, a sub-agent's turn and a supervisor turn have none. One row per attempt (the subject is the run
token); the newest wins.

## The turn-start timings

The `turnEnd` payload carries `turnStartMs` (`AIConversationTurnTimings::buildTurnStartStampsForEvent()`): where a
worker turn spent its time before step 1, in milliseconds. It is null when no worker resume stamped the turn (a
synchronous console or admin drive). Each phase is the time since the previous stamp, in this order:

| Phase | Ends when |
|---|---|
| `handlerLoad`, `claim`, `agentSpaceLoad`, `messagesLoad`, `prepare` | the job was received and the resume entered; the run was claimed; the space, then the context tail were loaded; the turn was prepared |
| `systemPrompt` | the system prompt was built |
| `decisionsSent` | the turn-start decision request went out (after the system prompt, so a slow prompt build never eats the decision timeout) |
| `preFirstStep` | everything before the first model call, the answers of that request included |

`preFirstStepParts` splits the work by what was done, in milliseconds summed per part, in this order:
`unusedSkillCleanup` (before the prompt), `decisionInputs` (the questions built) and `decisionSend` (the request
sent) — both inside the phase `decisionsSent` —, then `mandateSweep` (the work that runs while the answers travel),
`decisionWait` (the time still spent waiting for the answers after that work), `decisionApply` (the answers applied),
`variants`, `purposeNotice`, `planLeaves`, `signals`. A large `decisionWait` means the decision model, not the loop,
held the turn. Beside the phases: `ownerMessageToJob` (the owner row's created time to the job
received; database clock against worker clock, so about one second of bias), `apiAppendToSend`, `sendToJob`, and from
the dispatching process's microsecond stamp `ownerRowToSend` and `ownerRowToJob`. The sites themselves:
`ddd-module-agents-decisions-and-guards-specialist`.

## The outbound calls of a turn

The `turnEnd` payload carries `outboundCalls`: the calls of outside services (the drive, …) the turn's run made, per
service `calls` (attempts sent), `memoHits` (reads the package's own memo answered) and `routes` (route template →
calls, the most called first, at most `AgentOutboundCallCounts::MAX_ROUTES_PER_SERVICE_IN_PAYLOAD`):

```json
"outboundCalls": {"clouddrive": {"calls": 31, "memoHits": 14, "routes": {"GET /spaces/{id}/resolve": 6, "POST /spaces/{id}/children": 5}}}
```

Null when nothing was called or no reading was taken. Every service tagged `AgentOutboundCallCountsProvider`
(`ai.agent_outbound_call_counts_provider`) reports the cumulative counts of its process by route;
`AgentRun` reads them at the run's start (`AIConversationTurnTimings::$outboundCallCountsAtRunStart`, through
`AgentOutboundCallCountsService::readCountsAtRunStart()`), and `recordTurnEndEventOfRun` stores the difference
(`AgentOutboundCallCountsService::buildOutboundCallsSinceForEvent()`). A failing provider is logged and left out;
providers that report the same service name add up per route (`AgentOutboundCallCounts::addCounting()`).
Calls of another conversation running in the same process at the same time count too; calls of tool calls the turn ran in child processes (fork-join, `AI.agentToolCallChildProcess`) or that another worker ran are not counted (each process has its own counts). A host's own outside service
joins with a tagged service of its own. A turn driven inline without a worker claim (`app:agent:chat`, an
evaluation, the HTTP sync drive) writes no `turnEnd`; its counts land in an `outboundCalls` event instead
(`AIConversationTurnEventsService::recordOutboundCallsEventOfSyncRun()`, from `generateAgentReply()` when no run token is
held). `app:agent:inspect <id> --outbound-calls` prints one line per turn and service from either
(`AgentOutboundCallCounts::buildLinesOfEventPayload()`; an inline turn shows as `(inline)`).

## Tool call metrics

A tool stores measured facts of one call on the call's row: whole numbers of zero or more by key `<package>.<name>`
(a count, milliseconds, a flag as 0 / 1), reported through the call context with `AgentToolCallProvenance::reportMetric()`
(kept in `AgentToolCallProvenance::$reportedMetrics`; a second report of a key replaces the first; dropped: a key
without a dot between the package's prefix and the name or otherwise invalid — `ToolCallMetric::normalizeMetricKey()`,
which `ToolCallMetrics::findMetric()` applies too, so a lookup trims like a report — and a negative value; at most
`ToolCallMetrics::MAX_METRICS` keys). When the call ends `ToolCall::applyReportedMetrics()` stores them on
`ToolCall::$metrics` (`ToolCallMetrics` of `ToolCallMetric`: `metricKey`, `value`, and `callCount` only on a sum — a
call's own row stores none, `ToolCallMetric::getCallCount()` reads it as 1, a row stored with `callCount: 1` reads the
same; inside the `toolCall` JSON column, no DDL; never on the wire). They are stored in the clean-up of the execution,
so a call that throws or times out keeps what it reported before (report as the work goes, not only at the end); the
reported outcome is not kept on that path. A forked child and a background job's result carry them like the outcome
(`ToolCall::adoptOutcomeOf()`), so every call counts whatever process ran it.

Only calls the loop executes (`AgentToolCallExecutionService`: inline, forked, background job, tool runs of
`delegate`, replays) store metrics. Dropped without a row to keep them: a step run by an owner's click (its outcome
lives on the step's row), an eval-harness call and a direct console call (no tool row); the meta tools of the loop
report none.

The `turnEnd` payload carries their sums (`AIConversationTurnMessages::sumToolCallMetrics()`, `ToolCallMetrics::addSummed()`,
`ToolCallMetrics::toEventPayload()`): per key the total and the calls that reported it, null when no call did:

```json
"toolCallMetrics": {"demo.loadMs": {"value": 1840, "calls": 6}, "demo.cacheMiss": {"value": 2, "calls": 6}}
```

`app:agent:inspect <id> --tool-metrics` prints them per owner turn from the stored rows (also a turn driven inline,
which writes no `turnEnd`): the turn's sums (`ToolCallMetrics::buildSummaryLine()`), then one line per reporting call.
Telemetry only: nothing in the loop decides on a metric, the model never reads one. A package documents its own keys
in its skill.

## Read caches of the process

A package that keeps answers of an outside service in the turn's process for a few seconds (ddd-clouddrive's read
memo) cannot see writes made elsewhere: the parallel tool calls of a step run in child processes (fork-join), and
sub-agents, background jobs and tool runs write from other workers. It implements `AgentProcessReadCachesInvalidator`
(tag `ai.agent_process_read_caches_invalidator`, autoconfigured by the interface): `AgentProcessReadCachesService`
calls `forgetProcessReadCaches($reason)` at the start of every step (`AgentProcessReadCachesService::REASON_STEP_START`,
in the step loop of `AIConversationAgentService`) and once after the forked tool calls of a step joined
(`AgentProcessReadCachesService::REASON_FORKED_TOOL_CALLS_JOINED`, in `AgentToolCallForkJoinService::waitForAllChildrenOfFork()`),
before the first forked outcome is adopted. A failing invalidator is logged; the others still run, the turn never
fails on it (`AgentProcessReadCachesService::forgetProcessReadCachesWithoutThrowing()`). Keep the method cheap: empty
in-memory caches, no call.

## Reading turn events

| Question | Call |
|---|---|
| every event of a conversation, or of one owner turn | `AIConversationTurnEventsService::findForConversation($conversationId, $initiatorMessageIndex, $limit)` |
| the decision of one site for one turn | `findDecisionEvent($conversationId, $initiatorMessageIndex, $site)` |
| whether a site already decided (bounded, fail-safe: a failed read counts as decided) | `hasEventFor($conversationId, $initiatorMessageIndex, $kind, $site)` |
| the preload decisions and turn boundaries for the integrity report | `findIntegrityRecordsOfConversation($conversation)` |

Reading the turn of a silent owner message: a `chunk` without a `turnEnd` means a worker started and either did not
reach a release (it died, or it still runs) or failed below the retry cap (the release keeps the turn owed and writes
no `turnEnd`); no `chunk` at all means no worker started it ([a-turn-that-never-answers](a-turn-that-never-answers.md)).

## Trace events

`AIConversationTraceEvent` holds what shaped a conversation without being a message and must not slow the turn: the
voice provider's events (`SOURCE_VOICE_PROVIDER`), the voice worker's own events and decisions
(`SOURCE_VOICE_WORKER`), the steps of a device's call start-up (`SOURCE_DEVICE`). `AIConversationTraceEventsService`:

| Method | Does |
|---|---|
| `recordEvent($traceEvent)`, `recordEvents($traceEvents)` | batched multi-row inserts (`ROWS_PER_STATEMENT`), idempotent on `eventKey`, fail-open; returns the rows inserted |
| `attachCallEventsToConversation($agentVoiceCallId, $aiConversationId)` | links the events written before the call had a conversation |
| `findForConversation($conversationId, $limit)` | the events in time order, rights-scoped |
| `buildMessageWritersForPage($conversation, $pageMessages)` | who wrote each row of one inspector page |

A payload is capped (`PAYLOAD_MAX_BYTES`, `truncated` and `originalLength` say so), the summary line too
(`SUMMARY_MAX_LENGTH`); credential keys of a caller who is not authenticated yet are removed
(`CREDENTIAL_PAYLOAD_KEYS`). `AIConversationTraceAnomalies` is the value object a host fills with what looks wrong
in a call's trace. The voice channel itself, with the event kinds it writes (`AgentVoiceCallTraceSummary`):
`ddd-module-agents-voice-specialist`.

## Who wrote a row

`AIConversationMessageWriter::classify()` derives the writer of a row on read — never stored: a voice row by the
provenance event its worker wrote (`PROVENANCE_EVENT_TYPES`), every other row by an ordered classifier (signal,
tool result, agent model, caller on the phone, owner in the chat, unknown). A voice-looking row without provenance
is classified by the same heuristic and marked `$inferred`. `AIConversationMessageWriters` is the set for one page.

## Retention

Both tables carry their own batched purge, 180 days by default (`RETENTION_DAYS`):
`AIConversationTurnEventsService::purgeOlderThanDays()` and `purgeUnreferencedSnapshots()` (a snapshot younger than
`SNAPSHOT_GRACE_HOURS` stays), `AIConversationTraceEventsService::purgeOlderThanDays()`. The package's commands
`app:agent:trace-events-purge` and `app:agent:turn-events-purge` run them; the host registers their daily cron
lines (the entry skill `ddd-module-agents-specialist`, host duties). Both tables delete with their conversation
(foreign key cascade).

## For the package maintainer

- A new turn-event kind goes into `AIConversationTurnEvent::KINDS` (and `ALWAYS_ON_KINDS` if written with the sites
  off), is written through `recordEventOfConversation()`, and keeps the writer fail-open.
- An event written during the turn-start application is collected (`collectEventsOfConversation()`) and recorded after
  the working-state write (`recordCollectedEventsOfConversation()`), so a lost claim never leaves an event without its
  slice.
- Nothing on the turn path writes trace events: a new voice or device event type goes to the trace table, a new
  loop event to the turn events.

## Full class names

The classes this reference names, with their namespace (for the `use` lines of a host's code):
`DDD\Domain\AI\Entities\Conversations\TraceEvents\Summaries\AIConversationMessageWriter` ·
`DDD\Domain\AI\Entities\Conversations\TraceEvents\Summaries\AIConversationMessageWriters` ·
`DDD\Domain\AI\Entities\Conversations\TraceEvents\Summaries\AIConversationTraceAnomalies` ·
`DDD\Domain\AI\Entities\Conversations\TraceEvents\AIConversationTraceEvent` ·
`DDD\Domain\AI\Services\Conversations\TraceEvents\AIConversationTraceEventsService` ·
`DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent` ·
`DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEventSnapshot` ·
`DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService` ·
`DDD\Domain\AI\Traits\Conversations\AITraceLogTrait` ·
`DDD\Domain\AI\Entities\Conversations\Agent\Turns\AIConversationTurnTimings` ·
`DDD\Domain\AI\Entities\Conversations\OutboundCalls\AgentOutboundCallCount` ·
`DDD\Domain\AI\Entities\Conversations\OutboundCalls\AgentOutboundCallCounts` ·
`DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentOutboundCallCountsProvider` ·
`DDD\Domain\AI\Entities\Conversations\Messages\Metrics\ToolCallMetric` ·
`DDD\Domain\AI\Entities\Conversations\Messages\Metrics\ToolCallMetrics` ·
`DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentOutboundCallCountsService` ·
`DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentProcessReadCachesInvalidator` ·
`DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentProcessReadCachesService`
