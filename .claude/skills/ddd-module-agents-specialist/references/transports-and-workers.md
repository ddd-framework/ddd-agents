# Transports and workers

**Reader:** host developer

Contents: the nine transports and thirteen messages · what the host writes · the middlewares · one job, fresh state ·
pools, limits and the stop grace · retries · a demo without workers · checking.

## The nine transports and thirteen messages

`AgentMessengerTransports` holds the transport names (`ALL`) and the routing (`ROUTING_BY_MESSAGE_CLASS`). Every
handler binds to its transport with `AsMessageHandler(fromTransport: …)` and extends `AIDomainMessageHandler`.

| Transport (constant) | Messages | Handler limit (PHP execution seconds, memory) |
|---|---|---|
| `ai_conversation_turn` (`TURN`) | `AIConversationResumeMessage`: one agent turn | 1800 s, 1024M |
| `ai_conversation_compaction` (`COMPACTION`) | `AIConversationCompactionMessage`, `AIConversationFinalizeMessage`, `AIConversationSummarizeMessage`, `AIConversationReportEmailSendMessage`, `AgentMemoryCurateMessage` | 1800 s / 1800 s / 600 s / 300 s / 900 s, 512M (the memory curation 1024M) |
| `ai_conversation_scorecard` (`SCORECARD`) | `AIConversationScorecardMessage` | 900 s, 512M |
| `ai_conversation_message_embedding` (`MESSAGE_EMBEDDING`) | `AIConversationMessageEmbeddingMessage` | 600 s, 512M |
| `ai_tool_result_screening` (`TOOL_RESULT_SCREENING`) | `AgentToolResultScreeningMessage`: the background injection screen of an untrusted tool result; the turn never waits for it | 120 s |
| `ai_activity_lines` (`ACTIVITY_LINES`) | `AgentActivityLinesNarrateMessage`: the narration of a running turn; a stale line is worthless | 60 s |
| `ai_background_jobs` (`BACKGROUND_JOBS`) | `AgentBackgroundJobCheckMessage`: one check of a background job, a delayed message in four fixed steps (2, 5, 10, 30 s, `AgentBackgroundJobCheckMessage::CHECK_DELAYS_SECONDS`); a check takes milliseconds, the end of a sandbox job (saving its files) up to about 90 s; `max_retries: 0` (the handler never throws; a lost check is redispatched by the reaper) | the framework's defaults |
| `ai_tool_call_jobs` (`TOOL_CALL_JOBS`) | `AgentToolCallBackgroundJobMessage`: one tool call that runs as a background job (`MCPToolRunsAsBackgroundJob`, kind `tool.call`), as long as the tool's own limit; `max_retries: 1`, never 0 (section Retries) | 1024M; the tool's own limit (SIGALRM) |
| `ai_eval_runs` (`EVAL_RUNS`, 3.19.0) | `AgentEvalSuiteRunMessage` (`MessageHandlers\Evals`): one eval run started in the admin; the worker claims it and runs `app:agent:eval-suite --evalRunId=<id>` as a child until it ends (minutes to hours). ONE consumer process, `max_retries: 0`, `limit: 1`, a stop grace of at least 900 s (SIGTERM writes a stop request: the queue becomes NOT_RUN, running writes finish and restore, the run closes STOPPED; a hard kill leaves it to the reaper). The run's suite command and its up to `AI.evalSuite.adminStartMaxProcesses` case processes (2 GB each at most) are children of the consumer: size its host for them. Details: `ddd-module-agents-observability-specialist`, building-evaluation-in-the-host › "Eval runs in the admin" | no limit of its own (waits for its child) |

**A row deleted after its job was queued is no error.** The embedding, compaction and finalize workers skip a message
or conversation they cannot load, and a write that a foreign key refuses because the row was deleted while the job
ran (a purged conversation, a deleted message, an eval run torn down) is skipped at info level
(`AIDomainMessageHandler::isForeignKeyViolation()`, confirmed by a fresh read, `logSkippedForDeletedRow()`); the
embedding service returns false for it (`AIConversationMessageEmbeddingsService::createEmbeddingForMessage()`). Only a
row that still exists makes such a failure an error and an issue.

The message classes are persisted names: a message waiting in a queue during a deploy carries its class name
([tables-and-persisted-names.md](tables-and-persisted-names.md)).

The optional voice channel has two transports of its own, `voice_live_session` and `voice_ring_deadline`
(`AgentVoiceMessengerTransports`), which only an application that switches voice on copies; their pools have other
rules than the nine above (one process per running call, a stop grace above the longest call):
`ddd-module-agents-voice-specialist`. The template and the example list below carry them as a commented block headed
"only when voice is enabled".

