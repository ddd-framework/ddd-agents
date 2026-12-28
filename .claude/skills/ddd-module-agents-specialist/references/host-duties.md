# Host duties: what the package does not ship, and what the host owes

**Reader:** host developer

Contents: what a host does not build · the table · the shared shape of a host command · 1 fire due schedules · 2 sweep schedule state · 3 deliver
owed reports and resume owed turns · 4 reap runs whose worker died · 5 mark and reduce finalized conversations ·
6 workers · 7 base system prompt cache · 8 purge the event tables · 9 stop a running turn, cancel a live run ·
10 mount the trace, inspect and drive traits · 11 approved orders and the owner's click on a step · the optional
duties · the cron list.

## What a host does not build

Before a host writes a tool, it asks: does the tool read a table or call a service of a `mgamadeus` package? Then the
tool belongs to that package, and the host asks for it there. Core ships no agent part: tools for Core's features
(issues, workers, crons, health) ship with this package (`System.*`), the drive's with ddd-clouddrive, the browser's and
the sandbox's with their packages.

| Belongs to a package | Belongs to the host |
|---|---|
| tools and skills for a feature of the framework: issues, workers, crons, health, texts, drive, browser, sandbox, the user's UI | its domain topics |
| the mechanism of a capability: channel, protocol, state note, defaults | adapters and ports: the screen catalog (`AgentUIScreenCatalogService`), how a record is described, navigation targets, health sections (`SystemHealthSectionProvider`) |
| generic recipes | its know-how as preloaded content and sentences in a same-path skill override |
| right constants | the mapping to roles (`AI.accountRights`), feature switches |

Names of the host's own skills, package ids and rights: the framework's rulebook `ddd-module-orchestrator` › references/package-cuts-and-names.md (mgamadeus/ddd).

## The table

The package ships services and the console commands listed in the entry skill ([../SKILL.md](../SKILL.md), section
"Console commands the package ships"). A shipped command that must run on a schedule runs only when the host
registers its cron line. Every row that names no package command is a duty of the host.

