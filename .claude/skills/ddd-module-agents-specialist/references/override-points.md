# Override points: what a host replaces, and how

**Reader:** host developer

Contents: the mechanism · folder scans and another root namespace · the base services meant to be replaced · the host
interfaces · listeners · SQL fragments · classes the module builds as the host's · controller hooks · the words of the host · rules for every override.

## The mechanism

The framework resolves a package class X (a service, an entity, an entity set, a repository) in this order:

1. a per-process cache of earlier answers;
2. the container's service class map: a definition in the host's `services.yaml` whose id is the package class and
   whose class is the host's subclass wins;
3. X with its first segment `DDD` replaced by `App` (`DDDService::APP_ROOT_NAMESPACE`), when that class exists;
4. X itself.

The module asks through this lookup (`DDDService::getService()`, `X::newInstance()`, `X::getService()`,
`DDDService::getContainerServiceClassNameForClass()`), so the host's class is what runs. A host under `App\`
overrides by a subclass at the mirrored path (`App\Domain\AI\…\X` for `DDD\Domain\AI\…\X`) with no configuration. A
host under another root namespace declares the definition of step 2 for **every** class it overrides. A service the
module builds with `new` cannot be replaced; every override point below is reached through the lookup.

**A typed injection is not the lookup.** A controller action parameter or a constructor argument typed on a package
service (`AgentConnectionsService $agentConnectionsService`) is resolved by Symfony by its id, the package class: step 3
does not apply (the framework aliases only `IssuesLogService` to its `App\` subclass), so a host's same-path subclass
is bypassed. Package code therefore fetches a service a host may replace with `DDDService::instance()->getService(X::class)`
inside the method. `AgentConversationConnectionsTrait::getConversationConnections()` does so since 0.26.1
(`getAgentConnectionsServiceOfConversationRoutes()`; before, the live read of `ConnectionStatus` ignored the host's
share rules). MCP tool parameters are resolved through the lookup by the executor. The other chat routes still take
their services (`AIConversationsService` and others) as typed parameters: a host that overrides one of those declares
the definition of step 2 (id = the package class, class = its subclass), which the typed injection follows.

**The mapped subclass must also be a public service under its own class name.** `getService()` fetches the class the
map names; a private definition is removed or inlined by the container, `getService()` then throws, and
the container lint does not catch it. Both definitions, for a host under the root namespace `Shop\`:

```yaml
services:
  DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService:
    class: Shop\Domain\AI\Services\AgentSpaces\AgentSpacesService
    public: true
  Shop\Domain\AI\Services\AgentSpaces\AgentSpacesService:
    public: true
```

The package carries no word, column or table of an application. Where an application's own fact is needed the
package asks a method whose default answers "not known", "none" or "ungated" — never an assumption about a kind of
application.

## Folder scans and another root namespace

Six folder scans are not covered by the lookup. They read the source roots of
`DDD\Domain\AI\Services\Conversations\Discovery\AgentSourceRootsService` (the application's `src/` under `App\`, then
each module's source path under `DDD\`, a file turned into a class name by PSR-4): the tool package ids
(`MCPPackageIdsService`), widgets (`ConversationWidgetClasses`), signal sources (`ConversationSignalSources`),
composed-view nodes (`ComposedViewNodeClasses`), data sources (`ComposedViewDataSourceClasses`) and entity-reference
resolvers (`EntityReferenceResolverClasses`). Skill and purpose files are not on this path: they come from the config
roots (`AISkillSourcesService`) and need no source root under any root namespace. The rules of the package-id scan
itself: `ddd-module-agents-skills-and-purposes-specialist`.

A host under another root namespace gets wrong class names from these scans until it replaces the roots. The package
keeps **one root per directory** (`AgentSourceRoots::addSourceRootOnce()`, keyed by `AgentSourceRoot::uniqueKey()`,
the directory), and `buildSourceRoots()` registers `App\` at the application's `src/` first. So the host builds a new
set with its own root **first**, then adds the package's roots; the package's `App\` root for the same directory is
then dropped:

```php
namespace Shop\Domain\AI\Services\Conversations\Discovery;

use DDD\Domain\AI\Entities\Discovery\AgentSourceRoot;
use DDD\Domain\AI\Entities\Discovery\AgentSourceRoots;
use DDD\Domain\AI\Services\Conversations\Discovery\AgentSourceRootsService as PackageAgentSourceRootsService;
use DDD\Infrastructure\Services\DDDService;

class AgentSourceRootsService extends PackageAgentSourceRootsService
{
    protected function buildSourceRoots(): AgentSourceRoots
    {
        $agentSourceRoots = AgentSourceRoots::newInstance();
        $agentSourceRoots->addSourceRootOnce(AgentSourceRoot::forDirectory('Shop', DDDService::instance()->getRootDir() . '/src', true));
        foreach (parent::buildSourceRoots()->getElements() as $packageSourceRoot) {
            $agentSourceRoots->addSourceRootOnce($packageSourceRoot);
        }
        return $agentSourceRoots;
    }
}
```

Map it with both definitions above (id `DDD\Domain\AI\Services\Conversations\Discovery\AgentSourceRootsService`). The
wrong order (adding the host root after `parent::buildSourceRoots()`) is dropped silently: the scans keep turning the
host's files into `App\…` names, and a widget registry, for example, then reports that the class does not load (it
throws under tests and logs and skips the class in production). Until the roots are replaced, the host binds its tool
packages by class.

## The base services meant to be replaced

Each is a public service with a working default. The owning topic skill explains the contract in depth.

| Base service | Default | A host overrides it to … | Explained in |
|---|---|---|---|
| `DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService` (with the entity `DDD\Domain\AI\Entities\AgentSpaces\AgentSpace`) | a space belongs to one account; facts read from the space; a start without a space is allowed | anchor the space on the host's own entity: rights, time zone, owner, language, prompt context, the tool argument that names it, the label a text for the model names it by | [agent-space.md](agent-space.md) |
| `DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService` | the shared audience is the readers of every row; the audience keys of an account are the configured key for a member; a shared space is named by the configuration; a member may have a personal space; default space the first shared key, then personal (none with `personal.besideApplicationSpaces` or `shared.besideApplicationSpaces`: the host's own start decides) | name the audience's members (`isAccountMemberOfSharedAudience()`), the shared spaces of an account — team spaces per customer (`findSharedAudienceKeysOfAccount()`), their name and icon per account (`describeSharedAgentSpaceOfAccount()`), who has a personal space (independent of the shared spaces), the default space, how a new space is built (fill a host's required space columns in `buildNewPersonalAgentSpace()` / `buildNewSharedAgentSpace()`) or an existing one adopted | [agent-space-anchors.md](agent-space-anchors.md) |
| `DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovesService` | a conversation moves between the owner's spaces in every direction, confirmed where others read the target | refuse a move into a shared space (`isMoveIntoSharedSpaceAllowed()`) or into a host space (`isMoveIntoApplicationAgentSpaceAllowed()`), the model's signal (`buildMovedSignalText()`), the person's timeline line (`buildMovedTimelineLineText()`) and the spaces of its data block (`buildMovedTimelineLine()`) | [agent-space-anchors.md](agent-space-anchors.md) |
| `DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovePreviewsService` | the preview counts the files of `AttachedFiles` / `DriveFiles` blocks the target does not show and names the connections it does not reach | where the file references come from (`findFileReferencesOfConversation()`), how a store is asked (`findReadableFileReferencesInAgentSpace()`), whether a connection reaches the target (`isConnectionUsableInTargetAgentSpace()`) | [agent-space-anchors.md](agent-space-anchors.md) |
| `DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService` | the working context of a personal (or, with `shared.besideApplicationSpaces`, a shared) conversation is checked — in a shared one for the writing member (`findWritingAccountOfSharedConversation()`: the authenticated account, else the owner) — through `AgentSpacesService::requireAgentSpaceUsableByAccount()`; the package's own tools keep the personal space; the model reads the space's `buildAgentSpaceLabelForTheModel()` | how the model's line names the context (`describeWorkingContextAgentSpaceForTheModel()`), which tools keep the personal space (`isToolArgumentDefaultKeptOnConversationAgentSpace()`), the whole line (`buildWorkingContextTailText()`) | [agent-space-anchors.md](agent-space-anchors.md) |
| `DDD\Domain\AI\Services\Conversations\Entitlements\AIConversationEntitlementsService` | no feature flags, rights by the mapping `AI.accountRights` (composed with a host rights object), billing access unknown, empty product awareness | gate skills, tools and purposes by the host's flags, rights or billing access; describe the product to the model | this file, "The host interfaces"; gating rules: `ddd-module-agents-skills-and-purposes-specialist` |
| `DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService` | a row is readable by its own account; a reader of every row (`isAccountReaderOfAllAgentRows()`: the framework's admin with access to all resources) reads all; no account reads nothing | add account hierarchies in `applyNonAdminAccountCondition()` (applies on every path, the reader path included; one with joins also overrides `applyConversationReadRightsOfReader()` to add the shared spaces of the anchored spaces, [agent-space-anchors.md](agent-space-anchors.md); a hierarchy never opens another account's personal space nor a shared space the reader is no member of — `applyPersonalAgentSpacesOfOtherAccountsExclusion()` and `applySharedAgentSpacesOfNonMembersExclusion()` are applied again after any override); take "reads all" away from scoped admins in `isAccountReaderOfAllAgentRows()`, or per table (`isAccountReaderOfAllAgentSpaces()`, `isAccountReaderOfAllAgentMandates()`, `isAccountReaderOfAllMessageEmbeddings()`, `isAccountReaderOfAllEvaluationRows()`, `isAccountReaderOfAllTurnEventSnapshots()`, `isAccountReaderOfAllWriteToolCalls()` for the write tool-call audit, default a superadmin only); let a team see every account's work on one record (the worked records, facts only) in `isAccountReaderOfWorkOnSubject()` (default no; a reader of every row sees it anyway). `applyConversationReadRights()` / `applyAccountReadRights()` (the authenticated account) delegate to `applyConversationReadRightsOfReader()` / `applyAccountReadRightsOfReader()` (the reader explicit, used by the search and the recall across spaces): a host that customises the rule by overriding a method overrides the `…OfReader` one, so its rule holds on both paths; an override of the old method keeps working for the authenticated paths only | this file, [agent-space.md](agent-space.md) |
| `DDD\Domain\AI\Services\Conversations\SemanticSearchService` | a searchable space authorizes reading every conversation in it (setting `AI.conversationRecall.agentSpaceAuthorizesReading`, default true) | decide per space in `isAgentSpaceAuthorizingConversationReads(int $agentSpaceId, Account $readerAccount)`; where it answers false, the search and the recall find a conversation of another account only when the acting account reads it under `AgentAccountRightsService::applyConversationReadRightsOfReader()`: inside the queries of the three legs, the recall candidates and the read of a found conversation (`openReaderRuleOfSearchScope()` / `closeReaderRuleOfSearchScope()`, `ConversationSearchReaderRule`; no rule and unchanged queries while every space authorizes), and once more on the results (`findIdsOfConversationsReadableInSearchScope()`). A host's own scope query opens the rule the same way; overrides that put the reader condition into the module's queries are no longer needed | `ddd-module-agents-context-specialist` (reference recall-and-search) |
| `DDD\Domain\AI\Services\Conversations\AgentOwnerFacingTextTranslationService` | the framework's translations of translation keys (`__()`), or the host's global `___()` when it defines one; English when a key has none | translate the report, stop reasons and schedule texts with the host's own layer (`translateKeyWithApplicationTranslations()`) | `ddd-module-agents-autonomy-specialist` |
| `DDD\Domain\AI\Services\Conversations\Environments\AgentEnvironmentNamesService` | one environment (`ENVIRONMENT_PRODUCTION`) | stamp each environment's conversations, so processes of several environments on one database drive only their own rows | this file |
| `DDD\Domain\AI\Services\Conversations\Channels\AgentVoiceChannelService` | the package's voice channel while it can run (`AgentVoiceChannelProviderService`), else no voice channel | connect live calls of a channel of its own — preferably through the tagged provider `AgentVoiceChannelProvider` (no subclass) | this file, "The voice channel provider"; the voice channel: `ddd-module-agents-voice-specialist` |
| `DDD\Domain\AI\Services\Conversations\Discovery\AgentSourceRootsService` | the application's `src/`, then every module's source path | replace the source roots in a test | [first-capability-end-to-end.md](first-capability-end-to-end.md) |
| `DDD\Domain\AI\Services\Conversations\Eligibility\AgentAutomationEligibilityService` | every space and account eligible | refuse automated work for an ended, suspended or erased scope | `ddd-module-agents-autonomy-specialist` |
| `DDD\Domain\AI\Services\Conversations\Schedules\ScheduleBudgetPotsService` | no budget: a zero pot that never caps | cap the spend of scheduled runs | `ddd-module-agents-autonomy-specialist` |
| `DDD\Domain\AI\Services\Conversations\Agent\AgentOwnerReportEmailsService` | no mail channel (sends nothing, answers false) | send the run report by e-mail | `ddd-module-agents-autonomy-specialist` |
| `DDD\Domain\AI\Services\Conversations\Agent\AgentBackgroundOperationsService` | no operation besides the tool run | run the host's own mechanical operations | `ddd-module-agents-autonomy-specialist` |
| `DDD\Domain\AI\Services\Mandates\AgentMandateRevocationEffectsService` | no effect | stop a standing automation when its mandate is revoked | `ddd-module-agents-autonomy-specialist` |
| `DDD\Domain\AI\Services\Conversations\Situations\AgentSituationalContextService`, `DDD\Domain\AI\Services\Conversations\Memories\AgentMemoriesService` | no situation; no memory unless the package's memory store is switched on (`AI.agentMemory.enabled`) | add the host's day context and local situation; replace the memory store with the host's own (leave the switch off); name the header of the standing-directives block (`getDirectivesBlockHeader()`) | `ddd-module-agents-context-specialist` |
| `DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService` | encrypts nothing; every private conversation is locked (skipped, never written in plain text) | keep private conversations readable: `encryptContentOfConversation()`, `decryptContentOfConversation()`, `isContentOfConversationUnlocked()` with the host's keys; `calculateKeyedHashOfAgentSpaceMemoryContent()` too when the codec keys its hashes itself (default `Encrypt::calculateKeyedFingerprint()`: needs `APP_SECURITY_ENCRYPTION_FINGERPRINT_KEY` or the hash salt) | `ddd-module-agents-context-specialist` (private-conversations) |
| `DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentPrivacyChangeService` | converts the package's tables of a conversation and its children open ↔ private; going private deletes traces, message embeddings, write-call texts, diff texts; converts the memories of the conversations; deletes no scorecard (the package writes none) | convert the host's own tables of conversation content (`convertApplicationRecordsOfConversations()`), delete the host's scorecards (`deleteScorecardsOfConversations()`), keep memories in the host's own store (`convertMemoriesOfConversations()` doing nothing, or `$areMemoriesConverted` false); every step is a protected method | `ddd-module-agents-context-specialist` (private-conversations, section 9) |
| `DDD\Domain\AI\Services\WebSearch\WebSearchHostService` | the web research: no default country, the signed-in account pays, every spend allowed, no fee booked, nothing after a page read | the space's country and payer, the host's budget check and cost ledger, a hook after a page read | `ddd-module-agents-tools-specialist` |
| `DDD\Domain\AI\Services\Conversations\Agent\AgentToolResultFactsService`, `DDD\Domain\AI\Services\Conversations\Agent\AgentDecisionFactsService` | tool results: no facts; decisions: one fact, `openScreen` (the screen the user has open, from the Agent-UI channel; only when the application binds `Agent.UI` and a fresh, visible client reported it, otherwise absent) | keep facts from tool results; add facts to decisions (beside the parent's) | `ddd-module-agents-tools-specialist`, `ddd-module-agents-decisions-and-guards-specialist` |
| `DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService` | no realtime transport, no push | push change signals to the client | `ddd-module-agents-widgets-specialist` |
| `DDD\Domain\AI\Services\Conversations\Quality\AgentConversationScorecardsService` | writes nothing | score a finished conversation | `ddd-module-agents-observability-specialist` |
| `DDD\Domain\AI\Services\Conversations\Agent\AgentEvalAccountsService`, `DDD\Domain\AI\Services\Eval\AgentEvalOutboundGuardHooksService` | no eval account, no scope owner | mark eval accounts and test sinks | `ddd-module-agents-observability-specialist` |
| `DDD\Domain\AI\Services\Eval\AgentEvalRunHooksService` | knows only the module's scope (a stored agent space), no record kinds, no host residue | the application's part of an evaluation run: scope, eligibility, harness arguments, records a fixture names by `{{ref:<kind>:<name>}}` (`resolveRecordReference()`), a veto over cases that write (`findReasonToRefuseWriteCases()`), the teardown of what a stored conversation left — also an account-level one (`tearDownHostResidueOfConversation()`) | `ddd-module-agents-observability-specialist` |
| `DDD\Domain\AI\Services\Eval\AgentEvalSuitePlanService` | plans the module's task kinds (tools, selection, recall cases) on the agent space a case names; plans an operator's selection for the estimate and an admin-started run (`planTasksOfSelection()`) | plan the host's own task kinds (`buildTasksOfApplicationKind()`), name the scope of a case (`assignScopeOfCaseToTask()`), add duration priors (`getDurationPriors()`); for a selection: the fixtures of a suite (`buildFixturesOfSuiteForSelection()`) and the host's own plan options such as the fallback agent space (`completePlanOptionsOfSelection()`) | `ddd-module-agents-observability-specialist` |
| `DDD\Domain\AI\Services\Eval\AgentEvalResultFilesService` | the results folder `AI.evalSuite.resultsDirectory` (default `var/agent-evals`); the sweep deletes the dated run entries older than 28 days | add the name patterns of the host's own dated folders (`getRetainedFolderNamePatterns()`), change the retention (`getRetentionDays()`) | `ddd-module-agents-observability-specialist` |
| `DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService` | the estimate of a selection: plan (kept 60 s), units per case run (MEASURED / ASSUMED / DEFAULT), harness parts from the stored runs, range, cap presets, blockers | read the history elsewhere (`findCaseCostHistory()`, `findModelFlavorMeanCosts()`, `findSummedRunCosts()`, `applyRangeOfFormerRuns()`), plan otherwise (`planTasksOfSelection()`), decide the usage log (`isUsageLogEnabled()`) | `ddd-module-agents-observability-specialist` |
| `DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService` | the life of an eval run as a job: start gates, the run slot (stage name, else `default`), the worker's claim and child process, stop, reaper, release by hand, follow-up selections | the child's command line, e.g. the host's scope options (`buildChildProcessArguments()`), the dispatch (`dispatchRunMessage()`), the slot (`buildRunSlot()`), the CLI check (`isRunningInCli()`), the wait for the child (`waitForChildProcess()`) | `ddd-module-agents-observability-specialist` |
| `AdminAgentEvalsTrait` (in the host's controller) | the eval-run routes; both access hooks refuse | `throwForbiddenUnlessAgentEvalsAllowed()` (reads), `throwForbiddenUnlessAgentEvalRunStartAllowed()` (start, stop) | this skill, admin-views |
| `DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunsService`, `DDD\Domain\AI\Services\Eval\AgentEvalSuiteCasesService` (with their entities and repositories) | stored evaluation runs and cases; an admin with access to all resources reads every row, every other account none | store the rows through the host's entity; decide who reads every row (`AgentAccountRightsService::isAccountReaderOfAllEvaluationRows()`, or `isAuthenticatedAccountReaderOfEveryRow()` of the same-path repositories) | `ddd-module-agents-observability-specialist` |
| `DDD\Domain\AI\Services\Conversations\Trace\AgentTraceViewPolicyService` | the chat reads the turn trace up to STEPS (default STEPS), an inspector up to DEBUG; no signed-in account STEPS | decide per reader and conversation the highest and the default trace level (RESULT, STEPS, DEBUG) and with it whether the client shows the view switch (`findPolicyForReader()`, answering an `AgentTraceViewPolicy`); the controller hooks `isAgentDebugAllowed()`, `findAllowedTraceDetailLevel()`, `findInspectTraceDetailLevel()` only delegate to it | `ddd-module-agents-observability-specialist` |
| `DDD\Domain\AI\Services\Conversations\RunReports\AIConversationRunReportService` | no decision-model cost (no usage-log id), no skill section prefix dropped | name the usage-log id of a conversation (`findUsageLogScopeIdOfConversation()`), read the cost (`findModelCostInUsageLog()`), drop the host's prefix of skill section ids (`getSkillSectionIdPrefixToDrop()`) | `ddd-module-agents-observability-specialist` |
| `DDD\Domain\AI\Services\Texts\Embeddings\AITextEmbeddingsService` | no provider (throws `TextEmbeddingNotGeneratedException`) | generate embeddings | `ddd-module-agents-context-specialist` |
| `DDD\Presentation\Mcp\Services\MCPToolExecutorService` | no admin audit; a failed tool answers the framework's client error text (with the violations of a validation failure), anything else an issue id only; no write lock | record admin tool calls with their call context (`recordAdminAudienceToolCallWithCallContext()`, the conversation id through `findConversationIdOfCallContext()`; the earlier `recordAdminAudienceToolCall()` keeps being called by its default), change the failure text (`buildToolFailureText()`; a busy service's transient refusal: `findTransientServiceRefusal()`, `isTransientServiceRefusalOfFailure()` (answered as a temporary refusal), `buildTransientServiceRefusalText()` — keep `MCPToolExecutorService::TRANSIENT_SERVICE_REFUSAL_MARK` in an own text, or the plan note returns —, `logTransientToolFailure()`), lock the environment for writes (`isEnvironmentWideWriteLockActive()`, `buildEnvironmentWideWriteLockRefusalText()`) | `ddd-module-agents-tools-specialist` |
| `DDD\Domain\AI\Services\Conversations\Agent\AgentClientContextService` | renders the client context of the owner's newest input plainly (`[SIGNAL:client-context]`, keys `page`, `page parameters`, `record`, `tab`) | name the record on screen (`describeRecordOfClientContext()`), label the keys (`getClientContextKeyLabel()`) or write the whole line (`buildClientContextTailText()`) | `ddd-module-agents-context-specialist` |
| `DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService` | the admin operating an HTTP request is Core's impersonating admin, else the authenticated account when it is an admin with access to all resources; rows of a phone call, a chat connection or an external agent are never an admin's | recognise the host's operating admin otherwise (`findVerifiedAdminAccountOperatingCurrentRequest()`), narrow or widen the admin rule (`isAdminAccountVerified()`), the devices an admin can type on (`isOwnerDeviceAdminOperable()`), the cache the execution-state stamps travel in to the worker (`findStampsCache()`, default the `redis` group; never stored); it decides what `AgentToolCallProvenance::isCausedByAdmin()` answers, independent of the controller hook `isAdminSession()` (a host that overrides one keeps the other in step) | `ddd-module-agents-tools-specialist` › call-context-and-agent-space-defaults.md |
| `DDD\Domain\AI\Services\Conversations\AIConversationAgentService` | the drive appends the owner's rows and dispatches the turn | write the host's own data onto the conversation between its creation and the turn's dispatch (`beforeTurnOfDriveIsDispatched()`, with the drive request and its client context) | `ddd-module-agents-loop-specialist` |
| `DDD\Domain\AI\Services\Connections\AgentConnectionsService` | a personal connection is shared by its owner with no space, a system connection with its own space; membership only of an anchored space; a release to every space of an account covers the spaces `findShareableAgentSpaceIdsOfAccount()` names for that account and `mayShareToAgentSpace()` allows | name the spaces a person may share with (`findShareableAgentSpaceIdsOfAccount()`, `mayShareToAgentSpace()`), membership (`isAccountMemberOfAgentSpace()`, bulk `findMemberAgentSpaceIds()`), the spaces a release to every space of an account covers at read time (`findAgentSpaceIdsCoveredByAccountSpacesRelease()` for list views, one space: `isAgentSpaceCoveredByAccountSpacesRelease()`, enough for every turn; fail closed), the granting accounts a one-space read loads (`findAccountIdsWhoseSpacesMayIncludeAgentSpace()`), every space of an account so its connection lists grow with its spaces, not the installation (`findAllMemberAgentSpaceIdsOfAccount()`), who may release to every space without a space yet (`mayReleaseToAccountSpaces()`) | `ddd-module-agents-tools-specialist` (reference agent-connections, "Host hooks", "Release to every space of an account") |
| `DDD\Domain\AI\Services\Connections\AgentConnectionPermissionProposalsService` | the permission link of a refusal, of the Slack cards and of an owner's card opens `<settingsPagePath>/<connectionId>/rights` | point it to the host's own permissions route (`buildPermissionPagePath(AgentConnection $agentConnection)`: the path below the public base URL; the query `capability`, `place`, `cell`, `refusal` stays) | `ddd-module-agents-tools-specialist` (reference agent-connections, "The account page") |

The console printer is fetched by its interface `DDD\Domain\AI\Services\Conversations\AgentMessagePrinterInterface`, a public alias of
`DDD\Presentation\Mcp\Agents\AgentConsolePrinter`; a host aliases the id to its own printer (`ddd-module-agents-observability-specialist`).

## The host interfaces

The entitlement service answers with two interfaces the host's own classes implement. Flag and right names are
opaque strings only the host interprets; null wherever the module holds one means "ungated".

| Interface | Methods | Asked through |
|---|---|---|
| `DDD\Domain\AI\Entities\Conversations\Entitlements\AgentFeatureFlagsInterface` | `hasAllAvailableFeatureFlags()`, `hasAnyAvailableFeatureFlag()` | `findFeatureFlagsOfConversation()`, `findFeatureFlagsOfAgentSpace()`, `findFeatureFlagsOfAccount()` |
| `DDD\Domain\AI\Entities\Conversations\Entitlements\AgentAccountRightsInterface` | `getMissingRightNames()` | `findAccountRightsOfConversation()`, `findAccountRightsOfCurrentAccount()` |
| `DDD\Domain\AI\Entities\Conversations\Entitlements\AgentAccountRightsAnsweringInterface` (optional, beside the rights interface) | `answersRightName()` — the names the host decides alone; every other package right is held when the host object OR the host's own mapping `AI.accountRights` holds it (`AgentComposedAccountRights`, `findComposedAccountRightsOfConversation()`); without a host mapping nothing of the package's default file is granted (fail closed) | the same two methods |

`AIConversationEntitlement` (built by `AIConversation::getEntitlement()`) applies both axes to skills and tool
definitions. One rule a host must keep: a caller that gates a tool on a flag refuses when `findFeatureFlagsOfAccount()`
answers null, so an account-level conversation of a host that gates tools needs an answer there too. Which names a
skill or tool declares, and where (`config/app/AI/skillRequirements.php`, `config/app/AI/purposeRequirements.php`):
`ddd-module-agents-skills-and-purposes-specialist`.

## Listeners

Two interfaces collect host services by tag (autoconfigured, called in registration order):

| Interface | Called | Contract |
|---|---|---|
| `DDD\Domain\AI\Listeners\Conversations\AIConversationTurnStartListener` (`beforeTurnStarts()`) | before a turn's first model call | cheap when there is nothing to write, idempotent; returns true when it persisted a row into the conversation (the loop then reloads the rows). A throw is logged and skipped. |
| `DDD\Domain\AI\Listeners\Conversations\AIConversationSettledOwnerTurnListener` (`afterSettledOwnerTurn()`) | after an owner turn that the loop answered and released without re-firing | best effort: a throw is swallowed, the owner's answer is stored already. A listener that must not lose work runs its own recovery pass. |

The services that call them: `AIConversationTurnStartListenersService`, `AIConversationSettledOwnerTurnListenersService`.

## SQL fragments

Some statements of the package run as raw SQL over its own tables only. Where a host's table must join in, the
package asks a protected method that returns an `DDD\Domain\AI\Entities\Conversations\Scopes\AgentApplicationSqlFilter` (join, condition, bound parameters;
`AgentApplicationSqlFilter::none()` by default). Both fragments are the host's code, never user input; every identifier
in backticks so the statement runs on MariaDB and PostgreSQL.

| Method (same-path subclass) | Default | The host returns |
|---|---|---|
| `DBAIConversation::buildTestAccountsExclusionSqlFilter()` | empty: test accounts are counted | the join and condition that leave its test accounts out of the statistics (tolerant of a conversation without an account) |
| `AIConversationSchedulesService::buildAutomationStateSweepSqlFilter()` | empty: the state sweep sees only platform-paused schedules | the join and condition that select schedules whose space or account ended |

The space condition is a separate value object, `DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceSqlCondition` ([agent-space.md](agent-space.md)).

## Classes the module builds as the host's

A host keeps an application-only field, constant or method in its own class at the same path; the module builds it
with `X::newInstance()` or asks the container for the class name:

- `RunSettings`, `TaskPlanItem`, `TaskPlanItems`, `AgentModelInput`, `AIConversationMetrics`;
- every Argus repository: the agent's egress `ArgusAIAgentConversation` (its endpoint, routing, cache key, the effort
  it sends) and the decision, summary, compaction, rerank and judgment repositories, always built with
  `X::newInstance()` (`ArgusRepositoriesAreNeverBuiltWithNewTest` fails on a `new Argus…()` in `src`). The egress
  sends the agentic settings (`agenticUseCase`: effort, temperature) of the model the call goes to: `--model`, else
  the model the `AGENTIC` scope pins, else the attribute's default;
- the evaluation suite's `AgentEvalSuiteTask` (the host's scope in `getScopeId()`, its own kinds),
  `AgentEvalSuitePlanOptions` (the host's own planning options) and `AgentEvalSuiteRecordSettings` (the host's key of
  the whole-scope isolation, `ISOLATE_WHOLE_SCOPE_KEY`, and its own recorded settings);
- the purpose class: `AIConversationPurpose::getPurposeClassOfTheApplication()` reads the host's same-path class for
  its purpose names and lists;
- the automation state reasons: `AgentAutomationStateReason::getReasonClassOfTheApplication()`;
- initiator types of the host's own runs: constants on the host's conversation class, which redeclares
  `OWNER_ABSENT_INITIATOR_TYPES` and `PLATFORM_OWN_RUN_INITIATOR_TYPES`; the module reads them only through
  `AIConversation::getOwnerAbsentInitiatorTypes()` and `AIConversation::getPlatformOwnRunInitiatorTypes()`. The module
  knows `INITIATOR_TYPE_SCHEDULE`, `INITIATOR_TYPE_ADMIN_TASK`, `INITIATOR_TYPE_PHONE_CALL`, `INITIATOR_TYPE_EXTERNAL_AGENT`.

## Controller hooks

`AgentConversationControllerHooksTrait` holds the protected hooks of the chat traits; each has a working default:

| Hook | Default | Override to … |
|---|---|---|
| `authorizeConversationAccess()` | open to every authenticated caller (the read rights still confine every row to its account) | gate the chat by a product flag or a user right (throw `ForbiddenException`) |
| `findAgentSpaceOfStartRequest()` | reads the request's `agentSpaceId` under the read rights; unreadable is 403, never an account-level start | name the space by the host's own id, or one fixed space per account |
| `isAdminSession()` | a validated admin acts (impersonation) | the host's admin session |
| `readOwnerDeviceFromRequest()` | the client header, else the user agent | the host's device signal |
| `afterMessagePosted()` | queues the conversation for a base-prompt warm-up, which the host's terminate subscriber builds ([host-duties.md](host-duties.md)); the start route calls no such hook | add host work after a post |
| `getRequestDtoClassOfRoutedMethod()` | the host's request DTO at the same path, else the module's | read a routed method's request into the host's subclass of the module's DTO (an extra request parameter) without redeclaring the route |
| `findConversationOfInjectedSignal()` | `findWritableConversation()`: the request's conversation under the write rights | find the conversation of an injected signal the host's own way (keep the owner rule: a signal writes into the conversation) |
| `findWritableConversation()` | `AIConversationsService::findWritableByCustomer()`: the owner rule and customer visibility, 404 otherwise; every write route resolves its conversation here | a host write rule that differs from the update rights (keep it no wider than the owner) |
| `isConversationWritableByReader()` | `findWritableConversation()` answers the conversation (no NotFoundException): the conversation read's `isWritableByReader` (`AIConversationGetResponseDto`), one read of the row under the write rights per conversation read | decide the read-only chat of a reader the host's own way (keep it equal to the write rule, or the client shows controls the write routes refuse) |
| `findSignedInAccountId()` | the id of `AuthService`'s account (an `Account`), null without one: the account a client's presence, the turn's initiator, a client tool request's delivery and its answer are stated for | the host's own notion of the person behind the client (keep it the signed-in person, never the conversation's account) |
| `isSignedInAccountTheConversationAccount()` | `findSignedInAccountId()` equals the conversation's `accountId`: only then does the run-state read carry `realtimeMessages` and `realtimeListenerCredential`; every other writer polls | let another account listen on the host's transport (only with a transport that scopes the credential to that person) |
| `isRequestSnapshotStoredForStartRequest()` | the start's `storeRequestSnapshot`, honoured in an admin session only | store request snapshots (`RunSettings::$storeRequestSnapshot`) for the conversations the host's debug sessions start |

A routed trait method that needs another attribute (a quota, an envelope scope) is redeclared by the host, which
calls the trait's protected `build…Response()` body. A routed method that needs one more request parameter keeps the
route: every routed method reads its request into the class `getRequestDtoClassOfRoutedMethod()` names (hydrated and
validated as any request DTO; a class that does not extend the module's DTO is an `InternalErrorException`). The API
document of the route still names the module's DTO, so a parameter the generated client must know belongs on a
redeclared route.

## The words of the host

The sentences the module writes for the model and the owner read the host's words from
`config/app/AI/agentApplicationWording.php` (`AgentApplicationWording::current()`), the names outside a conversation
from `config/app/AI/agentApplicationNames.php`, the persona from `config/app/AI/agentPersona.php`:
[config-map.md](config-map.md). The agent's voice is the prompt file `config/app/AI/Prompts/AI/Agent/Character.md`: the
package's file is an example; a host puts its own at the same path, which replaces it whole. What the base prompt and
the meta tools leave out is `config/app/AI/agentModelInputOptions.php` (both: `ddd-module-agents-context-specialist`).

## Rules for every override

- A subclass of the conversation (`AIConversation`) repeats the class-level attributes of the module's class: PHP does
  not inherit attributes, and the framework's model generator reads the indexes and the repository from the class it
  generates (whether the generator should read a parent's attributes is a question for `mgamadeus/ddd`). Without them
  the host's model has none of the module's indexes. Copy them verbatim (the package test
  `ConversationClassAttributesDocumentedForHostSubclassesTest` keeps this list equal to the class), with
  `#[LazyLoadRepo]` naming the host's repository:

  ```php
  #[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['runState', 'runHeartbeatAt'])]
  #[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['delegationBatchId', 'runState'])]
  #[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['finalizedAt', 'lastInboundMessageAt'])]
  #[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['finalizedAt', 'finalizeCompactedAt'])]
  #[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['runState', 'agentTurnOwedAt'])]
  #[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['reportDeliveredAt', 'reportOwedAt'])]
  #[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['agentSpaceId', 'accountId', 'entryPointKey'])]
  #[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['purposeName', 'created'])]
  #[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['evalRun', 'environment', 'created'])]
  #[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['evalRun', 'environment', 'lastInboundMessageAt'])]
  #[LazyLoadRepo(LazyLoadRepo::DB, repoClass: DBAIConversation::class)]
  ```
- A subclass of the message (`AIConversationMessage`) with a column of its own lists it in its context load:
  `public const array CONTEXT_LOAD_COLUMNS = [...parent::CONTEXT_LOAD_COLUMNS, 'itsColumn'];` — the messages service
  reads `getContextLoadColumns()` of the class the host uses, so the column rides every context load.
- A subclass of a filterable entity or set repeats `use QueryOptionsTrait;`: the framework looks for the trait on the
  class itself; without it the host's repository applies no filter, order or `top`.
- A request DTO whose `DtoQueryOptions` names a module class a host may derive uses
  `DtoQueryOptionsOfApplicationClassTrait`, so the host's own columns are filterable and documented.
- A class-wide property hide names the class of the serialized object: module code hides through
  `hidePropertiesOnEveryObjectOfClass()`, which registers on the module's class and on the host's.
- A database entity and its set are built with `X::newInstance()`, never `new X()`; a repository is reached through
  the service or `X::getRepoClassInstance()`, so the host's repository with its read rights runs.
- No closures in regular methods; no `private`, no `final` (the package's contract tests enforce both on its own code).

## The voice channel provider

The agent core asks `AgentVoiceChannelService` three questions: `findLiveAnsweredCallChannelType()` (the channel of
the live answered call of a root conversation), `putCallReachVariantsInto()` (which call channel reaches the owner now,
as variant dimensions) and `findCallTaskTextsOfConversation()` (the calls' task texts for the trace view). Since 0.5.7
a package beside ddd-agents (or the application) answers them by implementing
`DDD\Domain\AI\Services\Conversations\Channels\AgentVoiceChannelProvider` (`#[AutoconfigureTag]`, tag
`ai.agent_voice_channel_provider`) as a service in a public `…\Services\` namespace — autoconfiguration registers it,
no same-path subclass needed.

- **Exactly one provider is asked:** the first whose `isVoiceChannelAvailable()` answers true; later providers are
  never asked (not even when the first answers null). An application's providers are asked first, in container
  order, the package's own last (`findActiveVoiceChannelProvider()` is the one place that orders them).
- **The package's own provider** is `AgentVoiceChannelProviderService`: registered in every installation, available
  only while the voice channel can run (`AgentVoiceCallAdmissionService::canVoiceRunHere()`). It is the fallback:
  an application that registers a provider of its own is answered by its own provider, without a warning. The
  package's provider is recognised by its class (an object of exactly that class; a subclass is an application's
  provider), never by a name or a tag.
- **Two or more providers of an application** are a WARNING of `app:agent:check-installation` (check `voiceChannel`)
  and are logged once per process: keep one. The package's provider is not counted
  (`getRegisteredApplicationVoiceChannelProviderClassNames()` is the one place that counts them).
- **No available provider:** today's answers (no live call, no variants changed, no calls).
- **A provider that throws** is logged; that question gets the default answer and the turn goes on.
- **A same-path subclass** of the service keeps working (it overrides the methods; the provider is then not asked
  unless the subclass calls the parent).

