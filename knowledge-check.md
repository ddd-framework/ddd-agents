# Knowledge check 2.26.0

Version: 2.26.0
Since: v2.25.2

## Changelog entries

- **feat: `findFiles` answers place by place — one result set per place, each paging on its own.** A place is our drive (the own drive and every space of ours, still ONE grouped request) or one connected root. Each place answers its own set (new `AgentDriveFindResultSet`, `AgentDriveFindResultSets`, `AgentDriveFindAnswer::$resultSets`): its heading, its hits, its count, "more" and its own continuation; `limit` applies per place, the deadline to each place's request. There is no merged list, no common limit and no combined continuation: a continuation (named in the place's heading, `## Place n of m: … (continuation of this place only: f…)`) pages THAT place only, the other places are not asked and never change. A place that misses the deadline is its own set (`STATUS_TIMED_OUT`) with a continuation that searches it again; the others stand. `AgentDriveFindAnswer::$continuation` and the tool's `continuation` are set only when the answer has one place. New `AgentDriveFindService::findPlaceKeyOfMount()`, `mergeMountFindOutcomesPerPlace()`, `buildResultSetOfPlace()`, `buildLinesOfResultSets()`, constants `RESULT_SET_HEADING`, `RESULT_SET_MORE_STATE`, `RESULT_SET_DONE_STATE`, `RESULT_SET_TIMED_OUT_STATE`, `CUT_AT_LIMIT_NOTE`, `OUR_DRIVE_PLACE_NAME`; `AgentDriveSearchedPlace::$placeKey`, `$isConnectedDrive`. The tool description, `limit` / `continuation` texts, the platform notes (`MORE_HITS_GUIDANCE_LINE`, `MORE_HITS_WITH_BLOCK_GUIDANCE_LINE`) and the skill `Agent.Files` say: hits per place, a continuation pages its own place. Host notes: a host that reads `AgentDriveFindAnswer::$lines` or the tool's `continuation` reads the sets instead; a host override of the skill `Agent.Files` copies the paragraph "The answer comes per place". — ddd-module-agents-tools-specialist › references/agent-files-and-connected-drives.md › "findFiles" (intro: places, `AgentDriveFindResultSet`, heading, `limit` per place, continuation of its place only, `STATUS_TIMED_OUT`; continuation item; platform notes) and SKILL.md routing row; config/app/AI/Skills/Agent/Files.md ("The answer comes per place")
- **feat: the folder roots of one Google connection are ONE provider search.** New optional port `AgentDriveGroupedFileFinder` (`findGroupKeyOfMount()`, `findFilesInMounts()` answering `AgentDriveFindResults`): the first pages of the in-process mounts of one group run as one search in one fiber (`AgentDriveFindService::groupInProcessOutcomes()`, `searchMountGroupInThisProcess()`, `AgentDriveInProcessGroupedMountSearch`); every mount keeps its own set and continuation. New `AgentConnectionDriveScopeService::searchInsideRootsOfConnection()` (answering `AgentConnectionDriveRootSearches` of `AgentConnectionDriveRootSearch`). Google cannot search a folder tree recursively in one query; the choice and its conditions: one query over the connection without `parents`, each hit assigned to its root by its ancestry — (1) a shared drive as root is searched in one request of its own (`corpora=drive`) and joins no group (a rule root for the whole My Drive too); (2) a hit under no released root is dropped before anything else: not counted, not stored, not shown, not in a hidden count; (3) a small root whose hits come on a later page is paged on within the deadline until its page is full or the provider is exhausted, else it answers "not searched completely" with its "more", never "nothing found"; (4) the ancestry comes from the mirror first (`$knownInsideItemIdsByRoot`), the rest is read in the same parallel rounds under the same deadline. The alternative, `parents` over the root and its mirrored subfolders, would miss files in folders the mirror does not know yet. Each root's continuation is the one `searchInsideRoots()` reads for that root alone. ddd-clouddrive 2.21.0 implements the port for its connected drives. Host notes: nothing to do. — ddd-module-agents-tools-specialist › references/agent-files-and-connected-drives.md › "findFiles" › "The roots of one connection, one provider search" (`AgentDriveGroupedFileFinder`, conditions (1)–(4), trade-off against `parents`) and SKILL.md routing row
- **fix: the connected roots no longer wait for our drive's request.** A GET search sent through Argus counts as written only when its answer starts, so the in-process searches waited a whole round trip before they began. Bodiless requests now get `AgentDriveFindService::ARGUS_BODILESS_REQUEST_WRITE_SECONDS` (0.1 s, `findArgusRequestWriteSeconds()`). Measured (fake provider, 400 ms per request, our drive + 3 roots): 0.53 s side by side against 1.32 s one after another; before the fix 0.84 s. — ddd-module-agents-tools-specialist › references/agent-files-and-connected-drives.md › "findFiles" › deadline item (`ARGUS_BODILESS_REQUEST_WRITE_SECONDS`, `findArgusRequestWriteSeconds()`)
- **feat: the stored search keeps the sets; the widget shows and pages them per place.** `AgentFileSearchResult::$resultSets` (`buildStoredResultSet()`, `fitIntoStoredBytes()` drops from the largest set); `GET …/fileSearches/{toolCallId}` and "Search again" answer grouped, each set with its `hiddenHitCount`; `hits` is filled from the sets for its readers. A search stored before (a flat list) still reads: `withResultSetsOfFlatHits()` maps each hit to the place its path lies in. New route `POST …/fileSearches/{toolCallId}/moreOfPlace` (`findMoreAIConversationFileSearchHitsOfPlace()`, `AIConversationFileSearchMoreRequestDto`, `AgentFileSearchResultsService::findMoreHitsOfResultSet()`, `runFindFilesWithArguments()`): the next page of one place. Web: `ConversationFileSearchResultSet`, `ConversationFileSearch.resultSets` (optional), `fileSearchResultSetsOf()`, `CONVERSATION_FILE_SEARCH_OWN_PLACE_KEY` of `./contract`; `WireConversationFileSearchResultSet` and the client method `findMoreConversationFileSearchHitsOfPlace` (optional) of `./client`; an older answer without sets is grouped by each hit's place. The `FileSearchResults` widget shows one group per place (heading, count, "more exist" or "Not searched in time", its own listbox, "More from <place>" / "Search this place again"); one place keeps the form by the number of hits, with "More hits". New text keys with hints: `%count% hits, more exist`, `More from %place%`, `More hits`, `Not searched in time`, `Nothing found here.`, `Search this place again`, `The next hits of this place could not be loaded.`, `not searched completely`. Host notes: a host with its own conversation client adds `findMoreConversationFileSearchHitsOfPlace` for the "More" of a set (without it no set offers one); a host that mounts the reads trait gets the route. The chat widget draws the sets itself and needs no newer `@mgamadeus/ddd-admin-ui` (0.21.0 or later as before); the drive's own search screen shows the sets of ddd-clouddrive 2.21.0 only with admin-ui 0.24.0 (`FileSearchPlaceResult.sets`). — ddd-module-agents-widgets-specialist › references/file-search-results.md (stored-form table `resultSets`, `hits` of an old flat search, `withResultSetsOfFlatHits()`, `findMoreHitsOfResultSet()`, routes table `moreOfPlace`, "the web widget" › places) and SKILL.md routing row; web/README.md › "File search results" (sets, `fileSearchResultSetsOf`, `findMoreConversationFileSearchHitsOfPlace`, admin-ui floor unchanged); text keys in web/src/i18n-keys.json with hints

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationFileSearchMoreRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationFileSearchMoreRequestDto.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentConnectionDriveRootSearch` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDriveRootSearch.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRootSearches` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDriveRootSearches.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveScopeService::searchInsideRootsOfConnection()` | src/Domain/AI/Services/Connections/AgentConnectionDriveScopeService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConversationReadsTrait::findMoreAIConversationFileSearchHitsOfPlace()` | src/Presentation/Api/Agents/Conversations/Controller/AgentConversationReadsTrait.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentDriveFindAnswer::$resultSets` | src/Domain/AI/Entities/Drives/AgentDriveFindAnswer.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindResultSet` | src/Domain/AI/Entities/Drives/AgentDriveFindResultSet.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindResultSets` | src/Domain/AI/Entities/Drives/AgentDriveFindResultSets.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindResults` | src/Domain/AI/Entities/Drives/AgentDriveFindResults.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::ARGUS_BODILESS_REQUEST_WRITE_SECONDS` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::CUT_AT_LIMIT_NOTE` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::OUR_DRIVE_PLACE_NAME` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::RESULT_SET_DONE_STATE` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::RESULT_SET_HEADING` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::RESULT_SET_MORE_STATE` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::RESULT_SET_TIMED_OUT_STATE` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::findPlaceKeyOfMount()` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFindService::searchMountGroupInThisProcess()` | src/Domain/AI/Services/Drives/AgentDriveFindService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveGroupedFileFinder` | src/Domain/AI/Services/Drives/AgentDriveGroupedFileFinder.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveInProcessGroupedMountSearch` | src/Domain/AI/Libs/Connections/ParallelSearches/AgentDriveInProcessGroupedMountSearch.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveSearchedPlace::$isConnectedDrive` | src/Domain/AI/Entities/Drives/AgentDriveSearchedPlace.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveSearchedPlace::$placeKey` | src/Domain/AI/Entities/Drives/AgentDriveSearchedPlace.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentFileSearchResult::$resultSets` | src/Domain/AI/Entities/Drives/AgentFileSearchResult.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentFileSearchResult::buildStoredResultSet()` | src/Domain/AI/Entities/Drives/AgentFileSearchResult.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentFileSearchResult::withResultSetsOfFlatHits()` | src/Domain/AI/Entities/Drives/AgentFileSearchResult.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `AgentFileSearchResultsService::findMoreHitsOfResultSet()` | src/Domain/AI/Services/Drives/AgentFileSearchResultsService.php | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `CONVERSATION_FILE_SEARCH_OWN_PLACE_KEY` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `ConversationFileSearchResultSet` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `WireConversationFileSearchResultSet` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `fileSearchResultSetsOf` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, on branch `release/2.x`, over `git diff v2.25.2..HEAD`
(4b492e2b, 9b708142), `## Unreleased`, `AgentDriveFindService`, `AgentDriveFindResultSet(s)`, `AgentFileSearchResult`,
`AgentDriveFindMcpResponseDto`, `AgentConnectionDriveScopeService`, the tools and widgets references, the skill
`Agent.Files`, web/README.md and the web contract, client and widget.

