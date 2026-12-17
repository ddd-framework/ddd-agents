# Time limits and parallel calls

**Reader:** host developer and package maintainer

Contents
- The execution ceiling
- Writing a tool that respects it
- Parallel calls of one model response
- Admission: when a tool may declare MCPToolParallelSafe
- The child-process command and the host's console script
- What the parent does around the children (package maintainer)

## The execution ceiling

| | |
|---|---|
| Default | `MCPToolExecutionTimeout::DEFAULT_SECONDS` = `AgentToolCallDispatchService::TOOL_EXECUTION_TIMEOUT_SECONDS` = 60 s |
| Own ceiling | `MCPToolExecutionTimeout(seconds, reason)` on the method or the package class; the method wins; at least 1 s; read off the loaded `ToolDefinition` (`AgentToolCallDispatchService::toolExecutionTimeoutSeconds()`) |
| Mandate tools | `MCPToolRequiresMandate` adds `CONSENT_CHECK_SECONDS` (100 s) for the consent check, unless the tool's ceiling is already `LONG_CEILING_SECONDS` (200 s) or more |
| How | in the agent loop, with pcntl available (workers, console): SIGALRM after the ceiling throws `AgentToolExecutionTimeoutException` inside whatever the tool is doing; the dispatch records a FAILED call and the model reads the message |
| Not bounded | without pcntl (a web request) and on the HTTP MCP path — the package sets no limit there |

