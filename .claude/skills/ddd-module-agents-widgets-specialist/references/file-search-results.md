# File search results (`FileSearchResults`)

**Reader:** host developer

Contents: [the block](#the-block) · [what the call stores](#what-the-call-stores) ·
[reading it with the viewer's rights](#reading-it-with-the-viewers-rights) · [the web widget](#the-web-widget)

The widget that shows what a `findFiles` call found: bound to the call, never retyped by the model, loaded with the
viewer's rights. One sentence of the agent, then the widget; the widget is a snapshot of the search ("as of HH:MM")
that "Search again" refreshes without a new message.

## The block

`FileSearchResultsConversationWidget` (`WIDGET_TYPE` `FileSearchResults`), fields:

| Field | Meaning |
|---|---|
| `query` | the words searched (at most `MAX_QUERY_CHARACTERS`, 200); shown in the headline |
| `title` | optional own headline (at most `MAX_TITLE_CHARACTERS`, 120) |
| `display` | `DISPLAY_INLINE` / `DISPLAY_CANVAS`; normally left out (the renderer picks by the number of hits) |
| `hitsFromToolCallId` | `FIELD_HITS_FROM_TOOL_CALL_ID`: the id of the `findFiles` call whose stored result the widget shows |

The model never writes it from memory: a `findFiles` answer with hits carries the ready block
(`AgentDriveFindMcpResponseDto::$fileSearchResultsWidget`, built by `setFileSearch($result, $toolCallId)`) and the
platform note's `FILE_SEARCH_WIDGET_GUIDANCE_LINE`: copy the block as it stands, one short sentence before it, never list
the hits again; one clear file goes through `showFiles` (`DriveFiles`) instead; no block when the owner only asked a
question the hits answer. Where no block renders the call names none (`AgentFilesMCPPackage::isFileSearchBlockRenderedForCall()`:
the owner on the phone line, a conversation that answers in a running chat thread of a connection,
`AgentConnectionsService::isAnsweredInChatThread()`); the platform note then asks for the best hits in words
(`AgentDriveFindMcpResponseDto::FILE_SEARCH_WITHOUT_WIDGET_GUIDANCE_LINE`). A host with more surfaces without blocks
overrides the predicate. A search without hits gets no block (the agent says where it searched and what to try). Skill `Agent.Files` lists it in `providesWidgetTypes`.

## What the call stores

`findFiles` returns `AgentDriveFindMcpResponseDto`, a `ComposedViewBindableResult`: the executor stores its
structured form with the call (within the bindable size). Its `fileSearch` is an `AgentFileSearchResult`:

| Property | Content |
|---|---|
| `query`, `searchArguments` | the words and the arguments of the call (`AgentFileSearchArguments`: `query`, `in`, `kinds`, `changedSince`, `changedUntil`, `minSizeBytes`, `maxSizeBytes`, `tags`, `limit` (per place); `toToolArguments()` for a new call, `fromStoredArguments()`) |
| `searchedAt`, `durationMilliseconds` | when the search ran and how long it took |
| `searchTimings` | where the time of the call went (2.27.1; null before): stage;dur=<ms> entries joined by commas, from `AgentDriveFindAnswer::$searchTimings` (stages in the tools skill › agent-files-and-connected-drives.md, "Where the time of a call goes") |
| `hitCount`, `belowCutCount`, `isCut` | hits found over all places, hits below the service's quality cut, whether a place has more hits than its page (any set's `hasMore`; `limit` applies per place) |
| `searchedPlaces` | `AgentDriveSearchedPlaces` of `AgentDriveSearchedPlace` (`name`, `mountPath`, `storeName`, `hitCount`, `belowCutCount`, `scope`; `of()`, `getNames()`) |
| `skippedPlaces` | `AgentDriveSkippedPlaces` of `AgentDriveSkippedPlace` (`name`, `reason`, `reasonKind`: `REASON_KIND_NOT_MOUNTED`, `REASON_KIND_CONNECTION_REFUSED`, `REASON_KIND_NOT_SEARCHABLE`, `REASON_KIND_REFUSED`; `of()`), filled from the omission notes and the skipped connected drives (`addSkippedPlacesOfNotes()`); a place searched without a hit worth showing is a searched place with `hitCount` 0, never `REASON_KIND_REFUSED` |
| `resultSets` | `AgentDriveFindResultSets`: one `AgentDriveFindResultSet` per place (our drive, each connected root; `placeKey`, `name`, `mountPath`, `isConnectedDrive`, `placeLine`, `status`, `hits`, `hitCount`, `belowCutCount`, `hasMore`, `continuation`, `isCutByDeadline`, `notes`, `hiddenHitCount`, `hitsOmittedForSize`), as `AgentFileSearchResult::buildStoredResultSet()` keeps it; no merged list |
| `hits` | `AgentDriveFiles`, best first, each as `AgentFileSearchResult::buildStoredHit()` keeps it: passage cut to `MAX_STORED_PASSAGE_CHARACTERS` (400), without the facts the viewer's read answers anew (state, state note, open link) and those the widget does not show (description, tags, version, child count). Stored empty since the sets (the hits are in `resultSets`); a read fills it with the sets' hits one after another for readers of the flat list. A search stored before the sets keeps its hits here: `AgentFileSearchResult::withResultSetsOfFlatHits()` maps them to sets by each hit's place (the searched place whose `mountPath` starts the hit's path, else our drive) on every read |
| `hitsOmittedForSize` | hits dropped to keep the stored form under `MAX_STORED_BYTES` (30 000; `fitIntoStoredBytes()`: the last hit of the largest set each time, counted on the set too): never stored, so never counted in `hiddenHitCount`; "Search again" reads them |
| `hiddenHitCount` | set on a read: STORED hits the viewer may not open (counted, never shown) |