- **Version:** 2.26.0 (minor: the answer of `findFiles` changes shape — sets per place, `limit` per place,
  `continuation` only with one place; new route, new optional port and client method). Nothing removed; a search
  stored before still reads (`withResultSetsOfFlatHits()`).
- Skills new or updated, their `description` triggers: no new skill, no description change (the tools skill's
  description is at its length limit and already routes `findFiles`; the widgets skill's routes widgets). Added in this
  pass: the routing row of `ddd-module-agents-tools-specialist` SKILL.md names the answer per place and the Google
  roots of one connection as one query; the routing row of `ddd-module-agents-widgets-specialist` SKILL.md names one
  group per place, its "More" (`moreOfPlace`) and an old flat stored search.
- References and READMEs updated: with the feature (tools reference findFiles section, widgets reference
  file-search-results.md, `Agent.Files`). Added in this pass: web/README.md › "File search results" names the sets
  (`ConversationFileSearchResultSet`, `fileSearchResultSetsOf`, `CONVERSATION_FILE_SEARCH_OWN_PLACE_KEY`,
  `WireConversationFileSearchResultSet`, `findMoreConversationFileSearchHitsOfPlace`, the route), the group per place,
  "More from <place>" / "Search this place again", and that the widget needs no newer admin-ui; the CHANGELOG host note
  says the same and that the drive's own search screen needs admin-ui 0.24.0 to show the sets of ddd-clouddrive 2.21.0.
- Stale knowledge removed: the "several mounts" item still said "the merge cuts in mount order (the order and limit of
  the old serial loop)" — now the merge cuts per place at `limit`, never across places; the deadline item said a timed
  out mount's "other mounts' hits return" — now its place answers a set `STATUS_TIMED_OUT` with its own continuation;
  the result paragraph named a bare `continuation: <token>` line unconditionally — now only with exactly one place; the
  stored-form table said `isCut` = "more hits than the limit returned" — now any set's `hasMore`, `limit` per place.
  Checked and still true: `Agent.Files` (paragraph "The answer comes per place", the block pages each set itself),
  `MORE_HITS_GUIDANCE_LINE` / `MORE_HITS_WITH_BLOCK_GUIDANCE_LINE`, the conditions (1)–(4) of the Google root search
  against `searchInsideRootsOfConnection()`. Left in code (not docs, out of scope): the docblock of
  `AgentDriveFindService::findInMountsSideBySide()` still says "the merge cuts in mount order".
