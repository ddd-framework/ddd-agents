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
| `query`, `searchArguments` | the words and the arguments of the call (`AgentFileSearchArguments`: `query`, `in`, `kinds`, `changedSince`, `changedUntil`, `minSizeBytes`, `maxSizeBytes`, `tags`, `limit`; `toToolArguments()` for a new call, `fromStoredArguments()`) |
| `searchedAt`, `durationMilliseconds` | when the search ran and how long it took |
| `hitCount`, `belowCutCount`, `isCut` | hits found, hits below the service's quality cut, whether more hits exist than the limit returned |
| `searchedPlaces` | `AgentDriveSearchedPlaces` of `AgentDriveSearchedPlace` (`name`, `mountPath`, `storeName`, `hitCount`, `belowCutCount`, `scope`; `of()`, `getNames()`) |
| `skippedPlaces` | `AgentDriveSkippedPlaces` of `AgentDriveSkippedPlace` (`name`, `reason`, `reasonKind`: `REASON_KIND_NOT_MOUNTED`, `REASON_KIND_CONNECTION_REFUSED`, `REASON_KIND_NOT_SEARCHABLE`, `REASON_KIND_REFUSED`; `of()`), filled from the omission notes and the skipped connected drives (`addSkippedPlacesOfNotes()`); a place searched without a hit worth showing is a searched place with `hitCount` 0, never `REASON_KIND_REFUSED` |
| `hits` | `AgentDriveFiles`, best first, each as `AgentFileSearchResult::buildStoredHit()` keeps it: passage cut to `MAX_STORED_PASSAGE_CHARACTERS` (400), without the facts the viewer's read answers anew (state, state note, open link) and those the widget does not show (description, tags, version, child count) |
| `hitsOmittedForSize` | hits dropped from the end to keep the stored form under `MAX_STORED_BYTES` (30 000; `fitIntoStoredBytes()`): never stored, so never counted in `hiddenHitCount`; "Search again" reads them |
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
  account (a direct call, no new message, nothing stored); `BadRequestException` when the search fails.
- `AgentFileSearchResultsService::filterHitsForViewerOfCall()` (`$result, $widgetSelfHydrationKey, $viewerCallProvenance`; both reads above use it):
  every hit is checked per store through `AgentDriveStoresService::findFileCards()` with the viewer's rights; a hit of
  a reference resolver (`external/<id>` of a connected drive, `AgentDriveStoresService::isReferenceOfResolver()`) that
  the card read does not answer is read once more as the viewer's direct call in the conversation
  (`buildViewerReadProvenance()`, the same call as "Search again": no conversation owner, so the store acts for the
  reading account): resolved against the mounts of that call (`resolveDrivePath()`; outside them it stays hidden),
  then `AgentDriveStore::findDriveFiles()` per store. So the owner of a connection sees the hits of its drive, a viewer
  the connection does not reach sees only the count. A hit the viewer may not open is removed and counted in
  `hiddenHitCount`, the facts of the rest are refreshed (a renamed file drops its name marks). Never the agent's
  rights, never the call's. `filterHitsForViewer($result, $widgetSelfHydrationKey)` is the card read alone (no
  viewer call: connected-drive hits stay hidden unless the store's card read answers them).

Routes (`AgentConversationReadsTrait`, under the conversation's visibility like every read):

| Route | Action | Answer |
|---|---|---|
| `GET /{aiConversationId}/fileSearches/{toolCallId}` | `AgentConversationReadsTrait::getAIConversationFileSearch()` | `AIConversationFileSearchGetResponseDto` (`fileSearch`) |
| `POST /{aiConversationId}/fileSearches/{toolCallId}/searchAgain` | `AgentConversationReadsTrait::searchAIConversationFilesAgain()` | the same, from a new search |

Request DTO `AIConversationFileSearchGetRequestDto` (`aiConversationId`, `toolCallId`). A host that mounts the reads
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
They read through the conversation client's optional `getConversationFileSearch` and `searchConversationFilesAgain`.
A host with its own conversation client binding maps the answer of `GET …/fileSearches/{toolCallId}` (and of
`searchAgain`) with `mapWireConversationFileSearch` and the wire shape `WireConversationFileSearchResponse` of `./client`.