AgentConnections has one transport of its own, `agent_connections_inbound` (`AgentConnectionsMessengerTransports::INBOUND`,
routing `AgentConnectionsMessengerTransports::ROUTING_BY_MESSAGE_CLASS`): `AgentConnectionInboundMessage`, one
verified event of a chat (a mention, a direct message, an approval button, a workspace change), and since 0.33.0
`AgentConnectionThreadTurnMessage`, the debounced turn of one author in a chat conversation (delayed by
`chatTurnDebounceSeconds`; its handler `AgentConnectionThreadTurnHandler`). Its handler
`AgentConnectionInboundHandler` binds to it with `AsMessageHandler(fromTransport: agent_connections_inbound)`, so an
application that runs an adapter that receives events (Slack) needs the transport, its routing line and a consumer;
without them every Slack mention is lost and nothing reports it. `app:agent:check-installation` reports the gap as an
error (check `connectionsInbound`). The template and the example list carry it as a commented block headed "only when
AgentConnections runs with an adapter that receives events".

## What the host writes

The framework registers no transport and no routing for the agent. The host copies both into its `messenger.yaml`:
[templates/messenger.yaml](../templates/messenger.yaml) is the block, with the two middlewares below. A message the
host does not route runs synchronously in the dispatching process.

## The middlewares

| Middleware | Why | Without it |
|---|---|---|
| a usage envelope middleware ([templates/AgentUsageEnvelopeMiddleware.php](../templates/AgentUsageEnvelopeMiddleware.php)) | every agent message that makes model calls declares its envelope scope with `WithAIEnvelope` (ddd-ai); all but `AIConversationReportEmailSendMessage`. Neither the framework, ddd-ai nor the package ships the middleware that opens it for a consumed message. | the compaction, finalize, summary, scorecard, embedding, screening and activity handlers run their model calls outside any envelope: none is attributed to an envelope, and the handlers' budget lifts (`grantBudgetBypassIfAnEnvelopeIsOpen()`) do nothing, so a host budget gate refuses compaction, finalize, summary and screening for an account over budget. The calls throw only when the host's own `AIModelCallGateService::refuseModelCallWithoutUsageScopeOrEnvelope()` requires an open envelope; ddd-ai's default requires nothing. Only the turn handler opens a fallback envelope itself. Mandatory for a host that gates budgets or attributes usage; harmless to omit otherwise. |
| an overhead-costs middleware ([templates/AgentConversationOverheadCostsMiddleware.php](../templates/AgentConversationOverheadCostsMiddleware.php)), after the envelope middleware | a job that runs for one conversation (`AIConversationOverheadCostsMessageInterface`) books onto the conversation, through `AIConversationsService::addOverheadCostsToConversation()`, what the host's usage recorder reports with `AIUsageEnvelopesService::recordBookedCost()` while the job runs | nothing with ddd-ai's defaults: `DDD\Domain\AI\Services\AIModelCallUsageRecorderService` records nothing and nothing calls `recordBookedCost()`, so there are no amounts to book. A host that records costs (its own same-path `AIModelCallUsageRecorderService`) needs this middleware too, or the conversation's overhead cost reads too low |

The framework prepends three middlewares to every bus, each with its own opt-out parameter: fresh worker state
(`ddd.messenger.fresh_worker_state`), worker monitoring (`ddd.messenger.worker_monitoring`) and the workspace origin
guard, which refuses a consumed message another workspace dispatched (`ddd.messenger.workspace_origin_guard`). The
host lists none of them; its own middlewares run after them.

## One job, fresh state

- **One `AIConversationResumeMessage` is one turn.** Messages carry ids only; the handler restores the account the
  message carries (`setAuthAccountFromMessage()`), loads the conversation fresh and calls
  `AIConversationAgentService::resumeConversationIfReady()`. Dispatching a message captures the account that is
  authenticated at that moment: a console command dispatches as the conversation's account.
- **Fresh state per job.** Before each consumed job the framework's fresh-worker-state middleware renews the
  connections and empties the entity registries, then runs every `WorkerStateResetterInterface` service. The
  package's `AgentWorkerStateResetter` resets the agent's process state (tool blocks, decision settings of the
  process, run claims, the eval hold, the claim-fenced write state); ddd-ai's `DDD\Domain\AI\Services\AIUsageEnvelopesService` resets the
  envelopes and the budget-bypass grants. A host that keeps process state of its own writes its own resetter. A
  handler with `RESET_WORKER_STATE_BEFORE_JOB` false skips the reset; a synchronous dispatch inside a request runs no
  resetter.

## Several tenant databases in one worker (database scopes)