| Need | State in the package | Class | Start from |
|---|---|---|---|
| Declare on the host's tools what the loop reads from a tool | five method attributes exist (`MCPToolReceivesCurrentConversationId`, `MCPToolWritesAgentMemoryOnly`, `MCPToolResultIsNeverStubbedByTheBudget`, `MCPToolShowsNoActivityLine`, `MCPToolSendsMessageToOwner`); no host tool carries one by default | mandatory for a host with a tool that reads its own conversation, memory tools, research reads or tools that message the owner | tools skill `ddd-module-agents-tools-specialist`, references/tool-attributes.md |
| Fire due schedules | a package command (`AgentFireDueSchedulesCommand`, `app:agent:fire-due-schedules`); the host adds its cron line | mandatory for unattended runs | section 1 + cron line |
| Sweep schedule state | a package command (`AgentCloseSchedulesForInactiveAgentSpacesCommand`, `app:agent:close-schedules-for-inactive-agent-spaces`); the host adds its cron line | mandatory for unattended runs | section 2 + cron line |
| Deliver owed reports and resume owed turns | a package command (`AgentDeliverOwedReportsAndResumeOwedTurnsCommand`, `app:agent:deliver-owed-reports-and-resume-owed-turns`); the host adds its cron line | mandatory | section 3 + cron line |
| Reap runs whose worker died, time out sub-agent groups past their deadline, wake parents of settled groups, settle purposed conversations closed without an owner turn, re-send lost run-end notifications of parents that run no further turn (report delivery of a crashed run depends on it), and the background pass: overdue job checks, `tool.call` outcomes left lying, jobs past their deadline, lost job reports | a package command (`AgentReapStuckConversationsCommand`, `app:agent:reap`); the host adds its cron line | mandatory | section 4 + cron line |
| Mark and reduce finalized conversations | two package commands (`AgentMarkFinalizedConversationsCommand`, `app:agent:mark-finalized-conversations`; `AgentCompactFinalizedConversationsCommand`, `app:agent:compact-finalized-conversations`); the host adds their cron lines | mandatory | section 5 + cron lines |
| Workers: nine transports, thirteen message classes, retry policies, a stop grace that lets a turn finish, resetters for the host's process state | constants and handlers exist, the host configures | mandatory | transport block template |
| Background jobs (the agent works on past its turn: `wake_me`, a detached sandbox command, a module's provider) | the tables `AgentBackgroundJobs` and `AgentBackgroundToolCalls`, the transport `ai_background_jobs` (`AgentBackgroundJobCheckMessage`, four delay queues 2/5/10/30 s, `max_retries: 0`), the reaper's pass and the owner's stop route (`AgentConversationBackgroundJobsTrait`) exist; the host creates the tables, adds the transport, its routing line and a consumer, mounts the trait on its chat controller, and registers a provider per kind of its own work (`AgentBackgroundJobProviderInterface`). At adoption (0.16.0) also: `mgamadeus/ddd` ^3.52.0; a web host with its own client binding maps `runningBackgroundJobs` of the activity read (without it: no job lines) and may add `stopBackgroundJob`; the host's text export imports the new keys of `web/src/i18n-keys.json`; a host override of the skill `Agent.Tasks` or the purpose `Schedule.Run` copies the new wording (a stale override teaches the model to poll a job instead of waiting for its notification); RabbitMQ's `consumer_timeout` lies above the longest tool limit | mandatory: the activity read and the trace read the job table; without the transport a check runs in the dispatching process and its delay is lost | `ddd-module-agents-autonomy-specialist` (background-jobs reference), [transports-and-workers.md](transports-and-workers.md) |
| Background tool calls (`MCPToolRunsAsBackgroundJob`, kind `tool.call`) | the transport `ai_tool_call_jobs`, the message `AgentToolCallBackgroundJobMessage`, the table `AgentBackgroundToolCalls` and the reaper's pass (outcomes left lying) exist; the host adds the transport (`retry_strategy: { max_retries: 1, delay: 1000 }`: the one retry carries the redelivery after a dead worker past Symfony's rejection of AMQP redeliveries) and its routing line, a consumer with `min: 1` and `busySilentSeconds` above the longest tool limit, and the table (DDL of the release) | mandatory once a bound tool declares the attribute (the package's `readDocument`, `readDocuments`, `extractInformationFromWebPagesWithFastLLM`); without the routing the message runs in the turn's process and the turn waits for the whole call | [transports-and-workers.md](transports-and-workers.md), tools skill references/time-limits-and-parallel-calls.md |
| The usage envelope middleware for consumed messages | no package ships one | mandatory for a host that gates budgets or attributes usage | middleware template |
| The overhead-costs middleware | no package ships one; with ddd-ai's defaults there is nothing to book | needed only together with a host cost recorder | middleware template |
| The Redis cache group | the base system prompt cache reads and writes only the Redis group | mandatory for the cache to be shared: without it the group falls back to each process's APCu, so a bump or warm-up in the web process never reaches the turn workers and a worker reads a stale prompt for up to an hour | [installation.md](installation.md) |
| Base system prompt cache: renew its inputs versions where the host writes what the prompt renders; build the queued prompts after the response | cache, version bumps and warm queue exist; the package calls neither the bumps nor the warm-up | bumps mandatory once the host's space or account answers feed the prompt; warm-up optional (latency) | section 7 |
| Purge the file changes past their retention (setting `AI.fileChanges.retentionDays`, 180 days) with their stored diffs | the package command `AgentFileChangesPurgeCommand` (`app:agent:file-changes-purge`); the host adds its cron line | mandatory for a host that keeps conversations for months (the table grows with every changed or downloaded file; erasing a conversation removes its rows, nothing else does) | cron lines |
| Purge trace and turn events past their retention (180 days), then the unreferenced turn-event snapshots | two package commands (`AgentTraceEventsPurgeCommand`, `app:agent:trace-events-purge`; `AgentTurnEventsPurgeCommand`, `app:agent:turn-events-purge`); the host adds their cron lines | mandatory for a host that runs for months (the three tables grow without bound) | section 8 + cron lines |
| Stop a running turn (the stop button of a chat) or cancel a live run (close the conversation, an external agent's cancel) | `stopLiveTurn()` and `cancelLiveRun()` exist; the chat's trace trait has a stop route, the admin drive trait a stop and a cancel route; nothing calls them until the host mounts a trait or writes its own route | optional | sections 9 and 10 |
| Show what the agent did per turn (a chat's activity view, an admin screen for all conversations) | the trace and inspect services and three controller traits exist; every gate refuses by default | optional | section 10 |
| Inspect or diagnose one conversation | package commands: `app:agent:inspect` (header, summary, transcript, request snapshots) and one per part (`app:agent:diagnose`, `app:agent:validate-conversation`, `app:agent:cache-diff`) | needed to debug | `ddd-module-agents-observability-specialist` (the inspect template) |
| Run one tool call in a child process | a package command (`AgentExecuteToolCallCommand`, `app:agent:execute-tool-call`, hidden); on by default with the project's `bin/console` (calls run inline where it does not exist or `consoleScript` is null) | optional | `ddd-module-agents-tools-specialist` |
| Drive the item turns of a picture set in several processes | a package command (`AgentRunToolRunSetCommand`, `app:agent:run-tool-run-set`, hidden), started by the set run with the same console script; `AI.concurrency.maxConcurrentToolRunSetRunners` (4, 1 = in the worker only) | optional | `ddd-module-agents-tools-specialist` (image-generation.md) |
| Strip the debug payloads of old request snapshots (`removeDebugPayloadsFromRequestSnapshots()`); rewrite legacy loaded-capability rows (`compactLoadedCapabilities()`); repair and complete embeddings | package commands (`app:agent:request-snapshot-debug-payloads-strip`, `app:agent:loaded-capabilities-compact`, `app:agent:repair-zero-embeddings`, `app:agent:backfill-message-embeddings`); the host adds a cron line for each it wants on a schedule | optional maintenance (the message table keeps the debug payloads otherwise) | the optional duties; `ddd-module-agents-observability-specialist` (snapshots), `ddd-module-agents-context-specialist` (capability rows, embeddings) |
| Write the display summaries old conversations never got (`AIConversationsService::findConversationIdsForDisplaySummaryBackfill()` + `generateAndPersistSummary()`) | a package command (`app:agent:backfill-conversation-summaries`) | once after updating from a release before the reaper's missing-summary pass; afterwards on demand | the optional duties |
| Stamp the environment on old conversations (`backfillEnvironmentOnUnstampedConversations()`) | a package command (`app:agent:backfill-conversation-environment`) | needed once, when a host starts running several environments on one database | the optional duties |
| Store the purpose of every connection of before (`backfillPurposesFromOwnership()`, optional: such a row already reads the purpose of its ownership) | a package command (`app:agent:connections:backfill-purposes`) | once after the DDL of the permissions release, when the history should show where the purposes came from | the optional duties |
| Prefetch the situation of spaces whose schedule fires soon (`findAgentSpacesWithRunDueBetween()`) | selector exists, no caller | optional | `ddd-module-agents-autonomy-specialist` (the selector), `ddd-module-agents-context-specialist` (what the situational context is, `DDD\Domain\AI\Services\Conversations\Situations\AgentSituationalContextService`) |
| Regenerate the Doctrine models after every Composer install and update (a host with `Base.Database.tablePrefix` or `tableNames`) | the generation command exists, no package declares a Composer script | mandatory for a host with a table prefix or own table names | [installation.md](installation.md), [tables-and-persisted-names.md](tables-and-persisted-names.md) |
| A test that reads the widgets' contract fixtures | the fixtures and the schema exist, no test for the host; the package command `app:agent:export-composed-view-node-schema` writes and checks the schema file | needed for a host with a frontend (wire contract) | `ddd-module-agents-widgets-specialist` |
| A test that tool names are unique over every `MCPTool` method | no such test for the host | recommended (a duplicate name shadows a tool) | `ddd-module-agents-tools-specialist` |
| Realtime change signal and push (`AIConversationRealtimeSignalService::writeChangeSignal()` and its siblings) | the defaults do nothing | optional (without it the client polls) | `ddd-module-agents-widgets-specialist` |
| A shared cache for the realtime mailbox (Agent.UI requests, presence, answers), and optionally a push transport (same-path `AgentRealtimeChannelService` transport hooks) | the mailbox ships; the transport hooks do nothing | the shared cache is mandatory while Agent.UI is bound (check `realtimeChannel`); the transport optional | `ddd-module-agents-widgets-specialist`, `ddd-module-agents-tools-specialist` |
| External agents: a protocol controller, push delivery (`dispatchTaskPushNotification()` in the realtime subclass), its transport and worker | not shipped | optional | `ddd-module-agents-widgets-specialist` |
| Recall tools for the agent (over `SemanticSearchService`, `AIConversationMessagesService::loadMessageContext()`) | the package ships no recall tool | optional; the episodic segment points the model at them | `ddd-module-agents-context-specialist` |
| An embedding provider (same-path `AITextEmbeddingsService::generateEmbeddingForText()`) | the default has none | optional (search stays keyword-only, every embedding job logs `TextEmbeddingNotGeneratedException`) | `ddd-module-agents-context-specialist` |
| Cancel queued sub-agent runs a newer request made pointless (`AIConversationDelegationBatchesService::cancelQueuedSubAgentRunsOfDeadlines()`) | method exists, no caller | optional | `ddd-module-agents-autonomy-specialist` |
| An admin endpoint or panel for the control panel and the decision statistics | the read services exist, no route | optional (needed to watch the fleet) | `ddd-module-agents-observability-specialist`, `ddd-module-agents-decisions-and-guards-specialist` |
| Send a report by e-mail; write a quality scorecard | package defaults do nothing | optional, by same-path subclass | [override-points.md](override-points.md) |
| Recover a failed settled-turn listener | exceptions are swallowed | the host's own duty when it registers one | [override-points.md](override-points.md) |
| The two web research endpoints on the host's batch API (page to markdown, search) | `WebResearchRoutesTrait` with its services and settings `AI.webSearch.routes`; its access hook refuses every caller by default (403) | needed when the web research is on and no other server answers `AI.webSearch.endpoints`: the host mounts the trait on one batch controller, overrides `throwForbiddenUnlessWebResearchAccessAllowed()`, points the endpoints at the routes and sets the secret `AI_WEB_SEARCH_PERPLEXITY_API_KEY` for the search (without it 503) | `ddd-module-agents-tools-specialist` (references/web-research.md) |
| Agent skills for tasks and schedules, settings, budget, memory, web, messages | names declared, two skill files ship | the host writes its own | `ddd-module-agents-skills-and-purposes-specialist` |
| Tools that create, change or delete a schedule | `AgentTasksMCPPackage` (skill `Agent.Tasks`) ships them, with the approval of the order; a host's own schedule tools need the provenance guard | optional | `ddd-module-agents-autonomy-specialist` |
| Approved orders and the owner's click on a step: the DDL, the admin routes, the two widgets' components, the texts of the step lines, `MCPToolAllowedInManagedRun` on the host's internal writes | services, routes as traits, widgets and text keys ship; no React component for the two widgets | mandatory from 0.15.0 for a host with schedules (the DDL), the rest when the host shows them | section 11 |
| Worked records (which records a run's WRITE/DELETE calls changed): the additive DDL of the table `AIConversationWorkedSubjects`, then `MCPToolWorksOnSubject` on the host's writing tools (or `AIConversationOwnedSubjectInterface` on its rows), a test with `MCPToolWorksOnSubjectDeclarations::findViolations()`, optionally `AgentAccountRightsService::isAccountReaderOfWorkOnSubject()` for a team that reads every account's work on a record | the loop binds, the routes `workedSubjects` and the admin tab "Worked records" ship | optional; without the table nothing is bound and the reads answer empty (fail-open, no error; the installation check warns), without declarations only `addWorkedSubject()` calls bind | `ddd-module-agents-tools-specialist` › worked-records.md, `ddd-module-agents-observability-specialist` › turn-trace-and-inspect.md (section 10) |
| The agent knows where its tools keep files (`describeStorage`, skill `Agent.Storage`, package `agent.storage`) | `AgentStorageFactsService` collects every `AgentStorageFactsProvider` (tag `ai.agent_storage_facts_provider`); ddd-clouddrive, ddd-agent-sandbox and ddd-agent-browser ship providers; the package's `skillPackages.php` binds `AISkill::AGENT_STORAGE => [AgentStorageMCPPackage::class]` | optional; a host with its own `skillPackages.php` re-lists that line (its file replaces the package's), a host that keeps files of its own registers a provider read from its live settings; without any provider the package is unavailable and the skill is not offered | `ddd-module-agents-tools-specialist` › storage-facts.md |
| Evaluation runner, judge, suite | the run of one case, the judged run, the suite, the eval commands (`app:agent:eval-tools`, `app:agent:eval-suite` and their siblings), the safety guard, recorded runs, the run's whole cost with a cost limit of 20 USD | the host writes the fixtures; for the run cost: the DDL of `AgentEvalSuiteRuns` (`casesNotRun`, `totalCostInUSD`, `runCosts`), `AI.usageLog.enabled`, `AI.evalSuite.maxCostInUSD` raised where runs cost more, CI reads exit codes `3`/`4`; a replaced `Verdict.md` keeps `HOW TO READ THE TRACE` | `ddd-module-agents-observability-specialist` |
| Frontend | the npm package `@mgamadeus/ddd-agents` (chat, trace, voice, admin views; `web/README.md`) | optional | `ddd-module-agents-widgets-specialist` (wire contract) |

## The shared shape of a host command

Every template under `templates/` follows the same rules; keep them when adapting one. The package's commands of
sections 1, 5 and 8 follow them on the base `AgentConsoleCommand`, except where their sections say otherwise.

- **Rights off for the scan, account per row.** A cron has no authenticated account. The command lifts the entity
  rights (`DDDService::deactivateEntityRightsRestrictions()`) and restores them in a `finally`
  (`restoreEntityRightsRestrictionsStateSnapshot()`), together with the account it found.
- **Act as the row's account.** Before a delivery or a dispatch the command sets the conversation's own account
  (`AuthService::setAccount()`): a dispatched message captures the authenticated account, and the worker runs the job
  as that account. A row without a resolvable account is skipped; keeping the previous row's account would act for
  another tenant with the rights off.
- **Bounded where the package allows it, self-clearing.** The schedule, owed-work and finalize-dispatch selectors take
  a batch limit. The reaper's selectors and the finalize mark are unbounded, which is cheap only while few runs are
  stuck. Every pass clears its own candidates, so a pass that stops early loses nothing.
- **One row never stops the pass.** Each row runs in its own `try`; a failing row is logged and, where the package
  offers it, pushed back (`deferOwedReport()`, `deferOwedTurn()`).
- **One pass at a time.** The templates use Symfony's `LockableTrait` (the framework requires `symfony/lock`) where
  two overlapping passes would load the same candidates.
- **No model call in the command.** Work that calls a model is dispatched; the worker opens its envelope. None of the
  commands needs a usage envelope of its own.
- **Environment.** The recovery and reaper selectors read only the rows of the process's environment
  (`DDD\Domain\AI\Services\Conversations\Environments\AgentEnvironmentNamesService`), so several environments on one database each run their own recovery and reaper.
  The finalize mark, its selector and the two schedule scans read every environment's rows: run those commands in
  one environment only.

**Where the called classes live.** The templates carry their `use` lines; the services the contracts below call:

| Class |
|---|
| `DDD\Domain\AI\Services\Conversations\AIConversationAgentService` |
| `DDD\Domain\AI\Services\Conversations\AIConversationDelegationBatchesService` |
| `DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationNotificationsService` |
| `DDD\Domain\AI\Services\Conversations\AIConversationMessagesService` |
| `DDD\Domain\AI\Services\Conversations\Agent\AIConversationOwnerReportDeliveryService` |
| `DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose` |
| `DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService` |
| `DDD\Domain\AI\Services\Conversations\Realtime\AgentRealtimeChannelService` |
| `DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService` |
| `DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService` |
| `DDD\Domain\AI\Services\Conversations\TraceEvents\AIConversationTraceEventsService` |
| `DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService` |
| `DDD\Domain\AI\Services\Conversations\AIConversationsService` |
| `DDD\Domain\AI\Services\Texts\Embeddings\AITextEmbeddingsService` |

## 1. Fire due schedules

| | |
|---|---|
| Command | `app:agent:fire-due-schedules` (`AgentFireDueSchedulesCommand`); options `--batch` (default `DUE_SCHEDULES_BATCH_LIMIT`), `--dry-run` (lists the due schedules, claims nothing), `--ignore-budget` (never in the cron line: every run the pass spawns would carry the budget bypass) |
| When | every minute to every five minutes, from the host's cron line; a schedule fires at most one tick late |
| Calls | `AIConversationSchedulesService::findDueScheduleIds()`, per row `AIConversationSchedule::buildTransitionTo()` with `OPERATION_EXPIRE` (then `transitionStatus()` to `EXPIRED`), `claimFireOccurrence()`, `spawnRunConversationForClaimedSchedule()` |
| Account | none; the spawn runs the run as the schedule's own account |
| Envelope | none; the run is dispatched to the turn worker |
| Returns | ids (bounded by `DUE_SCHEDULES_BATCH_LIMIT`); the claim a bool (false: another runner or a pause won); the spawn an `AIConversationScheduleOccurrenceSpawn` with the run conversation or a skip reason (`OCCURRENCE_SKIP_REASON_PREVIOUS_RUN_IN_PROGRESS`, `OCCURRENCE_SKIP_REASON_BUDGET_POT_EXHAUSTED`, `OCCURRENCE_SKIP_REASON_AGENT_SPACE_NOT_ELIGIBLE`, `OCCURRENCE_SKIP_REASON_AGENT_SPACE_MISSING`, `OCCURRENCE_SKIP_REASON_NOTHING_TO_DO`) |
| Without it | no schedule ever runs: timed, recurring and instant background tasks wait forever |

Two runners never fire one occurrence twice. The command counts every skip by asking the schedules service which one
it was (`isSkipReasonOfMissingAgentSpace()`, `isSkipReasonOfIneligibleAgentSpace()`, `isSkipReasonOfExhaustedBudgetPot()`,
`isSkipReasonOfPreviousRunInProgress()`, `isSkipReasonOfNothingToDo()`), so a host service that declares its own skip words is counted right; a
reason the service does not name is counted as "other reason". The pass ends with one summary line, `Schedule
firing: N fired, N skipped (previous run in progress), N skipped (budget pot exhausted), N skipped (agent space/account
not eligible), N skipped (nothing to do), N skipped (other reason), N closed (no agent space), N expired, N claim-lost,
N failed.` The fire contract, the skip rules, the budget pot and
the run's report duty: `ddd-module-agents-autonomy-specialist`.

## 2. Sweep schedule state

| | |
|---|---|
| Command | `AgentCloseSchedulesForInactiveAgentSpacesCommand`, `app:agent:close-schedules-for-inactive-agent-spaces` (package); override point `describeScheduleScope()`; a host that ran its own sweep keeps the old name as an alias: `#[AsCommand(name: '<package name>\|<old name>')]` on its subclass |
| When | hourly: the sweep is cheap (at most `STATE_SWEEP_BATCH_LIMIT` candidates, no model call), and a schedule the platform paused fires again only after the sweep re-armed it |
| Calls | `AIConversationSchedulesService::findScheduleIdsForAutomationStateSweep()`, per row `applyAutomationStateSweepToSchedule()` |
| Account | none |
| Envelope | none, no model call |
| Returns | ids (bounded by `STATE_SWEEP_BATCH_LIMIT`); per row the applied `AIConversationScheduleTransition` (`targetStatus`, `stateReason`) or null |
| Without it | a schedule of an ended scope stays ACTIVE and is refused at each fire; a schedule the platform paused is never re-armed when its scope becomes eligible again |

The candidate scan reads only the package's tables: a host whose spaces or accounts can end returns its join from
`buildAutomationStateSweepSqlFilter()` ([override-points.md](override-points.md)). Eligibility itself is the host's
same-path subclass of `DDD\Domain\AI\Services\Conversations\Eligibility\AgentAutomationEligibilityService` (`ddd-module-agents-autonomy-specialist`).

## 3. Deliver owed reports and resume owed turns

| | |
|---|---|
| Command | `AgentDeliverOwedReportsAndResumeOwedTurnsCommand`, `app:agent:deliver-owed-reports-and-resume-owed-turns` (package); override points `runApplicationRecoveryPasses()` and `describeApplicationRecoveryPassCounts()` for the host's own passes |
| When | every five minutes (the quiet window `AIConversationsService::AGENT_TURN_OWED_QUIET_SECONDS` is 300 s) |
| Calls | pass 1: `findConversationIdsOwingReports()`, `AIConversationOwnerReportDeliveryService::handleReportObligationForIneligibleScope()`, `AIConversationAgentService::deliverOwedReportLate()`, on failure `deferOwedReport()`; pass 2: `findConversationIdsOwingContinuations()`, `AIConversationMessagesService::findNewestMessages()`, `AIConversation::lastWireMessageIsFinalAssistantText()` (then `clearAgentTurnOwed()`), else `resumeConversationIfReady()` with `async: true`, on failure `deferOwedTurn()`; pass 3: `findConversationIdsWithInboundLeftIdle()`, the same tail check, `hasUnansweredInboundMessage()`, `AIConversationRunClaimsService::hasLiveRunClaim()`, then `deferOwedTurn()` and `resumeConversationIfReady()` |
| Account | the conversation's own account per row |
| Envelope | none; the late report is a template, the resumed turn opens its envelope in the worker |
| Returns | ids, oldest first (pass 3: newest owner message first), bounded by `OWED_CONVERSATIONS_BATCH_LIMIT`; the delivery and resume methods return nothing and throw on failure |
| Without it | a run whose inline report delivery was lost never reports; a turn whose re-fire message was lost, or whose worker died before it claimed, or that failed under the retry cap, never answers the owner |

The delivery claims atomically, so overlapping passes never append two reports. An eval run's tree is never
selected. Pass 1 leaves a run whose newest inbound row is younger than `AIConversationsService::OWED_REPORT_QUIET_SECONDS`
(120 s: a waking job end may still open its strand) and a run whose work still wakes it (an unreported background
job, a running sub-agent). Run claims, release and the failed-turn rules: `ddd-module-agents-loop-specialist`; the symptom "a turn never
answers": `ddd-module-agents-observability-specialist`.

## 4. Reap runs whose worker died

| | |
|---|---|
| Command | `AgentReapStuckConversationsCommand`, `app:agent:reap` (package); override point `closeStaleChannelSessions()` (runs between the group timeouts and the settle pass; its default closes the voice calls a dead worker left running while `AI.agentVoice.enabled` is on, so an override calls the parent: `ddd-module-agents-voice-specialist`) |
| When | every five minutes (the hung threshold `AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS` is 300 s) |
| Calls | `AIConversationsService::expireStuckConversationsPastMaxAge()`, `findStuckConversationIds()` (each: a fresh `AIConversationResumeMessage` dispatched as the conversation's account); `AIConversationDelegationBatchesService::findTimedOutUnfinishedBatchIds()` and `timeoutBatch()` (wake the returned parent); `AIConversationPurpose::getPurposeNamesClosedWithoutAnOwnerTurn()` with `findQuietIdlePurposedConversationIds()` and `AIConversationAgentService::settlePurposeConversationIfGoalReached()`; `findParentConversationIdsWithUnreadChildResults()` (wake each); `findEndedUnreportedSubAgentRunDeadlineIds()` with `AIConversationDelegationNotificationsService::notifyParentOfSubAgentRunEndOfDeadline()` |
| Account | the conversation's own account per dispatch; for a batch or a deadline its parent's |
| Envelope | none; the dispatched resumes open theirs in the worker |
| Returns | unbounded id lists: expired ids, stuck ids, timed-out group ids (`timeoutBatch()` returns the parent id to wake or null), the parents of settled but unfolded groups (the older delegation form), deadline ids; the notifier a bool |
| Without it | a run whose worker died stays RUNNING forever and the owner sees a turn that never ends; a parent waits forever on a crashed sub-agent; **the report of a crashed run is never delivered**, because the owed-report selector skips a run until this command expired it |

A fresh resume is enough to revive a stuck row; a row stuck past `AIConversationsService::RUN_REVIVE_MAX_AGE_SECONDS`
(1800 s) is expired to FAILED instead. No code of the package calls the timeout selectors: the sub-agent deadline
sweep exists only through this command. Lost run-end notifications are re-sent by the parent's own next turn
(`deliverLostNotificationsOfParent()`); for a parent that runs no further turn only this command delivers them. Run
claims and release: `ddd-module-agents-loop-specialist`; sub-agent groups and their deadlines:
`ddd-module-agents-autonomy-specialist`; which purposes settle without an owner turn:
`ddd-module-agents-skills-and-purposes-specialist`.

After the lost run-end notifications it runs the background pass, each part catching its own failure and at most 200
rows per part: `AgentBackgroundJobsService::redispatchOverdueChecks()` (a check message that was lost),
`AgentToolCallBackgroundJobsService::detachOutcomesLeftLying()` (a `tool.call` outcome a dead turn or worker left),
`AgentBackgroundJobsService::endJobsPastDeadline()` (self-reporting jobs past their deadline end TIMED_OUT, a kind no
provider knows ends LOST) and `AgentBackgroundJobNotificationsService::notifyUnreportedJobEnds()` (a report whose
writer died). Without it a job whose check or worker died stays RUNNING and its conversation keeps showing work.
Details: `ddd-module-agents-autonomy-specialist`, background-jobs reference.

Its last pass sweeps the steps that wait for the owner's click (`AgentStepConfirmationsService::sweepSteps()`): open
steps past their expiry become EXPIRED, runs of a step that stopped without an outcome become FAILED (section 11).

## 5. Mark and reduce finalized conversations

| | |
|---|---|
| Commands | `app:agent:mark-finalized-conversations` (`AgentMarkFinalizedConversationsCommand`; `--idle-minutes`, default 60; `--dry-run` counts) and `app:agent:compact-finalized-conversations` (`AgentCompactFinalizedConversationsCommand`; `--batch`, default 50; `--dry-run` lists the ids; `--inline=<id>` runs the finalize chain of one conversation in the console, with `--rebuild-summary` and `--ignore-budget` as options) |
| When | every five minutes each, from the host's cron lines; the idle window decides when a conversation counts as finished |
| Calls | `AIConversationsService::markIdleConversationsFinalized()` (dry run: `countIdleConversationsToFinalize()`), `findFinalizedConversationIdsOwingCompletionCompaction()`, per id an `AIConversationFinalizeMessage` dispatched as the conversation's account |
| Account | none for the mark; the conversation's own per dispatch. A conversation whose account is not found is dispatched under the account the run started with (none in a cron), not skipped |
| Envelope | none in the sweep; the finalize message declares `ENVELOPE_AI_CONVERSATION_COMPACTION`, which the host's envelope middleware opens; the handler lifts the budget for this maintenance work only inside that envelope. `--inline` opens that envelope itself |
| Returns | the number marked (one unbounded UPDATE); bare ids, bounded by the batch size |
| Setting | `AI.compaction.finalizeMinMessages` (`config/app/AI/compaction.php`, default 6): below it a finalized conversation gets only its summary refreshed, no tree. The tree of the pass is completion-only: a resumed conversation reads its raw rows while they fit below the compaction threshold. A host that calls `AIConversationCompactionService::finalizeConversationCompaction()` itself passes `getFinalizeMinMessages()` |
| Without it | a finished conversation is never completion-compacted, gets no final display summary and no quality scorecard; recall and search over old conversations stay on their raw rows |

A failed job leaves no stamp, so the next pass dispatches it again. The mark skips a conversation with an unreported
background job or a sub-agent run that still resumes it (`AIConversationsService::buildFinalizeMarkPredicate()`, which
names the job table), so a job that runs for an hour never sees its conversation finalized. The idle rule, the finalize stamp and the
completion compaction: `ddd-module-agents-context-specialist`.

## 6. Workers

The nine transports, the routing, the stop grace, the resetters and the two middlewares (what each one changes, and when
it is needed):
[transports-and-workers.md](transports-and-workers.md), templates `templates/messenger.yaml`, `templates/AgentUsageEnvelopeMiddleware.php`,
`templates/AgentConversationOverheadCostsMiddleware.php`.

## 7. Keep the base system prompt cache fresh and warm

`DDD\Domain\AI\Services\SystemPrompts\AgentBaseSystemPromptCacheService` caches the agent's base system prompt in the Redis cache group. The package
renews no inputs version and runs no warm-up itself; its chat traits only queue a warm-up when a message is posted
(`afterMessagePosted()`), the start route queues nothing. How the key, the transaction wait and the warm marker work:
`ddd-module-agents-context-specialist`.

**7a. Renew the inputs versions (bumps)**

| | |
|---|---|
| Calls | `AgentBaseSystemPromptCacheService::bumpInputsVersionOfAgentSpace()` with the space, or `bumpInputsVersionForAccountId()` with the account id |
| When | in every host write path that changes data the prompt renders: what the host's same-path `DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService` answers for the prompt (`buildAgentSpaceContextPromptSegment()`, `buildOwnerAddressingInstruction()` and their siblings), and the account data it reads (the owner's name, the register). Data the host already returns from `findUnversionedPromptInputsOfConversation()` needs no bump |
| The other half | the builder the bump makes run again (`buildAgentSpaceContextPromptSegment()`, `buildOwnerAddressingInstruction()` and their siblings) reads the host's records fresh — never an entity or settings object the process loaded before the write. A bump followed by a builder that reads a held object caches the OLD text under the new version for one hour |
| Account | any; the bump writes only a cache token |
| Envelope | none, no model call |
| Returns | nothing; never throws (inside an open database transaction it takes effect at the transaction's end) |
| Without it | the agent keeps reading the cached prompt built from the old data until its lifetime ends (`BASE_SYSTEM_PROMPT_TTL_SECONDS`, one hour), in every conversation of that space or account. Mandatory for a host whose space or account answers feed the prompt; a host that keeps the package's empty defaults has nothing to bump |

**7b. Build the queued prompts after the response (warm-up)**

| | |
|---|---|
| Calls | `AgentBaseSystemPromptCacheService::warmQueuedBaseSystemPrompts()` |
| When | at the end of every request, after the response was sent: a host subscriber on the kernel's terminate event, in the same process as the request that queued the warm-up |
| Account | the request's authenticated account (the one that posted the message) |
| Envelope | none; building the prompt makes no model call |
| Returns | nothing; never throws: a failed build leaves the cache as it was |
| Without it | nothing breaks: the first turn after a version bump or a changed input builds the prompt itself, on its critical path, before its first model call. Optional, a latency saving |

## 8. Purge the event tables

| | |
|---|---|
| Commands | `app:agent:trace-events-purge` (`AgentTraceEventsPurgeCommand`) and `app:agent:turn-events-purge` (`AgentTurnEventsPurgeCommand`: the turn events, then the unreferenced snapshots); options `--days` (default `RETENTION_DAYS`, 180), `--batch` (rows per DELETE, default 5000), `--dryRun` (prints the cutoff, deletes nothing); neither takes a process lock |
| When | daily, from the host's cron lines |
| Calls | `AIConversationTraceEventsService::purgeOlderThanDays()`, `AIConversationTurnEventsService::purgeOlderThanDays()` (both default to `RETENTION_DAYS`, 180), then `AIConversationTurnEventsService::purgeUnreferencedSnapshots()`, always after the turn events |
| Account | none; raw statements, no rights |
| Envelope | none, no model call |
| Returns | the number of rows deleted; each purge deletes in batches on the `created` index and stops after its batch cap, so a large backlog takes several runs |
| Without it | the trace event, turn event and turn-event snapshot tables grow without bound |

## 9. Stop a running turn, cancel a live run

Two different ends. A **stop** ends the turn that runs and leaves the conversation open: the transcript ends on one
assistant text that says so, and the owner's next message starts a turn. A **cancel** closes the conversation.

| | |
|---|---|
| Calls | `AIConversationRunClaimsService::stopLiveTurn()` with the conversation |
| When | the stop route of `AgentConversationTraceTrait` (the chat) and of `AdminAgentConversationsDriveTrait` (an admin) call it; a host's own route or tool may as well |
| Account | the account that may act on the conversation (load it under the read rights) |
| Envelope | none, no model call |
| Returns | true when this call stopped a turn. A conversation at rest, a closed one and the conversation of a sub-agent are left as they are |
| The host supplies | a translation of `AIConversationRunClaimsService::STOPPED_BY_OWNER_REPLY` (the text the conversation shows after a stop), of `STOPPED_BEFORE_ANY_STEP_REPLY` (`Stopped.`, the text of a stop before the turn did any step) and of `AIConversationScheduleRunSummary::STOPPED_RUN_OUTCOME` (the outcome line of a stopped run of a schedule) in its languages, through `AgentOwnerFacingTextTranslationService`; without one all three are English. A host with the app translations of mgamadeus/ddd-common-translations creates them with `app:agent:owner-facing-text-translations` (by key string from `AgentOwnerFacingTextCatalog`, its `AgentOwnerFacingTextCatalog::VALUES` and `AgentOwnerFacingTextCatalog::HINTS`; idempotent, `--dryRun`, `--expectDatabase`); without that package the command is no service (`AgentsModule::APP_TRANSLATIONS_COMMAND_NAMESPACE` needs `AgentsModule::APP_TRANSLATIONS_LIBRARY_CLASS`) |
| Without it | the owner waits for a turn to end on its own |

| | |
|---|---|
| Calls | `AIConversationRunClaimsService::cancelLiveRun()` with the conversation |
| When | the cancel route of `AdminAgentConversationsDriveTrait` calls it; a host's own route or tool for the owner or an external agent may as well. The chat traits have no cancel route |
| Account | the account that may act on the conversation (load it under the read rights) |
| Envelope | none, no model call |
| Returns | true when this call cancelled the run. It cancels a queued, running or delegating run, and an idle one whose latest turn is not over; it leaves a finished run alone. The sub-agent runs of the tree are cancelled with it, one change signal is published, and the conversation is closed for further input |
| Without it | nothing stops a run before it ends on its own |

| | |
|---|---|
| Calls | `AgentBackgroundJobsService::stopJobByOwner()` with the root conversation and one of its jobs |
| When | the route `POST /{aiConversationId}/backgroundJobs/{agentBackgroundJobId}/stop` of `AgentConversationBackgroundJobsTrait` (the Stop of a job line in the chat); the host mounts the trait on its chat controller beside the reads and writes |
| Account | the owner: the trait's `authorizeConversationAccess()` and the visibility of the conversation; a job of another conversation answers 404 |
| Returns | `isStopped` and the job's state: a running, unreported job ends CANCELLED, its work is cancelled and a notification that does not wake the agent is written (`BACKGROUND_JOB_ENDED_WITHOUT_RESUME`); a job that had ended answers `isStopped` false |
| Without it | the job lines of the chat have no Stop; the owner's stop of the turn still stops every job |

Both the turn stop and the cancel also end the root's unreported background jobs, without a notification.
The run states, the claim both take away and what each writes: `ddd-module-agents-loop-specialist` ›
references/run-claims-release-and-recovery.md, section 9.

## 10. Mount the trace, inspect and drive traits

The package ships the routes as traits; the host mounts them on controllers of its own, which set the path prefix, the
tag and the firewall. Every gate refuses by default, so a mounted trait answers 403 until the host overrides its hook.

| Trait | Mount on | Hook | Default | The host overrides it to |
|---|---|---|---|---|
| `AgentConversationTraceTrait` | the chat's conversation controller | none for the level: the same-path subclass of `AgentTraceViewPolicyService::findPolicyForReader()` (surface CHAT) | STEPS | let an account read DEBUG (arguments, results, model calls, the sent payload), or only RESULT (answers, no steps); set the default level. `isAgentDebugAllowed()` is a thin delegation to the service, no route asks it |
| `AdminAgentConversationsInspectTrait` | an admin controller | `throwForbiddenUnlessAgentInspectAllowed()` | refuses everybody | check its oversight right |
| | | `findInspectScope()` | the signed-in account's own conversations | answer the agent spaces and accounts the caller may read; its own filters (a client, a site) are mapped to agent spaces here |
| | | the level: `AgentTraceViewPolicyService::findPolicyForReader()` (surface INSPECT); `findInspectTraceDetailLevel()` is a thin delegation | DEBUG | answer STEPS (or RESULT) for an inspector who must not read arguments, results and payloads |
| | | `findInspectAccountLabels()`, `findInspectAgentSpaceLabels()` | no labels | name the accounts and what a space belongs to |
| | | `recordInspectOpen()` | a log line when the conversation belongs to another account | write its audit trail |
| `AdminAgentConversationsDriveTrait` | the same admin controller | `throwForbiddenUnlessAgentDriveAllowed()` | refuses everybody | check its platform right (the routes change conversations of other accounts) |
| | | `recordAgentDriveAction()` | a log line per action | write its audit trail |

- The chat trait reads under the owner's read rights and adds no gate of its own: who may read a conversation may read
  its trace up to the level of the reader's trace view policy (package default STEPS). Stopping its running turn
  writes: it takes the write rights (`findWritableConversation()`, the owner rule), so a member of a shared space who
  reads a colleague's conversation gets 404 there. The
  policy reaches the client as `traceViewPolicy` (`ddd-module-agents-observability-specialist` ›
  references/turn-trace-and-inspect.md, section 3).
- The admin traits read with the entity rights lifted after their gate. A conversation outside the scope answers 404
  like an unknown id.
- The drive trait's routes write: a host that separates reading from writing admins checks the write right in
  `throwForbiddenUnlessAgentDriveAllowed()`.
- The routes, the value objects they answer and the two levels: `ddd-module-agents-observability-specialist` ›
  references/turn-trace-and-inspect.md.

## 11. Approved orders and the owner's click on a step

A schedule created from 0.15.0 on runs only under an order its owner approved
(`ddd-module-agents-autonomy-specialist` › mandates, "Approved orders of schedules"); with
`AI.ownerConsent.stepConfirmation.byButtonInChat` a gated step in the owner's chat waits for a click on its stored
step (`ddd-module-agents-decisions-and-guards-specialist` › owner-consent). What the host does:

| Duty | What | Without it |
|---|---|---|
| Schema | apply the additive DDL through the schema diff, then regenerate the models: `AgentMandates` gains `scheduleId`, `orderMandateId`, `constraints`, `agentConnectionId`, `grantSource`, `grantedByAccountId`, `approvedContentHash`, `draftHash`; `AgentConnectionActions` gains `agentMandateId`; `AIConversationSchedules` gains `requiresApprovedOrder`; new table `AgentStepConfirmations` | the reads of schedules, mandates and connection actions select columns that do not exist |
| Installer | a console installer that creates a schedule approves its order with `AgentScheduleApprovalsService::grantOrderByConsole()` | the schedule waits in `PENDING_APPROVAL` and never fires |
| Approval screen | mount `AdminAgentSchedulesTrait` and call `registerScheduleOrderApprovalWidget({ api, describeCronSchedule, describeRunPurpose, describePermission, useDescribePermission, agentName, useViewerAccountId })` of `@mgamadeus/ddd-agents/admin/chat-widgets` once before the first chat, in browser code only (the entry loads the chat's widget registry, which needs `window`; `api` = `createAgentSchedulesApi(…)` of `@mgamadeus/ddd-agents/admin` on the trait's prefix; `describePermission` gets the whole `AgentScheduleOrderPermission` and answers `{ label, detail?, connection? }` or null for the package's words; `useDescribePermission(scheduleId)` is the hook form for words read in a component and wins over it): it renders the widget `ScheduleOrderApproval` (`scheduleId`, `draftHash`) — reads `GET <schedules prefix>/{scheduleId}/draft`, approves with `POST …/{scheduleId}/approve` and the hash it was given, "Change" prefills the composer, "Discard" deletes after a confirmation. `AgentSchedulesPanel` offers the same approval for a schedule in `PENDING_APPROVAL` ("Review and approve"). Writes follow an `@mgamadeus/ddd-admin-ui` `WriteAccessProvider` above the chat. (`POST /create` and `POST /{scheduleId}/draftOrder` for a screen that creates tasks or drafts a legacy one; hooks `findAgentSpaceIdOfNewAgentSchedule()`, `prepareAgentScheduleCreation()`) | the block renders nothing (the guard spec `_composed-node-schema-widget-renderers.spec.ts` lists it as host-registered) and a new task can never be approved in the chat |
| Mandates screen | mount `AdminAgentMandatesTrait` (`GET /list`, `POST /{mandateId}/revoke`; override `throwForbiddenUnlessAgentMandatesAllowed()`, optionally `isAgentMandatesFleetViewAllowed()`) | the owner sees and revokes orders and permissions only through the agent |
| Step confirmation | with `byButtonInChat` on: mount `AgentConversationStepConfirmationsTrait` on the chat's conversation controller. The package renders the widget `OwnerStepConfirmation` (`stepConfirmationId`, `contentHash`) through the conversation client's optional `getStepConfirmation`, `executeStepConfirmation`, `discardStepConfirmation` (`createAgentsHttpConversationClient` binds them to `GET …/{aiConversationId}/stepConfirmations/{stepConfirmationId}`, `POST …/execute` with the hash and the list's `bundleHash`, `POST …/discard`; a binding of its own implements them, `mapWireStepConfirmation`, and passes `bundleHash` on — a list of several steps run without it answers 409) | leave the setting off: the decision model keeps reading the owner's yes; without the client functions the widget says the step cannot be confirmed here |
| Typed agreement | optional, with `byButtonInChat` on: set `AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms` true in the host's `config/app/AI/ownerConsent.php` (keep `ownerConsent` `on` in `decisionModel.php`); translate the web key `Confirmed by your message in the chat`. No DDL (the channel is stored in the `targetText` JSON column) | only the click runs a waiting step; a typed "yes" is answered by the agent, the step keeps waiting |
| Connection widgets | mount `AgentConversationConnectionsTrait` (`GET …/{aiConversationId}/connections`, the live read of `ConnectionStatus`); set `reconnectConnection` and `openConnectionSettings` in the environment | without the route or the hooks `ConnectionStatus` says the state cannot be read here and offers no buttons; `ConnectionPicker` and `ExtendConnectionPermission` need nothing more |
| Texts of the step lines | translate the templates of `OwnerConsentStepTexts` (listed in the package's `i18n/server-messages.json`; `ddd-server-messages collect` hands them to the application's text export) and the templates of its own tools' `OwnerConsentLine`s; the widget's screen translates `targetText` / `consequenceText` as server message keys and fills in the values. The web key `Click on a step` (`i18n-keys.json`) names a trace step that waits for the click | the owner reads the step's lines in English |
| Internal writes of a run | put `MCPToolAllowedInManagedRun(reason)` on the host's WRITE tools without a gate that a scheduled run needs (its task plan, its own notes); check with `MCPToolExecutorService::isUngatedWriteForManagedRun()` in a test | such a write is refused in every run under an approved order |
| Mandate writes | a host that writes mandates itself calls `AgentMandatesService::persistWithoutEntityRights()`; a host query over the mandate table excludes `scopeType = 'SCHEDULE'` | `update()` is refused by the repository's rights; order rows read as account mandates |

The package ships no React component for the two widgets (the npm package renders neither). The reaper
(`app:agent:reap`, section 4) also expires open steps and fails interrupted step runs; no new cron line.

## The optional duties

- **The conversation's files and runs in the inspection (0.46.0).** Run the additive DDL of `AIConversationFileChanges`
  (three columns, one index: tables-and-persisted-names.md; the code runs before it), register the drive package's
  `AgentConversationFilesRecorder` and `AgentConversationFileStatesProvider` (ddd-clouddrive brings both, ddd-agent-browser
  a recorder; without a provider no file has a scan state), decide `AI.conversationFiles.scanStateForEveryReader`
  (config-map.md), and mount the web screens. The routes `…/{id}/workspaceFiles` and `…/{id}/runs` come with
  `AdminAgentConversationsInspectTrait`; nothing else is needed for the outcomes and the round summaries.
- **Child processes for parallel tool calls.** The package ships the child's command (`app:agent:execute-tool-call`);
  on by default with the project's `bin/console`; the host's `config/app/AI/agentToolCallChildProcess.php` names
  another script or switches them off (`consoleScript` null). Warm the non-debug container in the build
  (`bin/console cache:warmup --no-debug`); `app:agent:check-installation` warns otherwise. The contract (arguments, lease,
  exit codes) is in the file's docblock and in `ddd-module-agents-tools-specialist`.
- **Report e-mail and scorecards.** Same-path subclasses of `DDD\Domain\AI\Services\Conversations\Agent\AgentOwnerReportEmailsService` and
  `DDD\Domain\AI\Services\Conversations\Quality\AgentConversationScorecardsService`; the report mail retries for a day, then gives up and keeps its claim.
- **Strip old request snapshots and rewrite legacy capability rows.** `AIConversationMessagesService::removeDebugPayloadsFromRequestSnapshots()`
  and `compactLoadedCapabilities()` are batched rewrites of the message table with a cursor in Redis, a time budget
  and a pause while the database is busy. The package's commands `app:agent:request-snapshot-debug-payloads-strip`
  and `app:agent:loaded-capabilities-compact` pass every limit as an option; as nightly cron lines they need
  `--maxSeconds` below the ticker's 360 s (their default is 1500 s). Run the second only once every process that
  reads these rows reads the chain format. Without the first, the debug payloads of every model request stay in the
  message table.
- **Repair and complete the embeddings.** `app:agent:repair-zero-embeddings` re-embeds the embeddings that
  hold the zero vector (dry run unless `--apply`); `app:agent:backfill-message-embeddings` embeds the
  messages that have no embedding row. Both are optional.
- **Write the missing display summaries once.** History cards without a title are root conversations whose summary never
  landed. Run `app:agent:backfill-conversation-summaries --dry-run` (counts and ids), then without it (inline, prints the
  cost) or with `--async` (the summarize workers of `ai_conversation_compaction`); narrow by `--agentSpaceId` (or the
  space options the host's `AgentSpacesService::getConsoleScopeOptions()` declares for its own work context, e.g. a
  location), `--accountId`, `--conversationIds`, `--limit`. A title edited by hand is never touched; `--force-full-rebuild`
  regenerates every other summary in scope. New misses are caught by the reaper's missing-summary pass.
- **Stamp the environment on old conversations.** A host that starts running several environments on one database
  (an override of `AgentEnvironmentNamesService`) stamps the rows written before with
  `app:agent:backfill-conversation-environment`, once (`--dryRun` counts; the command calls
  `AIConversationsService::backfillEnvironmentOnUnstampedConversations()` and `countConversationsWithoutEnvironment()`);
  until then production adopts every unstamped row.
- **Permissions management of the connections (since 0.47.0).** Run the additive DDL (six columns on
  `AgentConnections`, `accessKind` on `AgentConnectionActions`, the table `AgentConnectionPermissionChanges`; the code
  runs before it and reads a missing column as the state of before), mount `AdminAgentConnectionPermissionsTrait` beside
  `AdminAgentConnectionsTrait`, show the purpose dialog for a new connection (it is not used until its person chooses),
  and name accounts and spaces through the hooks `AgentConnectionsService::describeAccount()`,
  `AgentConnectionsService::describeAgentSpace()` and `AgentConnectionsService::describeAgentSpaceMembers()` (defaults
  "Account #<id>", "Space #<id>", nothing). The web host sets `viewerAccountId` in the agents environment (the
  permission widgets tell the owner's own cards by it). A personal connection released to a space acts there at most
  "… with approval", also an ACCOUNT_GRANTED row of before: a shared team account that should keep acting by rule gets
  the purpose TEAM. Call `AgentConnectionInboundService::injectReadAlongSignalIntoThread()` (the old entry is
  protected). Rules and routes: `ddd-module-agents-tools-specialist` › agent-connections, "Permissions management".
- **Private conversations (3.33.0).** Only for a host that offers them: a same-name subclass of
  `AIConversationContentCodecService` in `App\Domain\AI\Services\Conversations\Privacy` (encrypt, decrypt, unlocked;
  the keys stay in the host's store), the host's own repositories of the package's tables encode the mapped writes of
  the content columns with the same codec (and, while locked, refuse a write that carries a content column, null
  included: a value read empty while locked is never written back), `isContentPrivate` on the start requests, and the schema diff of 3.33.0 (nine content columns become `TEXT`) and the
  one of the memories of private conversations (`AgentMemories.subject` becomes `TEXT`, its index dropped). Memories of private
  conversations carry the codec's keyed hash of their space: override
  `AIConversationContentCodecService::calculateKeyedHashOfAgentSpaceMemoryContent()` whenever the codec keys its
  other hashes itself (a key of the application's own), so the memory hash comes from the same key material. The default
  is `Encrypt::calculateKeyedFingerprint()`, which needs `APP_SECURITY_ENCRYPTION_FINGERPRINT_KEY` or the hash salt
  `APP_SECURITY_ENCRYPTION_SCOPE_HASH_SALT`; without either, storing a private memory throws. No
  setting, no cron line; a locked conversation waits in the owed
  passes until the codec reports it unlocked. Rules: `ddd-module-agents-context-specialist` › private-conversations.
- **Converting an existing conversation (since 3.35.0).** Only for a host that lets the owner switch an existing chat:
  call `AIConversationContentPrivacyChangeService::changeContentPrivacyOfConversation()` once per root, inside the
  host's own open transaction (refused outside one, while a turn runs, is owed or queued, and for a delegated child).
  Open → private: bind the conversation as private in the host's store first, then call; private → open: call first
  (the old key decodes), then remove the binding. After the commit: `eraseStoredDiffsAfterCommit()` with the result,
  then `VACUUM FULL` (PostgreSQL) / `OPTIMIZE TABLE` (MariaDB) on `getTableNamesToCompact()` of the result. A host that
  keeps memories of private conversations in its own store passes `$areMemoriesConverted` false; a host with own
  tables of conversation content converts them in `convertApplicationRecordsOfConversations()` (same-path subclass)
  and extends the shipped marker test `PrivateConversationConversionMarkerTestCase` with those tables. A host that
  replaces a package repository at the same path and stores private content in a form of its own (an own encrypted
  column) converts that table's rows itself in the same transaction: the package writes its own encoded form into the
  package columns, which such a repository does not read. Rules:
  `ddd-module-agents-context-specialist` › private-conversations, section 9.
- **A settled-turn listener's own recovery.** `DDD\Domain\AI\Listeners\Conversations\AIConversationSettledOwnerTurnListener` swallows a throw; a listener
  whose work must not be lost needs a pass of its own (for example in the owed-work command).

## The cron list

`templates/crons.sh` registers the commands that run on a schedule as rows of the framework's cron table with
`app:crons:upsert`: the package's fire, schedule sweep, owed-work, reaper, finalize mark, completion compaction and two purge
commands; the optional maintenance rows are commented out. The host's system scheduler
runs `app:crons:execute` every minute. The ticker gives each command at most `Crons::TIMEOUT_PER_CRON_IN_SECONDS`
(360 s), then stops it. The bounded passes stay far below that; the reaper stays below it only while few runs are
stuck; a maintenance command with a time budget gets `--maxSeconds` below it.
