# Knowledge check 0.41.0

Version: 0.41.0
Since: v0.40.2

A minor release (breaking in a 0.x package): every limit a host may move is a setting read per key through
`AgentLimitSettings`, with raised defaults; `viewImages` draws an SVG through Core's `SvgRasterizer`; Slack posts with
more than 10 files complete in groups of 10 and dropped inbound files are logged; the package's canvas bodies stay
reachable after a host replaces one; the team-share rules are pure exports; `FilesAgentConnectionAdapter::readFile()`
is removed. No schema change.

## Changelog entries

- **Changed defaults (behaviour change for every host that sets nothing):** `viewImages` shows up to 8 pictures per call (was 4); a `showFiles` card up to 50 files (was 20); `copyFiles` up to 200 files and empty folders per call (was 50); a chat post up to 20 files (was 10); the OCR fallback of `readDocument` up to 50 pages (was 20); the mail reader fetches IMAP messages up to 10 MB (was 2 MB). A host that wants the old values sets the keys below. — `ddd-module-agents-specialist` › host-limit-settings.md (table, old values marked), routing row in SKILL.md; tools SKILL.md (viewImages eight, at most 12)
- **Added: host limit settings.** Every hard-coded limit a host may raise or lower is a key in the package's config files, read per key with `Config::getSetting()` through `DDD\Domain\AI\Libs\Settings\AgentLimitSettings` (a host file that leaves a key out keeps the package default; never an environment variable). New keys: `AI.fileSources.viewImages.maxPerCall` (8, at most 12) and `.svgMaxEdgePixels` (1024); `AI.drives.showFiles.maxFilesPerCard` (50, at most 100), `AI.drives.copyFiles.maxItems` (200), `.maxTargets` (10), `.maxFolderDepth` (12); `AI.documents.maxOcrPages` (50), `AI.documents.textFileExtensions`; `AI.agentConnections.operationLimits.` `chatPostMaxFiles` (20), `chatPostMaxTotalBytes` (100 MB), `imapMessageMaxBytes` (10 MB), `slackMaxFilesPerMessage` (10), `driveCopyMaxParts` (50), `driveCopyMaxPartBytes` (100 MB), `driveShareRoles` (`reader`, `commenter`, `writer`, `fileOrganizer`; a subset narrows), `calendarFreeSlotsMaxDays` (62), `calendarAgendaMaxCalendars` (20, at most 50); `AI.agentTasks.schedules.` `maxActivePerAgentSpace` (20), `maxRecurringCreatedPerDay` (5), `maxCronFiringsPerDay` (4), `minSecondsBetweenFirings` (0), `scheduleToolsInScheduledRuns` (false); `AI.agentGoals.maxTreeDepth` (3); `AI.agentUI.maxScreenFilters` (6, at most 20), `clientToolAnswerMaxCharacters` (24,000), `screenPictureMaxBytes` (614,400, at most 5 MB), `screenPictureMaxPixels` (4,000,000, at most 20 MP); `AI.webSearch.hits.maxHitsPerQueryCeiling` (20); `AI.contextRetention.maxIdenticalFailedReads` (2), `.maxStepsPerTurnCeiling` (120). The table with the getters: skill `ddd-module-agents-specialist`, reference `host-limit-settings.md`. Fixed and no setting: the tool picture decoder (PNG/JPEG/WebP, 5 MB, 20 MP), the executor's 12 pictures per result, Core's untrusted-input helpers, the safe outbound links, the IMAP and MIME protocol caps. — `ddd-module-agents-specialist` › host-limit-settings.md (every key, bound, getter; what stays fixed), config-map.md; the package's config files under `config/app/AI/` carry each key with its default
- **Added: `viewImages` shows an SVG** as the PNG Core's `SvgRasterizer` draws (Core 3.64.0; sanitised, `rsvg-convert` under a memory cap), fitted into `svgMaxEdgePixels`. Where Core cannot render, the SVG is refused before a byte is read with Core's reason (`cannot rasterise SVG here: <reason>`). **Host action for SVG:** install `librsvg2-bin` (Debian / Ubuntu; `librsvg` on Alpine) and `prlimit` (util-linux) in the image of the workers; without them nothing changes but the refusal names why. `showImages` still refuses an SVG without a gallery preview. `AgentFilePicturesService::requireNoSvgPicture()` is replaced by `requireSvgPictureRasterisable()`; new `findSvgRasterizerUnavailabilityReason()`, `rasterizeSvgToPng()`, `isSvgContent()`. — `ddd-module-agents-tools-specialist` › file-sources-in-the-drive-tools.md "SVG (0.41.0)", SKILL.md; host-limit-settings.md (svgMaxEdgePixels, host packages)
- **Changed: Slack.** A chat post with more than 10 files completes its uploads in groups of 10 (the first carries the text). Files of an inbound message beyond `slackMaxFilesPerMessage` are no longer dropped silently: each such message is a WARNING of the issues log (error group `agentConnectionChatFilesDropped`). — `ddd-module-agents-tools-specialist` › slack-colleague-mode.md; host-limit-settings.md "Chat post files", "Slack files per message"
- **Changed: limit constants are defaults.** Code that compares against a limit asks the getter (`RunSettings::getMaxStepsPerTurnCeiling()`, `AgentGoal::getMaxTreeDepth()`, `AgentUIMCPPackage::getMaxFilters()`, …); the constants keep their names and hold the defaults. `WebSearchHitListFilters::fromToolArguments()` takes the hit ceiling as an optional last argument. The web client applies up to 20 screen filters and a drive files card up to 100 references. — host-limit-settings.md (constants paragraph); autonomy › delegation-and-sub-agents.md, schedules-and-unattended-runs.md; context › goals.md; tools › agent-ui-and-system-tools.md
- **Added (web): the package's canvas bodies stay reachable.** `/renderer` exports `ImageGalleryCanvasBody`, the frozen map `packageCanvasBodies` and `getPackageCanvasBody(canvasId)`: a host that replaces a package body with `registerCanvasBodies` can still wrap the original. — `ddd-module-agents-widgets-specialist` › interaction-contracts.md (canvas section), routing row in SKILL.md
- **Added (web): the team-share rules of released drive roots are pure.** `agentConnectionDriveTeamShareFilesLevelChoicesUnder`, `isAgentConnectionDriveTeamShareAsConnection`, `AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS` and `AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION` are exported by `./connections/pure` and `./admin/connections-api` too (the same bindings as `./admin`). — `ddd-module-agents-specialist` › admin-views.md; web/README.md
- **Added: a contract test that every tool of the package declares its effect** (`EveryPackageToolDeclaresAnEffectTest`), the 42 connection tools named on their own; all already carried `MCPToolEffect`. — `ddd-module-agents-tools-specialist` › SKILL.md rule 2
- **Removed:** `FilesAgentConnectionAdapter::readFile()` and its Google implementation (no caller; reading a connected drive's file goes through `readDocument` / the drive content reader). A host adapter that implements it keeps an unused method. — no skill named the method; agent-files-and-connected-drives.md names the drive content reader

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationScheduleCreationLimits::areScheduleToolsAllowedInScheduledRuns()` | src/Domain/AI/Entities/Conversations/Schedules/AIConversationScheduleCreationLimits.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AIConversationScheduleCreationLimits::getDefaultMaxCronFiringsPerDay()` | src/Domain/AI/Entities/Conversations/Schedules/AIConversationScheduleCreationLimits.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/schedules-and-unattended-runs.md |
| `AIConversationScheduleCreationLimits::getDefaultMinSecondsBetweenFirings()` | src/Domain/AI/Entities/Conversations/Schedules/AIConversationScheduleCreationLimits.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AIConversationScheduleCreationLimits::getMaxActiveSchedulesPerAgentSpace()` | src/Domain/AI/Entities/Conversations/Schedules/AIConversationScheduleCreationLimits.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AIConversationScheduleCreationLimits::getMaxRecurringSchedulesCreatedPerDay()` | src/Domain/AI/Entities/Conversations/Schedules/AIConversationScheduleCreationLimits.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AIConversationToolCallHistory::getMaxIdenticalFailedReads()` | src/Domain/AI/Entities/Conversations/Messages/AIConversationToolCallHistory.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AIWebSearchService::getMaxHitsPerQueryCeiling()` | src/Domain/AI/Services/WebSearch/AIWebSearchService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentClientToolRequest::getMaxAnswerTextChars()` | src/Domain/AI/Entities/ClientTools/AgentClientToolRequest.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentClientToolRequestsService::getMaxPictureBase64Chars()` | src/Domain/AI/Services/ClientTools/AgentClientToolRequestsService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentConnectionCalendarFreeSlotsService::getMaximumDays()` | src/Domain/AI/Services/Connections/AgentConnectionCalendarFreeSlotsService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentConnectionChatFilesDroppedException` | src/Domain/AI/Exceptions/Connections/AgentConnectionChatFilesDroppedException.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentConnectionChatPostFilesService::getMaximumFiles()` | src/Domain/AI/Services/Connections/AgentConnectionChatPostFilesService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentConnectionChatPostFilesService::getMaximumTotalBytes()` | src/Domain/AI/Services/Connections/AgentConnectionChatPostFilesService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentConnectionDriveReleasesService::getReleaseRoles()` | src/Domain/AI/Services/Connections/AgentConnectionDriveReleasesService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentConnectionDriveStepsService::getMaximumCopyParts()` | src/Domain/AI/Services/Connections/AgentConnectionDriveStepsService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentConnectionDriveStepsService::getMaximumDownloadBytes()` | src/Domain/AI/Services/Connections/AgentConnectionDriveStepsService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentConnectionsCalendarMCPPackage::getMaxAgendaCalendars()` | src/Presentation/Mcp/Client/Connections/AgentConnectionsCalendarMCPPackage.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentDocumentSettings::$maxOcrPages` | src/Domain/AI/Entities/Documents/AgentDocumentSettings.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentDocumentSettings::$textFileExtensions` | src/Domain/AI/Entities/Documents/AgentDocumentSettings.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentDocumentSettings::DEFAULT_MAX_OCR_PAGES` | src/Domain/AI/Entities/Documents/AgentDocumentSettings.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentDocumentSettings::DEFAULT_TEXT_FILE_EXTENSIONS` | src/Domain/AI/Entities/Documents/AgentDocumentSettings.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentFilePicturesService::SVG_RASTERISATION_FAILED_REASON` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilePicturesService::findSvgRasterizerUnavailabilityReason()` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilePicturesService::isSvgContent()` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFileSourceSettings::$svgMaxEdgePixels` | src/Domain/AI/Entities/Drives/AgentFileSourceSettings.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentFileSourceSettings::DEFAULT_MAX_VIEWED_IMAGES_PER_CALL` | src/Domain/AI/Entities/Drives/AgentFileSourceSettings.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentFileSourceSettings::DEFAULT_SVG_MAX_EDGE_PIXELS` | src/Domain/AI/Entities/Drives/AgentFileSourceSettings.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentFileTransfersService::getMaximumCopyTargets()` | src/Domain/AI/Services/Drives/AgentFileTransfersService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentFileTransfersService::getMaximumFolderDepth()` | src/Domain/AI/Services/Drives/AgentFileTransfersService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentFileTransfersService::getMaximumInlineParts()` | src/Domain/AI/Services/Drives/AgentFileTransfersService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentGoal::getMaxTreeDepth()` | src/Domain/AI/Entities/Conversations/Goals/AgentGoal.php | .claude/skills/ddd-module-agents-context-specialist/references/goals.md |
| `AgentLimitSettings` | src/Domain/AI/Libs/Settings/AgentLimitSettings.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentScreenPicture::getMaxBytes()` | src/Domain/AI/Entities/ClientTools/AgentScreenPicture.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentScreenPicture::getMaxPixels()` | src/Domain/AI/Entities/ClientTools/AgentScreenPicture.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentUIMCPPackage::getMaxFilters()` | src/Presentation/Mcp/Client/Agents/AgentUIMCPPackage.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `CalendarAgendaConversationWidget::DEFAULT_MAX_AGENDA_CALENDARS` | src/Domain/AI/Entities/Conversations/Widgets/CalendarAgendaConversationWidget.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `DriveFilesConversationWidget::DEFAULT_MAX_FILES_PER_CARD` | src/Domain/AI/Entities/Conversations/Widgets/DriveFilesConversationWidget.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `DriveFilesConversationWidget::getMaxFilesPerCard()` | src/Domain/AI/Entities/Conversations/Widgets/DriveFilesConversationWidget.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `ImageGalleryCanvasBody` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/interaction-contracts.md |
| `ImapClient::MAXIMUM_MESSAGE_BYTES_CEILING` | src/Domain/AI/Services/Connections/Adapters/Imap/ImapClient.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `ImapClient::MESSAGE_FETCH_OVERHEAD_BYTES` | src/Domain/AI/Services/Connections/Adapters/Imap/ImapClient.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `ImapClient::getMaximumMessageBytes()` | src/Domain/AI/Services/Connections/Adapters/Imap/ImapClient.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `RunSettings::getMaxStepsPerTurnCeiling()` | src/Domain/AI/Entities/Conversations/Messages/RunSettings.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `SlackAgentConnectionAdapter::MAXIMUM_FILES_PER_UPLOAD_MESSAGE` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `SlackAgentConnectionAdapter::getMaximumFilesPerMessage()` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `SlackAgentConnectionAdapter::reportDroppedFilesOfEvent()` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `getPackageCanvasBody` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/interaction-contracts.md |
| `packageCanvasBodies` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/interaction-contracts.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.40.2..HEAD`)
after the rebase onto 0.40.2. `CHANGELOG.md`: only `## Unreleased` changed; the `## 0.40.2` section is as tagged.