**The abort really stops the call.** The alarm is `AgentToolExecutionAlarm` (`arm()`, `disarm()`, `hasFired()`) on
every path that bounds a call: the turn's inline call (`AgentToolCallDispatchService::executeToolCall()`), the in-turn
path and the worker of a background tool call (`AgentToolCallBackgroundJobsService`), the fork-join child
(`AgentExecuteToolCallCommand`). Once the limit is reached it throws again every `AgentToolExecutionAlarm::REPEAT_SECONDS`
(1 s) until the tool's body has ended (the executor calls `AgentToolExecutionAlarm::stopRepeatingAfterTheBodyEnded()`
right after the body), so a body that swallowed the first throw in a catch-all is hit again at its next step. A body
that still returns a result after the abort gets the timeout failure instead
(`AgentToolExecutionTimeoutException::afterTheBodyWentOn()`: "… it went on for a moment after the abort … What it
reported before it stopped: …", at most `AgentToolExecutionTimeoutException::RESULT_AFTER_ABORT_MAX_CHARACTERS` of it): the row's final state is FAILED with what the body reported, never COMPLETED.

**No row stays PENDING.** A turn that stops answering (no heartbeat for `AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS`)
is woken by the reaper; before the resume, the calls it left PENDING or RUNNING end FAILED with
`AIConversationMessagesService::HUNG_RUN_TOOL_CALL_RESULT` (`AIConversationMessagesService::failToolCallsLeftUnresolvedByHungRun()`, one statement,
only while the conversation is still RUNNING and hung; `delegate` calls and calls of a background job are left to their
own machinery). A worker that is in fact alive and still holds its claim writes its real outcome over it.

The incident this answers: a `copyFiles` with six targets caught the abort as one failed target
(`copyIntoOneTargetOfSeveral()`'s catch-all), copied the other targets for nine more minutes without a limit and
without a heartbeat, lost its claim to the reaper's resume, and its outcome write was refused: the row stayed PENDING
while a second call of the resumed turn failed at 60 s and the first call's files kept arriving. The copy loops now let
the timeout through, the alarm repeats, the reaper ends the row, and a large copy runs as a background job (reference
agent-files-and-connected-drives, "A large copy runs in the background").

Declare an own ceiling when the tool's honest duration is a remote job (assemble, submit, poll until done). Aborted
early, the job still completes at the remote side and the model's retry collides with it. Remember that a long
ceiling holds the turn worker: the reaper treats a run without a heartbeat for a few minutes as hung, which is why the
mandate surcharge stops at 200 s.

## A call that outlasts the turn: MCPToolRunsAsBackgroundJob

A tool whose honest duration is minutes (reading a large document set, slow sites) declares
`MCPToolRunsAsBackgroundJob(reason)` beside its `MCPToolExecutionTimeout`. In a root conversation the background-job
admission admits, the turn runs the gates (`MCPToolExecutorService::passGatesOfToolCall()`), starts the job, writes the
row `AgentBackgroundToolCall` and dispatches `AgentToolCallBackgroundJobMessage`; a worker runs the body
(`executeWithGatePass()`) under the job's limit (SIGALRM) and stores the outcome once. The job's limit is
`MCPToolRunsAsBackgroundJob(reason, limitSeconds: N)` when given, else the tool's `MCPToolExecutionTimeout`, at most
`AI.backgroundJobs.maxRunSeconds` (`AgentToolCallBackgroundJobsService::findLimitSeconds()`); where the call runs in the
turn, `MCPToolExecutionTimeout` stays its limit. The job's deadline is the limit + 60 s.

The detach window belongs to the model STEP, not to each call: a later call of the same step waits only what the calls
before it left of the window, at least `MIN_DETACH_WINDOW_SECONDS_OF_A_LATER_CALL` (3 s)
(`AgentBackgroundJobsService::findDetachWindowSecondsOfCall()`, read off the step's rows: the shared `emittedBatchId`
and each call's `durationSeconds`). `tool.call`, the sandbox's `shell` and the browser downloads use the same method, so
a step with `readDocuments` and `shell` on long work answers after about 30 s, not 60 s.

| Moment | What the model reads |
|---|---|
| Outcome inside the detach window (`AI.backgroundJobs.detachWindowSeconds`, 30 s) | the normal result in the call's own row; the job is stamped reported (`TOOL_RESULT`), no notification |
| Window over | `Still running in the background as job #N (limit L s). … Never report it as finished. Its full result follows the notification as a tool result of this same tool.` |
| The same tool with the same arguments while the job runs | `Already running as background job #N — its end arrives as a notification.` |
| Stopped inside the window | `Stopped before it finished (background job #N). What it changed before may persist; check before you retry.` |
| End after the window | the notification (`` `readDocuments` finished. Its full result follows as a tool result. `` with the run time in its head, or `FAILED: … What it changed before the failure may persist; check before you retry.`), then a tool-result row of the same tool (`toolCallId` `bgjob-<job>`), screened for injections like any untrusted result |

The call stays in the turn (as before) in a console or evaluation drive, a sub-agent, a recorded-run comparison, on a
refused admission, and when the gate after an untrusted read reserved the owner's consent. Such a call never forks
into a child process. The package declares it on `readDocument`, `readDocuments` (300 s in the
turn, 900 s as a job) and `extractInformationFromWebPagesWithFastLLM` (180 s); `viewDocumentPages` stays in the turn (its images need a shared
image store).

**A dead tool worker.** The call never runs twice: a redelivered message finds the execution claimed and writes no
substitute outcome (the transport needs `max_retries: 1`, `ddd-module-agents-specialist` transports-and-workers). A
PHP fatal in the body (memory, time limit, an engine error) is stored as a FAILED outcome by the shutdown function
(`AgentToolCallBackgroundJobsService::storeOutcomeOfCrashedBody()`, `Tool error: The worker that ran the call crashed
(…)`), so the job ends at once; a hard kill of the process ends the job at its deadline (the limit + 60 s, counted from
the claim, so a message that waited for a free worker does not eat the limit).

**Detach instead of cut-off.** For a tool with the attribute, the turn no longer waits up to its ceiling: past the
step's window it answers with the detached text above and goes on. Keep `MCPToolExecutionTimeout` honest anyway; it
is the limit wherever the call stays in the turn.

**Repeat guards see one call.** The detached row (`ToolCall::$isDetachedToBackgroundJob`, its result "runs in the
background") and the platform's result row (`ToolCall::$isBackgroundJobResult`, `toolCallId` `bgjob-<job>`, same tool
and arguments) are one call for `AIConversationToolCallHistory`: the identical-call count skips the result row, the
read reuse, the failure streak and the "target gone" check skip the detached row and read the result row. A second
identical call while the job runs is answered `Already running as background job #N` without running.

## A running call hands its rest to a job

A tool whose consent or plan must be decided in the turn (so it cannot declare `MCPToolRunsAsBackgroundJob`, e.g.
`copyFiles` with `MCPToolRequiresOwnerConfirmation`) and whose work then turns out long calls
`AgentToolCallBackgroundJobsService::continueCallAsBackgroundJob($callProvenance, static::class, $continuationArguments, $limitSeconds)`
from its body. Admitted (a stored root call on the worker path, the admission of `tool.call` as a detach), it starts a
`tool.call` job whose row carries the pass `MCPToolGatePass::forContinuationOfTurnCall()` (`MCPToolGatePass::$isContinuationOfTurnCall`,
`$continuationLimitSeconds`), detaches it at once and dispatches it; it returns the job (else null: the body works in the
turn). The body answers `AgentToolCallBackgroundJobsService::buildContinuedInBackgroundAnswer()`; the call row is stamped
detached through `AgentToolCallProvenance::$continuedAsBackgroundJobId`. The worker runs the same tool with the
continuation arguments as its gated arguments and `AgentToolCallProvenance::$isBackgroundContinuationOfTurnCall` true,
under the continuation's limit; the body there may report progress (`recordProgressOfRunningBody()`), read a stop
(`isRunningBodyStopped()`) and find its job (`findJobOfRunningBody()`). Its end is the usual notification and result row.

## Writing a tool that respects it

- A `catch (Throwable)` around a remote call must rethrow `AgentToolExecutionTimeoutException` — caught there, the
  tool would carry on without any limit. Never wrap it into an exception of your own (a provider error, a
  `BadRequestException`): the wrapper is an internal error, so the model reads "an internal error occurred … retrying
  will most likely fail again" instead of the timeout. Put `catch (AgentToolExecutionTimeoutException $executionTimeout)
  { throw $executionTimeout; }` before the catch-all; a catch-all that may receive a wrapped one rethrows
  `AgentToolExecutionTimeoutException::findInChain($throwable)` when it is not null. The connection gate
  (`AgentConnectionOperationsService::callProvider()`) does so: a timeout there is audited as FAILED ("aborted by the
  time limit"), never counted against the connection and never logged as a provider error.
- A tool that polls loops with a bound of its own below the ceiling and returns a state the model can act on
  ("still running — check again with …").
- A tool that only reports changing state on identical arguments declares `MCPToolRefreshesState`, or the repeat guard
  refuses its third identical call.

## Parallel calls of one model response

When a model response carries several tool calls, the loop may run some of them at once, each in a short-lived
console process of the host, while the turn worker runs the rest inline and keeps its claim on the conversation; the
results reach the model in emission order. `AgentToolCallForkJoinService::selectForkableToolCalls()` forks a call only
when ALL of this holds:

- the host declared its console script (below); without it every call runs inline;
- forking is not switched off for the process (`AgentToolCallForkJoinService::$forkingDisabled`, set by the recorded-run
  comparison);
- the call has a tool name and a provider call id, is no meta tool (`AIConversationMessage::META_TOOL_NAMES`), and its
  loaded `ToolDefinition::$isParallelSafe` is true — a tool declaring `MCPToolParallelSafe`, or a READ that does not
  opt out (`MCPToolNotParallelSafe::isAdmittedByDefault()`: effect READ, no `MCPToolNotParallelSafe`, no
  `MCPToolImageBudget`, not a background job);
- two or more calls of the same tool fork only when `ToolDefinition::$callsWriteOwnRows` is true — a READ, or a tool
  declaring `MCPToolCallsWriteOwnRows` (each call writes new rows of its own: the image tools); any other tool's
  calls run one after the other (two partial writes of one facet would revert each other);
- at least `MIN_FORKABLE_CALLS` (2) calls qualify — one child buys no concurrency.

At most `AgentToolCallForkJoinService::getMaxConcurrentChildProcesses()` children run at once (setting
`AI.concurrency.maxConcurrentToolCallChildProcesses` in `config/app/AI/concurrency.php`, default
`DEFAULT_MAX_CONCURRENT_CHILD_PROCESSES` 6); the further calls wait in `AgentToolCallFork::$toolCallIdsWaitingForAChildSlot`
and start as a child ends (polled every `CHILD_SLOT_POLL_MILLISECONDS`, `AgentToolCallFork::$exitedChildToolCallIds`).
The sub-agents of one tree have their own cap, `AI.concurrency.maxConcurrentSubAgents`
(`AIConversationRunClaimsService::getDelegationConcurrencyCap()`, setting name `DELEGATION_CONCURRENCY_CAP_SETTING`,
default `DELEGATION_CONCURRENCY_CAP` 5); the model-less tool runs of the tree (a `delegate` tool run, the items of
`generateImageSet`) count against `AI.concurrency.maxConcurrentToolRuns` instead
(`AIConversationRunClaimsService::getToolRunConcurrencyCap()`, `TOOL_RUN_CONCURRENCY_CAP_SETTING`, default
`TOOL_RUN_CONCURRENCY_CAP` 12).

**Cost reservation.** A package whose tools spend per call implements `MCPToolCallCostEstimator`
(`estimateToolCallCostInUSD()`; the image package does). Before a child starts, its estimate is reserved from the turn's
cost budget left (`AgentToolCallFork::$turnCostLeftInUSD`, `reserveTurnCostOfToolCall()`); a call the rest does not
cover gets no child, and its row reads the refusal (`AgentToolCallFork::$refusalTextByToolCallId`, "Nothing was spent").
The estimate prices the arguments the model named.

**One gallery.** A call in a child cannot write a widget row. A picture tool hands its pictures to the turn instead
(`MCPToolResponse::setGalleryContribution()` → `ToolResult::$galleryFileReferences` / `$galleryTitle` →
`ToolCall::$galleryFileReferences` / `$galleryTitle`, adopted after the join); after the join the parent writes ONE
`ImageGallery` of every call's pictures (`appendGalleryOfForkedCalls()` / `buildGalleryOfForkedCalls()`, platform reason
`FORKED_CALLS_GALLERY_REASON`), naming the failed picture calls in its title. A gallery without a pick holds up to
`ImageGalleryConversationWidget::MAX_FILES_WITHOUT_SELECTION` (36) pictures, the tiles after L numbered
(`findMaxFiles()`); with a pick it stays at `MAX_FILES` (12). Any other widget a child tries to write comes back as
`ConversationWidgetDelivery::parallelChild()` (`TYPE_PARALLEL_CHILD`): the model shows the block itself.

Calls the loop's guards would answer without executing (repeats, reused reads, an unloaded skill) are excluded by the
caller before admission. When the response also carries an inline call that may write — not a meta tool, not forked,
not a declared read, not a tool declaring `MCPToolWritesAgentMemoryOnly` — the children start only after the inline
calls completed (`responseHasInlineWriteBesideTheFork()`).

## Admission: when a tool may declare MCPToolParallelSafe, when a READ opts out

The child loads the conversation fresh, runs the tool, writes only its own call row and exits; nothing it holds in
memory reaches the parent. Decide from the tool method AND its whole call chain (service, entity, repository, remote
call, dispatch), never from the name — a `get…` may append a widget or warm state. A READ runs side by side by
default: one that does any of the below declares `#[MCPToolNotParallelSafe(<CODE constant>, '<the concrete write>')]`
(`MCPToolNotParallelSafe::CODES`; the package's audit is the test `ReadToolsRunSideBySideByDefaultTest`, a host lists
its own READ tools with `isAdmittedByDefault()`). A WRITE declares `MCPToolParallelSafe` only when none applies. The two declarations never stand together on one tool (method or package, in any mix): the catalog build throws (`MCPToolNotParallelSafe::throwWhenDeclaredBesideParallelSafe()`, called by `MCPTool::createFromReflectionMethod()`), since the admission reads them as OR and the tool would fork:

| Code | Does |
|---|---|
| W | writes a whole row another tool of the same response may write (an upsert mapped from memory writes a sibling's fresh columns back), or persists on a "read" cold path |
| C | writes a conversation row or conversation state (a widget, a message, a signal, the working state, the task plan, loaded capabilities) |
| M | is a meta tool of the loop |
| I | attaches images — a child cannot hand image bytes to the turn |
| S | claims, warms or counts per-space state a sibling could observe half-written |
| D | dispatches work whose message carries the conversation object or expects the parent's memory |
| B | depends on process-static state the parent set during the turn (the evaluation blocks are passed to the child explicitly) |
| U | pushes a request to the owner's live screen and waits for its answer (`MCPToolNotParallelSafe::CODE_OWNERS_SCREEN`) |

A WRITE may declare it only when every row it writes is its own — own-table rows set-level, on a shared row strictly
its own columns through a partial write, a shared JSON column under the host's per-space lock. A READ that writes a
conversation row only now and then (an owner's button) stays admissible when it skips that write in a child
(`AgentToolCallProvenance::$isInParallelToolCallChild`) and says in its result how to get it, as `findFiles` does. A READ must be
idempotent. A READ that upserts a cache row of its OWN result (a remote call's cache row in the database) stays
admissible only when that upsert is idempotent and keyed by the request — say so in the `reason`. An argument that flips the verdict (a flag that also imports, or that pauses the run) disqualifies the
tool unless the tool forces the flag. The `reason` names what was audited ("one external look-up, reads only"). The
package's own `listMandates` and `getPreviousTaskRunReports` carry it.

Check the AI cost path too: a child opens its own usage envelope (next section); a budget bypass that hangs on
something only the parent process holds does not reach it.

## The child-process command and the host's console script

The package ships the command a child runs: `app:agent:execute-tool-call` (`AgentExecuteToolCallCommand`, hidden
from the command list), the default of `commandName` (`AgentToolCallForkJoinService::DEFAULT_CHILD_PROCESS_COMMAND_NAME`).
Parallel calls are ON by default: the package's `config/app/AI/agentToolCallChildProcess.php` names `consoleScript`
`bin/console` (`AgentToolCallForkJoinService::DEFAULT_CONSOLE_SCRIPT`, relative to the kernel project directory), and a
host file that omits the key gets it too. A child starts only where that file exists
(`AgentToolCallForkJoinService::canStartChildProcesses()`, `AgentToolCallForkJoinService::findChildProcessConsoleScriptPath()` below `AgentToolCallForkJoinService::findProjectDirectory()`);
elsewhere every call runs inline. A host with another script, or one that wants every call inline, replaces the file
whole (keys are never merged) and names `consoleScript` (`null` or `false` = off,
`AgentToolCallForkJoinService::isForkingSwitchedOffByConfig()`). It names `commandName` only when it replaces the
package's command under a name of its own; a file without `commandName`, or with `commandName` null, gets the
package's command. `app:agent:check-installation` (check `toolCallChildProcesses`,
`AgentToolCallChildProcessInstallationCheckService`) warns when the script does not exist or the non-debug container a
child boots (`--no-debug`) is not compiled (`bin/console cache:warmup --no-debug` in the build); a host that switched the
children off gets no finding.

The turn worker starts:

```
php -d memory_limit=1024M <project>/<consoleScript> --no-debug <commandName> <messageId> --lease=<token> --timeout=<seconds>
    [--run-token=<token>] [--blocked-tools=<a,b>] [--every-write-blocked]
```

The package's command does the following, in this order; a host command that replaces it keeps the same contract:

1. Apply `--blocked-tools` and `--every-write-blocked` to the static blocks of `MCPToolExecutorService` and set
   `AgentToolCallExecutionService::$executesInForkedChildProcess` (every call of the process is a parallel call). The
   three are restored to their previous values when the command returns (`executeToolCallAsParallelCall()` runs inside
   that bracket), so a process that runs the command in-process — a Messenger worker handling a `RunCommandMessage`, a
   test through `CommandTester` — keeps its own values for what follows.
2. Load the tool-call row `<messageId>` and its conversation fresh (exit 1 when either is missing), adopt the parent's
   claim when `--run-token` is given (`AIConversationRunClaimsService::adoptRunTokenOfParentProcess()`), and
   authenticate as the CONVERSATION's account (never the console's default account), so the tool sees the rights the
   inline call sees.
3. Claim the row: `AIConversationMessagesService::claimToolCallExecutionLease($messageId, $lease)` (exit 3 when it fails).
4. Run `AgentToolCallExecutionService::executeToolCall()` under a SIGALRM of `--timeout` seconds, inside an AI usage
   envelope of its own that carries the conversation's budget-bypass grant. A replacement that runs the call without
   an open envelope gets the executor's fallback envelope for the authenticated account, and the call runs without
   the conversation's lift. Exit 5, with no outcome written, when the worker's claim on the conversation was lost.
5. Write the outcome: `AIConversationMessagesService::writeToolCallOutcomeIfLeaseHeld($message, $lease)` (exit 4 when
   refused). A failed tool is an outcome, a tool refused over the AI budget too: exit 0 after the write.

The exit codes are constants of the command: `EXIT_LEASE_NOT_CLAIMED` (3), `EXIT_OUTCOME_WRITE_REFUSED` (4),
`EXIT_RUN_CLAIM_LOST` (5).

What breaks without a console script: nothing — the calls run one after another and a batch costs the sum of their
durations.

## What the parent does around the children (package maintainer)

- `startChildrenOfFork()` settles the in-flight realtime signal first (a child must not inherit a live connection),
  starts one `Process` per call with the tool's own ceiling plus `PARENT_TIMEOUT_GRACE_SECONDS` (10 s), and writes one
  `AIConversationToolCallBatch` row for the inspector (count, deadline, run token); `recordBatchFinished()` stamps its
  `settledAt` and `consumedAt`.
- `waitForAllChildrenOfFork()` waits for every child before the first adoption — a parent persist while a child still
  writes its row fails.
- `waitForOutcome()` reads the row's `toolCall` column with one raw statement (a locking read inside an open
  transaction, so a snapshot cannot hide the child's commit), re-reads up to ten times for an exit-0 child, and
  otherwise yields a FAILED text the model reads like any tool failure; `stopAllChildren()` on an aborting turn.
- `adoptForkedToolCallOutcome()` copies the child's outcome onto the in-memory call, including the booked costs and
  the endpoint timings, and runs the inline path's post-processing (the delete-retry rule, the capability use stamps).
- The `AIConversationToolCallBatch` docblock still describes a queued design with a resume; the code uses the row only
  as the inspector's record (`AIConversationToolCallBatchesService` carries the entity binding only).

## Symbols of concurrency, reservation and the one gallery

- Caps: `AgentToolCallForkJoinService::MAX_CONCURRENT_CHILD_PROCESSES_SETTING`,
  `AgentToolCallForkJoinService::DEFAULT_MAX_CONCURRENT_CHILD_PROCESSES`, `AgentToolCallForkJoinService::CHILD_SLOT_POLL_MILLISECONDS`,
  `AIConversationRunClaimsService::DELEGATION_CONCURRENCY_CAP_SETTING`, `AIConversationRunClaimsService::TOOL_RUN_CONCURRENCY_CAP_SETTING`.
- Reservation: `AgentToolCallForkJoinService::reserveTurnCostOfToolCall()`.
- Gallery: `AgentToolCallForkJoinService::appendGalleryOfForkedCalls()`, `AgentToolCallForkJoinService::buildGalleryOfForkedCalls()`,
  `AgentToolCallForkJoinService::FORKED_CALLS_GALLERY_REASON`, `MCPToolResponse::getGalleryFileReferences()`,
  `MCPToolResponse::getGalleryTitle()`, `ToolResult::$galleryTitle`, `ToolCall::$galleryTitle`,
  `ImageGalleryConversationWidget::findMaxFiles()`, `ConversationWidgetDelivery::TYPE_PARALLEL_CHILD`.
- Admission: `MCPTool::$callsWriteOwnRows` (copied onto `ToolDefinition::$callsWriteOwnRows`).
- The image package: `AgentImageGenerationMCPPackage::PARALLEL_SAFE_REASON`, `AgentImageGenerationMCPPackage::OWN_ROWS_REASON`,
  `AgentImageGenerationMCPPackage::GALLERY_OF_RESPONSE_NOTE` (the note of a call that ran beside others).