Built by `AgentFileSearchResult::fromFindAnswer($answer, $arguments)` from `AgentDriveFindAnswer`, which now carries
`AgentDriveFindAnswer::$searchedPlaces`, `AgentDriveFindAnswer::$skippedPlaces`, `AgentDriveFindAnswer::$belowCutCount`,
`AgentDriveFindAnswer::$durationMilliseconds` and `AgentDriveFindAnswer::$searchedAt` (`AgentDriveFindService`). A
store's page adds `AgentDriveFindResult::$belowCutCount` and `AgentDriveFindResult::$scope`
(`AgentDriveFindResult::SCOPE_FOLDER`, `AgentDriveFindResult::SCOPE_SPACE`, `AgentDriveFindResult::SCOPE_ALL_SPACES`,
`AgentDriveFindResult::SCOPE_CONNECTED_DRIVE`).

The fields of a hit (`AgentDriveFile`, filled by a finder that ranks, e.g. the ddd-clouddrive finder; null from one
that does not):

| Property | Content |
|---|---|
| `AgentDriveFile::$rankClass` | `AgentDriveFile::RANK_CLASS_EXACT_NAME`, `AgentDriveFile::RANK_CLASS_NAME_PREFIX`, `AgentDriveFile::RANK_CLASS_PHRASE`, `AgentDriveFile::RANK_CLASS_ALL_WORDS`, `AgentDriveFile::RANK_CLASS_MEANING`, `AgentDriveFile::RANK_CLASS_SOME_WORDS` (`AgentDriveFile::RANK_CLASSES`, best first) |
| `AgentDriveFile::$searchScore` | the service's score inside its class |
| `AgentDriveFile::$matchedPart` | `AgentDriveFile::MATCHED_PART_PASSAGE` or `AgentDriveFile::MATCHED_PART_DESCRIPTION` |
| `AgentDriveFile::$matchedPageKind`, `AgentDriveFile::$matchedLine` | where the passage stands: `AgentDriveFile::PAGE_KIND_PAGE`, `AgentDriveFile::PAGE_KIND_SLIDE`, `AgentDriveFile::PAGE_KIND_SHEET` with the page, or a line |
| `AgentDriveFile::$nameHighlights`, `AgentDriveFile::$passageHighlights` | `AgentDriveTextRanges` of `AgentDriveTextRange` (`start`, `length` in UTF-16 code units; `fromRanges()`) |
| `AgentDriveFile::$isBelowCut` | the hit lies below the quality cut (drawn weaker) |
| `AgentDriveFile::$meaningMatchText` | the words the meaning matched (marked in the passage) |

## Reading it with the viewer's rights

`AgentFileSearchResultsService`:

- `findFileSearchResultOfToolCall($conversation, $toolCallId)`: the stored `fileSearch` of the call
  (`STORED_SEARCH_KEY`) of a `findFiles` call (`FIND_FILES_TOOL_NAME`); `NotFoundException` for another call, one
  without a stored search, or an unknown id. The call is found by `ComposedViewBindingResolutionService::findToolCallResultOfConversation()`
  (loaded rows, then stored rows; null when the id is ambiguous).
- `searchFilesAgain($conversation, $toolCallId)`: runs `findFiles` again with the stored arguments under the reading
  account (a direct call, no new message, nothing stored); `BadRequestException` when the search fails. Its call
  carries `AgentToolCallProvenance::$isReadByPersonOnly` (2.27.1): only the widget shows the answer, so `findFiles`
  reads no first page and tells the stores `AgentDriveFindRequest::$isReadByPersonOnly` (the drive then skips its
  model rerank); the next page of a place below runs the same way.
- `AgentFileSearchResultsService::findMoreHitsOfResultSet()` (`$conversation, $toolCallId, $continuation`): the next page of ONE place —
  the stored arguments with the continuation of that place's set, run as the same direct call of the viewer
  (`runFindFilesWithArguments()`); the answer holds that place's set only, hits filtered for the viewer. The short
  continuation is kept per conversation, so it resolves for the viewer's call; an expired one answers 400.
