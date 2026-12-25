# Host limit settings

**Reader:** host developer

Contents: how a limit setting is read · every key with its default · notes per limit.

Every limit of the agent that a host may raise or lower is a setting in the package's config files under
`config/app/AI/`. The settings are read **per key** with Core's `Config::getSetting()` through
`DDD\Domain\AI\Libs\Settings\AgentLimitSettings` (`readInt()`, `readFloat()`, `readBool()`, `readStringList()`): the application's file
(and its stage file below `@stages/<APP_STAGE>/`) first, then the package's file, then the default
the code names. A host file that replaces a package file whole but leaves one of these keys out keeps the package
default for that key. They are settings, never environment variables (skill `ddd-standards`, settings and secrets).

A setting only moves a limit inside its bounds: never below 1 (0 where 0 means "none"), never above a fixed ceiling
where one exists. What stays fixed and is no setting: the tool picture decoder (PNG, JPEG, WebP; 5 MB; 20 MP,
`ToolResultImage`), the executor's flood guard of 12 pictures per result (`MCPToolExecutorService::MAX_IMAGES_PER_TOOL_CALL_CEILING`),
Core's untrusted-input helpers (`SafeXml`, `ArchiveInspector`, `IsolatedProcess`, `ContainedPath`), the safe outbound
links, and the IMAP / MIME protocol caps (answer and literal size `ImapClient::MAXIMUM_RESPONSE_BYTES`, nesting depth,
parts).

## Every key with its default

Defaults changed in 0.41.0 are marked with the old value.