- Review of the change:
  - Limits: every new key is read through `AgentLimitSettings` (`Config::getSetting()`, per key, never an environment
    variable) and bounded (minimum 1, 0 for `minSecondsBetweenFirings`, 64 KB … 50 MB for the IMAP message; ceilings: 12
    pictures = the executor's flood guard, a contract test keeps both equal; 100 files per card and 50 calendars = what
    the web widgets render; 20 screen filters; screen pictures within the tool picture decoder's 5 MB / 20 MP; OCR pages
    within `maxExtractedPages`; SVG edge 16 … 4096 and below Core's own `maxEdgePixels`).
    Found: `AIWebSearchService::getMaxHitsPerQueryCeiling()` read its key from the whole web search file, the only one
    outside `AgentLimitSettings`. Fixed (`fix(web-search)`): read per key through `AgentLimitSettings`; asserted in
    `AgentLimitSettingsTest`.
  - No Core guard became a setting: the tool picture decoder, `SafeXml`, `ArchiveInspector`, `IsolatedProcess`,
    `ContainedPath`, the IMAP answer cap (`ImapClient::MAXIMUM_RESPONSE_BYTES`) and the MIME nesting and part caps stay
    constants; only the message fetch size moved, its frame bounded by `ImapClient::MESSAGE_FETCH_OVERHEAD_BYTES`.
    Found: `imapMessageMaxBytes` had a floor but no ceiling, so a host could let one mail fill a worker's memory.
    Decided and fixed (`fix(connections)`): at most 50 MB (`ImapClient::MAXIMUM_MESSAGE_BYTES_CEILING`); test
    `AgentLimitSettingsTest::testTheImapMessageSizeStaysWithinItsCeilingWhateverTheHostSets()` (a host file of 1 GB
    reads 50 MB).
  - `driveShareRoles`: `readStringList()` with the allowed list `RELEASE_ROLES`; a value outside it is dropped, a list
    that keeps nothing falls back to the default; `organizer` / `owner` never reach a grant. Narrows only.
  - SVG: the bytes reach only Core's `SvgRasterizer::rasterizeToPng()` (sanitised inside Core); the package never
    parses them (libmagic type only). Refused unread where Core cannot render, on the file-source path and on the
    connected-drive path. Found: `resolvePicture()` (a kept picture read again after a turn or resume) read the SVG's
    bytes before asking whether the rasteriser runs. Fixed (`fix(files)`): it asks `requireSvgPictureRasterisable()`
    first; test `AgentSvgPicturesTest::testAKeptSvgPictureIsNotReadAgainWhereNoRasteriserRuns()` (fails without the fix).
  - Slack: all files are uploaded, then completed with `array_chunk` in groups of
    `SlackAgentConnectionAdapter::MAXIMUM_FILES_PER_UPLOAD_MESSAGE`; channel and thread on every group, the text only on
    the first, the result's id from the first answer. Correct; it had no test. Added
    `AgentConnectionSlackColleagueRulesTest::testMoreThanTenFilesAreCompletedInGroupsOfTenAndOnlyTheFirstCarriesTheText()`
    (23 files → 10, 10, 3). The 0.40.2 bot rules and the 0.41.0 file changes merged without conflict; both kept.
  - `readFile()` removal: the commit carries `BREAKING CHANGE`; the changelog entry now says "Removed (breaking)" and
    what a caller changes.
  - Web: `packageCanvasBodies` is frozen and built before `canvasBodies` copies it, so a registration never reaches it;
    `getPackageCanvasBody()` answers undefined for a host canvas. The team-share helpers moved to
    `agent-connection-team-share.ts` and are re-exported by `agent-connection-drives.ts` (`./admin` keeps the same
    bindings; the entry spec compares identity).
  - `EveryPackageToolDeclaresAnEffectTest` scans every concrete `*MCPPackage` below `src/`, requires a known effect on
    every `#[MCPTool]` method and names the connection tools on their own (≥ 42).
- Skills new or updated, their `description` triggers: no new skill, no description change. `ddd-module-agents-specialist`
  gets a routing row "Raise or lower a limit"; `ddd-module-agents-widgets-specialist` gets the canvas-body replacement in
  its interaction-contracts row (pass); its description is at the length limit and already routes "a host frames the
  canvas".
- References and READMEs updated: specialist › host-limit-settings.md (new), config-map.md, admin-views.md,
  source-ownership.tsv; tools › file-sources-in-the-drive-tools.md (SVG, and the re-read refusal, pass),
  agent-files-and-connected-drives.md, slack-colleague-mode.md, agent-ui-and-system-tools.md,
  loop-control-fields-and-tool-written-messages.md; autonomy › delegation-and-sub-agents.md,
  schedules-and-unattended-runs.md; context › goals.md; loop › architecture-of-a-turn.md; widgets ›
  interaction-contracts.md; web/README.md; the config files' doc blocks.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): searched skills,
  `src`, `config`, READMEs for `requireNoSvgPicture`, `readFile(`, "four pictures", "maxPerCall ≤ 4", "at most 20
  pages", "2 MB" / `2_000_000`: no stale hit (the gallery's "four large" is `showImages`, unchanged).
- Standards (`ddd-standards`): settings in config files read with `Config::getSetting()`, no environment variable, no
  token or secret; SVG only through Core's untrusted-input helpers; the dropped-files report goes to `IssuesLogService`.
  Nothing to send back.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Raise the number of pictures viewImages takes per call." → `ddd-module-agents-tools-specialist` (viewImages in its
    description; SKILL.md names `AI.fileSources.viewImages.maxPerCall`, at most 12) and `ddd-module-agents-specialist`
    routing row "Raise or lower a limit" › host-limit-settings.md.
  - "Our agent should be able to post 30 files to Slack / copy 500 files / OCR 100 pages." → `ddd-module-agents-specialist`
    › host-limit-settings.md (`chatPostMaxFiles`, `copyFiles.maxItems`, `maxOcrPages` within `maxExtractedPages`).
  - "The agent should see an SVG." / "viewImages says cannot rasterise SVG here." → `ddd-module-agents-tools-specialist`
    › file-sources-in-the-drive-tools.md "SVG (0.41.0)": install `librsvg2-bin` and `prlimit` in the worker image;
    Core's reason names what is missing; `svgMaxEdgePixels`.
  - "Replace the ImageGallery body but keep the package one." → `ddd-module-agents-widgets-specialist` (description:
    "a host frames the canvas"; routing row › interaction-contracts.md): `registerCanvasBodies({ imageGallery: … })`,
    wrap `ImageGalleryCanvasBody` or `getPackageCanvasBody("imageGallery")` from `/renderer`.
  - "Slack files of a message went missing." → `ddd-module-agents-tools-specialist` › slack-colleague-mode.md and
    host-limit-settings.md: beyond `slackMaxFilesPerMessage` they are a WARNING in the issues log
    (`agentConnectionChatFilesDropped`).
  - "Only let the agent share drive roots read-only." → host-limit-settings.md › `driveShareRoles` `['reader']`.
  - "Use the team-share rules without the admin bundle." → specialist › admin-views.md: `./connections/pure`.
