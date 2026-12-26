# Config map: the config files and who explains them

**Reader:** host developer

Contents: how a config file is replaced · the map · the four files of this skill · environment variables.

## How a config file is replaced

The package's config root is `config/app/` (`AgentsModule::getConfigPath()`). The framework searches the
application's config roots first, then the modules' (`Config::get()`), so a file the host puts at the same path
**replaces the package's file whole**: keys are never merged. A host that changes one key copies the whole file.
Readers that fall back per key to their class default: `AgentApplicationWording::current()`,
`AgentApplicationNames`, `AgentModelInputOptions`, `ContextRetentionSettings`, `SupervisorSettings` and `AgentDecisionModelSettings` (a site the
file does not list is off, except `AgentDecisionModelSettings::DEFAULT_ON_SITES`). The other readers take the file as
it is.

Besides the PHP files the package ships prompts (`config/app/AI/Prompts/`), purposes
(`config/app/AI/Purposes/`) and its agent skill files (`config/app/AI/Skills/`); a host's file at the same path
replaces each of them the same way. Prompts: `ddd-module-agents-context-specialist` and
`ddd-module-agents-decisions-and-guards-specialist`; purposes and skills: `ddd-module-agents-skills-and-purposes-specialist`
and `ddd-module-agents-autonomy-specialist`.

## The map

