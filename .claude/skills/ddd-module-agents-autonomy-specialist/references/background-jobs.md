# Background jobs

**Reader:** host developer and package maintainer

For installing background jobs, writing a provider and declaring a tool that runs as a job.

Contents: the model in short · when a job starts · the row and its states · the provider port and a minimal provider ·
admission and limits · observing a job · the end and the one report · stop paths · the reaper · the agent's tools ·
"does work still run that wakes me" · tool calls as jobs (`tool.call`) · scheduled runs · what a host provides ·
traps and symptoms

## The model in short

- A background job is **work that runs outside the agent's turn, has a number and ends**: a command that still runs
  after the detach window, a download, a tool call that declares `MCPToolRunsAsBackgroundJob`, a wake-up the agent set
  with `wake_me`. The conversation stays free while it runs; its end arrives as **one signal row** in the conversation.
- One row per job in the table `AgentBackgroundJobs` (`AgentBackgroundJob`, set `AgentBackgroundJobs`). The job always
  belongs to the **root** of the delegation tree (`rootConversationId`); a sub-agent that starts one is kept in
  `startedByConversationId`, and the notification goes to the root with "Started by sub-agent #3 «…»".
- **The platform decides foreground or background, not the model.** A call starts in the foreground and is detached
  after the window of its step (`AI.backgroundJobs.detachWindowSeconds`, 30 s) instead of being cut off. An explicit
  start (`wake_me`, a provider's `background: true`) creates a job at once.
- A **provider** (`AgentBackgroundJobProviderInterface`, one per `kind`) owns the work behind `reference`. The core keeps the
  row, observes it (or waits for the provider's own end), ends it once, reports it once, and cancels the work on a stop.
- Every end is a compare-and-set: `state` leaves `RUNNING` once (`AgentBackgroundJobsService::claimEndOfJob()`), the
  report is stamped once (`reportedAt`, `AgentBackgroundJobsService::stampJobReported()`). A stop stamps both in its own
  transaction, so a job that ends while the owner stops it is reported by exactly one of the two.
- A conversation without a row here behaves as before: every question below answers "nothing" for it.

Kinds shipped with this package: `timer` (`AgentTimerBackgroundJobProviderService`, the wake-ups) and `tool.call`
(`AgentToolCallBackgroundJobProviderService`, tool methods with the attribute). Other modules register their own
(a sandbox command, a browser download) by implementing the port.

## When a job starts

| Way | Who decides | Admission asked with | Example |
|---|---|---|---|
| **Detach after the window** | the platform: the call still runs when the window of its step ends | `decideAdmission(…, detachesRunningCall: true)` | a long command, a download, a `tool.call` |
| **Explicit start** | the model or the provider asked for the background up front | `decideAdmission(…, detachesRunningCall: false)` | `wake_me`, a provider's `background: true` |

The window belongs to the **model step**, not to each call. A later call of the same step waits only what the calls
before it left, at least `AgentBackgroundJobsService::MIN_DETACH_WINDOW_SECONDS_OF_A_LATER_CALL` (3 s):
`AgentBackgroundJobsService::findDetachWindowSecondsOfCall()` reads it off the step's rows (the arithmetic is the
static `computeDetachWindowSecondsOfStep()`) (the calls of one step share
`emittedBatchId`; each ran call carries `durationSeconds`), so no state lives between calls. A step that reads
documents and runs a long command answers after about 30 s, not 60 s. Every provider that detaches asks this method.

## The row and its states

| Field | Meaning |
|---|---|
| `rootConversationId`, `startedByConversationId` | the root it belongs to; the conversation whose call started it (root or sub-agent) |
| `toolCallMessageId`, `toolCallId`, `toolName` | the starting tool-call row (the trace finds the job of a step by it); null for a start without a tool call |
| `accountId`, `agentSpaceId`, `workspaceKey` | copied for the read rights (own column, no join) and for the provider; `agentSpaceId` is indexed (reads by space) |
| `kind`, `reference`, `label` | the provider's key; where it finds its work (only the provider reads it); what owner and model read |
| `state` | `RUNNING`, `SUCCEEDED`, `FAILED`, `TIMED_OUT`, `CANCELLED`, `LOST` (`AgentBackgroundJob::STATES`, `ENDED_STATES`) |
| `delivery` | `RESUME` (the end wakes the conversation) or `WITHOUT_RESUME` (the end waits for its next turn) |
| `liveStatus`, `liveNote` | the last reading: `RUNNING` or `WAITING_FOR_HOST` (the provider answered a wait itself), with its note; every end statement sets `liveStatus` to NULL (the note stays) and `updated`, and a job read with an end state never carries one (`AgentBackgroundJob::clearLiveStatusWhenEnded()`, also for rows stored before; a select without `liveStatus` gets none filled in) |
| `startedAt`, `dueAt`, `deadlineAt` | start; the known end of a wake-up; after the deadline the job ends `TIMED_OUT` |
| `nextCheckAt`, `lastCheckedAt`, `checkCount` | the check chain; `nextCheckAt` is null after the end and for providers that report themselves |
| `endedAt`, `reportedAt`, `reportKind` | the end; the exactly-once stamp of the report and how it was reported |
| `outcome` | `AgentBackgroundJobOutcome` (JSON): `text` (cut to `TEXT_MAX_LENGTH` 8000, start and end kept), `fullResultLocation`, `exitCode`, `runSeconds` |

`RUNNING` also covers "ended, outcome still being collected": `endedAt` is null until the end is claimed. A job
`delivery = RESUME` keeps waking until it is **reported**, not until it ended, so a job that ended and still saves
its files keeps the conversation waiting.

**`reportKind`** says who reported the end and how:

| `reportKind` | Written by | Row in the conversation |
|---|---|---|
| `NOTIFICATION` | the end of the job (check, provider, reaper) | one signal row `BACKGROUND_JOB_ENDED` or `BACKGROUND_JOB_ENDED_WITHOUT_RESUME` |
| `TOOL_RESULT` | a `tool.call` whose outcome arrived inside the window | none: the result stands in the call's own row |
| `SYNCHRONOUS_STEP` | the synchronous drive (console, evaluation) | a signal row of the running turn |
| `AGENT_STOP` | `stop_background_job` | none: the tool's answer says it |
| `OWNER_STOP` | the owner's stop route | a notification "was stopped by the owner after …" that does not wake |
| `TURN_STOP`, `RUN_CANCEL`, `CONVERSATION_DELETED` | the stop's, cancel's or delete's own transaction | none |

Helpers on the entity: `isRunning()`, `hasEnded()`, `isReported()`, `resumesConversation()`, `wasStartedBySubAgent()`,
`buildName()` (`#12 «label»`: with the number, the argument of `stop_background_job`, only where a stop is offered:
the status report, the answers of `stop_background_job` and `wake_me`), `buildNameWithoutNumber()` (`«label»`, the
label carrying the provider's reference such as `dl-38`; `«<kind>»` without a label: every notice the model may pass on
to the owner), `buildStillRunningName()` (`«label» (95 s)`, a wake-up `(rings in 240 s)`, a wait
`(95 s, waiting for the host)`; without the number), `buildDetachedAnswerText()` (the core's sentence of a detached call: "Still running
in the background as job #12 (limit 600 s). Its result is NOT available yet. … Never report it as finished.").

## The provider port and a minimal provider

`AgentBackgroundJobProviderInterface` (tag `ai.agent_background_job_provider`, autoconfigured: implementing the interface
registers the class). The register `AgentBackgroundJobProvidersService` answers `findProviderOfKind()` (null: the module
is not installed) and `getKinds()`; two providers with one kind throw `InternalErrorException` at the first access.

| Method | Contract |
|---|---|
| `getKind()` | the key in `AgentBackgroundJob::$kind` |
| `isObservedByReading()` | true: the core checks the job with delayed messages; false: the provider ends it itself through `AgentBackgroundJobsService::endJob()` (the deadline is the backstop) |
| `readState()` | one reading, never waits, never restarts work: `AgentBackgroundJobReading::running()` (optionally `nextCheckNotBefore`), `waitingForHost()`, `ended(<state>)` |
| `collectOutcome()` | after the end, before the report: read the result and do the follow-up (save files). Repeatable: the reaper and the turn head may call it again |
| `cancel()` | stop the work; called after the stop's stamp is committed; work that is gone is no error; must be idempotent (the reaper may ask again) |
| `describeLive()` | one line for the status report (`check_delegations`); null = nothing to say |

The provider starts the row itself when it detaches, inside the tool call that owns the work. A minimal provider of an
application's long export on a remote service (names of the application are examples):

```php
<?php

declare(strict_types=1);

namespace App\Domain\Exports\Services\BackgroundJobs;

use App\Domain\Exports\Services\RemoteExportsService;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobReading;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProviderInterface;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

class ExportBackgroundJobProviderService extends Service implements AgentBackgroundJobProviderInterface
{
    public const string KIND = 'app.export';

    public function getKind(): string
    {
        return self::KIND;
    }

    public function isObservedByReading(): bool
    {
        return true;
    }

    public function readState(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobReading
    {
        $exportState = $this->remoteExports()->readState((string)$agentBackgroundJob->reference);
        return match ($exportState) {
            'done' => AgentBackgroundJobReading::ended(AgentBackgroundJob::STATE_SUCCEEDED),
            'failed' => AgentBackgroundJobReading::ended(AgentBackgroundJob::STATE_FAILED),
            'unknown' => AgentBackgroundJobReading::ended(AgentBackgroundJob::STATE_LOST, 'the export service forgot the job'),
            default => AgentBackgroundJobReading::running(),
        };
    }

    public function collectOutcome(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobOutcome
    {
        $exportResult = $this->remoteExports()->readResult((string)$agentBackgroundJob->reference);
        return AgentBackgroundJobOutcome::create($exportResult->summary, $exportResult->fileLocation, null, $exportResult->seconds);
    }

    public function cancel(AgentBackgroundJob $agentBackgroundJob): void
    {
        $this->remoteExports()->cancelIfRunning((string)$agentBackgroundJob->reference);
    }

    public function describeLive(AgentBackgroundJob $agentBackgroundJob): ?string
    {
        return $this->remoteExports()->describeProgress((string)$agentBackgroundJob->reference);
    }

    protected function remoteExports(): RemoteExportsService
    {
        /** @var RemoteExportsService $remoteExportsService */
        $remoteExportsService = DDDService::instance()->getService(RemoteExportsService::class);
        return $remoteExportsService;
    }
}
```

In the tool that starts the work (it receives `AgentToolCallProvenance $callProvenance`):

```php
$admission = $agentBackgroundJobsService->decideAdmission($callProvenance, ExportBackgroundJobProviderService::KIND, true);
$exportId = $remoteExports->start($requestDto);
if (!$admission->isAdmitted) {
    return $this->waitInTheForeground($exportId);              // the tool's own limit, as before
}
$windowSeconds = $agentBackgroundJobsService->findDetachWindowSecondsOfCall($callProvenance);
if ($remoteExports->waitUntilDone($exportId, $windowSeconds)) {
    return $this->answerWithResult($exportId);                 // ended inside the window: a normal answer, no job
}
try {
    $agentBackgroundJob = $agentBackgroundJobsService->startJob($callProvenance, AgentBackgroundJobStart::create(
        ExportBackgroundJobProviderService::KIND,
        $exportId,
        'export of ' . $requestDto->label,
        DateTime::fromTimestamp(time() + 1800 + 60)
    ));
} catch (AgentBackgroundJobRefusedException|AgentRunClaimLostException $startRefused) {
    $remoteExports->cancelIfRunning($exportId);                // stopped or refused meanwhile: leave no unobserved work
    throw $startRefused;
}
return $agentBackgroundJob->buildDetachedAnswerText(1800);
```

`AgentBackgroundJobStart::create($kind, $reference, $label, $deadlineAt, $delivery, $dueAt, $workspaceKey)`: everything
else of the row comes from the provenance. The core cuts `deadlineAt` to the start plus `AI.backgroundJobs.maxRunSeconds`
and raises a deadline before `dueAt` + `AgentBackgroundJobsService::DEADLINE_GRACE_AFTER_DUE_SECONDS` (300 s) to it.
`startJob()` writes inside the claim-fenced write of the calling conversation: when the owner stopped the turn
meanwhile it throws `AgentRunClaimLostException` and writes nothing; either the row exists before the stop (the stop
stamps it) or the stop came first. `startJobOfConversation()` starts a job without a tool call (a resumption, an
admin action) and checks only "not deleted" and the limits.

## Admission and limits

`AgentBackgroundJobsService::decideAdmission()` writes nothing and checks in the order of
`AgentBackgroundJobAdmission::REFUSAL_REASONS`; the refusal carries `refusalReason` and `refusalText`
(`buildRefusalText()`, read by the model). `startJob()` asks it again (as an explicit start) and throws
`AgentBackgroundJobRefusedException` carrying the admission.

| `refusalReason` | When | Applies to |
|---|---|---|
| `NO_STORED_CONVERSATION` | no provenance, a direct call without the agent, the evaluation harness, no conversation id | every start |
| `SCHEDULE_RUN` | a scheduled run whose tree started `AI.backgroundJobs.scheduledRun.maxJobsPerRun` jobs (20; reported ones count) | every start |
| `OWNER_TURN_JOBS` | the root started `AI.backgroundJobs.maxJobsPerOwnerTurn` jobs (50, every kind, wake-ups included) since the owner's newest message | every start |
| `DELEGATION_CHILD` | inside a sub-agent | detaching only: an explicit start in a sub-agent is admitted and belongs to the root |
| `SYNCHRONOUS_DRIVE` | no run token in this process (console, evaluation) | detaching only: an explicit start is admitted, the loop waits for it (below) |
| `PROVIDER_MISSING` | no provider for the kind | every start |
| `TOO_MANY_JOBS` | the root holds `AI.backgroundJobs.maxUnreportedJobsPerConversation` (8) unreported jobs | every start |

A refused detach is no error: the call runs in the foreground under its own limit, as it did before background jobs.

**A limit of the conversation is no way around.** `AgentBackgroundJobAdmission::isRefusedByALimit()` is true for the
refusals in `LIMIT_REFUSAL_REASONS` (`SCHEDULE_RUN`, `OWNER_TURN_JOBS`, `TOO_MANY_JOBS`). A provider whose explicit
start (the model asked for the background, e.g. `shell {background: true}`) is refused that way starts nothing in the
background in any other way: no plain runner job, no fire-and-forget. It answers the `refusalText` (the sandbox adds
"Nothing was run.") so the model reads the limit; without that the work started around the limit and its end was never
notified. The other refusals (no stored conversation, a sub-agent's detach, a synchronous drive, a missing provider)
keep the provider's behaviour without jobs.

The caps are soft: starts at the same moment (two sub-agents) can pass one by the number of simultaneous starts; every
job stays counted, reported and stoppable. `OWNER_TURN_JOBS` is the bound of a chain "a job ends, the agent starts the
next one" in an interactive conversation, `SCHEDULE_RUN` the same in a run nobody watches.

Settings (`config/app/AI/backgroundJobs.php`, key `AI.backgroundJobs`; an application replaces the file whole, a
missing key keeps its default, the defaults are also constants of `AgentBackgroundJobsService`):

| Key | Default | Meaning |
|---|---|---|
| `detachWindowSeconds` | 30 | the window of one model step |
| `maxRunSeconds` | 3600 | the cap of every deadline and every wake-up; raise it together with the limits of the work (for hours-long work the provider's own limits too) |
| `maxUnreportedJobsPerConversation` | 8 | unreported jobs of one root |
| `maxJobsPerOwnerTurn` | 50 | jobs since the owner's newest message |
| `timer.maxOpenPerConversation` | 3 | open wake-ups of one root |
| `timer.maxWakeUpsWithoutOwnerMessage` | 10 | wake-ups since the owner last wrote |
| `outcomeCollectGraceSeconds` | 120 | an ended, unreported job gets its outcome collected and its report written by the reaper or the turn head after this |
| `overdueCheckGraceSeconds` | 60 | a check overdue by more than this is dispatched again by the reaper |
| `scheduledRun.maxJobsPerRun` | 20 | jobs one scheduled run starts |

The check steps are no setting: `AgentBackgroundJobCheckMessage::CHECK_DELAYS_SECONDS` (2, 5, 10, 30 s), one delay
queue each on the host's broker. The model input option `offersBackgroundWorkTools` (default true;
`AgentModelInputOptions`, `config/app/AI/agentModelInputOptions.php`, a purpose's `modelInputOptions:`) switches the
agent's tools for jobs off; a job a provider starts still runs and reports its end.

## Observing a job

For a provider observed by reading, `startJob()` dispatches the first `AgentBackgroundJobCheckMessage` with a 2 s delay
on the transport `ai_background_jobs` (only when a run token is held: the synchronous drive waits itself).
`AgentBackgroundJobCheckHandler` lifts the rights, loads the job past the registry cache and calls
`AgentBackgroundJobsService::checkJob()`:

1. Before `nextCheckAt`, or the job is no longer `RUNNING`: nothing (an unrouted message runs at once in the
   dispatching process and finds itself early; the reaper redispatches it).
2. The chain is claimed by one conditional UPDATE on `nextCheckAt = expectedNextCheckAt` (`checkCount + 1`); a second
   chain loses and ends.
3. As the job's account: no provider → `LOST`; past `deadlineAt` → the provider is read once more (an end it reads
   counts before the deadline), else `TIMED_OUT` and `cancel()`; otherwise `readState()`.
4. Still running: `liveStatus`, `liveNote` and the next `nextCheckAt` are stored conditionally and the next message is
   dispatched. The step is `AgentBackgroundJobsService::chooseNextCheckDelaySeconds()`: 2, 5, 10, then 30 s for good;
   a reading with `nextCheckNotBefore` takes the largest step not beyond it; `WAITING_FOR_HOST` checks again in 2 s.
5. Ended: `endJob()`.

The handler never throws (`max_retries: 0`): a failed check is logged and rescheduled in the 30 s step
(`rescheduleCheckAfterFailure()`); a check that cannot be rescheduled is redispatched by the reaper once overdue.

A provider that reports itself (`isObservedByReading()` false; `tool.call`, a download whose worker knows its end)
gets no check message: it calls `AgentBackgroundJobsService::endJob($job, $endState, $outcome)` from its worker. Its
deadline is enforced by the reaper's deadline pass.

## The end and the one report

`AgentBackgroundJobsService::endJob()` is the one way to the end:

1. `claimEndOfJob()`: `state = <end>`, `endedAt`, `nextCheckAt = NULL` where `state = 'RUNNING'`; false when a stop or
   another chain was first, then nothing more happens.
2. `collectAndStoreOutcomeOfEndedJob()`: the given outcome or the provider's `collectOutcome()`; a provider that
   throws gives "The result could not be collected: …". Stored once (a second collector never replaces a stored outcome).
3. `AgentBackgroundJobNotificationsService::notifyRootOfJobEnd()`.

The notification: the root is read fresh; a deleted or missing root is stamped `CONVERSATION_DELETED` and gets no row.
Otherwise, in ONE claim-fenced write of the root, `reportedAt` is stamped where it is null and the signal row is
appended (never merged into another waiting row: two ends are two notifications); the deleted mark is read again
inside the fence. A waking end then stamps the inbound activity, publishes RUNNING and dispatches one resume when no
process holds the root's claim (a running turn takes the row at its next model call); an end without waking only
publishes the current status.

The text is `AgentBackgroundJobEndNotification::buildFor()`, facts only:

```
Background job «npm run build» SUCCEEDED (ran 4 min 12 s). Started by sub-agent #3 «Build».
Result:
exit 0 · 252 s
<start and end of the output>
Still running: background job «import» (95 s), sub-agent #2 «Research».
```

Head line by state: `SUCCEEDED (ran …)`, `FAILED (ran …)`, `TIMED OUT after its limit of … s and was stopped`,
`was LOST (<note>): its result is not available; what it changed before may persist`, `was stopped by the owner
after …`, `was cancelled after …`; a wake-up that rang reads `Wake-up (set 10 min ago): <note>`. A job is named by its label
(`AgentBackgroundJob::buildNameWithoutNumber()`), never by its number: the model passes the notice on to the owner,
who knows a download as `dl-38`, not as job 18. The "Still
running:" line is `DelegationRunEndNotification::buildStillRunningLine()`, shared with sub-agent run ends (at most
eight names). A result longer than 8000 characters is cut with `… (cut — the whole result: <location>)`.

**Screening.** The outcome reaches the model in a notification instead of a tool result, so passages the provider
marked as third-party text (`ToolResultUntrustedSegments::wrap()`, e.g. a command's output) go through the injection
screening of tool results (site `toolResultInjection` of the root,
`AgentDecisionModelSettings::SITE_TOOL_RESULT_INJECTION`) before the fenced write. In mode `on` a flagged outcome is
replaced in the notification by `ToolCall::RESULT_REMOVED_FOR_SECURITY` (the stored outcome stays for the admin);
`shadow` records the verdict; an outcome without marks is not screened, a provider marks what it did not write itself.
An opening mark without its closing mark is screened to the end of the text.

**Lost reports** are delivered at the turn head of a root (`deliverLostNotificationsOfRoot()`: ended jobs with an
outcome at once, without one after `outcomeCollectGraceSeconds`) and by the reaper (`notifyUnreportedJobEnds()`).

**Synchronous drive** (console without `--async`, evaluation): the loop waits at the end of each step of the root for
its unreported jobs (`appendNotificationsOfJobsEndedInSynchronousStep()`, readings in the check steps until the end or
the deadline), stamps them `SYNCHRONOUS_STEP` and writes the notification as a row of the running turn; the next model
call of the same turn reads it. So an evaluation case can test `wake_me` or an explicit start deterministically.

## Stop paths

| Who | Entry | What is written | The work | Row |
|---|---|---|---|---|
| Owner, one job | `POST /{aiConversationId}/backgroundJobs/{agentBackgroundJobId}/stop` (`AgentConversationBackgroundJobsTrait`) → `stopJobByOwner()` | one statement on a RUNNING, unreported job: `CANCELLED`, `endedAt`, `delivery = WITHOUT_RESUME`, `reportKind = OWNER_STOP` | `cancel()` | the notification "stopped by the owner", it does not wake |
| Owner, the turn | the turn stop of the chat | `stampJobsOfStoppedConversationEndedAndReported()` with `TURN_STOP` in the stop's transaction: every unreported job of the root is stamped reported, RUNNING ones `CANCELLED` | `cancelWorkOfJobsAfterCommit()` after the commit | none |
| Agent | `stop_background_job` → `stopJobByAgent()` | conditional on RUNNING and unreported: `CANCELLED`, `reportedAt`, `AGENT_STOP` | `cancel()` only when this statement made the transition | none; a job that had ended is left alone ("has already ended …; nothing was stopped. Its notification with the result follows.") |
| Run cancel | the cancel of a run; the state sweep that closes a schedule for an ended scope (`AIConversationOwnerReportDeliveryService::stopBackgroundJobsOfRunsOfSchedule()`) | `RUN_CANCEL` as above | after the commit | none |
| Delete | `AIConversationsService::deleteByOwner()` | delete mark and `CONVERSATION_DELETED` stamp in one transaction under the root's row lock | after the commit | none; a later end writes nothing |
| Deadline | the check or the reaper | `TIMED_OUT` | `cancel()` | the notification |

A stamped job is never reported a second time: an end that loses the compare on `reportedAt` writes nothing. A stop of
the turn also stops a job that ended a moment ago and still collects its outcome. The owner's stop of the last waking
job of a resting scheduled run books that run as stopped by the owner (`AIConversationSchedulesService::recordRunStoppedByOwnerOfConversation()`), since no turn follows.

A stop or a deadline whose process died before the provider's `cancel()` ran: the report pass asks `cancel()` again for
an unreported `CANCELLED` or `TIMED_OUT` job (providers are idempotent). The turn stop, the agent's stop and the run
cancel stamp `reportedAt` at once, so that second ask covers only the owner's stop and the deadline.

## The reaper

The existing command `app:agent:reap` runs the background pass after the re-send of lost sub-agent run ends and
before the step confirmations; each part catches its own failure and handles at most
`AgentBackgroundJobsService::REAPER_PASS_ROW_LIMIT` (200) rows:

1. `AgentBackgroundJobsService::redispatchOverdueChecks()`: a RUNNING job whose `nextCheckAt` is older than
   `overdueCheckGraceSeconds` gets `nextCheckAt = now` (conditional) and a check without delay.
2. `AgentToolCallBackgroundJobsService::detachOutcomesLeftLying()`: the rescue of `tool.call` outcomes a dead turn or
   a dead worker left (see "Tool calls as jobs") — before the deadline pass, which then finds those jobs ended.
3. `AgentBackgroundJobsService::endJobsPastDeadline()`: RUNNING jobs of providers that report themselves
   (`nextCheckAt IS NULL`) past `deadlineAt`; the provider is read first, else `TIMED_OUT` and `cancel()`; no provider
   → `LOST`.
4. `AgentBackgroundJobNotificationsService::notifyUnreportedJobEnds()`: jobs ended more than
   `outcomeCollectGraceSeconds` ago and still unreported get their outcome and their notification.

Without the cron line of `app:agent:reap` a lost check is never redispatched, a self-reporting job never times out and
a lost report is written only when the root runs its next turn.

A job of a private conversation whose content is locked is never failed: its check moves to later, a `tool.call` job
is dispatched again after `AgentToolCallBackgroundJobHandler::LOCKED_CONTENT_RETRY_DELAY_SECONDS` (a failed dispatch
is left to the reaper), nothing is counted or written. Its label, live note and outcome are stored encoded, so are
the gated arguments of its tool call's gate pass; the arguments hash of the duplicate-call check is keyed
(`AgentToolCallBackgroundJobsService::buildArgumentsHash()`). A locked conversation still releases the gate pass of a
crashed or finished call: the package, mandate binding and reservations are read from the stored document, its texts
are left empty (`ddd-module-agents-context-specialist` › private-conversations).

## The agent's tools

All are meta tools (the loop answers them); the contract of meta tools belongs to the tools skill.

| Tool | Offered | Behaviour |
|---|---|---|
| `wake_me` (`WakeMeTool`, arguments `WakeMeArguments`) | every root conversation from the first call, a scheduled run included, after `wait_for_sub_agents`; never to a sub-agent; only with `offersBackgroundWorkTools` | `{inSeconds, note}`: a `timer` job (reference `wake:<toolCallId>`, label = the note) due in `inSeconds` (`WakeMeArguments::IN_SECONDS_MIN` 10 … `maxRunSeconds`), deadline 300 s after it. Refusals ("Not set: …", nothing started): the range, an empty note (at most `NOTE_MAX_LENGTH` 200), **once** beside a waking job started since the owner last wrote (`WakeMeTool::REFUSAL_BESIDE_A_RUNNING_JOB_START`; its end wakes the agent by itself; called again with the same note it is set, `AgentToolCallDispatchService::hasRefusedTheSameWakeUpBesideARunningJob()`), **once** beside sub-agents of the conversation that still run and wake it (`WakeMeTool::findRefusalBesideRunningSubAgents()`, `REFUSAL_BESIDE_RUNNING_SUB_AGENTS_START`, the names from `AgentToolCallDispatchService::findNamesOfRunningSubAgentsThatWake()`: "After delegate, end the step"), three open wake-ups, ten since the owner last wrote (then a step without tools: the agent tells the owner). Answer: "Wake-up #14 set: you are woken in 600 s with your note. …" Relative only: a point in time or a recurring check is a scheduled task |
| `stop_background_job` (`StopBackgroundJobTool`) | a follow-up of the group `AgentMetaToolFollowUps::GROUP_BACKGROUND_WORK`: from the root's first job on (`AIConversation::hasBackgroundJobHistory()`), it stays | `{job}` (a number, `#12` allowed). No notification follows: "Background job #12 «…» stopped after 95 s. What it changed before stays." A sub-agent is refused |
| `check_delegations` | the same group, also without any `delegate` row | lists the newest 20 jobs of the root after the sub-agents (`DelegationStatusReport`): state, run time, limit and the provider's `describeLive()` line; closing line "Each sub-agent's and each background job's end arrives as a notification by itself — no need to poll." |
| `wait_for_sub_agents` | on a root turn opened by ends of background work alone while waking work still runs | ends the turn without text and names what it waits for: "Waiting for sub-agent #2 and background jobs #12, #14 — each one's end arrives as a notification." |

**The state note.** While a root has unreported jobs, the model input carries the volatile tail entry
`AgentModelInputTailEntry::KIND_BACKGROUND_WORK` right before the clock (`[SIGNAL:background-work] Running in the
background: #12 «npm run build» (95 s), #14 «…» (rings in 240 s). Their results are NOT available yet; each end
arrives as a notification. Never report one as finished before its notification.`), built by
`AgentBackgroundJobsService::buildRunningJobsNote()` into `AgentModelInput::$runningBackgroundJobsNote`. It is never
part of the cached prefix and no row of the conversation; a conversation without job history reads nothing for it.

## "Does work still run that wakes me" (`AgentWakingWorkService`)

One question replaces every place that used to ask only for sub-agents:
`AgentWakingWorkService::hasUnfinishedWorkThatWakes()` — a sub-agent run that resumes this conversation is unfinished
OR (a root only) a job with `delivery = RESUME` is unreported. `findWakingWork()` answers the same as
`AgentWakingWork` (`hasUnfinishedSubAgentRun`, `unreportedBackgroundJobs`, `hasAny()`) for "Still running", the wait
answer and the state note; `hasUnfinishedWorkThatWakesWithoutThrowing()` for release paths;
`buildHasUnfinishedWorkThatWakesSql()` as a raw SQL condition over a conversation-id column for passes over many rows.

What it changes in the loop (details in the loop skill):

| Place | With waking work |
|---|---|
| Release after an answered turn | `AgentRunRelease::afterAnsweredWhileBackgroundWorkRuns()`: the turn settles like `afterAnswered()` (follow-ups, IDLE) but the realtime status stays RUNNING; `afterNoWork()` holds RUNNING the same way |
| The turn stop, the run cancel | allowed on an IDLE conversation while work wakes it (`AIConversationRunClaimsService::isTurnStillUnderwayWhileIdle()`) |
| The strand an end opens | an end starts no turn of its own (the signal is not a turn initiator); the strand counts its steps against the step budget from the newest turn end (`AIConversationTurnMessages::countModelCallStepsAgainstTheBudget()`), so an end after a spent turn still gets steps |
| Offer of `wait_for_sub_agents` | `AgentRun::$hasUnfinishedWorkThatWakes`, read at the first step and again after a step that started a job or a sub-agent (`AIConversation::hasStartedBackgroundJobInThisStep()`) |
| Purpose close, idle finalize | held while work wakes the conversation |
| Scheduled run | report, booking of the firing and the next occurrence wait (below) |

The question is asked by the loop, not by hosts; a host that adds its own end source answers
`getBackgroundWorkEndRole()` on its signal-source enum (widgets skill, signal sources).

## Tool calls as jobs (`tool.call`)

A tool method whose honest duration is minutes declares `#[MCPToolRunsAsBackgroundJob(reason, limitSeconds: N)]`
beside its `#[MCPToolExecutionTimeout]`. The package declares it on `readDocument` and `readDocuments` (300 s in the
turn, `limitSeconds: 900` as a job) and on `extractInformationFromWebPagesWithFastLLM` (180 s both ways).

**In the turn.** `AgentToolCallDispatchService` asks `AgentToolCallBackgroundJobsService::executeToolCallAsBackgroundJobIfAdmitted()`
before the normal execution. It returns null (the call runs in the turn as before) unless: the tool declares the
attribute, the conversation is stored and no evaluation run, no recorded-run comparison runs, and the admission admits
`tool.call` as a detach (a stored root on the worker path; a scheduled run up to its cap). Then:

1. The same tool with the same arguments already has an unreported job: "Already running as background job #N — its
   end arrives as a notification." (`DUPLICATE_CALL_ANSWER`), no second job.
2. The gates run in the turn (`AgentToolCallExecutionService::passGatesOfToolCall()` over the executor seam
   `MCPToolExecutorService::passGatesOfToolCall()`): a refusal stands in the call's row as always. The pass
   (`MCPToolGatePass`, inside an `MCPToolGateOutcome`) carries the resolved package, the gated arguments and the
   mandate binding. A pass holding the owner's consent after an untrusted read keeps the body in the turn.
3. `startJob()` (kind `tool.call`, reference = the call row's id, label = the tool name, deadline = limit + 60 s), the
   row `AgentBackgroundToolCall` (`deliveryMode = ATTACHED`) in the table `AgentBackgroundToolCalls`, then
   `AgentToolCallBackgroundJobMessage` on the transport `ai_tool_call_jobs`.
4. The turn polls the row every 250 ms for the rest of the step's window (`readWindowState()` →
   `AgentBackgroundToolCallWindowState`: `hasEnded()`, `isCancelled()`). Outcome inside it: the whole outcome goes
   into the call's own row (`ToolCall::adoptOutcomeOf()`), the job is ended and reported `TOOL_RESULT` in one
   statement, no notification. A stop inside it: "Stopped before it finished (background job #N). …".
5. Window over: one conditional UPDATE detaches (`DETACHED`); the row is answered COMPLETED with
   `buildDetachedAnswerText()` plus "Its full result follows the notification as a tool result of this same tool."
   (`ToolCall::$isDetachedToBackgroundJob`, `ToolCall::$backgroundJobId`).

A start refused after the gates, or a message that cannot be dispatched while no worker has claimed the call, runs
the body in the turn with the same pass under the turn's alarm. A tool with the attribute is never forked into a
child process for parallel calls. The executor seam: `MCPToolExecutorService::dispatchTool()` is the gates
(`passGatesOfResolvedTool()`) plus the body (`runToolBodyWithGatePass()`); the worker calls `executeWithGatePass()`, an
inline call runs both halves as before.

**In the worker.** `AgentToolCallBackgroundJobHandler` → `runJobInWorker()`: claims the execution once
(`executionStartedAt` where it and `cancelledAt` are null and the job still runs), moves the deadline to the claim
(waiting for a free worker does not eat the limit), loads the call's row and conversation
(`AgentBackgroundToolCallContext`), runs the body with the pass and the call's anchors
(`sourceUserMessageId`, `loadedCapabilitiesMessageId`) under the job's limit (SIGALRM), **without a run token and
without a child conversation**, as the conversation's account with its rights and provenance. The outcome is stored
once; a detached call then ends its job (`endJob()`, the notification). The body runs inside
`AgentBackgroundToolCallWriteGuard`: any writer of the conversation (rows, task plan, working state, context slices)
throws `AgentBackgroundToolCallWritesConversationException`. The worker never writes a message row.

**After the notification.** The turn that read the notification (at a step head, never while a signal still waits
for the hand-over) calls `appendResultRowsOfReadJobEnds()`: for every detached call of the root with an outcome, no
result row yet and a job reported by notification, one platform-written tool-call row of the same tool and arguments
with `toolCallId` `bgjob-<job>` (`AgentToolCallBackgroundJobsService::RESULT_ROW_TOOL_CALL_ID_PREFIX`,
`ToolCall::$isBackgroundJobResult`), stamped once (`resultAppendedAt`), its status the outcome's. Only there the normal
rules apply exactly once: structured fields, loop-control fields, plan follow-ups, record changes, worked records, and
the injection screening of the untrusted result (billed to the conversation's `AIConversationBilling`). Pages of
eight rows (`AgentToolCallBackgroundJobsService::RESULT_ROWS_PER_STEP_LIMIT`, `findToolCallsWithResultOwedAfterNotification()` → an `AgentBackgroundToolCalls` set) until none is owed. The repeat guards count the
detached row and its result row as one call; a failed job may be repeated.

**A call that hands its rest over.** A tool that must decide in the turn (the owner's consent) and only then finds its
work long hands the rest to a `tool.call` job itself: `AgentToolCallBackgroundJobsService::continueCallAsBackgroundJob()`
(tools skill, time-limits-and-parallel-calls, "A running call hands its rest to a job"; `copyFiles` above
`AI.drives.copyFiles.backgroundAboveItems` files). The row is detached from its start, the worker's limit is the one
the turn gave (`MCPToolGatePass::$continuationLimitSeconds`).

**Progress of a job.** A job whose work reports itself may record where it stands as its live note:
`AgentBackgroundJobsService::recordProgressOfRunningJob()` (where the job still runs: `liveStatus` RUNNING, `liveNote`
cut to `LIVE_NOTE_MAX_LENGTH`, then the realtime tick of the root); a `tool.call` body does it through
`AgentToolCallBackgroundJobsService::recordProgressOfRunningBody()`. The `tool.call` provider's `describeLive()` appends
the note (`check_delegations`), and the chat's job line shows a running job's note below its label
(`RunningBackgroundJobLines`, its test id running-background-job-progress).

**What must not run as a job.** `MCPToolRunsAsBackgroundJob::findDeclarationViolations()` (contract test
`MCPToolRunsAsBackgroundJobDeclarationsTest`, run it over the application's own packages) refuses: an effect other than
READ, WRITE or DELETE, a meta tool, `MCPToolRequiresOwnerConfirmation` (its consent step decides in the body, which runs
without the turn), `MCPToolImageBudget` (images need a shared picture store). The author checks the rest: no row or
state of the conversation is written, no process-static state of the turn is read, a WRITE touches only the tool's own
records and a stop need not take it back (a running call runs to its end or limit after a stop; its outcome is dropped).

**A dead worker and redelivery.**

| Event | What happens |
|---|---|
| A redelivered message while the call runs, or after its worker died | the claim fails; no substitute outcome is written (a redelivery proves no dead worker). A stored outcome of a detached call whose worker died before the end ends the job now |
| A PHP fatal inside the body (memory, time limit, engine error) | a shutdown function (`storeOutcomeOfCrashedBody()`) raises the memory limit, first closes the call's write guard the dead body left open (`AgentBackgroundToolCallWriteGuard::close()`; otherwise the notification, a write of the conversation, is refused), then stores "The worker that ran the call crashed (…). What it changed before may persist; check before you retry." and ends the job at once (`FAILED`) |
| A hard kill of the process | no shutdown function runs: the job ends at its deadline (`TIMED_OUT`), audited "outcome unknown" (`MCPToolExecutorService::recordAuditOfBackgroundCallWithUnknownOutcome()`) |
| A stop before any worker claimed the call | the cancel that makes the transition hands the gate pass back once (`releaseGatePassOfCallThatDidNotRun()`, audit `BACKGROUND_CALL_NEVER_RAN_TEXT`); no worker runs it later |
| The turn died inside the window | the reaper answers the call row as a detach would (`TURN_DIED_IN_WINDOW_ANSWER`), detaches an outcome no turn took and ends its job; an outcome the turn adopted but never persisted is written into the call row |

`ai_tool_call_jobs` needs `max_retries: 1`, never 0: Symfony rejects an AMQP redelivery before any handler, and the
one retry is what brings it to the handler (which never throws, so a failed call never runs again). With 0 the
redelivery is dropped and a stored outcome of a dead worker waits for the reaper.

**Audit.** A tool of the admin audience writes exactly one audit row per call, in the half that ends it: the refusal
of the gates in the turn, the body in the worker, a pass handed back because the body never ran, or "outcome unknown"
at the deadline. The duration of a split call measures only the half that ends.

## Scheduled runs

A run may start jobs and set wake-ups like an owner's conversation and waits for them: the next occurrence is skipped
while it works (`PREVIOUS_RUN_IN_PROGRESS`), the completed firing is booked only by the turn after the last end, the
purpose close holds, `send_owner_report` is refused ("Not sent: background job #12 still runs. …") and the late-delivery
pass leaves the run. Cap: `scheduledRun.maxJobsPerRun` (`AgentBackgroundJobsService::getScheduledRunMaxJobsPerRun()`). The rules and the wording: schedules reference, "Background
work in a run", and owner-reports reference.

## What a host provides

| Duty | Without it |
|---|---|
| Tables `AgentBackgroundJobs` and `AgentBackgroundToolCalls` (schema diff of the release) before the code runs | the activity read and the trace read the job table without a guard; the installation check reports the missing tables |
| Transport `ai_background_jobs` (`AgentMessengerTransports::BACKGROUND_JOBS`), `retry_strategy: { max_retries: 0 }`, on AMQP one delay queue per check step (the broker user declares them), routing of `AgentBackgroundJobCheckMessage`, a consumer with `min: 1` | an unrouted check runs at once in the turn's process, finds itself early and does nothing; jobs end only by the reaper |
| Transport `ai_tool_call_jobs` (`TOOL_CALL_JOBS`), `retry_strategy: { max_retries: 1, delay: 1000 }`, routing of `AgentToolCallBackgroundJobMessage`, a consumer with `min: 1` and `busySilentSeconds` plus stop grace above the longest tool limit | unrouted, the call runs in the turn's process and the turn waits for the whole call |
| The cron line of `app:agent:reap` (most hosts run it already) | see "The reaper" |
| `AgentConversationBackgroundJobsTrait` in the chat controller | the owner's lines show no Stop (the web client's `stopBackgroundJob` has no route) |
| A host with its own web client binding maps `runningBackgroundJobs` of the activity answer and may add `stopBackgroundJob` | no job lines in the chat |
| RabbitMQ `consumer_timeout` (default 30 min) above the longest `tool.call` limit (`maxRunSeconds` caps it) | an unacknowledged long call closes the channel |

Templates: the Messenger template of the entry skill (ddd-module-agents-specialist, folder templates),
`examples/workers.yaml`, the transports reference of the entry skill.

## Trace lines

With `DEV_AI_AGENT_TRACE_ENABLED` on (observability skill, debugging-a-turn), the services write one line per step of a job:

| Line | When |
|---|---|
| `backgroundJob.started` | the row was written (kind, delivery, deadline) |
| `backgroundJob.checked` | a check read the provider and planned the next one (live status, next check) |
| `backgroundJob.ended` | the end was claimed (state) |
| `backgroundJob.reported` | `reportedAt` was stamped without a notification (`TOOL_RESULT`, a stop, `SYNCHRONOUS_STEP`) |
| `backgroundJob.notified` | the one notification row was written |
| `backgroundJob.cancelled` | a stop ended the job (with its `reportKind`) |
| `backgroundJob.outcomeScreened` | the injection screening of an outcome ran (whether it removed the text) |
| `backgroundJob.failure` | a step failed and was logged; the reaper takes the job over |
| `backgroundJob.wakingWorkReadFailed` | `AgentWakingWorkService::hasUnfinishedWorkThatWakesWithoutThrowing()` could not read (a release path); it logs a warning and answers false |
| `backgroundToolCall.detached` | a `tool.call` passed its window and detached into its job |
| `backgroundToolCall.adoptedInWindow` | the outcome of a `tool.call` came inside the window and went into the call's own row |
| `backgroundToolCall.startRefused` | the admission or the start refused; the call runs in the turn |
| `backgroundToolCall.outcomeStored` | the worker stored the outcome of the call |
| `backgroundToolCall.resultAppended` | the result row `bgjob-<job>` was written |
| `backgroundToolCall.failure` | a step of a background tool call failed and was logged |
| `schedule.backgroundJobsOfRunsStopped` | stopping a schedule's runs cancelled their jobs |
| `schedule.runTerminalDeferred.backgroundWorkRuns` | a scheduled run answered while waking work runs; its booking waits for the turn after the last end |

## Traps and symptoms

| Symptom | Where to look |
|---|---|
| **A job stays RUNNING** | `checkCount`, `lastCheckedAt`, `nextCheckAt` in the inspect tab "Background jobs". `nextCheckAt` in the past: no consumer on `ai_background_jobs`, or the message is not routed (it ran at once and found itself early) — the reaper redispatches it, so check the cron line of `app:agent:reap`. `nextCheckAt` null on a reading provider: the start held no run token (synchronous drive). A `tool.call`: `executionStartedAt` null = no worker took it ("waiting for a worker"); set = the body still runs, the deadline ends it |
| **The notification never arrives** | `reportedAt` set with `TURN_STOP`, `AGENT_STOP`, `RUN_CANCEL` or `CONVERSATION_DELETED`: no row by design. `endedAt` set, `reportedAt` null: the report failed — the reaper or the next turn head writes it after `outcomeCollectGraceSeconds`. `delivery = WITHOUT_RESUME`: the row waits for the next turn |
| **A tool does not run as a job** | the attribute is missing on the method; the call ran in a console, an evaluation or a sub-agent; the admission refused it (trace event `backgroundToolCall.startRefused`); the gates reserved the owner's consent; the same call is already running (the duplicate answer) |
| **The call detached although it ended fast** | no warm consumer on `ai_tool_call_jobs`: a process started from zero eats the 30 s window |
| **The agent says a job is finished before its notification** | the host's override of a package skill or directive still teaches the old polling; sync the override |
| **The agent polls with `wake_me`** | the first `wake_me` beside a running job or running sub-agents is refused once; repeated wake-ups end at the cap of ten since the owner wrote; a `delegate` call that starts work stops the wake-ups set since the owner's newest message (`AgentToolCallDispatchService::stopWakeUpsSupersededByStartedSubAgents()`, async drive only) — they would fire after the wave and open turns nobody needs |
| **A long `tool.call` fails at minute 30** | RabbitMQ `consumer_timeout` |
| **A job of a removed module** | ends `LOST` with "no installed module knows background jobs of the kind …" |