- `AgentFileSearchResultsService::filterHitsForViewerOfCall()` (`$result, $widgetSelfHydrationKey, $viewerCallProvenance`; both reads above use it):
  every hit is checked per store through `AgentDriveStoresService::findFileCards()` with the viewer's rights; a hit of
  a reference resolver (`external/<id>` of a connected drive, `AgentDriveStoresService::isReferenceOfResolver()`) that
  the card read does not answer is read once more as the viewer's direct call in the conversation
  (`buildViewerReadProvenance()`, the same call as "Search again": no conversation owner, so the store acts for the
  reading account): resolved against the mounts of that call (`resolveDrivePath()`; outside them it stays hidden),
  then `AgentDriveStore::findDriveFiles()` per store. So the owner of a connection sees the hits of its drive, a viewer
  the connection does not reach sees only the count. A hit the viewer may not open is removed and counted in
  `hiddenHitCount` (and in its set's `hiddenHitCount`), the facts of the rest are refreshed (a renamed file drops its name marks). Never the agent's
  rights, never the call's. `filterHitsForViewer($result, $widgetSelfHydrationKey)` is the card read alone (no
  viewer call: connected-drive hits stay hidden unless the store's card read answers them).

Routes (`AgentConversationReadsTrait`, under the conversation's visibility like every read):

| Route | Action | Answer |
|---|---|---|
| `GET /{aiConversationId}/fileSearches/{toolCallId}` | `AgentConversationReadsTrait::getAIConversationFileSearch()` | `AIConversationFileSearchGetResponseDto` (`fileSearch`) |
| `POST /{aiConversationId}/fileSearches/{toolCallId}/searchAgain` | `AgentConversationReadsTrait::searchAIConversationFilesAgain()` | the same, from a new search |
| `POST /{aiConversationId}/fileSearches/{toolCallId}/moreOfPlace` | `AgentConversationReadsTrait::findMoreAIConversationFileSearchHitsOfPlace()` | the next page of one place (body `continuation` of its set): that set only |

Request DTO `AIConversationFileSearchGetRequestDto` (`aiConversationId`, `toolCallId`), for the next page of a place
`AIConversationFileSearchMoreRequestDto` (plus `continuation`). A host that mounts the reads
trait has both routes; a host with its own conversation controller adds them by using the trait's actions.

## The web widget

The chat widget and its canvas come from `./admin/chat-widgets` of the web package (they draw the hits with the rows
and tiles of `@mgamadeus/ddd-admin-ui/search-hit`, admin-ui 0.21.0 or later); the web README names the registration.
A host with the drive canvases of ddd-clouddrive gets it registered by `registerCloudDriveCanvases`; another host
registers it once itself. A hit opens in its store's canvas at its page, slide or line (`DriveFileCard.openAtLocation`;
the drive's file viewer reads it).
A hit without a picture (a folder, a file without a thumbnail) shows the icon of its kind, as the drive's search rows
do (the file family icon of `@mgamadeus/ddd-admin-ui/files`, family by `fileFamilyOfHit()`). "As of" reads `searchedAt`
with `parseDddDateTime()` (offsetless UTC) and shows it in the viewer's zone.
They read through the conversation client's optional `getConversationFileSearch`, `searchConversationFilesAgain` and
`findMoreConversationFileSearchHitsOfPlace` (the "More" of a set; without it a set offers none).
A host with its own conversation client binding maps the answer of `GET …/fileSearches/{toolCallId}` (and of
`searchAgain`, `moreOfPlace`) with `mapWireConversationFileSearch` and the wire shapes `WireConversationFileSearchResponse`,
`WireConversationFileSearchResultSet` of `./client`.

Places: the contract's `ConversationFileSearch.resultSets` (`ConversationFileSearchResultSet`, optional in the type: a
hand-built search may leave it out) holds one set per place; `fileSearchResultSetsOf()` of `./contract` reads them and
groups a search without sets (an older server) by each hit's place (`CONVERSATION_FILE_SEARCH_OWN_PLACE_KEY` for our
drive); the mapper always fills them. With two or more places the widget shows one group per place, one after another
(its data-form is "sets", "canvas-sets" in the canvas): its heading with the count, "more exist" or "Not searched in time",
its own listbox (the arrows move inside that set only), "Show all n" for the rows it holds back, and "More from
<place>" — the next page of THAT place (`withNextPageOfPlace()`: hits once each, the other sets unchanged); a place
that missed the deadline offers "Search this place again". A place that answered slowly but did answer (2.26.1,
`ConversationFileSearchResultSet.partialReason`, mapped by `mapWireConversationFileSearch`, absent from an older server)
is no timed-out place: its heading adds the missing part beside the count, "passages not loaded in time"
(`PASSAGES_NOT_LOADED`) or "found by name only, content not searched in time" (`NAMES_ONLY`), and offers no "Search
this place again" (the same search would not help); the two texts are keys of `web/src/i18n-keys.json`. With one place
the form by the number of hits stays, with "More hits" when the place has more.

