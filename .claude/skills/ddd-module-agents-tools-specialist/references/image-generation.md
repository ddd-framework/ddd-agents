# AI images: the image tools and the file sink

**Reader:** host developer and package maintainer

Contents
- The tools
- The call
- Settings
- The file sink port
- Storage facts and the installation check
- An evaluation template
- Host steps
- Not yet supported

The skill `Agent.ImageGeneration` (`AISkill::AGENT_IMAGE_GENERATION`) binds `AgentImageGenerationMCPPackage`
(package id `agent.imageGeneration`, right `AgentAccountRights::USE_IMAGE_GENERATION` = `useImageGeneration`, the
`AgentAccountRights::PAID_RIGHTS`: every call costs money). The providers, models, capability checks, gates and costs are ddd-ai's `AIImageGenerationService`
(`AI.imageGeneration`; skill `ddd-module-ai-specialist` › image generation). Every result is a NEW file in the own drive
of the conversation's agent space, kept through the `AgentFileSink` port; an original is never overwritten.

## The tools

| Tool | Does | Defaults |
|---|---|---|
| `generateImages` | new images from a prompt, 1–4 (`count`), optional `references` (pictures that guide look, product, person, logo) | the model's default size and quality |
| `editImage` | changes `images` by `instructions`; the FIRST picture is changed, further ones are put in or guide; optional `mask` (a PNG of the first picture's size, transparent = may change) | size: the first picture's aspect ratio |
| `enhanceImage` | a larger, cleaner copy of one `image` (`longEdgePixels`, default 2048) | quality `high`; a REDRAW where the model has no upscaler |
| `removeBackground` | the subject of one `image` on a transparent background (new PNG; `subject` picks one of several) | quality `high`; a REDRAW on a generative model, exact with a segmentation adapter |
| `generateImageSet` | a set of 2–36 different pictures in one call: `sharedDescription` once, `items` (`AgentImageSetItem`: `label`, `prompt`); each item becomes one `generateImages` tool run of one delegate wave (tool-run cap `maxConcurrentToolRuns`, one line per end and one summary, ONE gallery); a failed run is tried once more; the items run in ONE worker message (`AgentToolRunSetsService`); a sub-agent may call it (gallery in the owner's chat, the sub-agent gets the set's end) | the items' runs as `generateImages` |
| `listImageModels` | the offered models with what each can do, sizes, qualities, the estimated price of EVERY quality (one 1024 × 1024 image; a closing line: leave `quality` out unless the owner asks for one, several pictures through `delegate`); the only source of model names | READ, parallel-safe |

The four writing tools: `MCPToolEffect::WRITE` with `identicalRepeatDoesNewWork` (each call costs and makes new
files), `MCPToolExecutionTimeout` of `AgentImageGenerationMCPPackage::TOOL_TIMEOUT_SECONDS` (200 s: one provider call
plus the drive write and its scan wait), in the turn (they write an `ImageGallery` widget, which a background job may
not). They are parallel-safe with `MCPToolCallsWriteOwnRows`: several calls in one response run side by side and the
turn shows ONE gallery after the join (time-limits-and-parallel-calls.md). `generateImages` also declares
`#[MCPToolRetriedOnceInToolRun]`: in a delegate tool run a failed call is tried once more after a pause while the
run's time limit has room (autonomy skill, delegation-and-sub-agents.md). Why four tools and not one with a mode: each matches one intent in the owner's words and keeps
its own honest promise (the redraw note `RERENDER_NOTE` after an enhancement or cut-out by redraw).

Several pictures: one call takes about 30 s (a field case before parallel calls: 26 different pictures asked as 26
calls took 14 minutes). A list of different pictures goes through `generateImageSet` (the skill `Agent.ImageGeneration`
sends picture lists there), which builds the wave itself; otherwise ONE `delegate` call whose `parallelTasks` holds
one tool-run item per picture (`toolName` + `toolArguments`, no model; up to `AI.concurrency.maxConcurrentToolRuns` (12) side by side, a pool apart from the model sub-agents), the shared look in the
same words in every prompt; variants of ONE picture stay one call with `count`. `quality` is left out (its default follows the
conversation's goals, `medium` without goals) unless the owner asks for one.

**Picture totals.** Every picture result ends with the turn's picture count and cost so far, counted by the platform
from the turn's rows (`AgentImageGenerationMCPPackage::buildTurnPictureTotalsLine()`, `AIConversationTurnPictureTotals`);
where it stands and how it is counted: skill `ddd-module-agents-autonomy-specialist`, reference delegation-and-sub-agents › "Picture totals of a turn".

**The cost fence on quality.** The skill's text alone did not hold: under COST some models still named `medium`. When
the conversation's MOST important goal is `COST`, `generateImages`, `editImage` and `generateImageSet` lower a named
quality above the goals' pick (`AI.optimisationGoals.pictureQuality`) to that pick
(`AgentImageGenerationMCPPackage::findPictureQualityLoweredByCostGoal()`, ranks
`AgentImageGenerationMCPPackage::PICTURE_QUALITY_RANKS`; a quality not ranked stays), unless the text of the row that
opened the owner's turn (their message or form submit) asks for a quality. A sub-agent of any kind — a `delegate`
tool-run item as much as a model sub-agent — reads the owner turn of its ROOT conversation
(`AIConversationMessagesService::findTextOfNewestOwnerTurnStart()` on the tree root,
`AIConversationMessages::findTextOfNewestOwnerTurnStart()` in a loaded root), never its own seed or task: a tool-run
item's seed holds its tool arguments as JSON (a named `quality` would read as asked for), a task is the parent
model's words. That check is the hook
`AgentImageGenerationMCPPackage::doesOwnerTextAskForPictureQuality()` — by default a word check over the protected
constant `OWNER_PICTURE_QUALITY_TERMS` (terms by language: EN, DE, FR, ES, IT, NL, PT, PL, RO, TR; the quality words,
high-resolution, print, poster and big-screen terms, 4k / hd / hq, and "high / best / maximum quality" phrases — never
a bare "high", "best", "sharp" or "detailed", which name content more often than a quality), compared case- and
accent-insensitive (`AgentImageGenerationMCPPackage::foldTextForPictureQualityTerms()`: lowercase, accents removed,
ł → l, ı → i, ß → ss). A term matches as a whole word; a trailing `*` takes any ending. A host adds its languages in a
subclass (`[...parent::OWNER_PICTURE_QUALITY_TERMS, 'sv' => ['kvalitet*', …]]`) or overrides the method. The result carries one line
(`AgentImageGenerationMCPPackage::QUALITY_LOWERED_BY_COST_GOAL_LINE`); a set lowers once for every picture and prices
the lowered quality against the budget. Execution and reservation share ONE resolution of the quality a call runs
with: `AgentImageGenerationMCPPackage::resolvePictureQualityOfCall()` (the lowered quality, else the named one, else the
goals' pick); `AgentImageGenerationMCPPackage::findLoweredQualityOfCall()` tells the result line whether it differs
from the named one. The loop's reservation of calls run side by side prices the same quality through
`AgentImageGenerationMCPPackage::resolveArgumentsOfCostEstimate()` (time-limits-and-parallel-calls.md › "Cost
reservation").

**The turn goes on while a set runs.** A root's step that starts a set of model-less tool runs does not park
(`AIConversationDelegationSpawnService::runsToolRunSetWithoutParking()`,
`AIConversationDelegationSpawnService::isSetOfToolRunsThatRunInOneMessage()`;
`AgentRun::$startedToolRunSetInThisTurn`): the next step is a model call. The start result
(`AgentImageGenerationMCPPackage::buildImageSetStartText()`, `AgentImageGenerationMCPPackage::IMAGE_SET_WAVE_DIRECTION`) first says that the N `delegate` rows with `itemOf:
generateImageSet` are the set's own items, not further orders, and that the set makes exactly N pictures
(`AgentImageGenerationMCPPackage::IMAGE_SET_ITEM_ROWS_NOTE`; a model once took them for extra single-picture jobs), then tells the model to write the
work that does not need the pictures now (the document source or build script complete, one picture file per label, in
the same step if it can), not to run the build, view, copy or check anything of the set before its end, never to poll
for it, and to end the wave with
`wait_for_sub_agents` (offered from that step on; on the owner's turn answered by
`WaitForSubAgentsTool::answerCallWhileToolRunSetsRun()` while items of such a set run,
`DelegationSubAgentRecords::getUnfinishedItemsOfSetsThatWake()`) or its answer. The set's end reaches a running turn
as a waiting signal at its next model call (exactly once, the existing hand-over); an ended turn is woken once. Two
sets started together wake once, when both ended (`DelegationSubAgentRecord::holdsItsWakeForUnfinishedWork()`, `DelegationSubAgentRecord::isItemOfSetThatWakesOnce()`).
Model-led sub-agents and a sub-agent's own set park as before. The contact sheet is shown only when the set's end
opens the parent's turn in the set run's process; a turn still running elsewhere gets the summary only. The sheet is
bound to that one turn: whatever the turn the set's end opens does not take (no turn opened, the parent ran elsewhere,
the set run broke off) is dropped right after the resume (`AgentToolRunSetsService::dropContactSheetOfSet()`), so no
later turn of the parent in that worker opens with a stale sheet.

**A set's folder.** `generateImageSet` and `generateImages` take an optional `folder` of the own drive
(`AgentImageGenerationService::normalizeFolderOfPictures()`: no `.`/`..`, no `external/`, names checked with
`UnsafeNameCharacters`, at most `AgentImageGenerationService::FOLDER_MAX_SEGMENTS` levels of
`AgentImageGenerationService::FOLDER_SEGMENT_MAX_CHARACTERS`): each picture lands there as exactly `<label>.png`
(`AgentImageGenerationService::buildExactFileBaseName()`, at most `AgentImageGenerationService::EXACT_FILE_NAME_MAX_CHARACTERS`;
in a set a label used twice gets ` (2)`, `AgentImageGenerationMCPPackage::buildFreeFileNameOfSet()`; in a batch ` 2`,
` 3`), stored through the sink like every picture (`AgentImageGenerationService::runImageCallIntoFolder()`); the start
result names every path (`AgentImageGenerationMCPPackage::buildPicturePathsOfSet()`). The paths hold: a named folder's
picture is asked for in the type its path names (`AgentImageGenerationService::PICTURE_EXTENSION_IN_NAMED_FOLDER`, when
the call names no output format), and a set whose names the folder already holds (case ignored, files only) is refused
before anything is painted (`AgentImageGenerationMCPPackage::findTakenPictureNamesOfSet()`,
`AgentImageGenerationMCPPackage::findPlannedPictureNamesAmongFiles()`,
`AgentImageGenerationMCPPackage::buildTakenPictureNamesRefusal()`; at most
`AgentImageGenerationMCPPackage::TAKEN_NAMES_MAX_PAGES` pages read; a folder that cannot be read is not checked, and the
sink's ` (2)` may then still rename a picture). A picture never replaces a file of the folder. The set's end then
says the pictures are at the paths its start named (`DelegationRunEndNotification::NAMED_FOLDER_PATHS_LINE`), with no
`copyFiles` line: no copy and no read step. In a sandbox shell a large own drive keeps the files lazy: `drive get <folder>` before a program
reads them.

**The set run (one worker message per set).** The items of a set no longer take one turn-worker message each (4 turn
workers made 4 pictures at once: 35 pictures took 186 s and the parent's wake queued behind them).
`AgentToolRunSetsService::runToolRunSet()` runs them in ONE message: the resume of any item finds its set
(`findToolRunSetOfChild()`: a tool run with a one-line record whose call starts ahead,
`AgentImageGenerationService::canStartToolRunAhead()` — `generateImages` without reference pictures), claims every
admitted item (the claim is the item's lease; `AgentToolRunSetItem`), starts each item's provider call at once
(`AgentImageGenerationService::startImageCallAheadOfToolRun()` → ddd-ai `AIImageGenerationService::startImageCall()`,
the gates before the send; `AgentImageCallAhead`), lets them progress together (`waitForImageCallsStartedAhead()`)
and, as each settles, drives that item's normal turn under its claim
(`AIConversationAgentService::resumeConversationUnderHeldClaim()`): the turn's `generateImages` takes the settled
call instead of calling the provider — the item's ONE provider call and ONE booking: the start builds the request
as the tool does (the goals' quality, the png type of a named folder,
`AgentImageGenerationService::applyPictureTypeOfNamedFolder()`), and a request the turn builds otherwise (a
different `AgentImageCallAhead::buildRequestFingerprint()`) still takes the started call, logged as a warning, never a
second provider call (that paid every picture twice and ran the second calls one after the other), so the file sink,
the record's end, the one line, the cost, the gallery and the one wake stay as they were; every file goes through
the sink's `AgentFileSinksService::storeFile()` (never a direct drive write), one after the other within a runner, so
a sink's own limit of concurrent writes holds. A provider failure gets its one more try inside the run without holding the others
(`isRetryOfToolRunSpentBySetRun()`: the turn then never pauses for a retry). The admission dispatches ONE resume per
set and none while the set's run works in the process (it claims the next admitted item itself). After the last item
the run drives the parent's turn in the same message (`resumeParentAfterTheSetEnded()`), so the wake never waits
behind other conversations' pictures. Crash: the items stay RUNNING, their heartbeat ages; the reaper's stale-claim
pass resumes one, which is a set run again and claims every stale item.

**Several runners per set.** An item's turn after its call is mostly the file store: with the drive sink about 3 s
per picture (find the folder and a free name, reserve, the bytes, complete, tags, then a wait for the drive's scan
polled every second, the sandbox's pull mark, the folder's reference). One process drives the turns one after the
other, so a wave of 27 took 27 × ~3.2 s however fast the provider was. The set run therefore starts helper runners
(`AgentToolRunSetsService::startHelperRunnersOfSet()`): console processes of the hidden command
`app:agent:run-tool-run-set` (`AgentRunToolRunSetCommand`, `AgentToolRunSetsService::HELPER_RUNNER_COMMAND_NAME`; the
set, `--max-held-items`, `--result-file`, `--account` of the worker's message; a turn envelope of its own) that run
the SAME loop (`AgentToolRunSetsService::driveItemsOfSet()` through
`AgentToolRunSetsService::runToolRunSetAsHelperRunner()`). Setting `AI.concurrency.maxConcurrentToolRunSetRunners`
(`AgentToolRunSetsService::MAX_RUNNERS_OF_SET_SETTING`, default `AgentToolRunSetsService::DEFAULT_MAX_RUNNERS_OF_SET`
= 4 runners in all, the set run's worker included; 1 = every turn in the worker; `AgentToolRunSetsService::getMaxRunnersOfSet()`).
No more helpers start than the set has unfinished items besides one
(`AgentToolRunSetsService::countUnfinishedItemsOfSet()`); each runner holds at most its share of the tool-run pool,
or of the set when it is smaller (`AgentToolRunSetsService::findMaxHeldItemsOfRunner()`: 12 over 4 runners = 3), and
the set run takes a larger share once a helper ended; while it holds nothing and helpers still run it looks for items
none of them took every `AgentToolRunSetsService::HELPER_RUNNERS_POLL_SECONDS`. Correctness is the claim's: an item is claimed by exactly one
runner, which starts its call, books it in its own item turn (one call, one booking per picture) and retries it; an
item's end admits the next queued item, which the same runner claims (no dispatch while a run of the set works in that
process). The set run waits for every helper (`AgentToolRunSetHelperRunner`, stopped after
`AgentToolRunSetsService::HELPER_RUNNER_TIMEOUT_SECONDS`), adds the driven turns and the contact-sheet tiles each
wrote to its result file (`AgentToolRunSetsService::HELPER_RUNNER_RESULT_FILE_PREFIX` in the system's temporary
directory, removed after the read), and only then shows ONE sheet (tiles in item order) and resumes the parent. A
helper never resumes the parent. Helpers start only where the parallel tool calls can
(`AgentToolRunSetsService::canStartHelperRunners()`: the console script of `agentToolCallChildProcess.php`, not in a
recorded-run comparison) and on the default database scope; else, or when a helper does not start, the set run takes
its items. A helper that dies leaves its items RUNNING: the reaper resumes them as after a worker crash. Bounds: each
helper boots a kernel (about 100–200 MB), and up to that many pictures are stored at once (the drive sink's own write
slots still hold). A set of 27 with the pool of 12 is then bound by the provider: about 27 / 12 provider rounds plus
the last turns (raise `maxConcurrentToolRuns` for more calls at once, within the provider's rate limits). Why not fibers: the envelope stack, the
booked-cost recordings, the budget-bypass grants, the tool time-limit alarm and the journal are process state an
interleaved turn would mix; only the HTTP runs side by side. No new transport, no host step. A sub-agent may start a
set (`AIConversationDelegationSpawnService::allowsDelegationChildToStartToolRunSet()`: a set of tool runs only, async);
it gets the set's end as a root does and the gallery shows in the owner's chat
(`AIConversationSubAgentPicturesGalleryService::writeGalleryOfEndedSet()`). Exactly one row carries the set's summary:
the notifier that finds the set ended claims it
(`AIConversationMessagesService::claimSetEndReportOfRequest()`, `SET_END_REPORTED_AT_KEY` on the set's first
`delegate` row, `AIConversationMessagesService::SET_END_REPORTED_AT_KEY`); a notifier that loses the claim writes its
item line alone (`DelegationRunEndNotification::removeSetSummaryLine()`). `generateImageSet` declares `#[MCPToolStartsToolRunsOfItsOwn]`: as the tool run of a `delegate` call it is refused
with "call generateImageSet yourself, directly, not through delegate"
(`AgentDelegationToolRunTask::callsToolThatStartsToolRunsOfItsOwn()`,
`DelegationSubAgentRefusal::forToolThatStartsToolRunsOfItsOwn()`; also inside a tool run), and `delegate`'s
description says a tool that fans out by itself is called directly. The set is named by `AgentToolRunSet`
(parent, producing call, item tool). The calls started ahead, by conversation id:
`AgentImageGenerationService::findImageCallStartedAhead()`, `AgentImageGenerationService::takeImageCallStartedAhead()`
(the turn's own call), `AgentImageGenerationService::forgetImageCallStartedAhead()` (completed for its cost, never
lost), `AgentImageGenerationService::waitForImageCallsStartedAhead()`; the request of a tool run's arguments
`AgentImageGenerationService::buildRequestOfGenerateImagesArguments()` (tool `AgentImageGenerationService::GENERATE_IMAGES_TOOL_NAME`).

`AgentImageGenerationMCPPackage::isAvailable()`: offered only while `AgentImageGenerationService::isAvailable()` — the
setting `enabled`, a file sink installed (`AgentFileSinksService::hasFileSink()`), and a configured provider in ddd-ai.

## The call

`AgentImageGenerationService::runImageCall()`, in this order:

1. `buildSinkContext()`: the agent space of the call (`AgentToolCallProvenance::$agentSpaceId`), or an eval case's
   workspace (`workspaceKey`, its scratch drive). Without either, `NO_AGENT_SPACE_REFUSAL` is thrown BEFORE anything is
   read or paid; without a sink likewise. There is no fallback store.
2. Inputs (`readInputPicture()`): a file source reference (`drive/<id>`, `media/<id>`, a chat attachment) as given, or
   a path of a mounted drive resolved to its `drive/<id>` (`findFileReferenceOfArgument()`); a file of a connected
   drive (`external/<id>`) is refused with the hint to `copyFiles` it into the own drive first. Each picture is read
   through `AgentFilePicturesService::renderPictureForImageModel()`: the caller's rights on the source, the flow rule
   with the target MODEL, raster only (SVG refused), the byte and pixel caps, rendered by Core's pinned decoder (first
   frame, upright, no metadata) with its long edge at most `inputMaxEdgePixels` (≤ 2048). A mask must be a PNG of the
   first picture's size.
3. ddd-ai's `AIImageGenerationService::runImageCall()`: capability check, gates and image budget, the provider call,
   the cost booked under `AI.ImageGeneration` and billed to the signed-in account. A provider refusal becomes a
   `BadRequestException` with the provider's short reason. The safety identifier sent to the provider is the
   operator's account id hashed with the platform's secret salt (`Encrypt::hashWithSalt()`); none without the salt.
4. Each image becomes an `AgentFileToStore` in the folder `AgentImageGenerationSettings::$folderName`: name
   `<date> <hint or prompt start> <operation word> <n>.<ext>` (`buildFileName()`), tags `ai-image` plus
   `ai-generated` / `ai-edited` (`TAG_AI_IMAGE`, `TAG_AI_GENERATED`, `TAG_AI_EDITED`), a description holding only what
   the picture shows (`AgentImageGenerationService::buildDescription()`: the subject — `generateImages`' `subject`
   argument, a set item's own `prompt`, kept in `AgentGeneratedImageFiles::$subject` — else the file name hint, else
   `AgentImageGenerationService::DESCRIPTION_WITHOUT_SUBJECT`; at most `AgentImageGenerationService::SUBJECT_MAX_CHARACTERS`: the drive's search reads the description, and a
   prompt's style words made every picture match "hand-drawn"), the provenance (operation, model, size, the whole
   prompt, sources, conversation; `AgentImageGenerationService::buildProvenance()`, at most `AgentImageGenerationService::PROVENANCE_MAX_CHARACTERS`) as the version comment,
   which the drive keeps and does not index, the AI mark: Core's IPTC digital source type XMP only when the bytes
   carry neither C2PA nor XMP (OpenAI's PNGs carry C2PA, kept intact), `isContentUntrusted` false (the platform's own
   model call made it). The sink answers per file; the tool's result lists `drive/<id>` per file
   (`AgentGeneratedImageFiles`, its `storedFiles` an `AgentStoredFiles` of `AgentStoredFile`) and shows the released
   ones as a gallery. A call whose files were all refused fails with the reasons.
5. The results' folder by reference: once a file is written, `AgentImageGenerationService::findFolderReference()`
   reads the folder `folderName` of the own drive (`AgentDriveStoresService`) and keeps its `drive/<id>` in
   `AgentGeneratedImageFiles::$folderReference` (null when not found or the read fails, logged; the call never fails
   for it). A found reference is kept `AgentImageGenerationService::FOLDER_REFERENCE_MEMO_SECONDS` in the process per agent space, workspace and
   folder (`AgentImageGenerationService::buildFolderReferenceKey()`; the items of a set skip the six drive calls of the lookup), forgotten on a
   scope switch and per job (`AgentImageGenerationService::forgetFolderReferences()`). The result line names it (`AgentImageGenerationMCPPackage::buildFolderLine()`: `Saved as new files in AI
   images/ (folder drive/640) of the drive …`) and the platform note `AgentImageGenerationMCPPackage::FOLDER_NOTE` says: "where are the pictures" /
   "which folder" → one short line and `showFiles` on that reference (the folder card), no search. The skills
   `Agent.ImageGeneration` and `Agent.Files` carry the same rule.

## Settings

`AI.agentImageGeneration`, read per key. `AgentImageGenerationSettings::fromConfig()`: `enabled` (true), `folderName` (default `AI images`, the
`DEFAULT_FOLDER_NAME`; one name for every language — a host sets its own in its `config/app/AI/agentImageGeneration.php`),
`scanWaitSeconds` (30, at most 60: how long a write waits for the drive's malware scan), `inputMaxEdgePixels` (2048,
256–2048), `wakesModelPerPictureOfSet` (false: a `generateImageSet` wave wakes the model once, when its last picture
ended; true: once per picture, `AgentImageGenerationSettings::$wakesModelPerPictureOfSet`), `showsContactSheetAtSetEnd`
(true: the turn a set's end opens in the set run's process starts with ONE platform `viewImages` row carrying the
contact sheet of the set's pictures, `AgentToolRunSetsService::appendContactSheetOfEndedSets()`;
`AgentImageGenerationSettings::$showsContactSheetAtSetEnd`).

## The file sink port

`AgentFileSink` (tag `AgentFileSink::TAG` = `ai.agent_file_sink`): `storeFile(AgentFileToStore, AgentFileSinkContext):
AgentStoredFile`. `AgentFileSinksService` hands out the first tagged sink (`findFileSink()`, `hasFileSink()`,
`storeFile()`: a refused answer when none is installed). ddd-clouddrive ships `CloudDriveAgentFileSinkService`; a host
with its own store implements the interface (autoconfigured by the tag).

- `AgentFileToStore` (raw bytes, never serialized): `bytes`, `contentType` (read from the bytes), `folderPath`,
  `fileName` (the sink makes it free and safe), `comment`, `description`, `tags`, `aiImageKind`, `isContentUntrusted`,
  `scanWaitSeconds`.
- `AgentFileSinkContext`: `agentSpaceId` or `workspaceKey`, `accountId` (the operator written as), `conversationId`,
  `toolName`.
- `AgentStoredFile`: `state` (`STATE_STORED`, `STATE_SCAN_PENDING`, `STATE_QUARANTINED`, `STATE_REFUSED`), `path`,
  `reference`, `reason`, `contentType`, `sizeBytes`; `refused()`, `isWritten()`. A file the store did not take is a
  refused answer, never an exception; a store that fails throws.

The sink's contract: write as the context's operator (never as nobody), with origin AGENT, into a VISIBLE folder
(created when missing; no hidden segment, no `..`), under a free name, through the store's normal ingest (type policy,
quota, malware scan), wait up to `scanWaitSeconds`, record description and tags.

## Storage facts and the installation check

- `AgentImageGenerationStorageFactsProviderService` states the images folder for `describeStorage` (its lifetime from
  the drive's place of that path). It is an `AgentConditionalStorageFactsProvider`: while the tools cannot run
  (`isStatingStorage()` false) it does not make `Agent.Storage` offered on its own
  (`AgentStorageFactsService::hasProviders()`).
- `AgentImageGenerationInstallationCheckService` (check `imageGeneration`): a WARNING when the tools are bound and
  switched on but ddd-ai's generation is off, no provider is configured (each unconfigured provider named), or no
  sink is installed.

## An evaluation template

`templates/image-generation/Agent.ImageGeneration.json` of this skill: the flashcards PDF in ONE owner turn (a
plan, ~30 pictures through one `generateImageSet` call, the PDF shown as a file card) with a plan that ends with no open item (`expect.taskPlan`) and its measured limits in
`expect.performance` — `maxOwnerTurns` 1, `maxConversationWallSeconds` 180 (the set runs in one worker message, up to `maxConcurrentToolRuns` calls at once; the document is built during the set), `maxCacheWriteTokens` 100000,
`maxCacheRewrittenTokens` 0, `maxOutputTokens` 25000, `maxModelCostUsd` 1.30, `maxTopTierCostShare` 0.5 (at most half
of the model cost on the conversation's own model: the execution after the plan runs on a cheaper delegation tier;
`AgentEvalPerformanceBudget`). The host adds its document tool and its space key, and maps its delegation tiers
(`AI.delegation.modelTiers`) or drops the share limit.

`templates/image-generation/Agent.ImageGeneration.OptimisationGoals.json`: the same job (12 pictures) under the
optimisation goal COST and under SPEED, run together; `expect.performance.lowerThanCase` checks the direction — under
COST a lower `modelCostUsd` and `topTierCostShare`, under SPEED a lower `conversationWallSeconds`. Under a goal the
picture quality of a call without one follows `AI.optimisationGoals.pictureQuality` (COST `low`: in picture jobs the
pictures usually cost more than the model).

## Host steps

- Bind the skill in `config/app/AI/skillPackages.php` (`AISkill::AGENT_IMAGE_GENERATION =>
  [AgentImageGenerationMCPPackage::class]`) when the host lists its skills itself.
- Grant `useImageGeneration`: the package's role mapping gives it to the superadmins only (every call costs money); grant it to
  further roles on purpose; a host with its own
  `config/app/AI/accountRights.php` (which replaces the package's file whole) or its own rights object adds it there.
- Install a file sink (ddd-clouddrive) and give the conversations an agent space; set the folder name if `AI images`
  does not fit; put `AI_OPENAI_API_KEY` into the environment of the app and the workers.

## Not yet supported

- No AI mark in the drive for files that carry a provider's C2PA manifest: the drive does not read C2PA at ingest yet
  (`aiImageKind` stays null for OpenAI's PNGs); the tags and the description mark them.
- The writes are not recorded in the conversation's file changes (the port carries no provenance or mount), so the
  workspace view does not list the new files as changes.
- No exact cut-out and no upscaler ship with ddd-ai (a fal.ai adapter is not built): `enhanceImage` and
  `removeBackground` redraw the picture on OpenAI.
