# Admin endpoints and views

**Reader:** host developer

Contents: what ships · mounting a trait · the traits and their access hooks · the web side (`./admin`) · the control
panel and the runtime settings · the skill catalog and its load sources · quality · schedules · connections and the
reconnect deep link · the read cache · traps · full class names

The package ships the admin backend of the agent as controller traits (one per screen) and the screens themselves as
the npm subpath `@mgamadeus/ddd-agents/admin`. The host writes one controller per trait (prefix, tag, access), mounts
the screens on its routes and answers the hooks that name its own records. Every single export of `./admin`, by area, with what it
is: [admin-exports](admin-exports.md).

## What ships

| Ships | The host writes |
|---|---|
| the controller traits in `src/Presentation/Api/Admin/` with their request and response DTOs (`…/Dtos/`) | one controller per trait: `#[Route]`, `#[Tag]`, the access hook(s) |
| the services behind them (statistics, spaces, budgets, quality, catalog usage, runtime settings, schedule administration, tool-call replay) | the hooks with an empty default: names of spaces and accounts, the usage log, budget caps |
| the screens, panels and RTK Query api factories of `./admin` | the pages that mount them, the `apiPrefix` of each api |

A list in an admin response is an object set: `{"elements": [...]}`; the `./admin` types follow that shape.

## Mounting a trait

```php
#[Route('/ai/agentControlPanel')]
#[Tag(group: 'AI', name: 'AgentControlPanel', description: 'Statistics, settings and budgets of the agent')]
class AdminAgentControlPanelController extends AdminController
{
    use AdminAgentControlPanelTrait;

    protected function throwForbiddenUnlessAgentControlPanelAllowed(): void
    {
        // return for the accounts that may see fleet-wide figures, throw ForbiddenException otherwise
    }
}
```

Every route of a trait calls its access hook first. The hooks of the oversight traits **refuse by default**: a
mounted trait without the override answers 403 on every route. The hook complements the firewall
(`access_control`), it does not replace it.

**Operator-only traits behind a general gate.** The quality view (`AdminAgentQualityTrait`), the eval runs
(`AdminAgentEvalsTrait`), and the sandboxes and browser sessions of their packages (`SandboxesControllerTrait`,
`BrowserSessionsControllerTrait`, whose hooks are empty by default) read or act across every account: they are for the
operators only. A host that mounts one behind its general agent gate opens it to every agent user.
`app:agent:check-installation` reports it (check `oversightAdminTraits`,
`AgentOversightAdminTraitsInstallationCheckService`): for every controller of the routes that mounts such a trait it
calls the access hook with probe accounts (only the role `login`, only the role `admin`, and an account that may use
the agent without the oversight right: its roles in `oversightAgentUserProbeRoleNames` of
`config/app/AI/installationCheck.php`, or `buildAgentUserProbeAccountsWithoutOversightRight()`; without it one WARNING
names the uncovered case) and warns when one passes (the empty default included: then only `access_control` guards the path) or when the hook
cannot be called outside a request (the finding names the trait and the access it needs). A host whose oversight role
is another lists the trait (short or class name) in `acceptedOversightAdminTraits` of
`config/app/AI/installationCheck.php`, and `probeAccounts` for the uncovered case (an accepted name is not reported, so
a suite that fails on WARNING gets green); its own oversight traits join through a
same-path subclass (`buildOversightAdminTraits()`).

## The traits and their access hooks

| Trait | Routes (below the host's prefix) | Access hook (default) |
|---|---|---|
| `AdminAgentControlPanelTrait` | `GET /statistics`, `GET /statistics/toolResponseSamples`, `GET /settings`, `POST /settings`, `GET /spaces`, `GET /budgets` | `throwForbiddenUnlessAgentControlPanelAllowed()` (refuses); storing settings also `throwForbiddenUnlessAgentRuntimeSettingsChangeAllowed()` (empty: whoever reads may change) |
| `AdminAgentConversationsInspectTrait` | `GET /list`, `GET /metrics`, one conversation, its trace, delegations, background jobs (`GET /{aiConversationId}/backgroundJobs`, newest first, at most 200; empty at the trace level RESULT), file changes and their diff, sandbox, compaction nodes, a message's context composition, sent payload, text, a tool call's result; for the read-only transcript a stored step, the running turn's activity and the realtime grant (section "Read-only conversation views and the live view"); the workspace view: `GET /{aiConversationId}/workspaceFiles` (`getInspectedAgentConversationWorkspaceFiles()`, the conversation's files with downloads, state, round and step: `AgentInspectConversationFilesPage`) and `GET /{aiConversationId}/runs` (`getInspectedAgentConversationRuns()`, the runs of the background-job tools, detached or in their step: `AgentInspectRunsPage`), both empty at RESULT | `throwForbiddenUnlessAgentInspectAllowed()`; the debug level `throwForbiddenUnlessInspectDebugLevel()`; the realtime grant `buildInspectRealtimeTokenResponse()` (404) |
| `AdminAgentConversationsDriveTrait` | `POST /{id}/drive`, `/truncate`, `/runSettings`, `/toolCalls/{messageId}/replay`, `/stop`, `/cancel` | `throwForbiddenUnlessAgentDriveAllowed()` |
| `AdminAgentQualityTrait` | `GET /summary`, `GET /failures`, `GET /evalRuns`, `GET /evalRuns/{evalRunId}`, `POST /evalCases` | `throwForbiddenUnlessAgentQualityAllowed()` (refuses) |
| `AdminAgentEvalsTrait` (3.19.0) | `GET /suites`, `POST /estimates`, `POST /runs` (201), `GET /runs/active`, `GET /runs/{evalRunId}/progress`, `POST /runs/{evalRunId}/stop`, `GET /runs/{evalRunId}/followUpSelection?kind=REST\|REPEAT`, `GET /cases/{evalCaseId}/followUpSelection` (section "Eval runs") | reads `throwForbiddenUnlessAgentEvalsAllowed()` (refuses); start and stop `throwForbiddenUnlessAgentEvalRunStartAllowed()` (refuses) |
| `AdminAgentSchedulesTrait` | `GET /list` (`scope=all`), `POST /create`, `GET /runPurposes`, `GET /{scheduleId}/runs`, `GET /{scheduleId}/draft`, `POST /{scheduleId}/draftOrder`, `POST /{scheduleId}/approve`, `POST /{scheduleId}/pause`, `/resume`, `/runNow`, `/update`, `DELETE /{scheduleId}` | `throwForbiddenUnlessAgentSchedulesAllowed()` (refuses); fleet view `isAgentSchedulesFleetViewAllowed()` (false); a new schedule's agent space `findAgentSpaceIdOfNewAgentSchedule()` (null = none), its last word `prepareAgentScheduleCreation()` |
| `AdminAgentMandatesTrait` | `GET /list` (`scope=all`, QueryOptions `filters`/`orderBy`), `POST /{mandateId}/revoke` | `throwForbiddenUnlessAgentMandatesAllowed()` (refuses); fleet view `isAgentMandatesFleetViewAllowed()` (false) |
| `ChronicleNodesControllerTrait` | `GET /areas`, `GET /list` (QueryOptions), `GET /{chronicleNodeId}`: the agent's chronicle, read-only | `throwForbiddenUnlessChronicleAccessAllowed()` (empty: the rows' rights restrict); details: `ddd-module-agents-context-specialist`, chronicle reference |
| `AdminAgentSkillCatalogTrait` | `GET /skills`, `GET /tools/{toolName}`, `GET /sharedBlocks`, `GET /purposes`, `GET /skillLoadCounts`, `GET /skillLoadSources` | `throwForbiddenUnlessAgentSkillCatalogAllowed()` (refuses) |
| `AdminAgentConnectionsTrait`, `AdminAgentConnectionDrivesTrait` | the connections, connect flows, approvals; drive roots, their releases and the FILES level of each root (`POST /driveRoots/{driveRootId}/filesLevel`) | `throwForbiddenUnlessConnectionsAccessAllowed()`; details: `ddd-module-agents-tools-specialist`, agent-connections reference |
| `AdminAgentConnectionMailSignaturesTrait` (0.43.0) | the section "Signature" of a mail connection: `GET connections/{connectionId}/mailSignatures`, `POST …/mailSignatures/set`, `…/revert`, `…/settings`, `…/loadFromProvider`, `…/testMail` (section "Connections and the reconnect deep link") | `throwForbiddenUnlessConnectionsAccessAllowed()` (through `requireConnectionsAccount()`) |
| `AdminAgentConnectionChatConversationsTrait` | the chat conversations of a connection, one conversation with its renderings; for the read-only transcript a stored step, the running turn's activity and the realtime grant (section "Read-only conversation views and the live view") | `throwForbiddenUnlessConnectionsAccessAllowed()` (through `requireConnectionsAccount()`); the realtime grant `buildChatConversationRealtimeTokenResponse()` (404); the answerer's name `findChatConversationAccountLabels()` (none) |
| `AdminAgentVoiceCallsTrait`, `AdminAgentVoiceSamplesTrait` | the calls and the voice samples | `ddd-module-agents-voice-specialist` |

