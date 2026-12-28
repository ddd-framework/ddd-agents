# mgamadeus/ddd-agents

Status: pre-release (0.1.0-alpha). Nothing here is stable API yet.

The agentic loop for `mgamadeus/ddd`, on top of `mgamadeus/ddd-ai`: conversations, messages, compaction, the task
plan, skills and MCP metadata, purposes and done criteria, widgets and signal sources, delegation and sub-runs, the
supervisor, run claims, the decision layer, the message handlers of the loop and the MCP tool executor. Optional and
switched off by default: the voice channel (the owner talks to the agent in the application's window).

## Layout

| Path | Content |
|---|---|
| `src/Modules/Agents/AgentsModule.php` | the `DDDModule` (source and config path, public service namespaces, exclude patterns) |
| `src/Domain/AI/…` | the agent core, in the namespace `DDD\Domain\AI\…` shared with `ddd-ai` (no class name collides) |
| `src/Presentation/…` | the agent console printer, the JSON-RPC base controller `MCPController`, `MCPToolExecutorService` |
| `src/Domain/AI/…/Voice/`, `src/Presentation/…/Voice/` | the optional voice channel: a folder `Voice/` in every layer and nothing outside it (see "Voice") |
| `config/app/AI/` | the module's defaults: application names and wording, egress, persona, the tool-call child process, context retention (an application overrides a file under its own `config/app/AI/`) |
| `src/Testing/Agents/` | test hooks an application's suite extends (`AgentSurfaceSnapshotTestCase`, `AgentInstallationCheckTestCase`); they need PHPUnit and are never services |
| `tests/` | the package's own suite: unit, contract, integration (a local MariaDB) and the reference-kernel smoke test |
| `examples/` | `reference-kernel/` (a minimal host without an application) and `workers.yaml` (one consumer per transport) |
| `.claude/skills/` | the developer skills: the entry skill `ddd-module-agents-specialist` and nine topic skills |

## Words per layer

| Layer | Name |
|---|---|
| Composer, npm, repository | `mgamadeus/ddd-agents`, `@mgamadeus/ddd-agents`, `ddd-framework/ddd-agents` |
| Module class | `DDD\Modules\Agents\AgentsModule` (owned namespaces: `AgentsModule::OWNED_NAMESPACES`) |
| PHP | `DDD\Domain\AI\…` (feature folders), `DDD\Presentation\Api\Agents\`, `DDD\Presentation\Mcp\Client\Agents\`, `DDD\Presentation\Mcp\Admin\System\`, `DDD\Symfony\Commands\Agents\`; the voice channel in `…\Voice\` below `DDD\Domain\AI\{Entities,Services,Repo\DB,MessageHandlers,Exceptions}\`, `DDD\Presentation\Api\{Agents,Admin}\` and `DDD\Presentation\Mcp\Client\` |
| Config | `config/app/AI/…` (`AI.skillPackages`, `AI.accountRights`, …), skills in `config/app/AI/Skills/Agent/` and `…/System/` |
| Skills ↔ package ids | `Agent.Mandates` ↔ `agent.mandates`, `Agent.Tasks` ↔ `agent.tasks`, `Agent.TaskRunReports` ↔ `agent.taskRunReports`, `Agent.Memory` ↔ `agent.memory`, `Agent.Web.Search` ↔ `agent.web.search`, `Agent.UI` ↔ `agent.ui`, `Agent.Voice` ↔ `agent.voice`, `System.Health` / `.Issues` / `.Workers` / `.Crons` ↔ `ddd.system.*` |
| Rights | `AgentAccountRights`: `operatePlatform`, `scheduleAgentTasks`, `useAgentMemory`, `useWeb`, `useUI`; `AgentVoiceAccountRights`: `useVoice` (composed with the host's own rights object, see below) |
| Console | `app:agent:…` (the former `app:ai-agent:`, `app:ai-conversation:`, `app:ai-schedule:`, `app:ai:` names stay as aliases), `app:mcp:…` |
| npm entries | `.`, `./renderer`, `./kit`, `./widgets`, `./contract`, `./client`, `./client/testing`, `./chat`, `./preview`, `./image-render`, `./provider`, `./ui`, `./voice`, `./voice/admin` |

## Developer skills

Start with `.claude/skills/ddd-module-agents-specialist/SKILL.md`: install, wiring, the duties a host takes over
(console commands, crons, middlewares, transports) and a table that names the topic skill of every source folder —
loop, context, skills and purposes, tools, widgets, autonomy, decisions and guards, observability, voice.
`tests/Contract/DeveloperSkill*Test.php` keep the skills in step with the code (every named class exists, every file
under `src/` and `config/` has exactly one owning skill).

## Characterization test: the agent surface snapshot

An application pins what its agent is offered — skills, tool packages, tools, parameters, wire schemas, purposes,
HTTP MCP bundles — with one subclass of `DDD\Testing\Agents\Surface\AgentSurfaceSnapshotTestCase` in its own suite
(`getPinnedSurfaceFile()`, optionally `getAcceptedDifferencesFile()`, `findPurposeNames()`, `findBundleClasses()`). A
failure names each changed value by its path. The package ships its own surface
(`src/Testing/Agents/Surface/agent-package-surface.json`); with an accepted-differences file the application keeps
only where it differs from the package, so a package release rewrites neither file unless the application's own change
meets it. Per tool the document also holds its `declarations` (every attribute of the tool method but `#[MCPTool]`)
and what the application's overlay sets (`overlay`). `REGENERATE_AGENT_SURFACE_SNAPSHOT=1` writes both files. Details:
the observability skill, reference "characterization-tests".

The installation check runs as a test of the application's suite with one subclass of
`DDD\Testing\Agents\Installation\AgentInstallationCheckTestCase` (`createConsoleApplication()` for the command-name
check; fails on BLOCKING findings by default, `getFailingSeverities()` and `getCheckNamesNotFailingTheTest()` adapt
it).

## Application overrides

`DDD` resolves an overridable class through the application's same-path subclass first (`App\Domain\AI\…\X` before
`DDD\Domain\AI\…\X`), so an application customizes a service, an entity set or a repository by a subclass at the same
path under its own root namespace.

