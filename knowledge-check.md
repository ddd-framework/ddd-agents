# Knowledge check 2.25.0

Version: 2.25.0
Since: v2.24.0

## Changelog entries

- **feat: `findFiles` searches several places side by side, through Argus, under a deadline.** One place stays a direct call. Several places: every mount whose store prepares its search as one HTTP request (new optional tagged port `AgentDriveMountSearchLoader`, `AgentDriveMountSearch`) goes out together through the Argus container `ArgusAgentDriveMountSearches`; the others (a connected Google Drive) are searched in this process while those calls travel. The answers are merged in mount order with the old order and limit; a place cut inside its page goes on behind its last shown hit. New setting `AI.drives.findFiles.mountDeadlineSeconds` (default 8): a place that does not answer in time is named ("… not searched within 8 s", skipped place `TIMED_OUT`), a connected drive's walk stops at the deadline and answers what it found with a continuation ("… not searched completely within 8 s"); the other places' hits return (`AgentConnectionDriveScopeService::setSearchDeadlineHr()`, `AgentDriveFindRequest::$searchDeadlineHr`, `AgentDriveFindResult::$isCutByDeadline`, `AgentConnectionDriveItems::$isCutByDeadline`). — ddd-module-agents-tools-specialist › references/agent-files-and-connected-drives.md (side by side through Argus, deadline, continuation); ddd-module-agents-specialist › references/config-map.md (`drives.php`); config/app/AI/drives.php
- **feat: `findFiles` selects its places and has the filters of the screen search.** New parameters `sources` (`own` = our drive: the own drive and every mounted space; `all`; a connected drive by path or name), `spaces` (narrows our drive to spaces, `own` = this conversation's space), `inContent` (false = names only), `createdSince` / `createdUntil`, `uploadedBy` (`me` or a principal key), `origins`. A place that cannot apply a filter names it. New setting `AI.drives.findFiles.defaultSources` (default `all`; `own` searches only our drive when a call names no place). `AgentDriveMount::$isConnectedDrive` (set by the store of a connected drive) keeps connected drives out of `own`. The tool description, its summary and the skill Agent.Files tell the model that a search without `sources` is slow and when to pass the own drive, a connected drive or `all`. — ddd-module-agents-tools-specialist › references/agent-files-and-connected-drives.md (request fields, `sources` / `spaces`, unapplied filters); config/app/AI/Skills/Agent/Files.md (when to pass `sources`); config-map.md; `FindFilesDescriptionTest`
- **fix: `findFiles` takes the own drive's title alone as `in`** (the whole own drive) instead of answering "is no folder of this drive"; the list of mounts in a refusal says so. — ddd-module-agents-tools-specialist › references/agent-files-and-connected-drives.md (places of `in`: the own drive by its title)
- **fix: a content hit's passage is a window around the found word with its page or line** (the line of the found word in a text file), instead of the passage's first characters (`AgentDriveFile::buildMatchLine()`). — ddd-module-agents-tools-specialist › references/agent-files-and-connected-drives.md (a hit's passage line)
- Host notes: two new settings in `config/app/AI/drives.php` (`findFiles.defaultSources` = `all`, `findFiles.mountDeadlineSeconds` = 8). The side-by-side search of the drive of ours needs a ddd-clouddrive with `CloudDriveAgentDriveMountSearchLoaderService`; with an older one every place is searched in this process, one after the other under the same deadline, in mount order. Tests: the live test `tests/Live/FindFilesSourceSelectionLiveTest.php` (group `live`, runs only with `AI_MODEL_CALLS_OPENROUTER_API_KEY`). — config/app/AI/drives.php (docblock); config-map.md; ddd-module-agents-tools-specialist › references/agent-files-and-connected-drives.md (older ddd-clouddrive: in process, live test)
- **feat: the hits of `findFiles` as a widget bound to the call (`FileSearchResults`).** A `findFiles` answer with hits carries a ready block `{"type":"FileSearchResults","query":…,"hitsFromToolCallId":…}` and the platform note tells the model to copy it after one short sentence and never list the hits again (one clear file: `showFiles`; no block for a plain answer). On the phone line and in a conversation that answers in a chat thread of a connection the call names no block (`AgentFilesMCPPackage::isFileSearchBlockRenderedForCall()`, overridable; `AgentConnectionsService::isAnsweredInChatThread()`): the note asks for the best hits in words. The call stores its search (`AgentDriveFindMcpResponseDto` is a `ComposedViewBindableResult`): `AgentFileSearchResult` with the arguments, the places searched and left out with their reason (`AgentDriveSearchedPlace(s)`, `AgentDriveSkippedPlace(s)`), duration, time, the below-cut count and the ranked hit fields of ddd-clouddrive ≥ 2.9.0 (`AgentDriveFile::$rankClass`, `$searchScore`, `$matchedPart`, `$matchedPageKind`, `$matchedLine`, `$nameHighlights`, `$passageHighlights` as `AgentDriveTextRanges`, `$isBelowCut`, `$meaningMatchText`; `AgentDriveFindResult::$belowCutCount`, `$scope`). `AgentFileSearchResultsService` reads it with the VIEWER's rights (a hit the viewer may not open is counted in `hiddenHitCount`, never shown) and runs it again without a new message. Routes of `AgentConversationReadsTrait`: `GET /{aiConversationId}/fileSearches/{toolCallId}`, `POST /{aiConversationId}/fileSearches/{toolCallId}/searchAgain`. Web: the contract type `ConversationFileSearch` (`./contract`), the optional client operations `getConversationFileSearch` / `searchConversationFilesAgain` (HTTP and in-memory bindings, the polling wrapper; the read-only transcript client takes `getConversationFileSearch`), `DriveFileCard.openAtLocation` (`DriveFileLocation`: a store's canvas opener may open a file at a page, slide, sheet or line). Skill `Agent.Files` provides the widget type. Widgets skill › references/file-search-results.md. — ddd-module-agents-widgets-specialist › references/file-search-results.md; SKILL.md routing row; config/app/AI/Skills/Agent/Files.md
- **feat(web): the `FileSearchResults` widget and its canvas** (`registerFileSearchResultsWidget` of `./admin/chat-widgets`; web README › "File search results"): forms by the number of hits (empty with places and next steps, one, 2–5, best three + canvas, picture grid of 11 + "+N"), "As of HH:MM", "Search again", hidden hits as a number, choosing hits for the next message (`AttachedFiles`), listbox with one tab stop and a live region. **Host notes:** a host that calls `registerCloudDriveCanvases` of `@mgamadeus/ddd-clouddrive/canvas` gets the widget with it (next ddd-clouddrive release; option `fileSearchResults: false` to leave it out); any other host calls `registerFileSearchResultsWidget()` once beside its other chat widgets. The peer range of `@mgamadeus/ddd-admin-ui` is now ≥ 0.21.0 (the rows of `./search-hit`); a hit opens at its page or line with admin-ui ≥ 0.22.0 (`FileViewer` `openAt`). — web/README.md › "File search results"; ddd-module-agents-widgets-specialist › references/file-search-results.md
- **docs: the model-facing texts say "file widget", not "file card"** (`showFiles`, `findFiles`, `DriveFiles`, the files skill). **Host notes:** a host that mounts `AgentConversationReadsTrait` has both routes; a host with its own conversation client binding adds the two optional operations. The web widget itself (`registerFileSearchResultsWidget` of `./admin/chat-widgets`, rows of `@mgamadeus/ddd-admin-ui/search-hit`) needs `@mgamadeus/ddd-admin-ui` ≥ 0.21.0; `registerCloudDriveCanvases` of ddd-clouddrive registers it, else the host does. — model-facing texts only (`AgentFilesMCPPackage`, config/app/AI/Skills/Agent/Files.md); no "file card" left in them
- **fix: an AI picture's description holds only what it shows.** The drive's search read the whole generation prompt from the description ("… precise, expressive hand-drawn artwork, vocabulary card …"), so style words made almost every AI picture match "hand" or a card word. The description is now the subject (`AgentImageGenerationService::buildDescription()`): a set item's own `prompt` (`generateImageSet` passes it as `subject`), the new optional `subject` argument of `generateImages`, else the file name hint, else "AI image". The operation, model, size, the whole prompt, sources and conversation are the version comment (`buildProvenance()`, up to 2000 characters), which the drive keeps and does not index. Files written before stay as they are. Needs ddd-clouddrive with the 2000-character comment for the full prompt (an older one cuts it at 500). — ddd-module-agents-tools-specialist › references/image-generation.md (description = subject, provenance as version comment)
- **perf: the items of a picture set read the results' folder reference once.** `findFolderReference()` keeps a found reference `FOLDER_REFERENCE_MEMO_SECONDS` (30) per agent space, workspace and folder; the lookup was six drive calls per picture. Forgotten on a scope switch and per job (`kernel.reset`). — ddd-module-agents-tools-specialist › references/image-generation.md (`FOLDER_REFERENCE_MEMO_SECONDS`, `forgetFolderReferences()`)
- **fix(web): a `DriveFiles` card in the read-only view of a conversation no longer stays loading for ever.** The agent inspect view ("View only, you are watching live") renders rows without the agent window, so a card source that needs the host's store (ddd-clouddrive's, bound only in the agent window) waited without a request and the card kept its skeleton. `DriveFileCardsSource.useSourceBinding` (optional hook) is now called wherever a card renders (`DriveFileCardsSourceBinding`, before the read), and a read that has not settled after `DRIVE_FILE_CARDS_READ_TIMEOUT_MS` (20 s) fails (`DRIVE_FILE_CARDS_READ_TIMED_OUT`): the card shows its error state with a retry. A file the viewer may not open shows "No file to show", as before. Exported from `./widgets`: `DriveFileCardsSourceBinding`, `readFileCardsWithinTimeout`, both constants. **Host notes:** with ddd-clouddrive's source pass `useStoreDispatch` to `createCloudDriveCardsSource` (the next ddd-clouddrive release); an own source that needs the page's store implements `useSourceBinding`. — web/README.md › "Drive file cards (`DriveFiles`)"; web/src/widgets/DriveFilesConversationWidget/DriveFilesConversationWidget.md
- **perf: the item turns of a picture set run in several processes.** An item's turn after its provider call is mostly the file store (the drive sink: folder, free name, reserve, the bytes, complete, tags, then the wait for the drive's scan polled every second, the sandbox's pull mark, the folder's reference; about 3 s per picture in the field), and the set run drove those turns one after the other in its one worker: a wave of 27 took 27 × ~3.2 s however fast the provider was. The set run now starts helper runners (`AgentToolRunSetsService::startHelperRunnersOfSet()`): console processes of the new hidden command `app:agent:run-tool-run-set` (`AgentRunToolRunSetCommand`) that run the same loop over their share of the items (`AgentToolRunSetsService::findMaxHeldItemsOfRunner()`): each claims its items, starts their calls, books each picture once in its own item turn and drives the turn. The set run waits for them, adds their contact-sheet tiles (a result file each) and then shows ONE sheet in item order and resumes the parent once, as before. New setting `AI.concurrency.maxConcurrentToolRunSetRunners` (default 4 runners in all, the worker included; 1 = the old behaviour). Helpers start only where the parallel tool calls start child processes (the console script of `agentToolCallChildProcess.php`) and on the default database scope; otherwise every turn runs in the worker. Host: nothing to change; each helper boots a kernel (plan about 100–200 MB per helper), and up to that many pictures are stored at once (the drive sink's write slots still apply). Measured with a fake provider (15 s per call) and a sink of 3.2 s per picture, 27 pictures with the pool of 12: one runner 102.6 s (ends 3.2 s apart, as in the field), four runners 55.5 s — then the pool bounds it (three provider rounds); with `maxConcurrentToolRuns` 27, four runners 38.1 s and six runners 31.6 s. — ddd-module-agents-tools-specialist › references/image-generation.md › "Several runners per set"; ddd-module-agents-observability-specialist › references/console-commands.md (`app:agent:run-tool-run-set`); ddd-module-agents-specialist › references/host-limit-settings.md, host-duties.md, config-map.md (`AI.concurrency.maxConcurrentToolRunSetRunners`)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationFileSearchGetRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationFileSearchGetRequestDto.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AIConversationFileSearchGetResponseDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationFileSearchGetResponseDto.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentConnectionDriveItems::$isCutByDeadline` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDriveItems.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveScopeService::isSearchDeadlinePassed()` | src/Domain/AI/Services/Connections/AgentConnectionDriveScopeService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveScopeService::setSearchDeadlineHr()` | src/Domain/AI/Services/Connections/AgentConnectionDriveScopeService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionsService::isAnsweredInChatThread()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentConversationReadsTrait::getAIConversationFileSearch()` | src/Presentation/Api/Agents/Conversations/Controller/AgentConversationReadsTrait.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentConversationReadsTrait::searchAIConversationFilesAgain()` | src/Presentation/Api/Agents/Conversations/Controller/AgentConversationReadsTrait.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::$isBelowCut` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::$matchedLine` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::$matchedPageKind` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::$matchedPart` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::$meaningMatchText` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::$nameHighlights` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::$passageHighlights` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::$rankClass` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::$searchScore` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::MATCHED_PART_DESCRIPTION` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::MATCHED_PART_PASSAGE` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::MATCHED_PASSAGE_CHARACTERS_BEFORE_MATCH` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::PAGE_KIND_PAGE` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::PAGE_KIND_SHEET` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::PAGE_KIND_SLIDE` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::RANK_CLASSES` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::RANK_CLASS_ALL_WORDS` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::RANK_CLASS_EXACT_NAME` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::RANK_CLASS_MEANING` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::RANK_CLASS_NAME_PREFIX` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::RANK_CLASS_PHRASE` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::RANK_CLASS_SOME_WORDS` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFile::buildPassageWindow()` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::findMatchOffsetInPassage()` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::findMatchedWordLine()` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFilesFindRequestDto::$createdSince` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesFindRequestDto.php | left out: *RequestDto |
| `AgentDriveFilesFindRequestDto::$createdUntil` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesFindRequestDto.php | left out: *RequestDto |
| `AgentDriveFilesFindRequestDto::$inContent` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesFindRequestDto.php | left out: *RequestDto |
| `AgentDriveFilesFindRequestDto::$origins` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesFindRequestDto.php | left out: *RequestDto |
| `AgentDriveFilesFindRequestDto::$sources` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesFindRequestDto.php | left out: *RequestDto |
| `AgentDriveFilesFindRequestDto::$spaces` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesFindRequestDto.php | left out: *RequestDto |
| `AgentDriveFilesFindRequestDto::$uploadedBy` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesFindRequestDto.php | left out: *RequestDto |
| `AgentDriveFindAnswer::$belowCutCount` | src/Domain/AI/Entities/Drives/AgentDriveFindAnswer.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindAnswer::$durationMilliseconds` | src/Domain/AI/Entities/Drives/AgentDriveFindAnswer.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindAnswer::$searchedAt` | src/Domain/AI/Entities/Drives/AgentDriveFindAnswer.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindAnswer::$searchedPlaces` | src/Domain/AI/Entities/Drives/AgentDriveFindAnswer.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindAnswer::$skippedPlaces` | src/Domain/AI/Entities/Drives/AgentDriveFindAnswer.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindMcpResponseDto::$fileSearch` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFindMcpResponseDto.php | left out: *ResponseDto |
| `AgentDriveFindMcpResponseDto::$fileSearchResultsWidget` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFindMcpResponseDto.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindMcpResponseDto::FILE_SEARCH_WIDGET_GUIDANCE_LINE` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFindMcpResponseDto.php | left out: *ResponseDto |
| `AgentDriveFindMcpResponseDto::FILE_SEARCH_WITHOUT_WIDGET_GUIDANCE_LINE` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFindMcpResponseDto.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindMcpResponseDto::setFileSearch()` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFindMcpResponseDto.php | left out: *ResponseDto |
| `AgentDriveFindRequest::$createdSince` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::$createdUntil` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::$inContent` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::$origins` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::$searchDeadlineHr` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::$uploadedBy` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::$uploadedByMe` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::ORIGINS` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::ORIGIN_AGENT` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::ORIGIN_COPY` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::ORIGIN_IMPORT` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::ORIGIN_MIGRATED` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindRequest::ORIGIN_UPLOAD` | src/Domain/AI/Entities/Drives/AgentDriveFindRequest.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindResult::$belowCutCount` | src/Domain/AI/Entities/Drives/AgentDriveFindResult.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindResult::$isCutByDeadline` | src/Domain/AI/Entities/Drives/AgentDriveFindResult.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindResult::$scope` | src/Domain/AI/Entities/Drives/AgentDriveFindResult.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindResult::SCOPE_ALL_SPACES` | src/Domain/AI/Entities/Drives/AgentDriveFindResult.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindResult::SCOPE_CONNECTED_DRIVE` | src/Domain/AI/Entities/Drives/AgentDriveFindResult.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindResult::SCOPE_FOLDER` | src/Domain/AI/Entities/Drives/AgentDriveFindResult.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindResult::SCOPE_SPACE` | src/Domain/AI/Entities/Drives/AgentDriveFindResult.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindService::ARGUS_RECEIVE_GRACE_SECONDS` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::ARGUS_REQUEST_WRITE_SECONDS` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::CONTINUATION_SKIP_KEY_PREFIX` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::CUT_BY_DEADLINE_NOTE` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::DEADLINE_GUIDANCE_LINE` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::DEFAULT_MOUNT_DEADLINE_SECONDS` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::DEFAULT_SOURCE_VALUES` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::SETTING_DEFAULT_SOURCES` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-specialist/references/config-map.md |
| `AgentDriveFindService::SETTING_MOUNT_DEADLINE_SECONDS` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::SOURCE_ALL` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::SOURCE_OWN` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::TIMED_OUT_NOTE` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::dropShownHits()` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::findMountsOfSources()` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::getDefaultSource()` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::getMountDeadlineSeconds()` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::resolvePlaceArgument()` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveMount::$isConnectedDrive` | src/Domain/AI/Entities/Drives/AgentDriveMount.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveMountFindOutcome` | src/Domain/AI/Entities/Drives/AgentDriveMountFindOutcome.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveMountFindOutcomes` | src/Domain/AI/Entities/Drives/AgentDriveMountFindOutcomes.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveMountSearch` | src/Domain/AI/Entities/Drives/AgentDriveMountSearch.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveMountSearchLoader` | src/Domain/AI/Services/Drives/AgentDriveMountSearchLoader.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveMountSearches` | src/Domain/AI/Entities/Drives/AgentDriveMountSearches.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveSearchedPlace` | src/Domain/AI/Entities/Drives/AgentDriveSearchedPlace.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveSearchedPlaces` | src/Domain/AI/Entities/Drives/AgentDriveSearchedPlaces.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveSkippedPlace` | src/Domain/AI/Entities/Drives/AgentDriveSkippedPlace.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveSkippedPlaces` | src/Domain/AI/Entities/Drives/AgentDriveSkippedPlaces.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveStoresService::findMountSearchLoaderOfMount()` | src/Domain/AI/Services/Drives/AgentDriveStoresService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveStoresService::setAgentDriveMountSearchLoaders()` | src/Domain/AI/Services/Drives/AgentDriveStoresService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveTextRange` | src/Domain/AI/Entities/Drives/AgentDriveTextRange.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveTextRanges` | src/Domain/AI/Entities/Drives/AgentDriveTextRanges.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentFileSearchArguments` | src/Domain/AI/Entities/Drives/AgentFileSearchArguments.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentFileSearchResult` | src/Domain/AI/Entities/Drives/AgentFileSearchResult.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentFileSearchResultsService` | src/Domain/AI/Services/Drives/AgentFileSearchResultsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentFilesMCPPackage::includesConnectedDriveSource()` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentFilesMCPPackage::isOwnDriveTitleArgument()` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentGeneratedImageFiles::$subject` | src/Domain/AI/Entities/Files/Images/AgentGeneratedImageFiles.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationService::DESCRIPTION_WITHOUT_SUBJECT` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationService::FOLDER_REFERENCE_MEMO_SECONDS` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationService::PROVENANCE_MAX_CHARACTERS` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationService::SUBJECT_MAX_CHARACTERS` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationService::buildDescription()` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationService::buildFolderReferenceKey()` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationService::buildProvenance()` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationService::forgetFolderReferences()` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImagesGenerateRequestDto::$subject` | src/Presentation/Mcp/Client/Agents/Dtos/AgentImagesGenerateRequestDto.php | left out: *RequestDto |
| `AgentRunToolRunSetCommand` | src/Symfony/Commands/Agents/AgentRunToolRunSetCommand.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `AgentToolRunSetHelperRunner` | src/Domain/AI/Entities/Conversations/Agent/Delegation/AgentToolRunSetHelperRunner.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentToolRunSetsService::DEFAULT_MAX_RUNNERS_OF_SET` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentToolRunSetsService::HELPER_RUNNERS_POLL_SECONDS` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentToolRunSetsService::HELPER_RUNNER_COMMAND_NAME` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentToolRunSetsService::HELPER_RUNNER_RESULT_FILE_PREFIX` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentToolRunSetsService::HELPER_RUNNER_TIMEOUT_SECONDS` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `AgentToolRunSetsService::MAX_RUNNERS_OF_SET_SETTING` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentToolRunSetsService::canStartHelperRunners()` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentToolRunSetsService::countUnfinishedItemsOfSet()` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentToolRunSetsService::findMaxHeldItemsOfRunner()` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentToolRunSetsService::getMaxRunnersOfSet()` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-specialist/references/config-map.md |
| `AgentToolRunSetsService::runToolRunSetAsHelperRunner()` | src/Domain/AI/Services/Conversations/Agent/AgentToolRunSetsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `ArgusAgentDriveMountSearch` | src/Domain/AI/Repo/Argus/Drives/ArgusAgentDriveMountSearch.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `ArgusAgentDriveMountSearches` | src/Domain/AI/Repo/Argus/Drives/ArgusAgentDriveMountSearches.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `ComposedViewBindingResolutionService::findToolCallResultOfConversation()` | src/Domain/AI/Services/Conversations/ComposedViewBindingResolutionService.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `ConversationFileSearch` | web/public-api.json | web/README.md |
| `ConversationFileSearchHit` | web/public-api.json | web/README.md |
| `ConversationFileSearchPlace` | web/public-api.json | web/README.md |
| `ConversationFileSearchSkippedPlace` | web/public-api.json | web/README.md |
| `ConversationFileSearchTextRange` | web/public-api.json | web/README.md |
| `DRIVE_FILE_CARDS_READ_TIMED_OUT` | web/public-api.json | web/README.md |
| `DRIVE_FILE_CARDS_READ_TIMEOUT_MS` | web/public-api.json | web/README.md |
| `DriveFileCardsSourceBinding` | web/public-api.json | web/README.md |
| `DriveFileLocation` | web/public-api.json | web/README.md |
| `FILE_PREVIEW_THUMBNAIL_MAX_TILE_WIDTH` | web/public-api.json | web/README.md |
| `FILE_SEARCH_PICTURE_TILES` | web/public-api.json | web/README.md |
| `FILE_SEARCH_RESULTS_CANVAS_ID` | web/public-api.json | web/README.md |
| `FILE_SEARCH_RESULTS_WIDGET_TYPE` | web/public-api.json | web/README.md |
| `FILE_SEARCH_TOP_ROWS` | web/public-api.json | web/README.md |
| `FileSearchResultsConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/FileSearchResultsConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `FileSearchResultsForm` | web/public-api.json | web/README.md |
| `FileSearchResultsPayload` | web/public-api.json | web/README.md |
| `FileSearchResultsWidgetOptions` | web/public-api.json | web/README.md |
| `RegisterFileSearchResultsWidgetOptions` | web/public-api.json | web/README.md |
| `createFileSearchResultsCanvasBody` | web/public-api.json | web/README.md |
| `createFileSearchResultsConversationWidget` | web/public-api.json | web/README.md |
| `filePreviewVariantOfTileWidth` | web/public-api.json | web/README.md |
| `fileSearchResultsFormOf` | web/public-api.json | web/README.md |
| `isTileVariantRefusal` | web/public-api.json | web/README.md |
| `parseFileSearchResultsPayload` | web/public-api.json | web/README.md |
| `readFileCardsWithinTimeout` | web/public-api.json | web/README.md |
| `registerFileSearchResultsWidget` | web/public-api.json | web/README.md |


## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, on branch `release/2.x`, over `git diff v2.24.0..HEAD`
(98af288c … db786595), `## Unreleased`, the tools reference `agent-files-and-connected-drives.md`, the widgets reference
`file-search-results.md`, `image-generation.md`, `config-map.md`, `host-limit-settings.md`, `host-duties.md`,
`console-commands.md`, the model skill `config/app/AI/Skills/Agent/Files.md`, `config/app/AI/drives.php`,
`config/app/AI/concurrency.php` and web/README.md, against `AgentDriveFindService`, `AgentDriveFilesFindRequestDto`,
`AgentFilesMCPPackage`, `AgentToolRunSetsService` and the web widget.

- **Version:** 2.25.0 (minor: new tool parameters, settings, routes, a widget; nothing removed). No breaking change.
  On this branch the optimisation goals stay: no changelog entry, skill or reference of the diff claims they were
  removed (the removal is on `main` only); `README.md` › "Optimisation goals at a conversation's start" and the
  autonomy reference `optimisation-goals.md` still hold.
- Skills new or updated, their `description` triggers: no new skill. The tools skill already names `findFiles` and
  Agent.Files tools; the widgets skill routes "show the hits of `findFiles`" to `file-search-results.md` in its body
  table (its description, at the 1,024-character limit, keeps "a tool must show a widget"). The model skill
  `Agent.Files` tells the model when to pass `sources` (own drive, a connected drive, `all`) and provides the widget type.
- References and READMEs updated with the change: `agent-files-and-connected-drives.md` (side-by-side search through
  Argus, deadline, per-mount continuation, request fields `sources`, `spaces`, `inContent`, `createdSince` /
  `createdUntil`, `uploadedBy`, `origins`, unapplied filters, the own drive's title as `in`, passage window, the live
  test); `file-search-results.md` (block, stored search, viewer's rights, routes, phone line and chat thread);
  `image-generation.md` (subject as description, provenance comment, folder reference memo, several runners per set);
  `config-map.md` and `host-limit-settings.md` (`AI.drives.findFiles.defaultSources` = `all`,
  `AI.drives.findFiles.mountDeadlineSeconds` = 8, `AI.concurrency.maxConcurrentToolRunSetRunners` = 4);
  `console-commands.md` and the main skill's command table (`app:agent:run-tool-run-set`, hidden); web/README.md
  (File search results, Drive file cards: `useSourceBinding`, read timeout). Nothing added in this pass.
- Stale knowledge removed: no text still says that `findFiles` walks the places one after the other or that the own
  drive's title is "no folder of this drive"; the model-facing texts no longer say "file card". Nothing else found.
- Standards: no token, signed link, secret or own HMAC format; the two new settings are config settings
  (`Config::getSetting()`, `config/app/AI/drives.php`), no env variable. The Argus mount searches are external calls
  on a private transport, never cached.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "findFiles takes 20 seconds when the owner means our own drive" → `ddd-module-agents-tools-specialist`
    (agent-files-and-connected-drives.md: `sources: ["own"]`, `AI.drives.findFiles.defaultSources`).
  - "A connected Google Drive never answers and findFiles hangs" → same skill (deadline
    `AI.drives.findFiles.mountDeadlineSeconds`, `TIMED_OUT` place, continuation).
  - "The agent lists the found files as text instead of a widget" → `ddd-module-agents-widgets-specialist`
    (file-search-results.md, `FileSearchResults`, `registerFileSearchResultsWidget`).
  - "Generating 27 pictures takes over a minute although the provider is fast" → `ddd-module-agents-tools-specialist`
    (image-generation.md › Several runners per set, `AI.concurrency.maxConcurrentToolRunSetRunners`).
  - "A DriveFiles card stays loading in the read-only view" → `ddd-module-agents-widgets-specialist` (web/README.md ›
    Drive file cards, `useSourceBinding`).
- Review findings: none blocking. The side-by-side search needs a ddd-clouddrive with
  `CloudDriveAgentDriveMountSearchLoaderService` (the host note says so; older stores fall back to the serial search).
- Gates (versions bumped to 2.25.0 for the run, then restored): `ddd-knowledge-check release` OK (159 new symbols,
  148 named, 11 left out with a reason, 0 not named; 9104 symbols and 266 links, 0 findings); `ddd-server-messages
  build --check` 44 messages, 0 problems.