The trace, inspect and drive routes are explained in `ddd-module-agents-observability-specialist`
(turn-trace-and-inspect, control-panel-and-admin-drive).

## The web side (`./admin`)

`@mgamadeus/ddd-agents/admin` exports the screens (`AgentControlPanelScreen`, `AgentConversationsScreen`,
`AgentConversationDetailScreen`, `AgentQualityScreen`, `AgentQualityEvalRunScreen`, `AgentEvaluationScreen`, `AgentEvalRunStartScreen`, `AgentEvalRunScreen`, `AgentSkillCatalogScreen`,
`AgentConnectionsScreen`, `AgentConnectionAccountScreen`, `AgentChronicleScreen`, `AgentChronicleEntryScreen`), the panels (`AgentSchedulesPanel`, `SkillLoadSourcesPanel`,
`SkillPurposesPanel`, `SharedBlocksPanel`, `ContextCompositionPanel`, `SentPayloadPanel`, …) and one api factory per
trait: `createAgentControlPanelApi`, `createAgentInspectApi`, `createAgentInspectContextApi`, `createAgentQualityApi`, `createAgentEvalsApi`,
`createAgentSchedulesApi`, `createAgentSkillCatalogApi`, `createAgentConnectionsApi`, `createAgentChronicleApi`, each with a
`createStatic…Api` twin for tests and previews. A factory takes the host's RTK Query api (`baseApi`) and the prefix
the host mounted the trait under (`apiPrefix`, no trailing slash); a screen takes the hooks as `api`.

The admin entry alone loads the optional peers `@mgamadeus/ddd-admin-ui` and `@mgamadeus/ddd-web` (the version
ranges are the peer ranges of the package's `package.json`); texts are keys of the package's `i18n-keys.json`.

### The page head and the agent's menu

The list screens that draw their own page head (`AgentConversationsScreen`, `AgentVoiceCallsScreen`,
`AgentControlPanelScreen`, `AgentQualityScreen`, `AgentSkillCatalogScreen`) take the optional props `title`, `description`,
`headerActions` and `belowHeader`: a node drawn right under the head, before the screen's own content (its figures,
its section tabs), in `[data-slot="screen-below-header"]`, placed like `PageFrame`'s `belowHeader` on every screen: 12 px
under the head, 24 px over the screen's first block, so route tabs keep their place between a host's own `PageFrame`
pages and the packaged screens. A host puts its route tabs there; never into `description`.

The recommended menu of the agent, ordered by what an entry is about — one thing, one place:

| Entry | Route tabs under the head (`belowHeader`) |
|---|---|
| Conversations | mine · all · Slack · calls (`AgentConversationsScreen`, `AgentVoiceCallsScreen`) |
| Tasks | scheduled · mandates · all schedules (`AgentSchedulesPanel` on a page of its own) |
| Connections, General settings, Chronicle, Control centre, Skills, Quality | — |

Whose a thing is and which channel it came through are tabs, not menu entries. In the host's navigation the entry is a
group below the agent's group, drawn as one entry; its pages share the tabs (`EntityTabs`). A control centre without
`schedulesApi` shows no schedules tab: the schedules live under Tasks.

`@mgamadeus/ddd-agents/admin/connections-api` (subpath `./admin/connections-api`) holds the connections without their screens: `createAgentConnectionsApi`
(and its static twin, route table and tag), the wire types, the values and pure rules (`AGENT_CONNECTION_LEVELS`,
`parseAgentConnectionLevels()`, `canManageAgentConnection()`, `filterAgentConnections()`, …, source
`agent-connection-values.ts`, re-exported by `agent-connection-format.ts`) and the OAuth return helpers
(`resolveAgentConnectReturn()`, …). It loads `@mgamadeus/ddd-admin-ui/logic/pure` alone and loads in Node: a host
with its own connection UI, a worker or a test imports it instead of `./admin`.

`@mgamadeus/ddd-agents/connections/pure` (subpath `./connections/pure`) holds the request builders
(`buildAgentConnectionsRequests()`, source `agent-connections-requests.ts`, each request an `AgentConnectionsRequest`:
url with query string, method, body), the wire types, the values, the team-share rules of released drive roots
(`agentConnectionDriveTeamShareFilesLevelChoicesUnder()`, `isAgentConnectionDriveTeamShareAsConnection()`,
`AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS`, `AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION`; source
`agent-connection-team-share.ts`) and the OAuth return helpers, and imports no package
at all, type-only imports included (`_connections-pure-entry.spec.ts` walks its import graph). A host that installs no
admin-ui sends the requests with its own client. The three entries hand out the same bindings.

## Read-only conversation views and the live view

The inspection's tab "Conversation" (`AgentConversationDetailScreen`) and one Slack conversation
(`AgentConnectionChatConversationView`) show their messages with the agent chat's own renderer, read-only: markdown,
every widget of the registry (no "older content is hidden" window), the person's files as `AttachedFiles` tiles through
the host's `FilePreviewSource` (under the reader's own drive rights), an `OwnerStepConfirmation` with its stored
outcome ("Run by Ann · 09.12. 10:42", "View only" in place of Run and Discard), the Slack envelope of a chat turn as a
chip of its origin (the raw envelope only with debug on). A running turn is followed live: "Nova is working · running
for 0:42", its step lines and the background jobs whose end is not reported yet. No write is reachable from these
views: the widgets read through a read-only conversation client that refuses every write.

**Routes (all GET, read-only).** Every route calls the view's access hook first, then resolves the conversation inside
the reader's scope; a conversation outside it, a step of another conversation and a DIRECT chat conversation of another
person answer 404.