A worker that serves several tenants switches the active database scope between jobs (Core's
`EntityManagerFactory::setActiveScope()`, skill `ddd-service-specialist` › references/database-scopes.md). Ids repeat
across tenant databases, so the package separates the tenants in the shared caches by key, never by clearing a cache:
every cache, lock and counter key built from database content gets the scope part of
`AgentDatabaseScopeCacheKeys::buildScopeKeyPart()` in front (`AgentDatabaseScopeCacheKeys::buildScopedKey()`;
`scope-<16 hex of the scope's sha1>.`, the scope without its generation, so two generations of one tenant share their
keys and locks). Without an active scope the part is empty and every key is byte-identical to before. No host step.

| Keys with the scope part | Where |
|---|---|
| base system prompt, template, space context, inputs versions (`agent.baseSystemPrompt.`, `agent.spaceContext.`, `agent.baseSystemPromptInputsVersion.`) | `AgentBaseSystemPromptCacheService::buildCacheKey()`, `AgentBaseSystemPromptCacheService::buildTemplateCacheKey()`, `AgentBaseSystemPromptCacheService::buildAgentSpaceContextCacheKey()`, `AgentBaseSystemPromptCacheService::buildInputsVersionKey()` |
| admin reads (control panel, inspect, quality, population, skill catalog) | `AgentAdminReadCacheService::buildCacheKey()` |
| realtime mailboxes, client presence statements | `AgentRealtimeChannelService` (the mailbox and its lock), `AgentClientPresenceService::buildPresenceKey()` |
| activity lines: narrator lock, hourly calls, line budget, reader stamp, step generation, narration schedule, lines, turn feed, current turn | `AgentActivityLinesService`, `AgentActivityTurnFeed::buildCacheKey()`, `AgentActivityTurnFeed::buildCurrentTurnPointerKey()` |
| live tool phases, model switch continuations (and their take claim) | `AgentToolCallLivePhasesService::buildLivePhasesKey()`, `AgentConversationModelSwitchContinuationsService::buildCacheKey()` |
| connections: read cache and its generation, Google token refresh lock, drive root places and checks, Slack workspace reads, bot identity, channel names, retry stamps, the once-per-hour line claims | `AgentConnectionReadCacheService`, `GoogleAgentConnectionAdapter`, `AgentConnectionDriveRootPathsService`, `AgentConnectionSlackWorkspaceService`, `AgentConnectionInboundService` |
| voice: end after goodbye, answering client | `AgentVoiceCallsService`, `AgentVoiceRingService` |
| runtime settings (process cache group and process memo) | `AgentRuntimeSettingsService::buildSettingsCacheKey()`, `AgentRuntimeSettingsService::buildEnvironmentMemoKey()` |
| purpose names of delegation roots read outside a run (process memo, kept across jobs; it decides a child's tool surface) | `AIConversationPurposesService::buildRootConversationMemoKey()` |
| cursors of the request-snapshot strip and the loaded-capabilities compaction | `AIConversationMessagesService` |
| `Agent.UI` screens opened per owner message | `AgentUIMCPPackage::buildCounterKeyOfUserTurn()` |
| the evaluation screens of an account | `AgentScriptedUIClientService` |

The MariaDB session lock of the message index (`GET_LOCK`, server-wide) takes the scope like Core's named locks:
`AIConversationMessagesService::buildMessageIndexServerLockName()` (`MariaDbLockService::buildScopedServerLockName()`).
The other named database locks of the package (entry-point start, delegation capacity, the message index on
PostgreSQL) go through Core's `SqlDialect` and get the scope there.

A host that already switches scopes and deploys this version while older processes still run: for the overlap the
old processes use the keys without the scope part, the new ones with it — realtime mailbox entries, presence and
cached reads are not shared between them, and their cache locks and the message index session lock do not exclude
each other. Deploy such a host without overlap of old and new workers. A host without scopes is not affected (its
keys do not change).

The process memos that outlive a job and hold database content are scoped the same way (runtime settings, root
purposes); the per-job memos (tool blocks of the executor, claimed run tokens, held message index locks) are
cleared by the job reset of every job (`AgentWorkerStateResetter`).

Unchanged on purpose: content-addressed keys (tool pictures and document texts by sha256), keys of code and
configuration (MCP documentation), random ids (client tool requests and answers, probe keys), ids the provider issues
(voice session leases and billed seconds), platform-wide keys (the decision model's circuit breaker, inbound drops and
their warning throttle: an inbound event can be dropped before a tenant is known), and the schema verdicts of
`AgentConnectionAddedColumnsSchemaService` (keyed by the active connection's driver, host, port and database). The
package publishes on no realtime channel itself: channel names are the host's (its transport hooks and listener
credential, whose `listenPath` the web client takes as it comes); a host with scopes puts the tenant into them.

## Pools, limits and the stop grace

`examples/workers.yaml` is a consumer list in the format of the framework's worker list (`config/system/workers.yaml`
of the host): replicas, `limit`, `memoryLimit` and `busySilentSeconds` per transport. Size it for the host's load.