| File under `config/app/AI/` | Config key | Read by | What it sets | Default | Explained in |
|---|---|---|---|---|---|
| `agentApplicationNames.php` | `AI.agentApplicationNames` | `AgentApplicationNames` | trace line prefix, console label | `[agent:trace]`, `agent` | this file |
| `agentApplicationWording.php` | `AI.agentApplicationWording` | `AgentApplicationWording::current()` | the host's words in the module's sentences | neutral words (`workspace`, `subscription`, empty examples) | this file |
| `agentConnections.php` | `AI.agentConnections` | `AgentConnectionsConfiguration::current()` (`AgentConnectionsService`, the connect flows, the adapters) | AgentConnections on or off, the adapters and their credentials, limits, internal e-mail domains, the highest level per capability (`capabilityLevelCeilings`, lowered per adapter by `adapters.<PROVIDER>.capabilityLevelCeilings`; a tool above the application-wide one is not offered, `#[AgentConnectionToolOperation]`), committed `publicBaseUrl` before its env variable (`APP_PUBLIC_URL`), the setting `adapters.GOOGLE.clientId` (no env variable), the outside-production recipients `nonProductionAllowedRecipients` (a list; a value per stage in a stage file) and `nonProductionAllowsEveryRecipient` (true = every recipient outside production, for a test workspace's stage file; no effect in production), `oAuthCallbackPath`, the cache group of the token refresh lock and the read-cache counter (`lockCacheGroup`), the Slack colleague mode's `adapters.SLACK.hourlyLimitLine` and `limits.chatTurnDebounceSeconds` (default 4) beside `limits.inboundRunsPerSenderPerHour` | off, every adapter off, no level limit, `nonProductionAllowsEveryRecipient` false, `lockCacheGroup` null (`redis` when configured, else Core's default group) | `ddd-module-agents-tools-specialist` (reference agent-connections) |
| `agentSpaceAnchors.php` | `AI.agentSpaceAnchors` | `AgentSpaceAnchorsConfiguration::current()` (`AgentSpaceAnchorsService`, `AgentWorkingContextsService`) | the shared space of an audience and the personal spaces on or off (`shared.enabled`, `personal.enabled`), the audience key, names and icons; `personal.besideApplicationSpaces`: the personal space beside the host's own spaces (no anchored default, the working context of a personal conversation, a move from a host space into the personal space); `shared.besideApplicationSpaces`: the shared (team) spaces beside the host's own spaces (no anchored default, the working context of a shared conversation for the writing member, confirmed moves between host and shared spaces); several shared spaces per account come from the hook `findSharedAudienceKeysOfAccount()`, not from config | both off; `INTERNAL_ADMINS`, `Admin team` / `business`, `Personal space` / `user`; both `besideApplicationSpaces` false | [agent-space-anchors.md](agent-space-anchors.md) |
| `agentEgress.php` | `AI.agentEgress` | `ArgusAIAgentConversation` | the HTTP transfer of the agent's model call | stall abort off, no proxy | this file |
| `agentGoals.php` | `AI.agentGoals` | `AgentGoalsService::isGoalsEnabled()` | the goal register on or off (`enabled`): the goal tools and the skill `Agent.Goals`; the store is the goal port (`AgentGoalStoreService`) | off | `ddd-module-agents-context-specialist` |
| `agentImageGeneration.php` | `AI.agentImageGeneration` (per key) | `AgentImageGenerationSettings::fromConfig()` (`AgentImageGenerationMCPPackage`) | the image tools on or off (`enabled`), the drive folder of the results (`folderName`), the wait for the malware scan (`scanWaitSeconds`), the longest edge of an input picture (`inputMaxEdgePixels`), whether every picture of a `generateImageSet` wave wakes the model (`wakesModelPerPictureOfSet`; false: the set wakes it once, at its last end) | on, `AI images`, 30 s, 2048 px, false | `ddd-module-agents-tools-specialist` (references/image-generation.md) |
| `agentMemory.php` | `AI.agentMemory` | `AgentMemoriesService::isMemoryStoreEnabled()`, `AgentMemoryCurationService` | the package's memory store on or off (`enabled`), the application's data with a home of its own the curation never copies (`structuredHomes`, string list) | off, none | `ddd-module-agents-context-specialist` |
| `agentModelInputOptions.php` | `AI.agentModelInputOptions` | `AgentModelInputOptions::resolveFor()` (per model call; a purpose's `modelInputOptions:` map wins per key) | what the model input leaves out to save tokens: groups of meta tools, the widget part of the base prompt, base prompt sections by name, the memory rules without a memory tool, the reachable tool schemas from the first call, the background-work tools (`offersBackgroundWorkTools`: `wake_me`, `stop_background_job`, the status report for jobs) | everything as before (byte-identical input) | `ddd-module-agents-context-specialist` |
| `agentPersona.php` | `AI.agentPersona` | `ArgusAIAgentConversation::findAgentPersonaNames()`, `AISkillsService::getAgentPersona()` | the agent's name and the product name in the prompts and in the skill and purpose texts | `Assistant`, `this product` | this file |
| `agentSkills.php` | `AI.agentSkills` (per key, `Config::getSetting()`) | `SubSkillToolDiscovery::resolveMode()` | how the model learns what lies below a skill (`subSkillToolDiscovery`); an evaluation run sets it for its process with `--sub-skill-tool-discovery` | `hierarchy` | `ddd-module-agents-skills-and-purposes-specialist` |
| `agentToolCallChildProcess.php` | `AI.agentToolCallChildProcess` | `AgentToolCallForkJoinService` | the host's console script that starts a child process for one tool call, and the command the child runs | `bin/console` (on where the file exists; null or false = every call inline); command `app:agent:execute-tool-call` | `ddd-module-agents-tools-specialist` |
| `backgroundJobs.php` | `AI.backgroundJobs` | `AgentBackgroundJobsService` (getters with the `DEFAULT_*` constants), `WakeMeTool` | background jobs: the detach window of a model step, the cap of every deadline and wake-up (`maxRunSeconds`), unreported jobs per root, jobs since the owner's newest message, open wake-ups and wake-ups without an owner message, the report grace, the overdue-check grace, jobs per scheduled run | 30 s, 3600 s, 8, 50, 3 and 10, 120 s, 60 s, 20 | `ddd-module-agents-autonomy-specialist` (background-jobs reference) |
| `concurrency.php` | `AI.concurrency` (per key, `Config::getSetting()`) | `AIConversationRunClaimsService::getDelegationConcurrencyCap()`, `AIConversationRunClaimsService::getToolRunConcurrencyCap()`, `AgentToolCallForkJoinService::getMaxConcurrentChildProcesses()`, `AgentToolRunSetsService::getMaxRunnersOfSet()` | the sub-agents with a model of one conversation tree that run at once (`maxConcurrentSubAgents`), its model-less tool runs that run at once (`maxConcurrentToolRuns`), the child processes of one model response that run at once (`maxConcurrentToolCallChildProcesses`), the processes that drive the item turns of one picture set at once (`maxConcurrentToolRunSetRunners`) | 5, 12, 6, 4 | `ddd-module-agents-tools-specialist` (time-limits-and-parallel-calls.md), [host-limit-settings.md](host-limit-settings.md) |
| `toolCallRepeats.php` | `AI.toolCallRepeats` (per key, `Config::getSetting()`) | `AgentRepeatedToolCallCheck::findMaxTemporaryRefusalsPerTurn()` | the refusals for now one identical tool call may meet in a turn before it is refused without running (`maxTemporaryRefusalsPerTurn`) | 4 | `ddd-module-agents-loop-specialist` (stall-and-final-text.md) |
| `compaction.php` | `AI.compaction` (per key, `Config::getSetting()`) | `AIConversationCompactionService::getFinalizeMinMessages()` | the fewest messages a finalized conversation needs for the completion pass (`finalizeMinMessages`; at least 1) | 6 | `ddd-module-agents-context-specialist` (context-reduction.md) |
| `contextRetention.php` | `AI.contextRetention` | `ContextRetentionSettings`, `AgentWireConfiguration::resolveDefaultPreviousReasoningCapTokens()` | skill unloading, skill loading strategy, state delivery, the step and cost brake of a working turn (`workingTurnMaxSteps`, `workingTurnMaxCostUsd`), the wrap-up note near a turn's cost cap (`turnCostReserveShare`), the margin on the newest measured step in the estimate that decides the cost closing step (`turnCostStepEstimateMargin`), the one-hour Anthropic prompt cache of a turn that waits for its sub-agents (`oneHourPromptCacheForWaitingTurns`, prompt-cache-and-stable-prefix.md of the context skill), the reasoning carry-over cap (`previousReasoningCapTokens`, per wire API `previousReasoningCapTokensByAgentWireApi`) | skill granularity, append loading, working turn 80 steps and 4.00 USD, cost reserve 0.8, step estimate margin 1.5, one-hour cache on, cap 4000 on every wire API | `ddd-module-agents-context-specialist` |
| `conversationRecall.php` | `AI.conversationRecall` | `Config::getSetting()` per key (`SemanticSearchService::isAgentSpaceAuthorizingConversationReads()`) | `agentSpaceAuthorizesReading`: whether a searchable space authorizes finding and reading the conversations of other accounts in it (true) or the acting account's conversation read rights decide (false) | true (the space authorizes) | `ddd-module-agents-context-specialist` (reference recall-and-search) |
| `chronicle.php` | `AI.chronicle` (per key, `Config::getSetting()`) | `ChroniclePeriod`, `ChronicleWriterService`, `ChronicleAreasService`, `ChronicleSituationService`, `ArgusChronicleNodeText` | the chronicle's calendar zone, language, platform phrase, model, catch-up days, the OVERALL entry, the situation block, the slot of the daily run | UTC, English, OVERALL on, block on (1,200 characters), 05:30 UTC | `ddd-module-agents-context-specialist` |
| `writeToolCallAudit.php` | `AI.writeToolCallAudit` (per key) | `AgentWriteToolCallsService` | the audit of writing tool calls (`enabled`) | off | `ddd-module-agents-observability-specialist` |
| `advisor.php` | `AI.advisor` (per key, `Config::getSetting()`) | `AgentAdvisorConsultationsService` | the advisor of `consultAdvisor` (skill Agent.Advisor): its model (`modelName`, else the STRONG tier of `AI.delegation.modelTiers`; neither: the tool is not offered), pictures per consultation (`maxPictures`), consultations per turn (`maxConsultationsPerTurn`), the longest brief (`maxBriefCharacters`) | no own model (the STRONG tier), 8, 3, 12,000 | `ddd-module-agents-autonomy-specialist` (delegation-and-sub-agents.md › The advisor) |
| `delegation.php` | `AI.delegation` (per key, `Config::getSetting()`) | `AgentDelegationModelTierSettings::current()` (`AgentDelegationModelTiersService`) | the model of each delegation tier (`modelTiers`: `FAST`, `BALANCED`, `STRONG` => a model of the catalog), the tier of a sub-agent that names none (`defaultTier`), the start cost of a sub-agent told to the model (`subAgentStartSeconds`) | no tier mapped (every sub-agent on its parent's model), no default tier, 8 s | `ddd-module-agents-autonomy-specialist` (delegation-and-sub-agents.md) |
| `decisionModel.php` | `AI.decisionModel` | `AgentDecisionModelSettings::current()` | the decision layer's mode and sites; `model`: the decision model of every site (null = `AIModel::DEFAULT_DECISION_MODEL`, Jev 1.16); `skillPreloadSecondRootBesideMemory` / `skillPreloadSecondRootBesideMemoryMinimumProbability`: a second root loaded beside an `Agent.Memory` pick of the roots pass (`Config::getSetting()`) | mode `off`, model null, second root true / 0.01 | `ddd-module-agents-decisions-and-guards-specialist` |
| conversationFiles.php (not shipped; the host adds it to change the default) | `AI.conversationFiles` | `AgentConversationFileStatesService::isScanStateShownToEveryReader()` (`Config::getSetting()`: a missing key keeps the default, a config file that cannot be read throws) | `scanStateForEveryReader`: whether a file of the conversation outside the reader's drive rights shows its scan state (state only, never node, space, link or preview) | true | `ddd-module-agents-observability-specialist` (turn-trace-and-inspect, section 10a) |
| `documents.php` | `AI.documents` | `AgentDocumentTextExtractionService::getSettings()`, `AgentDocumentSettings` (the drive read tools `readDocument`, `viewDocumentPages`) | document reading on or off, the largest document, the pages whose text is kept, the characters of one read, OCR and its tesseract languages (`ocrLanguages`), the cache group and lifetime of the extracted text, page images (on, per call, DPI) | on; 25 MB; 500 pages; 40000 characters; OCR on, tesseract's default language (English); Core's default group (set `redis`) 86400 s; page images on, 4 per call, 110 DPI | `ddd-module-agents-tools-specialist` (section Drive mounts) |
| `fileChanges.php` | `AI.fileChanges` | `AIConversationFileChangesService::getSettings()` (`AIConversationFileChangeSettings::fromConfigNode()`) | the record of the file changes of tool calls: on or off, diff limits and time budget, the object store of the whole diffs, and `retentionDays` (the age after which `app:agent:file-changes-purge` deletes a row and its stored diff) | on; previews only (no store named); 180 days (`AIConversationFileChangeSettings::DEFAULT_RETENTION_DAYS`) | `ddd-module-agents-observability-specialist` (debugging-a-turn.md, "File changes of a tool call") |
| `fileSources.php` | `AI.fileSources` | `AgentFileSourceSettings::fromConfigNode()` (limits per key as settings: [host-limit-settings.md](host-limit-settings.md)) (`FileSourcesAgentDriveStoreService`, `AgentFilePicturesService`, the drive tool `viewImages`) | per file source the tool that finds its files (`findTools`, named when the model tries to list a source), the limits of `viewImages` (`maxPerCall`, `maxSourceBytes`, `maxSourcePixels`) and the files per `AttachedFiles` block (`attachedFiles.maxFiles`, at most 50) | no find tools; 4 pictures per call; 20 MB and 50 megapixels per source picture; 12 attached files | `ddd-module-agents-tools-specialist` (section Drive mounts) |
| `ownerConsent.php` | `AI.ownerConsent` | `OwnerConsentSettings::current()` (`OwnerConsentRequest::forAction()`, `OwnerConsentVerdict::decided()`) | the owner-consent thresholds: `minimumProbability.stepExplained` and `minimumProbability.ownerAgreed`, both must be reached | 0.90 each | `ddd-module-agents-decisions-and-guards-specialist` (reference owner-consent) |
| `replyLanguage.php` | `AI.replyLanguage` | `AgentReplyLanguageSettings::current()` (per key with `Config::getSetting()`; a host file sets only the keys it changes) | the margin rule of the written reply language: `minimumWrittenProbabilityWithMargin` and `minimumWrittenMarginOverSecondLanguage` (a written answer below 0.9 still decides when it reaches the first and leads the next language by the second; a margin of 1.0 switches it off) | 0.8 / 0.5 | `ddd-module-agents-decisions-and-guards-specialist` (reference decision-sites, `replyLanguage`) |
| `decisionContext.php` | `AI.decisionContext` | `AgentDecisionContextSettings::current()` (owner consent, turn start, stall recovery) | how many characters of the conversation the decision models read (every cut marked) and the owner-consent second pass over the expanded lines | consent 700 / 4000 / 12000, turn start and stall recovery 600 owner / 300 assistant | `ddd-module-agents-decisions-and-guards-specialist` (reference owner-consent) |
| `drives.php` | `AI.drives` | `AgentDriveStoresService::isOutwardWriteConsentRequired()`; `showFiles` / `copyFiles` limits per key ([host-limit-settings.md](host-limit-settings.md)) (per key as a setting, `OUTWARD_WRITES_NEED_CONSENT_SETTING`) | whether a write into a READ_WRITE mount of a space people outside the staff see asks the owner first (`outwardWritesNeedConsent`); explicit WRITE_WITH_CONSENT mounts, read-only mounts and connected drives are not affected; what `findFiles` searches without `sources` / `spaces` (`findFiles.defaultSources`: `all` or `own`, `AgentDriveFindService::SETTING_DEFAULT_SOURCES`) and the seconds each place has when several are searched side by side (`findFiles.mountDeadlineSeconds`, `SETTING_MOUNT_DEADLINE_SECONDS`); whether every `findFiles` call logs its stages (`findFiles.logTimings`, `AgentFilesMCPPackage::SETTING_LOG_FIND_FILES_TIMINGS`) | true (consent); `all`; 8; false | `ddd-module-agents-tools-specialist` (agent-files-and-connected-drives.md) |
| `evalOutboundRecipients.php` | `AI.evalOutboundRecipients` | `EvalOutboundRecipientsService` | the test sinks an eval run may send to | none | `ddd-module-agents-observability-specialist` |
| `evalSuite.php` | `AI.evalSuite` | `AgentEvalResultFilesService::getResultsDirectory()`; the suite planning (`AgentEvalSuitePlanService`: `getSuiteDefinitions()`, `findFixturePath()`); the evaluation commands | the results folder of the evaluation runs; the resource group per fixture and the fixtures whose write cases run alone on their agent space; the suites a suite run plans (`suites`), the default fixture of each evaluation command (`fixturePaths`), the default judge and driver models of a judged case (`judgeModelName`, `driverModelName`); the cost limit of a run (`maxCostInUSD`, read by `AgentEvalRunCostsService::resolveMaxCostInUSD()`), the least charge of a case whose child left no result (`unmeasuredCaseCostInUSD`, read by `AgentEvalRunCostsService::chargeCaseWithoutMeasuredCost()`) and whether a judged run on a terminal asks after its estimate (`confirmCostEstimate`); eval runs in the admin: the case processes of a run (`adminStartMaxProcesses`, `AgentEvalRunEstimateService::getAdminStartMaxProcesses()`), the claim timeout and the heartbeat age of the reaper (`startClaimTimeoutSeconds`, `heartbeatStaleSeconds`), the cap presets (`capPresetPercents`), the highest cap a start accepts (`adminStartMaxCapInUSD`, `AgentEvalRunEstimateService::getAdminStartMaxCapInUSD()`; not named: the application's `maxCostInUSD`, else none), the tolerance of a confirmed estimate (`estimateToleranceForConfirmPercent`) and whether a console run takes the run slot (`consoleHonoursRunLock`), read by `AgentEvalSuiteRunJobsService` | `var/agent-evals`, no groups, no exclusive fixtures, no suites, no fixture paths, the package's judge and driver, a cost limit of 20.0 USD, a charge of at least 1.0 USD per case without a result, the estimate asks; 8 processes, 120 s, 300 s, presets 10 / 25 / 50 %, 5 % tolerance, the console honours the run slot | `ddd-module-agents-observability-specialist` |
| `toolOverlays.php` | `AI.toolOverlays` | `MCPToolOverlays` (entitlement, schema, mandate summary, run report) | per tool name: `accountRights` (replaces the attributes, `[]` = none), `description`, `summary`, `parameters`, `ownerFacingSubject` | none | `ddd-module-agents-tools-specialist` |
| `agentSpaceToolArgument.php` | `AI.agentSpaceToolArgument` | `AgentSpaceToolArgument` (`MCPSchema`, `AgentSpacesService`) | the space argument's name and description on the wire | `agentSpaceId`, the DTO's description | `ddd-module-agents-tools-specialist` |
| `agentTasks.php` | `AI.agentTasks` | `AgentTasksMCPPackage::findTaskListWidgetType()`; `schedules` limits per key (`AIConversationScheduleCreationLimits`, [host-limit-settings.md](host-limit-settings.md)) | the widget type of the task list (`taskListWidgetType`) | none | `ddd-module-agents-autonomy-specialist` |
| `agentVoice.php` | `AI.agentVoice` | `AgentVoiceConfiguration::current()` | the voice channel on or off (`enabled`), the store that keeps calls, the provider adapters and their settings, the language of a call, the limits of a call | off | `ddd-module-agents-voice-specialist` |
| `installationCheck.php` | `AI.installationCheck` | `AgentInstallationCheckService` (`app:agent:check-installation`) | checks skipped, findings accepted (unbound skills, unmapped rights, skill right gaps, skill-only rights, missing tables) | every check runs, nothing accepted | this skill, references/installation-check.md |
| `purposeRequirements.php` | `AI.purposeRequirements` | `AIConversationPurposesService::getPurposeByName()` | feature flags a purpose requires | none | `ddd-module-agents-skills-and-purposes-specialist` |
| `skillNamespaceGroups.php` | `AI.skillNamespaceGroups` | `AISkillCatalogDocService` | the groups of the admin skill screen | the package's groups | `ddd-module-agents-skills-and-purposes-specialist` |
| `skillPackages.php` | `AI.skillPackages` | `AISkillsService`, `AISkill::getPackageClassesBySkillName()` | which MCP packages each skill brings | the package's own skills | `ddd-module-agents-skills-and-purposes-specialist` |
| `skillRequirements.php` | `AI.skillRequirements` | `AISkillsService::applySkillRequirementOverlay()` | flags, rights and billing access a skill requires | none | `ddd-module-agents-skills-and-purposes-specialist` |
| `supervisor.php` | `AI.supervisor` | `SupervisorCheckpointService` | the supervisor switch, model and efforts | off | `ddd-module-agents-autonomy-specialist` |
| `toolCallImageStore.php` | `AI.toolCallImageStore` (legacy `AI.toolCallImageSpool` read, warned once) | `AgentToolCallImageStoreService`, `AgentToolCallImageStoreSettings` | the store of tool pictures without a store of their own: L1 process cache (group, max bytes, TTL), L2 shared cache (group, TTL, extend on read), L3 object store (name, key prefix; lifecycle is the host's), the wire profile (long edge, megapixels, WebP/JPEG, quality), the retention (on, newest picture results kept, pictures per call, pictures kept after a cut, the prompt cache anchor before the oldest picture result) | on; L1 APCu 64 MB / 600 s; L2 Core's default group (APCu → skipped and warned; set `redis`) 1800 s extended on read; L3 `agentToolImages` under `agent-tool-images/` when configured (warned otherwise); 2048 px / 3.75 MP / WebP 85; retention on, 4 results, 20 pictures (above them the oldest results leave until 10 remain), picture anchor on | `ddd-module-agents-context-specialist` (references/tool-picture-store.md) |
| `untrustedContent.php` | `AI.untrustedContent` | `MCPToolContentTrust` (the tool documentation, the tool-result screen, the reading rule of a result), `MCPToolExecutorService::holdCallAfterUntrustedRead()` | which packages and tools return trusted content beside `MCPToolReturnsTrustedContent` (`trustedPackages`, `trustedTools`), what a write after an untrusted read of the turn gets (`writeAfterUntrustedRead`: `off`, `ownerConsent` or `refuse`; an unknown value is `off` with a warning), whether a fetch of an unseen model-built URL is refused (`unseenUrlAfterUntrustedRead`: `refuse` or `off`) | no trusted extras, `off`, `refuse` | `ddd-module-agents-decisions-and-guards-specialist` |
| `usageScopesCountedElsewhere.php` | `AI.usageScopesCountedElsewhere` | `DDD\Domain\AI\Services\AIUsageEnvelopesService` (ddd-ai) | usage scopes left out of booked-cost recordings | the chat model's turn call | `ddd-module-agents-loop-specialist` |
| `webSearch.php` | `AI.webSearch` | `WebSearchConfiguration::findValue()` (`AIWebSearchService`, the web Argus repositories, `AgentWebSearchMCPPackage`) | the web research on or off (`enabled`), a switch and an endpoint per capability (search, url-to-markdown, screenshot), cache lifetimes, timeouts, the tools' limits, the search fee per request, the reading model; the settings of the host-mounted routes (`routes.pages`, `routes.search`, read per key with `Config::getSetting()` by `WebPageMarkdownService` / `PerplexityWebSearchService`; secret `AI_WEB_SEARCH_PERPLEXITY_API_KEY` in env) | off, no endpoints; routes: 5 URLs / 5 queries per call, 12 s per page call, 60,000 characters per page | `ddd-module-agents-tools-specialist` |

## The four files of this skill

### `agentApplicationNames.php`

| Key | Meaning |
|---|---|
| `traceLinePrefix` | the prefix of every trace line the module writes to the log (existing log filters of a host match it) |
| `consoleAssistantLabel` | the label in front of the agent's lines on the console (`<label>> text`) |

### `agentApplicationWording.php`

The words the module puts into its sentences for the model and the owner. Every key is listed in
`AgentApplicationWording::DECLARED_PROPERTY_NAMES` with its default on the class; a key the host leaves out, leaves
empty or sets to a non-string keeps the default. Groups:

- **The space and the billed entity:** `billingEntityName`, `agentSpaceName`, `agentSpaceContextLabel`,
  `agentSpaceContextStateKind`, `agentSpaceContextSubjectName`, `agentSpaceFactsStateName`,
  `agentSpaceOwnDataExamples`, `agentSpaceQuestionTopicExamples`. The host's base prompt writes the same
  `agentSpaceContextLabel` in front of `{%AGENT_SPACE_CONTEXT%}`. Changing `agentSpaceContextStateKind` later stops the
  reading of the notes stored under the earlier kind.
- **Owner consent and outward actions:** `ownerConsentSameTargetExamples`,
  `ownerConsentSameTargetWrittenDifferentlyExample`, `ownerConsentDifferentTargetExamples`, `outwardActionKinds`,
  `outwardActionConsentException`.
- **Runs, plans and purposes:** `workContinuedAfterOwnerMessageName`, `seededPlanConversationName`,
  `seededPlanBackgroundWorkExamples`, `purposeBoundSkillLoadAdvice`, `criterionRecordName`,
  `criterionStageToolExamples`, `runReportNotApplicableItemsSentence` (a translation key with `%items%`).
- **Decisions:** `skillPreloadFactsMeaning`, `replyLanguageFurtherCoveredSentences`, `identityOrClassProposalSubject`,
  `identityOrClassRejectedCriterion`, `identityOrClassNotRejectedCriterion`, `assistantKindDescription`.

An empty example key leaves the examples out of the sentence. Which sentence reads which key: the docblock of each
property of `AgentApplicationWording`.

### `agentEgress.php`

| Key | Meaning |
|---|---|
| `transferStallAbort` | `bytesPerSecond` and `seconds`: the transfer of a model call ends as a transport failure when fewer bytes per second arrive on average over that many seconds; `seconds` 0 switches it off |
| `liteLlmEndpoint` | the load endpoint of a proxy egress (`POST:https://…/chat/completions`) that `DEV_AI_AGENT_EGRESS=litellm` selects per process, for tests only; null ignores the switch with a log line |

The wire API of a model is no key of this package: the model catalog of mgamadeus/ddd-ai names it
(`settings.agentWireApi` in `config/app/AI/models.php`, which a host overrides at the same path: `chatCompletions`,
`responses` for an OpenAI model, `messages` for an Anthropic model), and a conversation's run settings override it. The
agent checks the value (`AgentWireConfiguration::resolveWireApiOfCatalogValue()`); `responses` and `messages` need the
direct OpenRouter egress, so under `DEV_AI_AGENT_EGRESS=litellm` every model speaks Chat Completions. Details:
`ddd-module-agents-context-specialist` (prompt-cache-and-stable-prefix, sections 3 and 5a).

**A model served by an alternative to OpenRouter.** When the host names a provider that follows the same standard
(OpenAI-compatible Chat Completions) in `AI.modelCalls.providers` of mgamadeus/ddd-ai and the model's catalog row names
it (`modelCallProvider`, `modelCallProviderModelId`), every model call of the agent with that model goes to the
provider: agent turns, compaction, summaries, memory extraction and reconcile, language detection, search rerank and
the other side calls (all declare the direct OpenRouter Chat Completions endpoint, which ddd-ai replaces). For an agent
turn, `ArgusAIAgentConversation::targetsDirectOpenRouterEgress()` answers false for such a model, so a `responses` or
`messages` catalog value falls back to Chat Completions (a run settings' row naming one is refused as for a proxy), the
carried reasoning is off by default and `reasoning_details` is never sent, no OpenRouter `provider` block, no
`reasoning.context` and no Anthropic cache markers go out, and the reasoning effort takes the provider's
`reasoningFormat`. The cost is the provider's `usage.cost`, else the catalog price. A model naming an unknown provider
fails when its wire is resolved, with the configured names. Without `providers` nothing changes. Keys and errors: skill
`ddd-module-ai-specialist` › "Alternatives to OpenRouter".

### `agentPersona.php`

| Key | Meaning |
|---|---|
| `agentName` | the agent's name, `{%AGENT_NAME%}` in the base prompt and the character prompt |
| `productName` | the product name when the space service names none for a conversation (`{%PRODUCT_NAME%}`); `AgentSpacesService::findProductNameOfConversation()` answers per conversation |

## Environment variables

The module reads secrets from the environment (provider keys, the AgentConnections encryption key and provider
secrets, each named in its config file) and two developer switches. `AgentEnvironmentVariables` names the switches:
`DEV_` names a developer sets inline for one process (`DEV_AI_AGENT_TRACE_ENABLED=1 bin/console …`), read raw from
the process environment, never from an env file and never set on a server. Every other value is a setting above.

| Variable | Effect |
|---|---|
| `DEV_AI_AGENT_TRACE_ENABLED` | `1` / `true`: the agent's trace lines are written to the log (local runs) |
| `DEV_AI_AGENT_EGRESS` | `litellm`: this process's agent model calls go through `liteLlmEndpoint` (tests) |

The unloading unit and the sub-skill tool discovery are settings only (`AI.contextRetention.unloadGranularity`,
`AI.agentSkills.subSkillToolDiscovery`); the evaluation commands compare their values with `--unload-granularity`
and `--sub-skill-tool-discovery`.