| Trait method | Route | Answer |
|---|---|---|
| `AdminAgentConversationsInspectTrait::getInspectedAgentConversationStepConfirmation()` | `GET /{aiConversationId}/stepConfirmations/{stepConfirmationId}` | `AIConversationStepConfirmationGetResponseDto` with `answeredByName` (the host's label of `findInspectAccountLabels()`) |
| `AdminAgentConversationsInspectTrait::getInspectedAgentConversationActivity()` | `GET /{aiConversationId}/activity` (`turnMessageId`) | `AIConversationActivityGetResponseDto`: step lines without a narrator call, run state, open background jobs, and (0.46.0) the live-strip facts: phases of the running calls, start and step count of the turn, files in the scan, the task plan's progress; lines and jobs empty at the trace level RESULT |
| `AdminAgentConversationsInspectTrait::getInspectedAgentConversationRealtimeToken()` | `GET /{aiConversationId}/realtimeToken` | `AdminAgentConversationRealtimeTokenGetResponseDto` from `buildInspectRealtimeTokenResponse()`; 404 by default |
| `AdminAgentConnectionChatConversationsTrait::getAgentConnectionChatConversationStepConfirmation()` | `GET connections/{connectionId}/chatConversations/{conversationId}/stepConfirmations/{stepConfirmationId}` | the step with `answeredByName` (`findChatConversationAccountLabels()`) and `answeredVia` (`BUTTON` / `TEXT` of the chat's answer, `AgentConnectionChatConversationsService::findAnswerWayOfStep()`) |
| `AdminAgentConnectionChatConversationsTrait::getAgentConnectionChatConversationActivity()` | `GET connections/{connectionId}/chatConversations/{conversationId}/activity` (`turnMessageId`) | as the inspection's activity, without a trace level: the conversation's readers see every turn's tools in its turn traces already |
| `AdminAgentConnectionChatConversationsTrait::getAgentConnectionChatConversationRealtimeToken()` | `GET connections/{connectionId}/chatConversations/{conversationId}/realtimeToken` | from `buildChatConversationRealtimeTokenResponse()`; 404 by default |

One Slack conversation (`GET connections/{id}/chatConversations/{conversationId}`) also answers `renderings`
(`AgentConnectionChatMessageRenderings`, built by `AgentConnectionChatConversationsService::buildMessageRenderings()`;
empty where the text is hidden), `aiConversationId` and `isRunning`. The activity is
`AgentConversationInspectService::findReaderActivity()` (an `AgentReaderActivity`): looking costs no model call and
stamps no reader, so the turn narrates nothing for an admin (`ddd-module-agents-observability-specialist`,
turn-trace-and-inspect, section 9).

**What the host provides.**

| Part | Without it |
|---|---|
| `throwForbiddenUnlessAgentInspectAllowed()` / `throwForbiddenUnlessConnectionsAccessAllowed()` (already needed for the screens) | 403 |
| `buildInspectRealtimeTokenResponse(AIConversation)` and `buildChatConversationRealtimeTokenResponse(int $aiConversationId)`: a short-lived READ grant of the conversation's change-signal node in the host's realtime transport (e.g. a custom token of a realtime database), `token`, `path`, `conversationId` (the root of the delegation tree), `expiresInSeconds` | 404: the views read at an interval while a turn runs |
| on the web, `subscribeToConversationChanges` of the read-only client (`createAgentInspectReadClient`, `createAgentConnectionChatReadClient`) over `readAgentInspectRealtimeToken()` / `readAgentConnectionChatRealtimeToken()` | no "Live" mark, polling |
| `findChatConversationAccountLabels(int[])`: the same labels as `findInspectAccountLabels()` | the Slack card says that the step was answered, without a name |
| `describeAnswerVia` of `createAgentConnectionChatReadClient` (words for `BUTTON` / `TEXT`) | the card names no way |
| the `--agents-*` mapping around the transcript (`transcriptFrameAttributes`) and `--agents-read-only-note-bottom` above a floating composer of its own | the package defaults |

**The realtime grant is the change signal only.** It carries ids and a status (`ddd-module-agents-widgets-specialist`,
realtime-and-push); the content is read through the routes above and their rights. The grant must name the
change-signal node of that conversation alone, read-only, never a node an owner's client writes or reads payloads from:
never the listener credential of the typed realtime channel (`AgentRealtimeChannelService::issueListenerCredential()`),
never an account's or a conversation's mailbox (client tool requests and rings travel there). The package's defaults
refuse; the grant is the host's code.

**Names.** `answeredByName` comes with text-direction and invisible characters written as code points
(`UnsafeNameCharacters::escapeUnsafeNameCharacters()`); Slack author names are escaped the same way in the envelope.
The envelope chip is a reading aid: a person's text is written into the envelope as it is, so a line of it shaped like
a message start of the same channel still parses as a message (the model reads the same text).

## The control panel and the runtime settings

The statistics, spaces and budgets count one population (`AgentConversationPopulation::ofCurrentEnvironment()`):
the conversations of the process's environment, evaluation runs left out. What the package cannot know comes from
hooks with an empty default: `findAIUsagePerBucket()`, `findAICostPerBucketByOrigin()`, `describeAgentSpace()`,
`findKindOfAgentSpace()`, `describeOwnerOfAgentSpace()`, `findTimezoneOfAgentSpace()`, `findAgentBudgets()`,
`findBudgetAccountLabels()`, `describeAgentRuntimeEnvironment()`, `findRequestSnapshotRetentionDays()`. An empty hook
shows its part empty. The figures themselves: `ddd-module-agents-observability-specialist`, control-panel-and-admin-drive.

The costliest conversations of the statistics show another account's title, account and space only to a reader of
other accounts' conversation details (`AgentControlPanelStatisticsService::isReaderOfOtherAccountsConversationDetails()`,
default a reader of all agent rows) or of that conversation; the cached statistics are kept per reader partition
(`buildAgentControlPanelStatisticsReaderPartitionKey()`: one entry for those readers, else one per account).
A host whose `isAccountReaderOfAllAgentRows()` is wide (true for every agent user) must override the hook with its oversight right, otherwise every agent user sees other accounts' titles again.

Private conversations (`ddd-module-agents-context-specialist` › private-conversations) count in every figure, cost and
usage of the control panel; their titles are not shown (a locked one shows none). The quality failures, the
tool-result samples and the evaluation-case draft leave them out (`AgentConversationPopulationScope::buildMembershipConditionSql()`
with `$excludesPrivateConversations`), and no text of one is copied into a draft.

**Runtime settings** (`AgentRuntimeSettingsService`, table of `AgentRuntimeSetting`, one row per environment; change
record `AgentRuntimeSettingChange`, read with `AgentRuntimeSettingChangesService::findNewestChangesOfEnvironment()`):
the values an operator changes for every NEW conversation of one environment without a release —
`defaultModelName`, `compactionTriggerTokens`, `storeRequestSnapshot`, `decisionModelEnabled` (the kill switch of the
decision sites), `defaultReasoningEffort`, `reasoningEffortCeiling` (`AgentRuntimeSettingsValues`; null = the
configured default).

- They act only at creation: `applyToNewConversation()` stamps them on the new conversation
  (`RunSettings::$runtimeSettingsStamp`), each only where the conversation holds no value of its own (a model picked for
  the start, a purpose's context budget, an admin's or an evaluation's switch). No turn reads the table; a running
  conversation keeps its stamp; a delegation child takes its parent's.
- `POST /settings` stores every value as sent (an omitted one goes back to its default) and records each change with
  the signed-in account. A value outside the allowed set answers 400 (`validateValues()`).
- The tables are optional and fail-safe: a missing table, an empty row or a failing read means "no runtime settings"
  (logged once per process); `isSettingsTableAvailable()` tells the screen. The values are cached per process and in
  the cache group for `SETTINGS_CACHE_SECONDS` (30 s): another process sees a change within that time.

## The skill catalog and its load sources

`GET /skills`, `/tools/{toolName}`, `/sharedBlocks` measure the catalog (`AISkillCatalogDocService`;
`ddd-module-agents-skills-and-purposes-specialist`, catalog reference). The usage reads take `from` / `to` (default
the last `DEFAULT_SKILL_USAGE_DAYS`, 14) and run on `AISkillCatalogUsageService`:

| Route | Answer | Read from |
|---|---|---|
| `GET /purposes` | the registered purposes with their run count and finish rate | the conversations started with a purpose |
| `GET /skillLoadCounts` | how often the chat model asked for each skill (`AISkillCatalogSkillLoadCounts`, at most `MAX_COUNTED_SKILL_LOAD_CALLS` calls, `isTruncated`) | the `load_skills` calls, through the generated tool columns of the message table |
| `GET /skillLoadSources` | per skill: `preloadCount` (first preload pass), `subPassPreloadCount` (follow-up pass under a preloaded root), `modelLoadCount` (the chat model's own loads), `preloadUsedCount` / `preloadUnusedCount` (`AISkillCatalogSkillLoadSources` of `AISkillCatalogSkillLoadSource`) | the `skillPreload` decision events that were applied and the `preloadOutcome` turn events (at most `MAX_COUNTED_SKILL_LOAD_EVENTS`, 100 000, newest first; `isTruncated`), plus the load counts above |

`findSkillLoadSources()` reads only the needed JSON fields of the turn events through the SQL dialect (MariaDB and
PostgreSQL) and builds the set with `AISkillCatalogSkillLoadSources::fromTurnEventRowsAndModelLoadCounts(AISkillCatalogTurnEventRows, ?AISkillCatalogSkillLoadCounts)`.
Without the generated tool columns the model loads are left out and the preload figures stay; when the turn events
cannot be read at all the route answers an empty set with `isLoadSourceDataAvailable` false. The used/unused figures
exist only for turns whose outcome the package recorded (`AgentPreloadOutcomeRecorderService`,
`ddd-module-agents-decisions-and-guards-specialist`).

Web: `useSkillLoadSourcesQuery` of `createAgentSkillCatalogApi`, the card `SkillLoadSourcesPanel` (props `api`,
`period`; collapsed at `SKILL_LOAD_SOURCES_COLLAPSED_ROW_COUNT` rows) and `isSkillPreloadCandidate()` — a skill the
chat model loaded itself while no preload brought it in the period, the candidates for a preload rule.

## Quality

`AdminAgentQualityTrait` reads the figures of a period, the failures grouped by kind, the stored evaluation runs
(`AgentEvalSuiteRun`, `AgentEvalSuiteCase`) and drafts an evaluation case from a stored turn (`POST /evalCases`).
Nothing is written: the draft comes back as JSON, and keeping it as a fixture file is a step in the host's repository
(fixture format: `ddd-module-agents-observability-specialist`, evaluation-fixtures).

Since 3.19.0 a run summary of `GET /evalRuns` and `GET /evalRuns/{evalRunId}` (`AgentQualityEvalRunSummary`) also
carries `status` (FINISHED for a row without one), `endReason`, `origin`, `startedByAccountId`, `maxCostInUSD`,
`estimatedCostInUSD`, `totalCostInUSD`, `runCosts` (by part), `casesNotRun`, `casesSkipped`, `casesWithoutVerdict` and
`followUpOfEvalRunId`; `casesJudged` leaves out the cases not run and the skipped ones. `isGreen`
(`AgentQualityEvalRunSummary::isSuiteRunGreen()`) is true only for a run that ended FINISHED (or a row without status)
with judged cases and none FAIL, ERROR or NO_VERDICT, so a green run has a pass rate of 1; a stopped, aborted or
still active run is never green. The newest run of
`GET /summary` (`latestEvalRun`) is the newest FINISHED one (never a running, stopped or aborted run). The verdict
filter of `GET /evalRuns/{evalRunId}` also takes `NOT_RUN`, `SKIPPED` and `NO_VERDICT`.

## Eval runs

`AdminAgentEvalsTrait` starts, watches and stops eval runs (mounted like the others, e.g. on `/ai/agentEvals`). What
runs where, the gates, the worker and the reaper: `ddd-module-agents-observability-specialist`,
building-evaluation-in-the-host › "Eval runs in the admin". The reads call the reaper first. Every JSON key below is a
public property of the named class.

| Route | Body / query | Answer |
|---|---|---|
| `GET /suites` | — | `AdminAgentEvalSuitesGetResponseDto`: `suites` (`AgentEvalSuiteCatalogEntries`: `{elements: [{suiteName, taskKind, flavors[], isDefault, caseCount, writingCaseCount, unreadableReason, cases: {elements: [{caseId, fixtureName, skillName, access, writes}]}}]}`), `environment` (`AgentEvalRunEnvironment`: `stage`, `runSlot`, `jobColumnsAvailable`, `usageLogEnabled`, `writeCasesRefusalReason`, `maxProcesses`, `defaultModelName`, `defaultJudgeModelName`, `defaultDriverModelName`, `defaultCaseRunCostInUSD`, `capPresetPercents[]`, `maxCapInUSD` (the highest cap a start accepts, null = none), `estimateTolerancePercent`, `startClaimTimeoutSeconds`, `heartbeatStaleSeconds`), `activeRun` (the run, or null) |
| `POST /estimates` | `{selection}` (`AgentEvalRunSelection`: `suites[]`, `modelNames[]` (empty = the default model; `default` beside named ones), `flavors[]` (empty = both), `caseIds[]`, `skill`, `judgeModelName`, `driverModelName`, `caseRuns` (`{elements: [{suite, caseId, modelName, flavor}]}` or null)) | `AdminAgentEvalEstimatePostResponseDto`: `selection` (normalized), `estimate` (`AgentEvalRunEstimate`: `selectionSignature`, `plannedCaseRuns`, `writingCaseRuns`, `skippedCaseRuns`, `writeCasesRefusalReason`, `costInUSD`, `rangeMinInUSD`, `rangeMaxInUSD`, `rangeRunCount`, `estimatedSeconds`, `maxProcesses`, `lines` (`{elements: [{part, modelName, caseRuns, unitCostInUSD, costInUSD, unitSource, measuredCaseRuns, assumedCaseRuns, defaultCaseRuns}]}`), `capPresets` (`{elements: [{percentAboveEstimate, capInUSD}]}`), `blockers` (`{elements: [{code, message}]}`), `isHistoryReadable`, `defaultCaseRunCostInUSD`, `maxCapInUSD`, `stage`, `estimatedAt`) |
| `POST /runs` | `{selection, maxCostInUSD, confirmedEstimatedCostInUSD, followUpOfEvalRunId}` | 201 `AdminAgentEvalRunResponseDto`: `evalRun` (`AgentEvalSuiteRun`, PREPARING). Refused: 422 `{error, refusalCode, estimate}` (`AgentEvalRunStartRefusedException`: `eval_run_schema_missing`, `usage_log_off`, `cap_missing`, `nothing_to_run`, `unknown_suite`, `unknown_model`, `estimate_above_maximum_cap`, `cap_above_maximum`, `cap_below_estimate`, `estimate_changed`), 409 `{error, refusalCode: eval_run_already_running, evalRunId, origin, startedByAccountId, startedAt, status}` (`AgentEvalRunAlreadyRunningException`) |
| `GET /runs/active` | — | `AdminAgentEvalActiveRunGetResponseDto`: `evalRun` (or null) |
| `GET /runs/{evalRunId}/progress` | — | `AdminAgentEvalRunResponseDto`: `evalRun`; 404 `eval_run_not_found` |
| `POST /runs/{evalRunId}/stop` | — | `AdminAgentEvalRunResponseDto`: `evalRun` (STOPPED / START_CANCELLED, or STOPPING); 404 `eval_run_not_found` |
| `GET /runs/{evalRunId}/followUpSelection` | `kind` = `REST` or `REPEAT` | `AdminAgentEvalFollowUpSelectionGetResponseDto`: `kind`, `selection`, `caseRunCount` (null for a selection by filters), `emptyReasonCode` and `emptyReason` when it names no case run (`nothing_left`, `no_cases`, `cases_without_suite`: `AgentEvalSuiteRunJobsService::findFollowUpEmptyReasonCode()`, `findFollowUpEmptyReasonText()`), `followUpOfEvalRunId`; 400 for another kind |
| `GET /cases/{evalCaseId}/followUpSelection` | `evalCaseId` = the stored case's id | the same, `kind` `CASE` (a case without its suite takes it as in a repeat of its run; one that stays without: no case run, `cases_without_suite`); 404 `eval_case_not_found` |

`evalRun` (`AgentEvalSuiteRun`) carries the stored columns: `id`, `command`, `suiteLabel`, `host`, `startedAt`,
`finishedAt`, the counts (`casesTotal`, `casesPassed`, `casesFailed`, `casesErrored`, `casesNotApplicable`,
`casesFailedAsExpected`, `casesNotRun`, `casesSkipped`, `casesWithoutVerdict`, `casesPlanned`), `totalCostInUSD`,
`runCosts`, `runOptionsJson`, `logDirectoryName`, `status`, `endReason`, `origin`, `startedByAccountId`,
`stopRequestedAt`, `stopRequestedByAccountId`, `heartbeatAt`, `activeRunSlot`, `maxCostInUSD`, `estimatedCostInUSD`,
`costEstimate` (the estimate above), `selection`, `selectionSignature`, `progress` (`AgentEvalSuiteRunProgress`:
`takenAt`, `phase`, `casesPlanned`, `casesFinished`, `casesPassed`, `casesFailed`, `casesErrored`,
`casesNotApplicable`, `casesNotRun`, `casesSkipped`, `casesWithoutVerdict`, `casesQueued`, `casesRunning`,
`runningCaseRuns`, `queuedCaseRuns`, `costSoFarInUSD`, `chargedCostInUSD`, `runCosts`, `projectedCostInUSD`,
`maxCostInUSD`; `casesFinished` counts the case runs with a verdict, not the ones not run or skipped; `costSoFarInUSD`
is measured plus charged, `chargedCostInUSD` the charged part of it), `stage`, `followUpOfAgentEvalSuiteRunId`,
`changeHistory`. Date-times (`startedAt`, `heartbeatAt`, `takenAt`, …) are UTC without a zone; the web reads them with
`wireMomentOf()`. Poll `/progress` while `status` is
PREPARING, RUNNING or STOPPING; the progress is written every 5 s.

### The web side of the eval runs (`./admin`)

`createAgentEvalsApi({ baseApi, apiPrefix })` injects the routes above (tag `AGENT_EVALS_TAG`; start and stop also
invalidate the quality's run list) and returns `useEvalSuitesQuery`, `useEvalEstimateMutation`,
`useStartEvalRunMutation`, `useActiveEvalRunQuery`, `useEvalRunProgressQuery`, `useStopEvalRunMutation`,
`useEvalFollowUpSelectionQuery`. The active run and the progress poll on their own every
`EVAL_RUN_POLLING_INTERVAL_MS` (4 s) while the run is PREPARING, RUNNING or STOPPING and stop at an end state
(`withEvalRunPolling`). `createStaticAgentEvalsApi` answers fixed data. The host mounts three routes and passes the
agent's display name as `agentName` (the package names no agent, suite or model):

| Screen | Route (example) | Props beside the apis |
|---|---|---|
| `AgentEvaluationScreen` (`qualityApi`, `evalsApi`) | `…/quality/evaluation` | `evalRunStartHref`, `buildEvalRunHref`, `describeModelName`, `describeAccount`, `title` / `description` / `headerActions` / `belowHeader`, `urlStateAdapter` (`AGENT_EVALUATION_URL_KEYS`), `pageSize` |
| `AgentEvalRunStartScreen` (`evalsApi`) | `…/quality/evaluation/start?followUpKind=REST&followUpOf=3421` | `modelNames` (the catalog names the host offers beside the stage's default), `describeModelName`, `describeStage`, `describeAccount`, `followUp` or the URL (`AGENT_EVAL_RUN_START_URL_KEYS`), `buildEvalRunHref`, `onEvalRunStarted`, `usageLogSettingsHref`, `estimateDelayMs` |
| `AgentEvalRunScreen` (`qualityApi`, `evalsApi`) | `…/quality/evaluation/runs/{evalRunId}` | `evalRunId`, `buildEvalRunStartHref(followUp)`, `canStopRun`, `buildConversationHref`, `describeModelName`, `describeAccount`, `backLink`, `urlStateAdapter` (`AGENT_EVAL_RUN_URL_KEYS`) |

A follow-up (rest run, repeat, one case) travels as a reference, never as a selection in the URL:
`agentEvalFollowUpUrlValuesOf({ kind: "REST", evalRunId })` → `followUpKind`, `followUpOf`; the start screen reads
the selection with `useEvalFollowUpSelectionQuery` and starts with `followUpOfEvalRunId`. The start screen's gate is
`evalStartBlockersOf()` (`eval-cap.ts`, pure): a run holds the slot, job columns missing, cost log off, nothing
chosen, no estimate yet, the estimate's blockers, the cap missing, not an amount or below the cost to cover
(`evalCostToCoverOf`: the estimate or the top of the range); the confirmation sends the shown estimate as
`confirmedEstimatedCostInUSD`. A 409 shows the already-running banner with the running run's link; a 422 shows its
sentence and takes the fresh estimate. `AgentQualityEvalRunScreen` keeps its props and renders `AgentEvalRunScreen`
(`api` is its `qualityApi`; with `evalsApi` it is live). The blocks `EvalCostBreakdown`, `EvalCapMeter` and
`EvalStopDialog` are exported for hosts that build their own pages. Every export: [admin-exports](admin-exports.md) ›
"Eval runs".

## Schedules

`AdminAgentSchedulesTrait` lists the signed-in account's own schedules with their newest run and runs, pauses,
resumes, runs now, changes and deletes them through `AgentScheduleAdministrationService` — the same rules and texts as
the agent's schedule tools. Another account's schedule and an archived one answer 404. `GET /list?scope=all` and the
routes of another account's schedule need `isAgentSchedulesFleetViewAllowed()` (false by default: 403 / 404); owner
names come from `findAgentScheduleOwnerLabels()`, the place of a schedule from `describePlaceOfAgentSchedule()` and
its filter from `doesAgentSchedulePlaceMatchFilter()`. Firing and the schedule contract:
`ddd-module-agents-autonomy-specialist`.

**Creating and changing a schedule by hand.** `POST /create` takes a title, the task (`task`), done criteria, exactly
one of `cronSchedule` and `runAtLocalTime` (local wall-clock time, e.g. `2026-12-24T09:00`), the time zone, the report
channel, a cost cap per run (`perRunCostCapUsd`, 0 = none), `maxRuns`, the place (`placeKind`, `recordId`) and the
permissions (`ScheduleOrderPermissionProposal[]`) and the run purpose (`purposeName`, checked like the tool's: a name
of `GET /runPurposes`, else 400; omitted, empty or `Schedule.Run` = the default). It goes through the same schedule tools as the agent (provenance of
a settings call), so the new schedule is a DRAFT (`PENDING_APPROVAL`) with its order mandate PROPOSED: nothing runs
before the owner approves it. The host names the agent space (`findAgentSpaceIdOfNewAgentSchedule()`) and may set
fields the request does not carry (`prepareAgentScheduleCreation()`, e.g. the report channel). `/update` also takes
`doneCriteria`, `timezoneIdentifier`, `perRunCostCapUsd`, `purposeName` and `permissions` (null = unchanged, [] =
none); a change of the task, timing, zone, run purpose or permissions ends the order in force and leaves a draft (the
answer's status `PENDING_APPROVAL`), a change of the title or the cost cap alone does not. `GET /runPurposes`
(`?scheduleId=` for a stored task) lists the run purposes the signed-in account may choose (`Schedule.Run` first,
`AIConversationSchedulesService::findPurposesAllowedForScheduleRuns()`, the host's `isPurposeAllowedForSchedule()`
decides), each an `AgentScheduleRunPurposeOption` with `proposedPermissions` (`ScheduleRunPurpose::proposeOrderConstraints()`):
a form fills them in when the owner picks the purpose; the owner still sees and approves them in the draft.

**The approval.** `GET /{scheduleId}/draft` answers the `ScheduleOrderDraft` (what the order says, `draftHash`,
`permissions` — each a `ScheduleOrderDraftPermission`: the stored row's `mandateId`, `actionClass`, `description` in
the owner's terms, `agentConnectionId`, `containsExternalRecipients` as a warning; rendered from the stored rows, never
from model text —, `activeOrderApprovedAt`, `isApprovable`); `POST /{scheduleId}/approve` takes the `draftHash` the owner
looked at and answers `approved`, or `refusalReason` `DRAFT_CHANGED` (the draft changed since: show the new one first),
`NO_DRAFT` or `STATUS`. Only the owner of the schedule approves. A screen pins the hash of the draft it shows and sends
that one — never the newest it can read. A task from before the approved orders (legacy, not managed) has no draft:
`POST /{scheduleId}/draftOrder` writes one (its stored task and timing, the permissions its run purpose proposes) and
answers it like `/draft`; the screen then shows it for approval. Nothing changes for the task until it is approved.

**Steps that wait for the owner's click.** With `AI.ownerConsent.stepConfirmation.byButtonInChat` the chat controller
mounts `AgentConversationStepConfirmationsTrait` (`GET /{aiConversationId}/stepConfirmations/{stepConfirmationId}`,
`POST …/execute` with `contentHash` and `bundleHash`, `POST …/discard`); the package's widget `OwnerStepConfirmation`
reads and acts on them through the conversation client (`getStepConfirmation`, `executeStepConfirmation`,
`discardStepConfirmation`), a bundle of steps as one list.

**The approval on screen.** `@mgamadeus/ddd-agents/admin` ships the approval block `AgentScheduleOrderDraftPanel` (on
`createAgentSchedulesApi`'s `useAgentScheduleOrderDraftQuery` and `useApproveAgentScheduleMutation`), the chat widget
`ScheduleOrderApproval` a host registers with `registerScheduleOrderApprovalWidget` of
`@mgamadeus/ddd-agents/admin/chat-widgets` (its own entry: it loads the chat's widget registry, which needs `window`;
`./admin` stays loadable in a server render), and "Review and approve" in `AgentSchedulesPanel` for a schedule in
`PENDING_APPROVAL`. A permission shows the package's name per action class with its connection and the server's `description` (the
limits, as the server words them until the draft carries them as fields); `describePermission(permission)` gives the
host's words (`{ label, detail?, connection? }`, a `detail` replaces the server's description, a `connection` the line
"Connection #N", null keeps the package's); in the chat widget `useDescribePermission(scheduleId)` gives them from a hook.

## Mandates

`AdminAgentMandatesTrait` lists the signed-in account's mandates — its standing mandates and the approved orders of its
schedules with their permissions — as `AgentMandateListItem`s (the set `AgentMandateListItems`, `{"elements": […]}` on
the wire) through `AgentMandateAdministrationService`: the mandate,
its kind (`ORDER`, `PERMISSION`, `STANDING`), the action class and the bounds in words, the permission as
`ScheduleOrderPermissionProposal` (for a screen that words it itself), the grant source, the schedule (label, status),
the connection (name, provider), who granted it, when a connection step last used it (`lastUsedAt`, from the DONE
`AgentConnectionAction`s) and whether it can be revoked (ACTIVE only). Expired rows are marked EXPIRED on the read.
At most 200 rows (`MAX_LISTED_MANDATES`), filters and order through QueryOptions (`filters=status in ['ACTIVE','PROPOSED']`,
`scheduleId eq '12'`); `expand=sourceConversation` adds where each mandate was granted (conversation, message excerpt,
time), read under the caller's rights. `POST /{mandateId}/revoke` revokes an ACTIVE row of the account (400 otherwise, 404 for another
account's): a revoked order ends its permissions and sends its schedule back to `PENDING_APPROVAL` with a draft; a
revoked permission leaves the order in force, and the step it covered asks the owner again (NOT_COVERED). `scope=all` needs `isAgentMandatesFleetViewAllowed()`; names of accounts come from
`findAgentMandateAccountLabels()`, uses the package does not record from `applyLastUsesOfAgentMandates()`, a last
change of the items from `completeAgentMandateListItems()`.

A host whose same-path `AgentMandate` / `AgentMandates` subclasses the package's classes repeats `QueryOptionsTrait`
on its `AgentMandate` (reflection reads only a class's own traits: a filter takes the entity as its reference class and
is refused with "… has no QueryOptions trait"). Its set may go without the trait: the request DTO and the service then
read the package set's query options and apply filters and order themselves.

## Connections and the reconnect deep link

A screen that finds a connection whose owner must connect again (EXPIRED, or GRANT_REVOKED since 0.25.0:
`needsAgentConnectionReconnect()`) links "Reconnect" to the connections page with
`?connection=<id>&reconnect=1`: `buildAgentConnectionReconnectSearch({connectionId})` builds the query string,
`readAgentConnectionReconnectRequest(searchParams)` reads it back (`null` unless `reconnect=1` names a valid id;
parameter names `AGENT_CONNECTION_RECONNECT_LINK_PARAMETERS`). Since 2.0.0 the host redirects that list link to the
account page `<id>/rights?reconnect=1` (`agentConnectionsRedirectOf()`), where `AgentConnectionAccountScreen` starts
the reconnect once. A reconnect address opens no drive selection. A connection card renames its connection in place (the pencil, for a
caller who may rename): the field takes the width of the line (at least 12rem, never below 10rem), on a narrow card
Save and Cancel wrap below it and the menu stays at the top right; the whole name is selected, Enter saves, Escape
cancels, and only `displayName` is sent (`POST connections/{id}/settings`). The connection routes, levels, releases and drive roots:
`ddd-module-agents-tools-specialist`, agent-connections reference.

**Signature (0.43.0).** A mail connection's menu opens the drawer "Signature" (`hasAgentConnectionMailAccess()`): per
send-as address the current signature as a recipient sees it (light, dark, text), where it lives (GMAIL, MANAGED),
auto-append, the versions (view, compare, restore) and a test mail. The hooks are part of `AgentConnectionsApi`
(`useAgentConnectionMailSignaturesQuery`, `useSetAgentConnectionMailSignatureMutation`, `…Revert…`, `…Settings…`,
`…LoadFromProvider…`, `…SendAgentConnectionMailSignatureTestMailMutation`), the routes come from
`AdminAgentConnectionMailSignaturesTrait`, mounted beside `AdminAgentConnectionsTrait` on the same controller. Every
route calls `requireConnectionsAccount()` (the access hook) first. Reading needs a connection the account may read;
the comparison with the provider (which can write a version `READ_FROM_PROVIDER`) and every write need one it may
change. The test mail goes only to a send-as address of the mailbox. Before the tables exist, the list answers without
versions and writes answer 400 with the missing tables named. `AgentConnectionAccountScreen` takes
`onDraftSignatureWithAgent(connectionId, address)`: the host opens its chat with a prefilled request ("Let the agent
design it"); without it the drawer does not offer that. Storing in Gmail needs the signature permission, which the
drawer asks for with a reconsent (`withMailSignaturePermission`).

## The Slack bot's channels and people (0.32.0)

The tile and the table row of the agent's Slack bot name its channels ("4 channels · #support gets reports",
`AgentConnectionChannelsSummary`, from `channelsOverviews` of the list) and offer "Manage channels" (also in the
actions menu). It opens `AgentConnectionSlackDetail` in place of the list: header with status and Pause / Resume
(`paused` of `POST connections/{id}/settings`), the tabs Channels, Conversations, Linked accounts, Log
(`AgentConnectionSlackTab`; since 0.48.0 no tab Overview: the last error stands under the header, and `AgentSlackScreen`
is the same detail as a page of its own: `ddd-module-agents-observability-specialist` (turn-trace-and-inspect). Every server value is shown through a translated label: the Log names each row's operation and outcome by its English key (context `agent-connection-operation` / `agent-connection-outcome`; an unknown value: "Other action" / "Other outcome"), the server's `outcomeText` only as the tooltip; the header of the detail and the connection card name the last error by `lastErrorKind` (context `agent-connection-last-error`), its text only as a detail (since 0.33.2). Since 2.0.0 the channels and the people of the Slack bot are the tabs
`channels` and `people` of its account page (`AgentConnectionAccountScreen`, the api's optional hooks
`useAgentConnectionSlackChannelsQuery` and siblings); its conversations stay on the Slack screen
(`slackConversationsHref`). The older list link `?slack=<id>` redirects to `<id>/channels`.

- **Channels** (`AgentConnectionSlackChannelsTab`): the released channels as a table (channel with private mark and
  members, what the bot does there, what it posts on its own, whom it answers, the right a linked admin needs or "All
  linked admins", last active, edit); below, the channels the bot is in but not released, each with "Release" and
  when it was invited; a hint with `/invite @<bot name>` and a copy button (`AgentConnectionSlackInviteHint`); a
  degraded read as a notice (`AgentConnectionSlackWorkspaceNotice`: scopes missing, Slack asked to wait, unavailable);
  "Refresh" asks Slack again.
- **Release and edit** (`AgentConnectionSlackChannelDrawer`): a new release starts with the channel (search; only a
  channel the bot is in can be picked, a released one is greyed out, one without the bot says how to invite it), then
  the form: behaviour as three cards, posting as four cards (only with "Answers and posts", else NONE is saved),
  audience, the host's rights (empty: every linked admin) and purposes (empty: the admin's own chat). Editing adds a
  static report preview and "Remove release" (confirmed).
- **Linked accounts** (`AgentConnectionSlackAccountsTab`): the people with admin, how they were linked (via e-mail,
  by hand, not linked) and when they last wrote to the bot; "Link to admin" offers the host's `accountChoices`,
  "Unlink" is confirmed.
- **Texts and names.** The bot's name in sentences is the workspace's `botName`, else the connection's name — never
  a host's persona. Slack names render as plain text. The texts are English keys in the context
  `agent-connection-slack` (`AGENT_CONNECTION_SLACK_CONTEXT`); a host translates them like every key of
  `i18n-keys.json`.

The web pieces by name (all from `./admin`; the wire types also from `./admin/connections-api` and
`./connections/pure`):

| Piece | Names |
|---|---|
| wire types | `AgentConnectionSlackChannelsResponse`, `AgentConnectionSlackUsersResponse` (rows `AgentConnectionSlackChannel`, `AgentConnectionSlackUser`; `AgentConnectionSlackWorkspaceRead` with `AgentConnectionSlackWorkspaceStatus`), `AgentConnectionAddressChoicesResponse` (`AgentConnectionAddressChoice`), `AgentConnectionChannelsOverview`; the values of a release `AgentConnectionAddressBehaviour`, `AgentConnectionAddressPostingUse`, `AgentConnectionAddressAudience` |
| values and texts | `AGENT_CONNECTION_ADDRESS_BEHAVIOURS`, `AGENT_CONNECTION_ADDRESS_POSTING_USES`, `AGENT_CONNECTION_ADDRESS_AUDIENCES` (in the order of the form), `AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT`, `AGENT_CONNECTION_ADDRESS_POSTING_TEXT` (label and hint), `AGENT_CONNECTION_ADDRESS_AUDIENCE_LABEL`, `AGENT_CONNECTION_LINK_KIND_LABEL`, `AGENT_CONNECTION_SLACK_TABS` |
| rules | `isAgentConnectionSlackBot()`, `isAgentConnectionPostingAllowed()` and `agentConnectionPostingUseFor()` (deprecated since 0.33: the posting use no longer depends on the behaviour), `agentConnectionEffectiveBehaviourOf()` (the values of 0.32 as WATCH), `agentConnectionWatchCooldownOf()`, `agentConnectionAddressSettingsProblemOf()`, `isAgentConnectionSlackChannelPickable()`, `groupAgentConnectionSlackChannels()` (`AgentConnectionSlackChannelGroups`: released, the bot is in them, without the bot), `filterAgentConnectionSlackChannels()`, `filterAgentConnectionSlackUsers()`, `findAgentConnectionAddressOf()`, `agentConnectionChannelsOverviewOf()`, `agentConnectionPostingChannelsOf()`, `agentConnectionSlackChannelLabel()` (`#name`), `agentConnectionSlackInviteCommand()`, the guards `isAgentConnectionAddressBehaviour()`, `isAgentConnectionAddressPostingUse()`, `isAgentConnectionSlackTab()` |

## Value objects of the admin reads

What the routes above answer (namespaces `DDD\Domain\AI\Entities\Conversations\ControlPanel`, `…\Quality`,
`…\Schedules`, `DDD\Domain\AI\Entities\Skills\Catalog` and `…\Catalog\Costs`). The trace and inspection answers:
`ddd-module-agents-observability-specialist`, trace-value-objects.

| Area | Class | What |
|---|---|---|
| control panel | `AgentControlPanelRange` | the period of a read: an inclusive range of days and the two moments its aggregations run between |
| | `AgentControlPanelPeriodTotals` | the totals behind the key figures (conversations, active accounts, cost, cost per conversation, error rate, schedule runs), for the asked range and the range of equal length before |
| | `AgentPeriodCost` | the one AI cost figure every admin screen shows for a period, with its source and since when that source holds data (`AgentControlPanelStatisticsService::findPeriodCost()`) |
| | `AgentCostPerBucketByOrigin` | cost per time bucket apart for chat, schedule run and phone call: three chart-ready sequences over the statistics' bucket axis |
| | `AgentControlPanelSpace` / `AgentControlPanelSpaces` | an agent space with its owner, the application's name for it and its conversation count; busiest first, the row without a space id counts account-level conversations; read by `AgentControlPanelSpacesService` |
| | `AgentBudgetMeter` / `AgentBudgetMeters` | a budget meter of the current period (spend and, where configured, its cap): total, top accounts, schedule runs; read-only, built by `AgentBudgetMetersService` from the booked message rows |
| | `AgentBudgetSpendTotals` | what the message rows of a period booked, in total and for the conversations of schedules |
| | `AgentBudgetSpendSql` | the FROM and WHERE of a spend read with the parameters they bind |
| population | `AgentConversationPopulationScope` | the conversations of a population active in one window, resolved once by `AgentConversationPopulationService` and handed to every aggregate of a read (the population marks are read once per conversation) |
| quality | `AgentQualitySummary` | the figures of a period at a glance: failures, finished purposed runs, the newest evaluation run, and the counted figures of the period before; read by `AgentQualityService` |
| | `AgentQualityPeriodFigures` / `AgentQualityPeriodRead` | the counted figures of one period (a figure that could not be read is null, never zero) and the read with the parts that failed |
| | `AgentQualityFailureKind` | the kinds failures are grouped by and how a stored fact (tool-call row, error row, turn-end outcome) becomes one; pure |
| | `AgentQualityFailureGroup` / `AgentQualityFailureGroups` | one line of failures: kind, tool or model, count, newest conversation; groups built by `addOccurrence()`, sorted once by `sortGroups()` |
| | `AgentQualityPurposeRunCounts` | the purposed runs of a period over every registered purpose and how many finished |
| | `AgentQualityEvalRunSummary` / `AgentQualityEvalRunSummaries` | a recorded evaluation run: what ran, when, how its cases ended; newest first |
| | `AgentQualityEvalCaseDraft` | the draft case `POST /evalCases` answers: the owner's text of the turn as prompt, space and purpose, the skills and tools of the turn as expectation |
| schedules | `AgentScheduleListItem` / `AgentScheduleListItems` | a schedule as the list shows it: where it lives, label, newest run and the actions allowed at the moment of the read |
| | `AgentSchedulePlace` | where a schedule lives: its agent space and the application's kind, record id and name for it (from `describePlaceOfAgentSchedule()`) |
| | `AIConversationScheduleNewestRuns` / `AIConversationScheduleRunSummaries` | (`DDD\Domain\AI\Entities\Conversations\Schedules`) the newest run per schedule / the runs of one schedule, newest first |
| skill catalog | `AISkillCatalogPurposeUsage` / `AISkillCatalogPurposeUsages` | a registered purpose as `GET /purposes` lists it: what it declares (description, preloaded skills, load rail, schedule start) and its runs of the period, in registry order |
| | `AISkillCatalogPurposeRunCount` / `AISkillCatalogPurposeRunCounts` | the root conversations started with one purpose in a period and how many closed as completed |
| | `AISkillCatalogSkillLoadCount` | how often one skill was asked for through `load_skills` (element of `AISkillCatalogSkillLoadCounts`) |
| | `AISkillCatalogTurnEventRow` | one skill-preload turn event reduced to what the load sources count: an applied `decision` (pass, admitted skills) or a `preloadOutcome` (used or unused, preloaded skills); element of `AISkillCatalogTurnEventRows` |
| | `AISkillCatalogTokenCount` / `AISkillCatalogTokenCounts` | the token cost of a named part of a tool's wire schema (a parameter, a shared `$def`) in list form |

**Token map** (`app:agent:skill-token-map`, `SkillTokenMapCommand`; namespace `…\Skills\Catalog\Costs`):
`AISkillLoadCost` (the skill part of the prompt for the base skills plus a combination: each instruction, every tool
schema once, the catalog lines of offered roots, the shared packages; `buildLoadCost()`) with its rows
`AISkillLoadCostRow` / `AISkillLoadCostRows` (instruction and tool tokens per skill, tools brought by an earlier skill
paid once, load order); `AISkillPurposeLoadCost` / `AISkillPurposeLoadCosts` (the same at the start of each purpose's
conversation, `--purposes`, `buildPurposeLoadCosts()`); `AISkillSharedPackage` / `AISkillSharedPackages` (packages
several skills bind); `AISkillSignatureCost` with `AISkillToolSignatureCost` / `AISkillToolSignatureCosts` (each tool as
native wire schema and as callTool signature, `--signature-form`, `buildSignatureCost()`).
`AgentEvalSelectionLoadFigures` (`DDD\Domain\AI\Entities\Evals`): how the skills of one selection run came (first
non-base skill and who loaded it, whether expected, the `load_skills` calls), built by `AgentEvalSelectionCommand`.

## The read cache

`AgentAdminReadCacheService` keeps the assembled answers of the admin reads (statistics, spaces, budgets, quality,
inspection metrics, the catalog) for `FIGURES_TTL_SECONDS` (90 s) or `CATALOG_TTL_SECONDS` (300 s). A key names the
read, a format version and every input (the period, the population, for the spaces the signed-in account); an answer
is never invalidated, it expires. Fail-open: an unreachable cache is logged once and the read runs.

## Traps

| Symptom | Cause |
|---|---|
| Every route of a mounted admin trait answers 403 | the trait's access hook is not overridden: the oversight hooks refuse by default |
| A figure changed in the database but the screen shows the old one | the read cache: up to 90 s (figures) or 300 s (catalog) |
| A runtime setting was stored but a running conversation ignores it | the settings act only on new conversations; a running one keeps its stamp |
| `POST /settings` answers 400 | a value outside the allowed set, or no settings table |
| The load sources card shows no preload use | no `preloadOutcome` events in the period (a shadow decision, a skipped preload or a turn without an owner initiator writes none) |
| The load sources card shows preloads but no model loads | the generated tool columns of the message table are missing |
| A reconnect starts again after a reload | the host does not drop the parameters in `onReconnectRequestHandled` |
| The inspection or a Slack conversation reads at an interval and never shows "Live" | `buildInspectRealtimeTokenResponse()` / `buildChatConversationRealtimeTokenResponse()` not overridden (404), or the read-only client has no `subscribeToConversationChanges` |
| A step card in the admin transcript says it cannot be read | the screen got no read-only client (`transcriptClient`, `buildTranscriptClient`) |

## Full class names

`DDD\Presentation\Api\Admin\ControlPanel\AdminAgentControlPanelTrait` ·
`DDD\Presentation\Api\Admin\Conversations\AdminAgentConversationsInspectTrait` ·
`DDD\Presentation\Api\Admin\Conversations\AdminAgentConversationsDriveTrait` ·
`DDD\Presentation\Api\Admin\Quality\AdminAgentQualityTrait` ·
`DDD\Presentation\Api\Admin\Quality\AdminAgentEvalsTrait` ·
`DDD\Presentation\Api\Admin\Schedules\AdminAgentSchedulesTrait` ·
`DDD\Presentation\Api\Admin\Mandates\AdminAgentMandatesTrait` ·
`DDD\Domain\AI\Services\Mandates\AgentMandateAdministrationService` ·
`DDD\Domain\AI\Entities\Mandates\AgentMandateListItem` ·
`DDD\Presentation\Api\Admin\SkillCatalog\AdminAgentSkillCatalogTrait` ·
`DDD\Presentation\Api\Admin\Chronicles\ChronicleNodesControllerTrait` ·
`DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionsTrait` ·
`DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionDrivesTrait` ·
`DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionMailSignaturesTrait` ·
`DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingsService` ·
`DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingChangesService` ·
`DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingsValues` ·
`DDD\Domain\AI\Services\Skills\AISkillCatalogUsageService` ·
`DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadSources` ·
`DDD\Domain\AI\Services\Conversations\ControlPanel\AgentAdminReadCacheService` ·
`DDD\Domain\AI\Services\Conversations\Trace\AgentToolCallReplayService`