- The handler limits are PHP execution time (`set_time_limit`): model, database and tool waits do not count toward
  them, so a job can run longer by the clock. A wall-clock limit is the host's worker configuration.
- The turn transport needs `busySilentSeconds` above the turn's 1800 s, and the process manager's **stop grace of the
  turn consumers must cover a whole turn** (1830 s in the example): Messenger stops a consumer only between two
  messages, so a deploy restart then waits for the running turn instead of killing it.
- A turn whose worker dies anyway is not lost: the reaper command takes it over ([host-duties.md](host-duties.md)).
- `ai_background_jobs`: the four check delays are delay queues of the host's broker transport (`options: { delay: … }`,
  one per step); one small process is enough.
- `ai_tool_call_jobs`: keep one process warm (`min: 1`). A consumer started from zero eats the detach window of 30 s
  and the call detaches though it ends quickly. `busySilentSeconds` and the stop grace lie above the longest tool
  limit (the package's tools: `readDocument` and `readDocuments` 900 s as a job, `extractInformationFromWebPagesWithFastLLM`
  180 s; an application's tool declares its own, capped by `AI.backgroundJobs.maxRunSeconds`, 3600 s; the example: 1830 s); the turn waits for nothing past its window, so the pool's size bounds only how many
  background calls run at once (the rest wait in the queue, the live line says "waiting for a worker"). On RabbitMQ the
  broker's `consumer_timeout` (30 min by default) must lie above the longest tool limit too, or an unacknowledged long
  call closes the channel.

## Retries

The turn handler rethrows only a failure of its load phase (the conversation could not be loaded), so Messenger
retries it. A failure while the turn drives is released by the loop itself (the run state, the retry count, the
owed-turn marker), and the owed-work recovery command resumes it; a Messenger retry would re-drive a half-executed
turn. One retry per transport is enough; the compaction and finalize handlers log failures and never rethrow, their
sweeps select the row again. How a turn is released: `ddd-module-agents-loop-specialist`.

**`ai_tool_call_jobs` needs exactly one retry.** The handler never throws, so the retry only ever carries the
redelivery after a dead worker. Symfony rejects an AMQP redelivery before any handler
(`RejectRedeliveredMessageException`); with `max_retries: 0` that redelivery is dropped. With the one retry it reaches
the handler, which finds the execution already claimed and writes no substitute outcome — the call never runs twice.
What ends such a call:

| How the worker ended | What ends the job |
|---|---|
| the body threw or the tool's alarm fired | the worker itself: a FAILED outcome, the job ends at once |
| a PHP fatal (memory, time limit, engine error) | the shutdown function `AgentToolCallBackgroundJobsService::storeOutcomeOfCrashedBody()` stores a FAILED outcome, the job ends at once |
| a hard kill (OOM killer, SIGKILL, a node gone) | nothing in the process: the job's deadline (the limit plus 60 s, counted from the claim) ends it TIMED_OUT in the reaper's deadline pass (`tool.call` reports itself, no check chain) |
| the outcome was stored, the end not written | the redelivery writes the end of the detached call; else the reaper (`detachOutcomesLeftLying()`) |

`ai_background_jobs` keeps `max_retries: 0`: its handler never throws either, and a lost check is redispatched by the
reaper (`redispatchOverdueChecks()`).

## A demo without workers

The reference kernel defines the nine transports with `sync://` and routes no message, so every agent message runs in
the request that dispatched it, under the envelope the controller opened. A host that routes to `sync://` instead
gets a received stamp on each message: the host's envelope and overhead-costs middlewares act as for a consumed
message, but the framework's fresh-worker-state reset and the resetters do not run (they need a worker's consumed
stamp). That is enough to try the agent; it holds the request for the whole turn.

## Checking

- `app:workers:check` compares the worker list with the transports and routing of the compiled container;
  `app:workers:list` shows the list.
- `MessengerTransportsHaveWorkerBlocksContract` (package test code, `require_once` it) checks a host's
  `messenger.yaml` and its workers: every transport defined, every message routed, workers per transport — a
  consumer in the framework's worker list (`workerListConfigPath()`, default "config/system/workers.yaml" beside the
  Messenger configuration's "config/packages/" folder; a `devOnly` entry or one without processes does not count) or a
  `[program:<transport>]` pool consuming it in a supervisor file (`supervisorConfigPath()`, default none). Either source
  covers a transport; a host on the worker list overrides only `messengerConfigPath()`.
- Parallel tool calls in child processes are on by default (`AI.agentToolCallChildProcess`): the package ships the
  child's command and runs it with the project's `bin/console`; the host names another script or switches them off
  (`ddd-module-agents-tools-specialist`).