| Key | Default | Bound | Read by |
|---|---|---|---|
| `AI.fileSources.viewImages.maxPerCall` | **8** (was 4) | 1 … 12 | `AgentFileSourceSettings::$maxViewedImagesPerCall` |
| `AI.fileSources.viewImages.svgMaxEdgePixels` | 1024 (new) | 16 … 4096 | `AgentFileSourceSettings::$svgMaxEdgePixels` |
| `AI.drives.showFiles.maxFilesPerCard` | **50** (was 20) | 1 … 100 | `DriveFilesConversationWidget::getMaxFilesPerCard()` |
| `AI.drives.copyFiles.maxItems` | **200** (was 50) | ≥ 1 | `AgentFileTransfersService::getMaximumInlineParts()` |
| `AI.drives.copyFiles.maxTargets` | 10 | ≥ 1 | `AgentFileTransfersService::getMaximumCopyTargets()` |
| `AI.drives.copyFiles.maxFolderDepth` | 12 | ≥ 1 | `AgentFileTransfersService::getMaximumFolderDepth()` |
| `AI.drives.copyFiles.backgroundAboveItems` | 5 (new) | ≥ 0 (0 = never) | `AgentFileTransfersService::getBackgroundAboveItems()` |
| `AI.drives.copyFiles.backgroundLimitSeconds` | 1800 (new) | ≥ 60, at most `AI.backgroundJobs.maxRunSeconds` | `AgentFileTransfersService::getBackgroundLimitSeconds()` |
| `AI.drives.copyFiles.parallelTransfers` | 4 (new) | 1 … 8 | `AgentFileTransferSlicesService::getParallelTransfers()` |
| `AI.documents.maxOcrPages` | **50** (was 20) | 1 … `maxExtractedPages` | `AgentDocumentSettings::$maxOcrPages` |
| `AI.documents.textFileExtensions` | `txt, text, md, markdown, csv, tsv, json, xml, html, htm, log, yaml, yml, ini, rtf, tex, srt, vtt` | letters and digits | `AgentDocumentSettings::$textFileExtensions` |
| `AI.agentConnections.operationLimits.chatPostMaxFiles` | **20** (was 10) | ≥ 1 | `AgentConnectionChatPostFilesService::getMaximumFiles()` |
| `AI.agentConnections.operationLimits.chatPostMaxTotalBytes` | 104,857,600 (100 MB) | ≥ 1 | `AgentConnectionChatPostFilesService::getMaximumTotalBytes()` |
| `AI.agentConnections.operationLimits.imapMessageMaxBytes` | **10,485,760** (was 2,000,000) | 64 KB … 50 MB (`ImapClient::MAXIMUM_MESSAGE_BYTES_CEILING`) | `ImapClient::getMaximumMessageBytes()` |
| `AI.agentConnections.operationLimits.mailMaxFiles` | 10 (new) | ≥ 1 | `AgentConnectionMailFilesService::getMaximumFiles()` |
| `AI.agentConnections.operationLimits.mailFilesMaxBytes` | 26,214,400 (25 MB, new) | ≥ 1 | `AgentConnectionMailFilesService::getMaxTotalBytes()` |
| `AI.agentConnections.operationLimits.mailSignatureDerivationMailCount` | 40 (new) | 5 … 100 | `AgentConnectionsMailMCPPackage::deriveMailSignature()` |
| `AI.agentConnections.operationLimits.slackMaxFilesPerMessage` | 10 | ≥ 1 | `SlackAgentConnectionAdapter::getMaximumFilesPerMessage()` |
| `AI.agentConnections.operationLimits.chatChannelHistoryMaxMessages` | 30 (new) | 1 … 100 | `AgentConnectionsChatMCPPackage::getChannelHistoryMaximumMessages()` |
| `AI.agentConnections.operationLimits.chatChannelContextMessages` | 8 (new) | 0 … 30 (0 = off) | `AgentConnectionInboundService::getChannelContextMaximumMessages()` |
| `AI.agentConnections.operationLimits.chatChannelContextMaxCharacters` | 4,000 (new) | 500 … 20,000 | `AgentConnectionInboundService::getChannelContextMaximumCharacters()` |
| `AI.agentConnections.operationLimits.chatChannelContextMaxAgeMinutes` | 1,440 (new) | 5 … 10,080 | `AgentConnectionInboundService::getChannelContextMaximumAgeMinutes()` |
| `AI.agentConnections.operationLimits.driveCopyMaxParts` | 50 | ≥ 1 | `AgentConnectionDriveStepsService::getMaximumCopyParts()` |
| `AI.agentConnections.operationLimits.driveCopyMaxPartBytes` | 104,857,600 (100 MB) | ≥ 1 | `AgentConnectionDriveStepsService::getMaximumDownloadBytes()` |
| `AI.agentConnections.operationLimits.driveShareRoles` | `reader, commenter, writer, fileOrganizer` | a subset of these four | `AgentConnectionDriveReleasesService::getReleaseRoles()` |
| `AI.agentConnections.operationLimits.calendarFreeSlotsMaxDays` | 62 | ≥ 1 | `AgentConnectionCalendarFreeSlotsService::getMaximumDays()` |
| `AI.agentConnections.operationLimits.calendarAgendaMaxCalendars` | 20 | 1 … 50 | `AgentConnectionsCalendarMCPPackage::getMaxAgendaCalendars()` |
| `AI.agentTasks.schedules.maxActivePerAgentSpace` | 20 | ≥ 1 | `AIConversationScheduleCreationLimits::getMaxActiveSchedulesPerAgentSpace()` |
| `AI.agentTasks.schedules.maxRecurringCreatedPerDay` | 5 | ≥ 1 | `AIConversationScheduleCreationLimits::getMaxRecurringSchedulesCreatedPerDay()` |
| `AI.agentTasks.schedules.maxCronFiringsPerDay` | 4 | ≥ 1 | `AIConversationScheduleCreationLimits::getDefaultMaxCronFiringsPerDay()` (per account: `findMaxCronFiringsPerDayForAccount()`) |
| `AI.agentTasks.schedules.minSecondsBetweenFirings` | 0 (none) | ≥ 0 | `AIConversationScheduleCreationLimits::getDefaultMinSecondsBetweenFirings()` (per account: `findMinSecondsBetweenFiringsForAccount()`) |
| `AI.agentTasks.schedules.scheduleToolsInScheduledRuns` | false | bool | `AIConversationScheduleCreationLimits::areScheduleToolsAllowedInScheduledRuns()` |
| `AI.agentGoals.maxTreeDepth` | 3 | ≥ 1 | `AgentGoal::getMaxTreeDepth()` |
| `AI.agentUI.maxScreenFilters` | 6 | 1 … 20 | `AgentUIMCPPackage::getMaxFilters()` |
| `AI.agentUI.clientToolAnswerMaxCharacters` | 24,000 | ≥ 1 | `AgentClientToolRequest::getMaxAnswerTextChars()` |
| `AI.agentUI.screenPictureMaxBytes` | 614,400 | 1 … 5 MB | `AgentScreenPicture::getMaxBytes()` |
| `AI.agentUI.screenPictureMaxPixels` | 4,000,000 | 1 … 20 MP | `AgentScreenPicture::getMaxPixels()` |
| `AI.webSearch.hits.maxHitsPerQueryCeiling` | 20 | ≥ 1 | `AIWebSearchService::getMaxHitsPerQueryCeiling()` |
| `AI.contextRetention.maxIdenticalFailedReads` | 2 | ≥ 1 | `AIConversationToolCallHistory::getMaxIdenticalFailedReads()` |
| `AI.contextRetention.maxStepsPerTurnCeiling` | 120 | ≥ 1 | `RunSettings::getMaxStepsPerTurnCeiling()` |
| `AI.contextRetention.workingTurnMaxSteps` | 80 | ≥ 12, under `maxStepsPerTurnCeiling` | `AIConversationTurnBudget::getWorkingTurnMaxSteps()` (a turn with a task plan or with sub-agents it started; a purpose's own step budget wins) |
| `AI.contextRetention.workingTurnMaxCostUsd` | 4.00 | ≥ 0.01 | `AIConversationTurnBudget::getWorkingTurnMaxCostUsd()` (its sub-agents' spend included) |
| `AI.contextRetention.turnCostReserveShare` | 0.8 | 0 … 1 exclusive; outside switches the note off | `AIConversationTurnBudget::getCostReserveShare()` (from this share of a turn's cost cap the model is told once to wrap up and report) |
| `AI.contextRetention.turnCostStepEstimateMargin` | 1.5 | ≥ 1 (below counts as 1) | `AIConversationTurnBudget::getStepCostEstimateMargin()` (the factor on the newest measured step's cost in the estimate of the next step; the estimate plus the spend reaching the cap makes the step the tool-less closing step) |
| `AI.concurrency.maxConcurrentSubAgents` | 5 | ≥ 1 | `AIConversationRunClaimsService::getDelegationConcurrencyCap()` (the sub-agents with a model) |
| `AI.concurrency.maxConcurrentToolRuns` | 12 | ≥ 1 | `AIConversationRunClaimsService::getToolRunConcurrencyCap()` (the model-less tool runs, a pool of their own) |
| `AI.concurrency.maxConcurrentToolCallChildProcesses` | 6 | ≥ 1 | `AgentToolCallForkJoinService::getMaxConcurrentChildProcesses()` |
| `AI.concurrency.maxConcurrentToolRunSetRunners` | 4 | ≥ 1 | `AgentToolRunSetsService::getMaxRunnersOfSet()` (the processes that drive the item turns of one picture set at once, the set run's worker included; 1 = in the worker only) |

The constants the getters fall back to keep their names (`AgentFileTransfersService::MAXIMUM_INLINE_PARTS`,
`AgentConnectionChatPostFilesService::MAXIMUM_FILES`, `ImapClient::MAXIMUM_MESSAGE_BYTES`,
`AgentDocumentTextExtractionService::MAX_OCR_PAGES`, …) and hold the defaults above; code that compares against a limit
asks the getter, never the constant. The defaults new in 0.41.0 are constants too:
`AgentFileSourceSettings::DEFAULT_MAX_VIEWED_IMAGES_PER_CALL`, `AgentFileSourceSettings::DEFAULT_SVG_MAX_EDGE_PIXELS`,
`DriveFilesConversationWidget::DEFAULT_MAX_FILES_PER_CARD`, `CalendarAgendaConversationWidget::DEFAULT_MAX_AGENDA_CALENDARS`,
`AgentDocumentSettings::DEFAULT_MAX_OCR_PAGES`, `AgentDocumentSettings::DEFAULT_TEXT_FILE_EXTENSIONS`. The base64 cap of a
screen picture follows its byte cap (`AgentClientToolRequestsService::getMaxPictureBase64Chars()`).

## Notes per limit

- **viewImages:** the tool declares `#[MCPToolImageBudget(12)]`, so the executor keeps every picture the setting lets
  through. More pictures cost more tokens per call; the aggregate decoded bytes of one result stay capped by the
  executor (`MCPToolExecutorService::MAX_IMAGE_BYTES_PER_TOOL_CALL`). An SVG is drawn as a PNG by Core's `SvgRasterizer`
  (host packages: `librsvg2-bin` and `prlimit` of util-linux), fitted into `svgMaxEdgePixels`; without them it is
  refused with Core's reason (tools skill, `file-sources-in-the-drive-tools.md`).
- **showFiles:** the web card renders up to 100 references (`DRIVE_FILES_MAX_FILES` of the npm package).
- **copyFiles:** the item cap counts files and empty folders over all targets; a copy into a connected drive is a batch
  step of its own with `driveCopyMaxParts`. Above a cap nothing starts.
- **Chat post files:** Slack shows 10 files per message; a post with more completes its uploads in groups of 10
  (`SlackAgentConnectionAdapter::MAXIMUM_FILES_PER_UPLOAD_MESSAGE`, Slack's own limit, no setting; the first carries the
  text, the rest follow in the same channel and thread).
- **Slack files per message:** files of an inbound message beyond `slackMaxFilesPerMessage` are not taken; each such
  message is a WARNING of the issues log (`SlackAgentConnectionAdapter::reportDroppedFilesOfEvent()`, error group
  `agentConnectionChatFilesDropped`, carrier `AgentConnectionChatFilesDroppedException`), never silent.
- **Mail files (0.43.0):** `mailFilesMaxBytes` counts the files of one mail together (forwarded files included); Gmail
  takes 25 MB, so a higher value only helps an SMTP host that accepts more. Above the protocol caps nothing is sent:
  Gmail refuses a raw mail above 35 MB (`GoogleMailAgentConnectionAdapterTrait::GMAIL_MAXIMUM_MESSAGE_BYTES`).
  `mailSignatureDerivationMailCount` is the number of sent mails `deriveMailSignature` reads by default; the tool's own
  argument stays within 5 … 100.
- **Chat channel history and context (0.44.0):** the keys are `AgentLimitSettings::CHAT_CHANNEL_HISTORY_MAX_MESSAGES`,
  `AgentLimitSettings::CHAT_CHANNEL_CONTEXT_MESSAGES`, `AgentLimitSettings::CHAT_CHANNEL_CONTEXT_MAX_CHARACTERS` and
  `AgentLimitSettings::CHAT_CHANNEL_CONTEXT_MAX_AGE_MINUTES`; the defaults and ceilings are
  `AgentConnectionsChatMCPPackage::CHANNEL_HISTORY_MAXIMUM_MESSAGES` (30), `AgentConnectionsChatMCPPackage::CHANNEL_HISTORY_MAXIMUM_MESSAGES_CEILING`
  (100), `AgentConnectionInboundService::DEFAULT_CHANNEL_CONTEXT_MESSAGES` (8), `AgentConnectionInboundService::CHANNEL_CONTEXT_MESSAGES_CEILING`
  (30), `AgentConnectionInboundService::DEFAULT_CHANNEL_CONTEXT_MAX_CHARACTERS` (4,000) and
  `AgentConnectionInboundService::DEFAULT_CHANNEL_CONTEXT_MAX_AGE_MINUTES` (1,440). One message of the context is cut
  to `AgentConnectionInboundService::CHANNEL_CONTEXT_MESSAGE_MAX_CHARACTERS` (1,000, no setting). `chatChannelContextMessages`
  0 switches the context of a new top-level conversation off; the history read of `readChatThread` stays.
- **IMAP:** the answer of a message fetch may be the message plus its frame (`ImapClient::MESSAGE_FETCH_OVERHEAD_BYTES`);
  every other command keeps `MAXIMUM_RESPONSE_BYTES`.
- **Share roles:** a host narrows the roles a release may grant (`['reader']` = read-only releases); `organizer` and
  `owner` are never granted, whatever the setting names.
- **Schedules:** `maxCronFiringsPerDay` and `minSecondsBetweenFirings` are the defaults of every account; the two hooks
  of `AIConversationSchedulesService` still answer per account. `scheduleToolsInScheduledRuns` true lets a scheduled run
  create, change or delete schedules (off by default: a run re-created its own schedule instead of executing).
- **Client tools:** the package's web client answers with at most 24,000 characters and its largest screen picture
  stays below the defaults; a lower server value refuses its larger answers.
- **Steps per turn:** the ceiling bounds every run setting, purpose (`plannedTurnMaxStepsCeiling`) and delegation; it is
  read when the purpose files are parsed and when a turn's budget is built.