- Host notes checked: answer shape (`$lines` / `continuation` → the sets), stored search (old flat searches still
  read), widget (groups per place), client method and route, text keys (8 new keys, each with a hint), a host override
  of `Agent.Files` copies the paragraph "The answer comes per place"; Google root search: nothing to do (ddd-clouddrive
  2.21.0 implements the port).
- Standards: no token, signed link, secret or env variable; the continuation of a place is the existing short id (an
  opaque cache key per conversation). Settings: none new (the deadline setting applies per place).
- Trigger questions (a fresh session picks the right skill):
  - "findFiles over our drive and two Google roots: why does each place come with its own continuation, and why does
    `limit: 10` return up to 30 hits?" → `ddd-module-agents-tools-specialist` (agent-files-and-connected-drives.md ›
    findFiles: `AgentDriveFindResultSet`, `limit` per place, continuation of its place only).
  - "A small Google folder root shows nothing found although it has matching files; hits from outside the released
    folders appear" → `ddd-module-agents-tools-specialist` (the roots of one connection, one provider search:
    conditions (2) and (3), `searchInsideRootsOfConnection()`).
  - "The file search card should page one place without reloading the others; my host has its own conversation
    client" → `ddd-module-agents-widgets-specialist` (file-search-results.md: `moreOfPlace`,
    `findMoreConversationFileSearchHitsOfPlace`) and web/README.md › File search results.
- Review findings: none beyond the stale lines fixed above.
- Gates (versions bumped to 2.26.0 for the run, then restored): `ddd-knowledge-check release` OK (30 new symbols,
  30 named, 0 left out, 0 not named; 9201 symbols and 266 links, 0 findings); `ddd-server-messages build --check`
  44 messages, 0 problems.