The hooks a host usually needs first: `AgentAccountRightsService::isAccountReaderOfAllAgentRows()` (who reads every
row of the agent's tables; by default the framework's admin role of any account), `AgentOwnerFacingTextTranslationService`
(the translation of the texts the module writes for the owner; by default the framework's translation keys) and
`MCPToolExecutorService::isEnvironmentWideWriteLockActive()` (refuses every tool that is no declared read; off by
default). The entry skill's override-points reference lists every hook.

**The client context.** The web client sends what the owner sees (route path, route parameters, record kind and id,
tab; each capped, an over-cap value refused with HTTP 400) with a start, a posted message and an injected signal. The
server stores it on that owner message (`AgentClientContext`) and the model reads the newest owner input's context as
one volatile line `[SIGNAL:client-context]` right before the clock — never in the cached prefix, never a transcript row.
A host turns ids into names and labels the keys in a same-path subclass of `AgentClientContextService`
(`describeRecordOfClientContext()`, `getClientContextKeyLabel()`); the default renders the keys plainly. Details: the
context skill, "What the model sees", section "The client context".

**Tokens per model call.** `config/app/AI/agentModelInputOptions.php` (and a purpose's `modelInputOptions:` map) leaves
parts of the model input out: the delegation, task-plan, `askOwner` and `findWidgets` meta tools, the widget part of
the base prompt, base prompt sections by heading, the memory rules when no memory tool is reachable, and the reachable
tool schemas before their skill is loaded. Every switch defaults to the package's behaviour, so the input stays
byte-identical until a host sets one. The default character (`config/app/AI/Prompts/AI/Agent/Character.md`) is an
example; a host replaces it with its own file at the same path. Details: the context skill, "What the model sees",
section 5.

**Private conversations.** A conversation started with `isContentPrivate` (or switched with
`AIConversation::setContentPrivate()`) stores its texts only through the application's codec: a same-name subclass of
`AIConversationContentCodecService` that encrypts, decrypts and says whether the key is available. Nothing is recorded
beside its messages (no traces, embeddings, activity lines, scorecard, request snapshots, prompt cache; its memories
stay in its space, encoded), searches and text reports leave it out, counts and costs keep it; without a key it is
locked and skipped, never written in plain text. Open conversations are unchanged. The switch changes what is written
from then on; an existing conversation's stored rows are converted open ↔ private, inside the caller's transaction, by
`AIConversationContentPrivacyChangeService::changeContentPrivacyOfConversation()` (since 3.35.0). Details: the context
skill, reference "Private conversations".

## Rights, tool texts and names a host sets by config

- **Rights.** The package asks the host's own rights object (`AIConversationEntitlementsService`) composed with the
  host's own mapping `AI.accountRights` (`AgentComposedAccountRights`): a package right the host object does not hold is
  still held through that mapping (roles, `'*'`, or `['right' => '<host right>']`). Without a mapping of the host's own,
  the package's default file grants nothing to a host with its own rights object (fail closed). A host object that implements
  `AgentAccountRightsAnsweringInterface` decides the names it answers alone. `AgentDeclaredAccountRightsService`
  lists every right the installed packages declare.
- **Per tool, by name** (`config/app/AI/toolOverlays.php`): `accountRights` (replaces the attributes, `[]` = none),
  `description`, `summary`, `parameters` (a parameter set to `false` leaves the schema and its sent value is ignored —
  for the space argument the conversation's space applies), `examples` (replaces the `@example` lines the model
  sees), `ownerFacingSubject`. A connection tool above the application-wide `AI.agentConnections`
  `capabilityLevelCeilings` needs no overlay: it is not offered and not listed as restricted
  (`#[AgentConnectionToolOperation]`; the tools skill, reference "agent-connections").
- **Agent.UI** (`config/app/AI/agentUI.php`, `config/app/AI/agentRealtimeChannel.php`): no tables; requests travel
  through the realtime port (`AgentRealtimeChannelService`: a mailbox in the shared cache read with the run state, a
  host transport optional); `openScreen` at most once per user turn by default (`maxOpenScreenPerUserTurn`), the window
  tool `setAgentWindowMode` off by default (`windowModeRequests`), the screen actions (`actOnScreen`: set URL filters,
  sort, open a row, switch a tab, press a button declared with the effect `view`; never a save, a delete or a send) off
  by default (`screenActionRequests`, at most `maxScreenActionsPerUserTurn` per user turn, default 3). The screen catalog
  of the state note reads the host's table of screens (`screenRoutes`: route pattern, area key, screen name, record
  kind; `screenRecordEntityClasses`): the record of a record screen is read with the caller's rights and named by its
  `name` or `title`; empty by default, an unlisted route is named by itself.
- **Account-level realtime read** (`GET …/realtimeMessages` of the chat controller traits): the open realtime messages
  addressed to the signed-in account (`AgentRealtimeAudience::forAccount()`, e.g. a call's ring) and the listener
  credential without a conversation — for a client that shows no conversation; same gate, expiry and target-client
  rules as the run-state read. A read that carries the query parameter `clientId` states that client's presence for
  its account (hook `stampUIClientOfAccount()`: one entry per account in the channel's shared cache, no table, written
  at most every 10 s, fresh for 25 s), so `isClientListening()` of the account audience is true while only a polling
  client is open. With a bound transport the transport answers `isClientListening()`, for the account audience too
  (`askTransportWhetherClientIsListening()`). Web: `createAccountRealtimePoll()` of `@mgamadeus/ddd-agents/ui` (its
  subscribers are told an arrived and a cleared message); the HTTP conversation client states a client id on every
  account read.
- **Voice channel provider** (`AgentVoiceChannelProvider`, tagged, autoconfigured): answers the voice channel seam of
  `AgentVoiceChannelService` without a same-path subclass. The package's own voice channel is one
  (`AgentVoiceChannelProviderService`, available only while voice can run, see "Voice"); an application with a
  channel of its own registers another. Exactly one provider is asked: an application's providers first, in
  container order, the package's own last, so an application's provider wins without a warning. Two or more
  providers of an application are a `voiceChannel` warning of `app:agent:check-installation`; the package's own is
  not counted. Without an available one: no voice channel.
- **The space argument** (`config/app/AI/agentSpaceToolArgument.php`): its name and description on the wire.
- **The task list widget** (`config/app/AI/agentTasks.php`): `taskListWidgetType`.
- **`app:agent:check-installation`** (read-only, `--format=json`, exit 1 on a blocking finding): unbound package
  skills, bindings to missing classes, package rights held by nobody, missing tables, features without their store or
  binaries, leftover config keys, unresolved command names, names that cannot be built or run another class, skill
  rights no tool requires, rights attributes outside packages, the naming lint, pending renames.
- **Renames** ship as data: `renames.json` at the package root. After an update run `vendor/bin/ddd-renames` (dry run),
  then `vendor/bin/ddd-renames --apply` (needs `mgamadeus/ddd` 3.45.0 or newer for the bin).

## Anchored spaces: a shared admin space and personal spaces

For a host without an entity of its own to anchor agent spaces on, the package ships one standard (opt-in per kind, off
by default, `config/app/AI/agentSpaceAnchors.php`): a shared space of an audience (default key `INTERNAL_ADMINS`,
members by the hook `AgentSpaceAnchorsService::isAccountMemberOfSharedAudience()`; several per account — team spaces,
one per customer — through `AgentSpaceAnchorsService::findSharedAudienceKeysOfAccount()`) and one personal space per account.
The anchors live in the table `AgentSpaceAnchors` (`app:entity:show-sql AgentSpaceAnchor`); its record columns are
reserved for record spaces of a later release.

- Members read the conversations of the shared space; a personal space is its owner's alone; update and delete of a
  conversation stay the owner's in every kind.
- `AgentConversationAgentSpacesTrait`: `GET …/agentSpaces` (grouped, `search` / `top` / `skip`, the default key,
  `isAvailable`) and `POST …/{id}/moveToAgentSpace?agentSpaceKey=&confirmSharing=` (shared → own personal; personal →
  shared only confirmed; 409 while work of the conversation runs). A start names its space with `agentSpaceKey`
  (`AIConversationStartInAgentSpacePostRequestDto`); the conversations list filters by `agentSpaceId` /
  `agentSpaceKind` (`SHARED`, `PERSONAL` — own, personal space and without a space —, `ALL`; root conversations only),
  `totalCount`, counts per space (`includeCountsByAgentSpace`) and per history chip (`includeCountsByAgentSpaceKind`),
  all under the request's `filters`; the search over all conversations takes the same filter.
- Every turn, tool body and schedule firing re-checks the space with its owner at execution; a revoked membership or a
  kind switched off refuses the work, never moves it to account level. Memories and recall never carry a personal
  conversation's content into a shared one.
- Switched on without the table, a start without a key runs at account level; a named key answers
  `403 feature_not_available`.
- Commands: `app:agent:space-anchors:ensure` (`--accountId`), `app:agent:space-anchors:list`.

Details: skill `ddd-module-agents-specialist` › references/agent-space-anchors.md; the web side (`useAgentSpaces`,
`AgentSpaceChip`): web README.

## Voice: the owner talks to the agent

Optional and off by default (`AI.agentVoice.enabled`, `config/app/AI/agentVoice.php`). The owner talks to the agent in
the application's window, and the agent can ring the owner. The browser speaks to the voice provider over WebRTC; a
worker of the application stays with the call from its start to its end, writes what was said into the conversation,
hands every request of the voice model to the real agent and speaks the agent's answer.

Switched off, an application gets no tool, no skill and no required table, and the routes it mounted answer
`403 feature_not_available`. Not part of the channel: a second medium beside the application's window, a ring on a
device without an open client, written messages to the owner. An application that has them keeps them and binds them
to the override points below.

**Switching it on:**

1. `composer require ratchet/pawl react/event-loop`: the WebSocket library of the session worker, which the package
   only suggests. Switched on without it nothing fails: the channel reads as switched off, and
   `app:agent:check-installation` names the two packages (check `voiceChannel`).
2. Copy `config/app/AI/agentVoice.php` (replaced as a whole) and set `enabled`, the provider's host, model and default
   voice, and the limits. The provider key is one environment variable the config names (default
   `AI_OPENAI_API_KEY`), never a value of a config file.
3. The call table through the schema diff; required only while `enabled` is true and `callStore` is `entity`.
4. A controller that mounts `AgentVoiceSessionsTrait` and declares `open` (and `ring`, for a "call me" button) over
   the trait's builder methods; optionally one that mounts `AdminAgentVoiceCallsTrait` (the admin list of calls).
5. The two transports and the routing of `AgentVoiceMessengerTransports` in the application's `messenger.yaml`: a
   pool for `voice_live_session` (one process per running call, a stop grace above `limits.maximumCallSeconds`,
   outbound WebSocket access to the provider) and a consumer for `voice_ring_deadline` (delayed messages). Both are
   a commented block headed "only when voice is enabled" in the Messenger template of the installation skill and in
   `examples/workers.yaml`.
6. The realtime binding carries an account audience: the ring goes to every open client of the account, and the
   transport answers whether a client of the account listens (`askTransportWhetherClientIsListening()`). Without a
   bound transport the ring arrives through the account-level realtime read, within its poll interval; that read
   states the polling client's presence, so a client that only polls is rung.
7. The right `useVoice` in `AI.accountRights`; nobody holds it by default. The skill `Agent.Voice` is bound to
   `AgentVoiceMCPPackage` by the shipped `skillPackages.php` (an application that replaced the file adds the
   line).
8. A price per session second for the provider's model in the model catalog of `mgamadeus/ddd-ai`
   (`costsPerSessionSecondInUSD`); without one the seconds land on the call and no cost is booked.
9. Web: `AgentVoiceCallProvider` (once, with the `api` and the `ringSource`), the start button, the band, the
   captions and the incoming call of `@mgamadeus/ddd-agents/voice`; the admin screens of
   `@mgamadeus/ddd-agents/voice/admin`. The provider has no `translate` prop: the texts are keys of `i18n-keys.json`
   and go through `AgentsEnvironment.texts`. The styles are part of the package's one stylesheet
   (`@mgamadeus/ddd-agents/styles.css`); colours and sizes are custom properties `--agents-voice-*`. Three peers are
   optional and loaded by `/voice/admin` alone (`@mgamadeus/ddd-admin-ui`, `@mgamadeus/ddd-web`, `lucide-react`): an
   application without the admin screens installs none of them.

Calls a dead worker left running are closed by `app:agent:reap`, with no cron line of their own; an application
command that overrides `closeStaleChannelSessions()` calls the parent.

**Routes** (`AgentVoiceSessionsTrait`; the two that name what the agent works for are declared by the application):

| Route | Declared by | Answer |
|---|---|---|
| `POST …/open` | application → `buildVoiceSessionOpenedResponse()` | `agentVoiceCall`, `sdpAnswer`, `conversationId` |
| `POST …/ring` (optional) | application → `buildVoiceCallRingingResponse()` | `callId`, `conversationId`, `ringExpiresAt`, `anyDeviceReached` |
| `POST /{callId}/answer`, `/decline` | trait | `won` and `conversationId`; `acknowledged` |
| `POST /{callId}/hangUp`, `/deviceStatus` | trait | `acknowledged` |
| `GET /{callId}` | trait | `callId`, `endedAt`, `endReason` |

| HTTP | Code | When |
|---|---|---|
| 400 | `invalid_sdp`, `call_not_answered`, `invalid_answer_token`, `no_registered_devices` | a malformed offer; `open` of a ringing call nobody answered; a token that is not this call's; `ring` while no client of the account listens |
| 403 | `feature_not_available`, `no_ai_budget`, `daily_limit_reached` | voice cannot run here, or the admission refused |
| 404 | `call_not_found`, `conversation_not_found` | not there, or not the account's |
| 409 | `call_already_running`, `already_answered` | one call per account; another client won the ring |
| 410 | `ring_expired` | the ring deadline passed |
| 502 | `provider_unavailable` | the provider did not create the session; the call is ended `FAILED` |

**The ring** is one realtime message of the type `agent.voice.ring`, keyed by the call id, addressed to the account
and expiring at the ring deadline; a client answers with `answer` and, when it won, opens the session with `open` and
the call id. A ring nobody answers ends the call `EXPIRED`, a declined one `DECLINED`, and the agent is told in the
conversation that started it. A ring starts only while a client of the account listens (`isClientListening()` of the
account audience): a bound transport answers that; without its answer a client's presence statement counts while it
is fresh (25 s), and a client states it with its run-state read or, when it shows no conversation, with the
account-level read. A ring that was answered or declined in another client, or withdrawn, stops in a polling client
with the read that finds it gone (`createAgentVoiceRingSource()` over the account realtime poll).

**What an application can replace** (each a service with a default, replaced by a same-path subclass):

| Port | Default | An application overrides it to |
|---|---|---|
| `AgentVoiceCallAdmissionService::canVoiceRunHere()` with the `protected` `isSessionWorkerLibraryInstalled()` | voice can run = `enabled` AND the session worker's WebSocket library installed. THE one place: the admission of a call start, the channel provider, the tools and their skill, the routes and `app:agent:check-installation` ask it | answer for a worker of its own that carries the calls without the package's session worker (it then also overrides `openProviderSessionForCall()` of the routes trait, which attaches the package's worker) |
| `AgentVoiceCallAdmissionService` | the right `useVoice`, the daily cap, the model-call gate of `mgamadeus/ddd-ai`; for a running call also the longest a call may last | add its own conditions for a call start and for a running call; say who pays for a call start (`findBilledAccountOfCallStart()`, also without a conversation) and for a running call (`buildSessionModelCallOfRunningCall()`, asked by the check and by the booking) |
| `AgentVoiceCallStoreService` | the store `entity`: the package's call table | map a store of its own by name (`getCallStoreClassNames()`, contract `AgentVoiceCallStore`); with the store `entity`, the ring window of a call row without a deadline in the read of the open calls (`DBAgentVoiceCalls::getRingSecondsWithoutDeadline()`, the configured `limits.ringSeconds` by default) |
| `AgentVoiceCallStartsService` | a call the agent starts rings the owner's open clients | route a call start to another medium, add a ring target; answer a target's reachability with the agent space, or as "decided when rung" so that only its ring finds out (`findRingTargetReachability()`); the device counts of a target in the ring's trace (`findSelectedDeviceCountOfRingTarget()`, `findRungDeviceCountOfRingTarget()`, unknown by default) |
| `AgentVoiceRingService` | one ring message per call to the account's open clients; its caller context is empty | say who calls: `buildCallerContext()` answers the application's same-path subclass of the value object `AgentVoiceRingCallerContext`, which names its fields in `toPayloadArray()`; name the caller label key |
| `AgentVoiceSessionContextsService` | the briefing of the voice model: instructions, the conversation so far, the delegation rules, the memories | add what it knows of the agent space; further seed rows are the set `AgentVoiceSeedInputMessages` that `buildApplicationSeedInputMessages()` of its subclass of `AgentVoiceSessionContext` returns; the standing directives come through the chat's memory port (`AgentMemoriesService`), so memories of its own are bound there once for chat and call |
| the provider adapter | `OpenAILiveVoiceProviderAdapter` | register another adapter (a subclass of `RealtimeVoiceProviderAdapter`) under `provider.adapters`; one class answers to one name; `buildSessionCreationPayload()` takes the seed rows as the set `AgentVoiceSeedInputMessages` |
| `AgentVoiceMCPPackage` | three tools on the signed-in account's calls (`startVoiceCall`, `endVoiceCall`, `getVoiceCalls`) | add arguments of its own |
| `AgentVoiceSessionsTrait`, `AdminAgentVoiceCallsTrait` | the routes; the admin list of the signed-in account's own calls (it answers `agentVoiceCalls` and `agentVoiceCallDerivedValues`, both object sets: `elements` on the wire) | a stricter access rule for voice (`authorizeVoiceSessionAccess()`); the account a ring of "call me" is started for and that owns the call, whose calls the routes that name a call then accept too (`findRingAccountOfCallRequest()`); whose calls an admin lists (`findAccountIdsOfListableVoiceCalls()`); the costs of a call (`findBookedCostsOfVoiceCall()`) |
| `stampUIClientOfAccount()`, `getAgentClientPresenceService()` (hooks of the chat controller traits) | the account-level read states the presence of a client that sends `clientId`, voice switched on or not | state none (an empty `stampUIClientOfAccount()`); keep the presences in a service of its own |

A refused call start or a refused running call carries a code (`feature_not_available`, `no_ai_budget`,
`daily_limit_reached`; a running call also `maximum_call_seconds_reached`, at `limits.maximumCallSeconds`). A running
call that is refused is told first: the model says one short goodbye (a used-up budget or daily limit is named, any
other refusal ends the call without a reason), then the worker ends the call with the refusal's end reason. Seconds
are booked by the worker, in slices of at least `limits.usageBookingMinimumSeconds`, through the session usage service
of `mgamadeus/ddd-ai`, and the same seconds onto the call.

A broken provider connection is no completed call: the worker's event channel closing without the provider's close
event, or silent for `limits.sidebandStallSeconds` (40), is re-attached once, then the call ends
`PROVIDER_CONNECTION_LOST`. A model that leaves the caller without an answer is reminded once after
`limits.providerAnswerStallSeconds` (20, prompt `AI.Voice.ProviderAnswerStalled`); still silent at
`limits.speechSilentHangUpSeconds`, the call ends `PROVIDER_STALLED`. The voice log writes a line a minute with the
event types received; the trace carries `provider.*` events. A host that reads `endReason` knows both values.

Details: the developer skill `ddd-module-agents-voice-specialist` (adopting voice with the configuration table;
routes, ring, tools and admin; call life and the session worker; override points).

## Web research: the two endpoints on the host's batch API

The web research tools (`Agent.Web.Search`) call two endpoints of the host's own batch API. A host serves them with
`WebResearchRoutesTrait` on one batch controller (`POST …/web/urlToMarkdown`, `POST …/web/perplexity/search`) and
overrides its access hook `throwForbiddenUnlessWebResearchAccessAllowed()`, which refuses every caller by default (the
host decides, e.g. a platform administrator who holds the batch role). Pages are fetched only through Core's
`GuardedHttpFetchService` and turned into markdown by Core's `HtmlMarkdownConverter`; the search asks the Perplexity
Search API with the secret `AI_WEB_SEARCH_PERPLEXITY_API_KEY` (env only) and answers 503 without it. Settings:
`AI.webSearch.routes` (read per key, a host file may leave the node out). Details: the developer skill
`ddd-module-agents-tools-specialist` (references/web-research.md).

## Memory: the store is the host port

`AI.agentMemory.enabled` (`config/app/AI/agentMemory.php`, off by default) switches the agent's memory on. Every read
and write of a memory goes through `AgentMemoryStoreService` (`DDD\Domain\AI\Services\Conversations\Memories`): the
core's directives and search, the memory tools, the curation, the embedding repair and the evaluation purge. The
default store keeps its rows in the package's table. A host with memories in rows of its own puts a same-path subclass
of the store under its root namespace, fills `AgentMemory` as the carrier (`id` = its row's id, scope = `accountId` and
an optional `agentSpaceId`) and switches memory on; it needs no package table. The methods a host store answers:

| Method | Answers |
|---|---|
| `findCurrentMemoriesForScope(int $accountId, ?int $agentSpaceId, ?string $memoryType, ?int $limit)` | the current memories of a scope, newest first |
| `findCurrentDirectivesForScope(int $accountId, ?int $agentSpaceId)` | the current directives of a scope |
| `findSimilarMemories(string $searchText, int $accountId, ?int $agentSpaceId, int $limit, ?string $memoryType)` | the nearest current memories |
| `findCurrentDuplicateOfContent(int $accountId, ?int $agentSpaceId, string $content)` | the current memory with the same content, or null |
| `persistMemory(AgentMemory)`, `embedMemory(AgentMemory)` | the write of a memory |
| `closeValidityWindow(int $targetId, int $successorId, DateTime $validTo, ?DateTime $invalidatedAt)`, `invalidateMemory(int $memoryId)` | close a row for its successor; forget a memory |
| `find(int $memoryId)` | one memory by id, under the caller's rights |
| `getEmbeddingRepairTargets()` | the tables the embedding repair covers |
| `getColumnsNotPurgedByEvalPurge()` | `table.column` => reason for the evaluation purge |

Details: the context skill, reference "Memories and standing directives", section 8.

## Goals: the register is a host port too

`AI.agentGoals.enabled` (`config/app/AI/agentGoals.php`, off by default) switches the goal register on: the owner's
goals and the agent's commitments in their service, each with a holder (`OWNER`, `AGENT`), a horizon (`VISION`,
`LONG_TERM`, `SHORT_TERM`), a status and a provenance. The skill `Agent.Goals` binds `AgentGoalsMCPPackage`
(`getGoals`, `addGoal`, `updateGoalStatus`) and `AgentGoalBlueprintMCPPackage` (`getGoalBlueprint`, offered only while
the application binds a standard goal tree); both require the right `useAgentGoals`. The rules (dedup of a restatement,
initial status, parents, transitions) live in `AgentGoalsService`; every read and write goes through
`AgentGoalStoreService` (`DDD\Domain\AI\Services\Conversations\Goals`), whose default keeps its rows in the
package's table `AgentGoals`. Code before schema: with goals on and the table missing, the tools answer "not
available" and nothing fails; the installation check names the table as a warning. A host with goals in rows of its
own puts a same-path subclass of the store under its root namespace:

| Method | Answers |
|---|---|
| `isGoalStoreAvailable()` | whether the store can read and write now |
| `findCurrentGoalsForScope(int $accountId, ?int $agentSpaceId, bool $heldOnly, ?int $limit)` | the current goals of a scope, the highest priority first |
| `find(int $goalId)` | one goal by id, under the caller's rights |
| `writeGoal(AgentGoal)` | the write of a goal row (the rules ran before) |
| `closeValidityWindow(int $targetGoalId, ?int $successorGoalId, DateTime $validTo, ?DateTime $invalidatedAt)`, `recordSuccessorOfClosedGoal(int $closedGoalId, int $successorGoalId)` | close a row; point a closed row at its successor |
| `invalidateCurrentGoalsOfScope(int $accountId, ?int $agentSpaceId)` | close every current goal of one scope |
| `getColumnsNotPurgedByEvalPurge()` | `table.column` => reason for the evaluation purge |

The standard goal tree is a port without content: a same-path subclass of `AgentGoalBlueprintProviderService` answers
`buildAssessedBlueprintForAgentSpace(Account, ?AgentSpace)` with an `AgentGoalBlueprint`. A host refuses a goal before
the write with a same-path subclass of `AgentGoalsMCPPackage` (`findReasonToRefuseGoal()`). Details: the context skill,
reference "The goal register".

## Worked records: which records a run worked on

Next to the one subject a conversation is about, every WRITE or DELETE tool call binds the records it changed (or
tried to change) as worked records: one row per conversation and record in `AIConversationWorkedSubjects`, a stamp on
the call (`ToolCall::$workedSubjects`), the routes `GET …/{aiConversationId}/workedSubjects` (chat and inspect), the
trace filter `onlySubjectEntityClass` + `onlySubjectEntityId`, and `includeWorkedOn` on the conversations of a record.
Reads and lists never bind; a call that failed after it wrote (`recordChanges` not empty) binds, as does the owner's
click on a stored step; at most 250 records per call, the rest counted (`workedSubjectsOmittedCount`). The table is
additive DDL (apply it through the schema diff, then regenerate the models); a host without it keeps working:
nothing is bound, the reads answer empty, the installation check warns. The admin conversation detail (`./admin`)
shows them in the tab "Worked records". Best practice for a host's tools (details and costs: `ddd-module-agents-tools-specialist`
› references/worked-records.md):

```php
// 1. a writing tool with an id argument
#[MCPToolEffect(MCPToolEffect::WRITE)]
#[MCPToolWorksOnSubject(Customer::class, argument: 'customerId')]
public function setCustomerNewsletter(SetCustomerNewsletterRequestDto $requestDto): CustomerResponseDto

// 2. a collective action on a list of ids
#[MCPToolEffect(MCPToolEffect::WRITE)]
#[MCPToolWorksOnSubject(SupportCase::class, argument: 'caseIds')]
public function closeCases(CloseCasesRequestDto $requestDto): CasesResponseDto

// 3. a record known only inside the tool (derived from a loaded row)
$agentToolCallProvenance->addWorkedSubject(AIConversationSubject::of(Customer::class, $payment->customerId));

// 4. a row that belongs to records: Order → Customer, Membership → Customer + Group
class Order extends Entity implements AIConversationOwnedSubjectInterface
{
    public function findOwningAIConversationSubjects(): AIConversationSubjects { /* the row's own foreign keys */ }
}
#[MCPToolEffect(MCPToolEffect::DELETE)]
#[MCPToolWorksOnSubject(Order::class, argument: 'orderId')]
public function cancelOrder(CancelOrderRequestDto $requestDto): OrderResponseDto
```

For a class that implements `AIConversationOwnedSubjectInterface` the loop loads the row BEFORE the call (the caller's
rights, the entity registry cache; so a DELETE still knows its owners), binds the owners only when the call succeeds
(a write held for the owner counts as a try), and after a call that is no DELETE asks again: an owner the row moved to
is bound as a further record. Creating a row (no id yet) points the attribute at the owning record's argument.

**Never** on list, find, search or filter tools, nor on any READ tool: a hit of a list is no work on the record. A
host's test runs `MCPToolWorksOnSubjectDeclarations::findViolations($packageClasses, $allowedSubjectEntityClasses)` and expects
an empty list. Who reads the work of every account on a record (not only their own runs) is the host's answer to
`AgentAccountRightsService::isAccountReaderOfWorkOnSubject()` (default: nobody).

## Approved orders and the owner's click on a step

A scheduled task created from 0.15.0 on runs only under an **order** its owner approved: the task and what its runs may
do without asking (mail to named recipients, a file into one folder, a post into named channels, or an application's
own action classes). The task tools store a draft and show the widget `ScheduleOrderApproval`; the schedule waits in
`PENDING_APPROVAL` until the owner approves exactly that draft (`AdminAgentSchedulesTrait`: `GET …/{scheduleId}/draft`,
`POST …/{scheduleId}/approve`; a console installer uses `AgentScheduleApprovalsService::grantOrderByConsole()`). Each
step of a run is decided by the order's permission rows; an uncovered step waits for a person, and a write without a
gate is refused unless it carries `MCPToolAllowedInManagedRun`. Schedules stored before stay legacy. Mandates and
orders are listed and revoked through `AdminAgentMandatesTrait`.

With `AI.ownerConsent.stepConfirmation.byButtonInChat` (`config/app/AI/ownerConsent.php`, off by default) a step that
needs the owner's confirmation in a chat is stored as asked (`AgentStepConfirmation`) and shown as the widget
`OwnerStepConfirmation`; the owner's click runs exactly that step (`AgentConversationStepConfirmationsTrait`). With
`AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms` as well (off by default) the card keeps its button AND the
owner's own typed agreement in the chat confirms the same stored step: at the start of the turn of the owner's next
message, while exactly one step of the conversation waits, the platform asks the owner-consent decision whether that
message agrees to it and runs it as the click would; the card then reads "Confirmed by your message in the chat". Its
lines are text keys (`OwnerConsentLine`; the package's templates in `OwnerConsentStepTexts`, listed in
`i18n/server-messages.json`). The npm package renders both widgets: `OwnerStepConfirmation` through the conversation
client, `ScheduleOrderApproval` once the host calls `registerScheduleOrderApprovalWidget` of
`@mgamadeus/ddd-agents/admin/chat-widgets` (`web/README.md`). DDL, routes and texts a host
takes over: the entry skill, reference "host-duties", section 11; the rules: the autonomy skill (mandates) and the
decisions-and-guards skill (owner consent).

## Background jobs: work that outlasts the turn

The agent can leave work running past its turn and be woken when it ends. A **background job** (`AgentBackgroundJob`,
table `AgentBackgroundJobs`) belongs to the root conversation; the platform detaches a long call after the detach
window of its model step (a sandbox command, a download, a `tool.call`), and the agent may set a wake-up itself
(`wake_me`, kind `timer`). Each job ends once and is reported once: one signal row (`BACKGROUND_JOB_ENDED`) wakes the
conversation, and the turn it opens reads the result. The agent stops a job with `stop_background_job`, sees jobs in
`check_delegations` and waits for them with `wait_for_sub_agents`; the chat shows one line per running job with a Stop.

A module plugs its own long work in through the provider port `AgentBackgroundJobProviderInterface` (tag
`ai.agent_background_job_provider`, one kind per provider). The settings live in `config/app/AI/backgroundJobs.php`
(`AI.backgroundJobs`: the window, the caps per conversation, per owner turn and per scheduled run).

A host adds:

- the tables `AgentBackgroundJobs` and `AgentBackgroundToolCalls` (required: the activity read and the trace read them);
- the transports `ai_background_jobs` (`AgentBackgroundJobCheckMessage`, four delay queues 2/5/10/30 s,
  `max_retries: 0`) and `ai_tool_call_jobs` (below), with their routing lines and consumers
  ([messenger.yaml template](.claude/skills/ddd-module-agents-specialist/templates/messenger.yaml), [examples/workers.yaml](examples/workers.yaml)); the agent then
  had eight transports (nine since 3.19.0: `ai_eval_runs`, one consumer for the eval runs started in the admin);
- `AgentConversationBackgroundJobsTrait` on its chat controller (`POST /{aiConversationId}/backgroundJobs/{agentBackgroundJobId}/stop`,
  the owner's stop of one job); the admin inspect trait answers `GET /{aiConversationId}/backgroundJobs`
  and, since 0.46.0, `GET /{aiConversationId}/runs` (every run of a background-job tool, detached or ended in its step);
- the cron line of `app:agent:reap`, whose background pass recovers lost checks, outcomes left lying, jobs past their
  deadline and lost reports.

The model, the provider port with a minimal provider, admission, stop paths and symptoms: the autonomy skill,
reference `background-jobs.md`.

## Connections that receive events (Slack)

An application that switches on AgentConnections with an adapter that receives events (Slack) adds the transport
`agent_connections_inbound` (`AgentConnectionInboundMessage`, `max_retries: 0`), its routing line
(`AgentConnectionsMessengerTransports::ROUTING_BY_MESSAGE_CLASS`) and a consumer
([messenger.yaml template](.claude/skills/ddd-module-agents-specialist/templates/messenger.yaml),
[examples/workers.yaml](examples/workers.yaml)). The inbound handler binds to that transport: without it every Slack
mention, direct message and approval button is received but never handled, and nothing reports it.
`app:agent:check-installation` reports each missing piece as an error (check `connectionsInbound`). Details: the tools
skill, reference `agent-connections.md`, section "Inbound: the transport and its worker".

Since 0.33.0 the same transport also carries `AgentConnectionThreadTurnMessage` (the debounced turn of one author in a
chat conversation; route it too). The agent then works in a released Slack channel as a colleague: it answers when it
is mentioned or meant, reads the rest along as untrusted text, takes and posts files under the application's flow rule
and works in a channel's space only for its members. The schema of 0.33.0 (columns of `AgentConnectionAddresses` and
`AgentConnectionThreads`, the table `AgentConnectionThreadMessages`) comes before the code. Details: the tools skill,
reference `slack-colleague-mode.md`.

## Tool calls that outlast the turn (`tool.call`)

A tool method that may run for minutes declares `#[MCPToolRunsAsBackgroundJob(reason)]` beside its
`#[MCPToolExecutionTimeout]`. Its gates run in the turn; the body runs in a worker of the transport `ai_tool_call_jobs`
(`AgentToolCallBackgroundJobMessage`). The turn waits at most the detach window (`AI.backgroundJobs.detachWindowSeconds`,
30 s, shared by the calls of one model step), then answers "Still running in the background as job #N …" and goes on;
the end arrives as a notification and the full result as a tool-result row of the same tool. The worker's limit is
`limitSeconds` of the attribute when given, else the tool's timeout. The package declares it on `readDocument`,
`readDocuments` (900 s as a job, 300 s in the turn) and `extractInformationFromWebPagesWithFastLLM`. The host adds the transport (`max_retries: 1`, the redelivery after a dead worker), its routing, a consumer
with `min: 1` (`examples/workers.yaml`) and the table `AgentBackgroundToolCalls`. Rules and wording: the tools skill,
references `tool-attributes.md` and `time-limits-and-parallel-calls.md`.

## Chronicle: the agent's diary per area and period

The agent keeps a chronicle when the host registers its areas: one service per area implementing
`ChronicleAreaInterface` (autoconfigured) that composes the fact sheet of a period from the database (numbers, lines,
records, attention candidates). The writer (`ChronicleWriterService`) has a model write the headline, the prose, the
attention items and the importance of each area and period (day, ISO week, month, year on the calendar of
`AI.chronicle.timezone`), then the overall entry across the areas; the daily run is a scheduled task
(`app:agent:chronicle:install-schedule`), the past is filled by `app:agent:chronicle:backfill`. The agent reads the
chronicle with the skill `Agent.Chronicle` (right `useAgentChronicle`) and in its situation block; the admin reads it
through `ChronicleNodesControllerTrait` and the screens `AgentChronicleScreen` / `AgentChronicleEntryScreen` of
`@mgamadeus/ddd-agents/admin`. Who reads which area: `AgentAccountRightsService::isAccountReaderOfChronicleArea()`.
Settings: `config/app/AI/chronicle.php`; table `ChronicleNodes`. Without an area source nothing reads or writes the
table. Details: skill `ddd-module-agents-context-specialist`, chronicle reference.

## Audit of writing tool calls

With `AI.writeToolCallAudit.enabled` every finished call of an admin-audience tool that writes, deletes or declares no
effect leaves one `AgentWriteToolCall` row (table `AgentWriteToolCalls`), refused and failed calls included (a private conversation's row keeps
the facts of the write, never its texts). Off by default: create the table first. Details: skill `ddd-module-agents-observability-specialist`.

## Environment of the package test kernel (`tests/Support/kernel`)

No env file is committed. `tests/Support/PackageTestEnvironment.php` sets every variable where the kernel is built
(`tests/bootstrap.php`, `tests/Support/bin/console.php`); key-shaped values there are the fake `test-not-a-secret`.
Order: process environment, then a git-ignored `tests/Support/kernel/.env.test` (copy `.env.dist`), then those
defaults. Nothing connects to a database unless a test reads or writes a DB entity.

| Variable | Purpose | Example format |
|---|---|---|
| `APP_ENV`, `APP_DEBUG` | Symfony environment and debug flag | `test`, `0` |
| `APP_SECRET` | Symfony's secret | any random string |
| `APP_SECURITY_JWT_SIGNING_KEY` | base key of the purpose tokens (voice answer tokens, OAuth connect states): at least 16 characters | `test-not-a-secret` |
| `PLATFORM_DB_DEFAULT_HOST`, `…_PORT` | a local throwaway database (integration tests only) | `127.0.0.1`, `3307` |
| `PLATFORM_DB_DEFAULT_DATABASE` | its schema | `ddd_agents_test` |
| `PLATFORM_DB_DEFAULT_USER`, `…_PASSWORD` | its credentials | `<your local user>`, `<your local password>` |
| `PLATFORM_DB_DEFAULT_SERVER_VERSION` | server version | `mariadb-11.8.5` |
| `PLATFORM_DB_DEFAULT_DIRECT_HOST`, `…_DIRECT_PORT` | the direct connection of the named locks (PostgreSQL only) | `127.0.0.1`, `5434` |
| `PLATFORM_DB_PRODUCTION_HOSTS` | the production allowlist of Core's guard of unreleased installs (a branch install refuses every connection without one) | `production-database.invalid` |

The settings of the run are config files of the kernel's application config root, `tests/Support/kernel/config/app/`:
the scope's driver follows `DDD_AGENTS_TEST_DRIVER` and its charset (`Base/Database.php`), the JWT hash method
(`Common/Auth.php`).

## Environment of the reference host (`examples/reference-kernel`)

No env file is committed. Copy `examples/reference-kernel/.env.dist` to `.env` (git-ignored) and fill the empty values;
a git-ignored `.env.local` overrides `.env`, and the process environment wins over both. Without a `.env` the bootstrap
loads `.env.dist`. The smoke test (`tests/Kernel/ReferenceKernelSmokeTest.php`) passes `test-not-a-secret` for every
key-shaped variable. No model provider is called: the model answers come from a recording.

| Variable | Purpose | Example format |
|---|---|---|
| `APP_ENV`, `APP_DEBUG` | Symfony environment and debug flag (never `false`: use `0`) | `prod`, `0` |
| `APP_SECRET` | Symfony's secret | any random string |
| `PLATFORM_DB_DEFAULT_HOST`, `…_PORT` | the host's database (MariaDB 11.8+ for VECTOR columns) | `127.0.0.1`, `3307` |
| `PLATFORM_DB_DEFAULT_DATABASE` | its schema | `ddd_agents_reference` |
| `PLATFORM_DB_DEFAULT_USER`, `…_PASSWORD` | its credentials | `<your local user>`, `<your local password>` |
| `PLATFORM_DB_DEFAULT_SERVER_VERSION` | server version | `mariadb-11.8.5` |
| `AI_MODEL_CALLS_OPENROUTER_API_KEY` | the provider key the model catalog names; the egress refuses to build a request while it is empty, even when the recorded transport answers | `<your provider key>` (any non-empty string for the recording) |
| `APP_SECURITY_JWT_SIGNING_KEY` | key that signs every outgoing Argus call and login token; the keys of the voice answer tokens and OAuth connect states are derived from it (a secret of at least 16 characters, never a public key) | a random string of 32+ characters |

Its settings are in `examples/reference-kernel/config/app/`: the database driver and charset (`Base/Database.php`), the
JWT hash method (`Common/Auth.php`), the demo account every request acts as (`Reference/demoOwner.php`, `accountId`).
