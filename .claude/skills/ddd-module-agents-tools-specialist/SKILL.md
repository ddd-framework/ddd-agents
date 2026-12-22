---
name: ddd-module-agents-tools-specialist
description: "Writes ddd-agents MCP tools and runs AgentConnections: MCPPackage, MCPBundle, binding, DTOs, results, failure texts, provenance (isCausedByAdmin), time limits, parallel calls, loop control, askOwner, MCPTool attributes (Effect, ParallelSafe, RequiresOwnerConfirmation, WorksOnSubject, RunsAsBackgroundJob), web research, Agent.Files tools (findFiles, readDocuments), connected drives (renameFile, moveItem, external/ID), describeStorage, AI images, calendar invitations (answerCalendarInvitation), Agent.UI screens, Slack, OAuth connect levels and scopes, stage recipients. Use when adding or changing an MCP tool, the agent should accept or decline a meeting invitation, a tool times out, a result or schema is too big, a write must name its records, wiring a file store or connected drive, Agent.UI or System tools, the agent names the wrong screen, rights picked before the Google sign-in, scopes Google did not grant, releasing a connection to all spaces/projects, all recipients on a test stage, tests."
metadata:
  author: mgamadeus
  version: "0.2.3"
  module: mgamadeus/ddd-agents
---

# Agents Tools Specialist

How to write an MCP tool that the agent of `mgamadeus/ddd-agents` and an external MCP client can both call, and how
the package runs it. The entry skill (`ddd-module-agents-specialist`) installs the module; this skill starts where a
host adds its first tool.

## Scope

| This skill owns | Classes |
|---|---|
| The tool layer | `MCPPackage`, `MCPBundle`, `MCPTool`, every attribute and interface in `Entities/MCPPackages/` |
| Schema and documentation | `MCPSchema`, `MCPObjectProperty`, `MCPObjectDefinition`, `MCPPackageDocumentation`, `MCPBundleDocumentation`, `ToolDefinition`, `ToolDefinitions` |
| The MCP DTOs and the HTTP mount | `MCPController`, `DDD\Presentation\Mcp\Dtos\MCPRequestDto`, `MCPToolCallParams`, `MCPToolResponse`, `MCPResponseDto`, `JsonRpcError` |
| The executor | `MCPToolExecutorService`, `ToolResult`, `ToolResultImage`, `ToolCallImageStore`, `ToolResultUntrustedSegments` |
| Dispatch and execution in the loop | `AgentToolCallDispatchService`, `AgentToolExecutionAlarm`, `AgentToolCallExecutionService`, `AgentToolCallProvenance`, `AgentRepeatedToolCallCheck`, `ToolCall`, `AIConversationToolCallHistory`, `AgentCompletedToolCallFollowUpsService`, `AgentToolResultFactsService` |
| Parallel calls | `AgentToolCallForkJoinService`, `AgentToolCallFork`, `AIConversationToolCallBatch`, `agentToolCallChildProcess.php` |
| The web research (search, page read, reading) | `AgentWebSearchMCPPackage`, `ToolBatchAdoptionNote`, `AIWebSearchService`, `WebSearchHostService`, everything in `Entities/WebSearch/` and `Repo/Argus/WebSearch/` |
| The agent's knowledge of its own storage | `AgentStorageMCPPackage`, `AgentStorageFactsService`, `AgentStorageFactsProvider`, `AgentStoragePlace`, `AgentStoragePlaces`, `AgentConditionalStorageFactsProvider` |
| AI images and the file sink of tools that make files | `AgentImageGenerationMCPPackage`, `AgentImageGenerationService`, `AgentImageGenerationSettings`, `AgentGeneratedImageFiles`, `AgentFileSink`, `AgentFileSinksService`, `AgentFileToStore`, `AgentFileSinkContext`, `AgentStoredFile`, `AgentStoredFiles`, `AgentImageGenerationStorageFactsProviderService`, `AgentImageGenerationInstallationCheckService` |
| The meta-tool contract and the owner question | `AgentMetaTool`, `AgentMetaTools`, `AgentMetaToolCallAnswer`, `AgentAfterStepRequest`, `AskOwnerTool`, `AskOwnerQuestionCatalogue` |

Not here, one sentence each: owner consent before an outward action is `ddd-module-agents-decisions-and-guards-specialist`
(a tool declares it needs it with `MCPToolRequiresOwnerConfirmation`); standing permissions are
`ddd-module-agents-autonomy-specialist` (a tool declares it with `MCPToolRequiresMandate`); widget classes and reading
an answer are `ddd-module-agents-widgets-specialist` (this skill gives the return contract of a tool that writes one);
each meta tool's own mechanism belongs to the skill that owns it (this skill gives the contract they share); the skill
file that binds a package is `ddd-module-agents-skills-and-purposes-specialist`; tool eviction and the prompt cache
are `ddd-module-agents-context-specialist`.

## Full class names a host extends, implements or calls

| Namespace | Classes |
|---|---|
| `DDD\Domain\AI\Entities\MCPPackages` | `MCPPackage`, `MCPBundle`, `MCPTool` and every tool attribute, `ToolDefinitions`, `ToolCallImageStore`, `ToolResultUntrustedSegments` |
| `DDD\Presentation\Mcp` | `MCPController`; in `\Dtos`: `MCPRequestDto`, `MCPResponseDto`, `MCPToolResponse`; in `\Services`: `MCPToolExecutorService` |
| `DDD\Domain\AI\Entities\Conversations\Agent` | `AgentToolCallProvenance`, `OwnerGateRefusal`; in `\Tools`: `AskOwnerTool`, `AskOwnerQuestionCatalogue` |
| `DDD\Domain\AI\Services\AgentSpaces` | `AgentSpacesService` |
| `DDD\Domain\AI\Services\Conversations` | `AIConversationMessagesService`; in `\Agent`: `AgentToolResultFactsService` |
| `DDD\Presentation\Base\Dtos` (framework) | `RequestDto`, `RestResponseDto` |
| `DDD\Domain\Base\Entities` (framework) | `LlmMarkdownRenderable` |
| `DDD\Infrastructure\Base\DateTime` (framework) | `DateTime`, `Date` — never PHP's own `DateTime` |

## Rules that always hold

1. **One execution core.** Every call — agent loop, HTTP mount, a console command of the host — goes through
   `MCPToolExecutorService`. The caller passes the candidate packages; listed and callable tools cannot differ.
2. **A tool declares what it is.** Every tool carries `MCPToolEffect` (READ, WRITE or DELETE; the package's own tools,
   the connection tools included, are held to it by `EveryPackageToolDeclaresAnEffectTest`). Effect, ceiling,
   parallel admission, gates and pinning are attributes; the core never reads a tool's name for meaning.
3. **Inputs are request DTOs, services are parameters.** A tool method takes request DTOs, container services and,
   when it needs the call context, `AgentToolCallProvenance`. A `ValueObject` parameter is filled only when its class
   declares a static `fromArray()` — otherwise it arrives empty; a framework `Entity` parameter or return type,
   builtins and unions fail the schema build; no other class is ever built from the model's arguments. The service
   locator (`DDDService`, an application's `AppService`) is no injectable service: a parameter typed on it fails the
   documentation build with a message naming the parameter — fetch it inside the method instead.
4. **Return a `RestResponseDto`.** Implement `LlmMarkdownRenderable` when the data is large or repetitive; the model
   reads `toLlmMarkdown()` by default and cannot ask for the structured shape.
5. **The schema is generated.** Method docblock = description, `@example` lines = examples, property docblocks =
   property descriptions, `@var T[]` for typed lists. There is no `required` list: say it in the description.
6. **Tool names are global.** The bare method name is the name on the wire; two packages exposing it answer
   "AMBIGUOUS". Rename, never prefix.
7. **The space comes from the conversation.** A request DTO with `agentSpaceId` is filled from the conversation's space
   when the model omits it; the tool reads the DTO, never the provenance's space.
8. **A refusal is written for the caller.** Throw a 4xx framework exception (or `OwnerGateRefusal::because()`) with
   what did not happen and the next move; any other throwable reaches the model as an issue id only.
9. **Size is a property of the tool.** A result is re-sent with every later model call; a loaded schema with every
   call. Measure both.
10. **Examples in code follow the house rules.** No closures in regular methods, never `private` or `final`,
    services through the container, English only.
11. **A writing tool names the records it works on.** `#[MCPToolWorksOnSubject(Customer::class, argument: 'customerId')]`
    on WRITE/DELETE tools only (never on a read, list, find or search tool); a row that belongs to records implements
    `AIConversationOwnedSubjectInterface`; a record known only inside the tool goes through `addWorkedSubject()`.

## Traps (read before copying the template)

- A "read" whose call chain persists domain data or dispatches on a cold path is a write; dig the chain first. The
  one exception: a widget the tool writes into its own conversation does not make it a WRITE (but it bars
  `MCPToolParallelSafe`).
- Default query options are static per class and leak between the calls of one turn; snapshot and restore them.
- A lazily loaded relation stays on the instance that loaded it, with the filter of that load: within one call, and
  across calls on what outlives the loop's reset (the conversation and the owner's account the loop holds, an instance
  a tool keeps itself); `unset()` it before reading again.
- Do not hand state from one tool call to the next through a loaded entity: before each call the loop empties the
  entity registries and the units of work (`forgetLoadedEntitiesBeforeToolCall()`), so a `find()` in a later call
  returns a new copy read from the database; pass ids.
- The platform note and the dictated widget type are read only from a markdown-rendered response
  (`LlmMarkdownRenderable`, no `outputFormat=structured`).
- `MCPToolRequiresOwnerConfirmation` gates nothing by itself; the tool body must call the consent service.
- A step stored for the owner's click runs when clicked, up to its open hours (24 h) later. A tool whose step can go
  stale (a reply, a post, a mail) re-checks at execution that the world still stands as when the step was stored: the
  lines hash covers only what its two lines show. Means: `AgentToolCallProvenance::$stepConfirmationId` (set only on a
  confirmed run) and the step's created time (decisions skill › owner-consent, "A step that can go stale").
- `throwErrors` set on a service the tool resolved itself survives the call; only injected services are restored.
- A catch-all around a remote call swallows `AgentToolExecutionTimeoutException`; rethrow it, never wrap it (a wrapper
  reads to the model as "internal error"; a wrapped one: `AgentToolExecutionTimeoutException::findInChain()`).
- A tool bound to no skill is unknown to `MCPToolAttributeCatalog` and `MCPToolEffectCatalog`.
- A gate declared only on a skill is an offer filter; the executor enforces gates on the package and the method.
- After changing a tool, call `MCPBundle::clearDocumentationCache()` (the documentation action's `noCache` refreshes
  only its own entry, not `tools/list`) and restart long-running workers: the in-process memos live as long as the
  worker.
- `MCPToolParallelSafe` on a tool that writes a conversation row, a shared whole row or images corrupts state.
- Arguments reach the tool byte for byte (no HTML purification on the way in, both paths): a tool that prints an
  argument as markup (a mail body, a calendar description, a name people read, Slack text, a served file) guards it at
  output with the standard ([schema and DTOs](references/schema-and-dtos.md)).
- `MCPToolReturnsTrustedContent` only on a tool whose result holds no foreign text at all (no web, mail, drive or file
  content, no file or drive name); everything else stays untrusted and screened ([tool attributes](references/tool-attributes.md)).

More: [traps](references/traps.md).

## Minimal template

The [templates](templates/) folder holds a package with a read and a write tool
([ToolPackage.php](templates/ToolPackage.php)), its request DTOs ([ToolGetRequestDto.php](templates/ToolGetRequestDto.php),
[ToolAddRequestDto.php](templates/ToolAddRequestDto.php)), the response DTO
([ToolMcpResponseDto.php](templates/ToolMcpResponseDto.php)) and the optional HTTP mount
([ToolMCPBundle.php](templates/ToolMCPBundle.php), [ToolMCPController.php](templates/ToolMCPController.php)). Each file
names a sample for every placeholder. The shape, after the reference kernel's `DemoNotesMCPPackage`:

```php
use AgentsReference\Domain\Demo\Services\DemoNotesService;
use AgentsReference\Presentation\Mcp\Demo\Dtos\DemoNotesGetRequestDto;
use AgentsReference\Presentation\Mcp\Demo\Dtos\DemoNotesMcpResponseDto;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;

class DemoNotesMCPPackage extends MCPPackage
{
    public static ?string $name = 'demo.notes';
    public static ?string $description = 'Read and add the owner\'s notes.';

    /**
     * The owner's notes, oldest first.
     *
     * @example {}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolSummary('The owner\'s notes, oldest first.')]
    public function getDemoNotes(DemoNotesGetRequestDto $requestDto, DemoNotesService $demoNotesService): DemoNotesMcpResponseDto
    {
        $responseDto = new DemoNotesMcpResponseDto();
        $responseDto->notes = $demoNotesService->findNotesOfCurrentAccount();
        return $responseDto;
    }
}
```

Then bind the package to a skill in the host's `config/app/AI/skillPackages.php` (it replaces the package's file
whole), e.g. `'Demo.Notes' => [DemoNotesMCPPackage::class]`, and write the skill file (skills-and-purposes skill).

## Drive mounts

A file store module (e.g. a cloud drive) implements `DDD\Domain\AI\Services\Drives\AgentDriveStore`; the package's
`agent.files` tools (skill `Agent.Files`: `findFiles`, `listFiles`, `readDocument`, `readDocuments`,
`viewDocumentPages`, `viewImages`, `copyFiles`, `showFiles`, `showImages`) and the file card `DriveFiles` reach it through
`AgentDriveStoresService`, which also resolves file arguments (a path of the own drive, `drivespaces/<name>/…`,
`drive/<id>`, a resolver's reference such as `external/<id>`). Optional ports beside the store: `AgentDriveFileFinder`
(`findFiles`), `AgentDriveReferenceResolver` with `AgentConnectionItemReferenceResolver` and
`AgentConnectionProviderItemResolver` (references and bare provider ids of connected drives),
`AgentDriveTransferTarget` (a gated copy target), `AgentDriveNamedMountFinder` (`findNamedMountOfCall()`: a space a
call names by `drivespaces/<name>/` but did not mount, asked by `resolveDrivePath()` before it refuses the name; the
mount joins the call, read-only in an eval workspace unless `writableMounts` name it). A connected drive's writes (`renameFile`, `moveItem`,
`trashDriveItem`, `createFile`) are `Agent.Connections.Files`; a place's FILES level binds the agent's and a person's writes (READ refuses a person with 403, `AgentConnectionPlaceReadOnlyException`; a screen hides them through `findPersonFilesLevelOfItem()`); a module that mirrors such a drive registers
`AgentConnectionDriveItemWrittenListener`. Ports, findFiles, copyFiles, roots and listeners:
[references/agent-files-and-connected-drives.md](references/agent-files-and-connected-drives.md). The store answers under the caller's rights, hands out facts only (no content URL; at most `AgentDriveFile::$openLink`, the host screen showing the
file, set through `setOpenLinkIfSafe()`) and copies on the server; a place it does not mount for the call goes into `AgentDriveMounts::addOmissionNote()` (given to the model as `Not mounted here: …` in the platform note of `listFiles` and of a `findFiles` without hits, e.g. a connected drive set "Only for me" in a conversation others read; a `findFiles` over every place also names each connected drive the
connection gate refuses there, with the reason and, for the connection's owner, its button:
`AgentConnectionOperationsService::findSkippedConnectionDrivesOfCall()`); the tool checks the mount's mode and asks the owner for a `WRITE_WITH_CONSENT` mount (a `READ_WRITE` mount of an outward-visible space counts as one unless its store set `isOutwardWriteConsentRequired` false itself (kept), `AI.drives.outwardWritesNeedConsent` is false or the hook `AgentDriveStoresService::isOutwardWriteConsentRequired()` says no for it: [references/agent-files-and-connected-drives.md](references/agent-files-and-connected-drives.md), "Writes into an outward-visible space"). A store may
add `DDD\Domain\AI\Services\Drives\AgentDriveSavePrecheck` (tag `ai.agent_drive_save_precheck`, same store name): before
the consent question `copyFiles` asks it for the sources the save would refuse anyway (not readable, kept out by
the flow rule; `AgentDriveSaveRefusals`) — those are refused lines and never put to the owner, and the consent names
only the rest.

**Storage facts (`describeStorage`, skill `Agent.Storage`, package `agent.storage`).** Every module that keeps files
states its places (`AgentStoragePlace`, `AgentStoragePlaces`) through `AgentStorageFactsProvider` (tag
`ai.agent_storage_facts_provider`) from its LIVE configuration; `AgentStorageFactsService` collects them for
`describeStorage` and for a storing tool's `Stored under X/: lives …`; its `BULK_WORK_RULES` let the agent delete its
own intermediate files of the conversation unasked and keep web work out of sub-agents. Provider skeleton, the host's
binding, the parts, the cleanup rules: [references/storage-facts.md](references/storage-facts.md).

File sources: every `DDD\Domain\Common\Services\Files\FileSource` of the application (Core port, tag
`ddd.file_source`: a media library, the attachments of a ticket) is reachable by its reference `<source>/<id>`
(`images/901`) in the same tools, through the adapter store `files` (`FileSourcesAgentDriveStoreService`; no mounts, no
folders, read-only). `AgentDriveStoresService::findFileSourceReference()` takes only the exact form of a registered
source other than `drive`; `/workspace/images/901` and `./images/901` stay paths. `copyFiles` with a reference as
source copies across stores: the drive store of the target hands the reference to its own import (ddd-clouddrive:
`DriveImportsService`), which asks the application's `FileFlowPolicyService` (same-path override of the Core class)
before it reads a byte. `viewImages` shows up to eight pictures one by one (references or drive paths; `AI.fileSources.viewImages.maxPerCall`, at most 12), more than six (up to 36) as ONE numbered contact sheet (`AgentContactSheetService`, `layout` SHEET / SEPARATE; [Agent.Files](references/agent-files-and-connected-drives.md) › "Many pictures at a glance"; an SVG drawn as a PNG by Core's `SvgRasterizer`; a transparent PNG laid on a dark or white background for the model, the file unchanged, the line says so) to the model only — the owner sees nothing; `showImages` shows pictures to the OWNER as an `ImageGallery` (four large, "more", captions, an optional pick; SVG and connected-drive pictures refused with the move: [file sources](references/file-sources-in-the-drive-tools.md)). `viewImages`:
`AgentFilePicturesService` asks the flow rule (target MODEL), renders through `FileSourcesService::renderImagePreview()`
and keeps the picture in the tool picture store under the store `files` (id `<source>/<id>:<edge>:<fingerprint>`;
durable only when the rule allows a durable copy). The package's own source `mail` makes every attachment of a
connected mailbox such a file (`mail/<connectionId>-<messageId>-<part>`, any message id escaped as `_XX`, printed by
the mail tools as `fileReference`, else `fileReferenceUnavailableReason`;
read through the connection gate, the running call from `AgentToolCallScopeService`;
[file sources](references/file-sources-in-the-drive-tools.md)). `agent.files` is available as soon as a drive store OR a file source
is installed. Config `config/app/AI/fileSources.php` (`AI.fileSources`): `findTools` (source name => the tool that
finds its files, named when the model tries to list a source), `viewImages` (`maxPerCall` default 8, ≤ 12, `contactSheetAbove` default 6, `maxPerContactSheet` default 36, ≤ 64, `svgMaxEdgePixels` default 1024, `maxSourceBytes`,
`maxSourcePixels`). A host tool that showed pictures of its own store through an own `ToolCallImageStore` drops it and
names the reference instead. A picture of a connected drive (`external/<id>`, no file source) is read through the
store's content reader below (its listed size checked against the byte cap first), measured, capped, asked to the
flow rule and kept out of the picture tiers (the store's reader may keep its own copy); a deck or the
sandbox gets it by `copyFiles` into the own drive. A call whose arguments name none of the tool's (a wrapped
`{"parameters": …}`) is refused at dispatch with the arguments the tool takes ([schema and DTOs](references/schema-and-dtos.md)).
Details (the find/view split, `findTools`, picture ids and tiers):
[references/file-sources-in-the-drive-tools.md](references/file-sources-in-the-drive-tools.md).

Documents: a store that also implements `DDD\Domain\AI\Services\Drives\AgentDriveFileContentReader` hands the bytes of
a released version to `readDocument` (the text page by page: PDF with OCR fallback, Word, Excel one page per sheet,
PowerPoint one per slide, OpenDocument, plain text; one untrusted passage, the next page named) and
`viewDocumentPages` (PDF pages as PNG, through the tool picture store); `readDocuments` reads several documents in
one call (at most `maxDocumentsPerRead`, default 20; they share `maxCharactersPerRead`; a failing document gets its own
line), the way for many files of a connected drive, which the sandbox does not reach. The store reads through its own backend
or service layer under the call's rights and refuses what the caller may not read (scan, trash, right, size); never
a presigned or client URL. A store without the reader keeps its files unread (the tools refuse with a reason).
`AgentDocumentTextExtractionService` takes the kind from the bytes, runs poppler and tesseract as `IsolatedProcess`,
reads Office XML through `ArchiveInspector` and `SafeXml` (macros never read), and caches the text by sha256;
legacy `.doc`/`.xls`/`.ppt` answer with a reason. Where the installed Core has its document text extraction service
(mgamadeus/ddd 4.5 on; skill `ddd-untrusted-input-specialist` › Document text) every document but a mail is read by it with the limits of `AI.documents` (Core caches nothing,
this service keeps its own cache); the own readers are the fallback for an older Core, and a host that overrides them
returns false from `isCoreDocumentTextExtractionUsed()`. Config `config/app/AI/documents.php` (`AI.documents`): `enabled`,
`maxDocumentBytes`, `maxExtractedPages`, `maxCharactersPerRead`, `maxDocumentsPerRead`, `ocr`, `ocrLanguages`
(tesseract codes such as `['deu', 'eng']` → `tesseract -l deu+eng`, `AgentDocumentTextExtractionService::buildOcrArguments()`;
a value that is no lower-case code is dropped; empty = tesseract's default, English), `cacheGroup` (set `redis` to share
between workers), `cacheTtlSeconds`, `pageImages` (`enabled`, `maxPerCall` ≤ 12, `resolutionDpi`). Hosts install
poppler-utils (and tesseract for OCR, plus one package per OCR language, e.g. `tesseract-ocr-deu`) in the image that
runs the workers. A language missing in the image makes every OCR page read empty (no error at read time); the
installation check (`documentTools`) warns for each configured language `tesseract --list-langs` does not name. The
cache key carries the languages, so a language change reads a scanned PDF again.

## The contract every meta tool shares

A meta tool (`load_skills`, `askOwner`, `delegate` … — `AgentMetaTools::TOOL_CLASSES`) is answered by
`AgentToolCallDispatchService`, never by the executor. Each implements `AgentMetaTool` (own wire schema,
`afterStep()`, `workRequest()`), declares the constants `NAME` and `DECLARED_EFFECT`, answers with an
`AgentMetaToolCallAnswer` or a work request, asks for loop work through an `AgentAfterStepRequest`, never touches the
loop itself, is listed in `AIConversationMessage::META_TOOL_NAMES`, has its own branch in
`AgentToolCallDispatchService::dispatchToolCall()` and its schema in `AgentOfferedTools`. A meta tool is never forked.
A host or purpose takes groups of them off the offer to save tokens (`offersDelegationTools`, `offersTaskPlanTools`,
`offersAskOwner`, `offersFindWidgets` in `config/app/AI/agentModelInputOptions.php`, inputs on
`AgentOfferedToolsInputs`; context skill). Details:
[loop-control fields and tool-written messages](references/loop-control-fields-and-tool-written-messages.md).

## Task or symptom → reference

**Host developer**

| Task or symptom | Reference |
|---|---|
| Add a package, bind it to a skill, mount it over HTTP; "Tool not found in this domain"; "AMBIGUOUS" | [package, bundle and controller](references/package-bundle-and-controller.md) |
| What an attribute does; which one a tool needs; a list tool's filter, sort-only and contains properties (`MCPExposedFilterProperties`, `MCPExposedSortProperties`, `MCPContainsFilterProperties`), a call refused with "does not filter or sort on" or "searches for a part of a value (`*`) only on"; the workspace of a WORKSPACE tool, a drive mount kept writable in an eval case's workspace (`isMountWritableInEvalWorkspace()`) | [tool attributes](references/tool-attributes.md) |
| Write the request DTO; a schema is wrong or a build throws `TypeDefinitionMissingOrWrong`; an argument arrives empty; an SVG, HTML, XML or JSX argument arrives emptied (purified); where an argument printed as markup is guarded; dates in the wrong zone | [schema and DTOs](references/schema-and-dtos.md) |
| The tool needs the conversation, the space or the account; `agentSpaceId` is filled or not; AI costs and budget of a tool; an admin operating the owner's session may act at once where the owner may not (`isCausedByAdmin()`, `getAdminAccountId()`) | [call context and agent-space defaults](references/call-context-and-agent-space-defaults.md) |
| Shape the result; a result is too large; pictures; failures and refusal texts; a list page | [results and their size](references/results-and-their-size.md) |
| The schema of loaded tools is too large; write the description; phone-line variants | [definition size and descriptions](references/definition-size-and-descriptions.md) |
| A tool times out; run reads of one response in parallel; the child-process command and the console script | [time limits and parallel calls](references/time-limits-and-parallel-calls.md) |
| A tool runs for minutes and should not hold the turn (`MCPToolRunsAsBackgroundJob`, `tool.call`); a call answers "Still running in the background as job #N" or "Already running as background job #N"; its result row `bgjob-<job>` is missing; `AgentBackgroundToolCallWritesConversationException`; a tool that decides in the turn (consent) hands its long rest to a job (`continueCallAsBackgroundJob()`); a call that swallowed its abort or a row left PENDING (`AgentToolExecutionAlarm`, the reaper's `failToolCallsLeftUnresolvedByHungRun()`); a copy of many files runs in the background with progress and parallel slices | [time limits and parallel calls](references/time-limits-and-parallel-calls.md), [tool attributes](references/tool-attributes.md) |
| Ask the owner a closed question; read the pick in a tool; add a catalogue question | [asking the owner a closed question](references/asking-the-owner-a-closed-question.md) |
| Change a package tool's right, description, summary, parameter text or owner-facing subject by name; name the space argument as the application does | [tool overlays and the space argument](references/tool-overlays-and-the-space-argument.md) |
| Wire Agent.UI (the user's screen: awareness note, client channel, tools, the screen catalog: the host's table of screens `AI.agentUI.screenRoutes` and `screenRecordEntityClasses`, area and record of a route; the DOM client in one hook `useDomAgentUIClient()`, the `/client` functions for an own conversation binding; a marked button read twice) or the System tools (health sections port, issues, workers, crons) | [Agent.UI and System](references/agent-ui-and-system-tools.md) |
| Switch on AgentConnections (external mailboxes, calendars, contacts, drives, chat): config, adapters, levels, releases (what a share gives a space: `sharedCapabilities`, READ unless a host lifts it with `buildShareCeilingsOfCapabilities()`, never above the connection's level; a release or share that names nothing is refused), a release to every space of an account ("all spaces" / all projects, those created later included: `releaseToAccountSpaces()`, the coverage hooks `isAgentSpaceCoveredByAccountSpacesRelease()` / `findAgentSpaceIdsCoveredByAccountSpacesRelease()`, a space's own release wins there; section "Release to every space of an account"), the application's highest level per capability (`capabilityLevelCeilings`, `findHighestAllowedLevel()`, `allowedLevels`; tools above it not offered: `#[AgentConnectionToolOperation]`), the seams of the connection routes (`buildOAuthCallbackReturnUrl()`, the share target of a connect `resolveConnectShareTarget()`, the providers a mounted controller offers `isProviderOffered()`, 400 `provider_not_offered`), the levels chosen before the OAuth consent (`requestedLevels` without `connectionId`, `startOAuthConnectWithLevels()`; scopes the provider did not grant come back as `levelShortfalls`, `AgentConnectionLevelShortfalls`), every recipient outside production for a test stage (`nonProductionAllowsEveryRecipient`, else the allow-list `nonProductionAllowedRecipients`), a reconsent refused for a disconnected connection (409 `connection_revoked`) or renewing the current levels (lowered to the allowed level), the connection detail's reads (`findAddressesOfConnection()`), committed `publicBaseUrl` (one host only; per stage: env) / `adapters.GOOGLE.clientId` instead of env, a moved OAuth callback (`oAuthCallbackPath`), approvals, host hooks, routes, Slack inbound; `listConnections` shows a level lower than set (`lowerLevelNote`); a step refused "only at level X here" although the connection's own level suffices (the refusal names the release or reach, not the level: `AgentConnectionOperationsService::buildLevelGapGuidance()`, `AgentConnectionsService::explainLowerLevel()`); the lock and counter cache of the connections (`lockCacheGroup`, `AgentConnectionLockCacheService`; "Another call is refreshing the Google token" in a worker with APCu off for the CLI, a read cache that never invalidates); a refused refresh (`GRANT_REVOKED`, "Access revoked", `AgentConnectionGrantRevokedException`, `needsReconnect()`) vs `EXPIRED`, the main connection of a space and capability (`POST connections/{id}/main`, `setMainConnectionOfAgentSpace()`, `isMainInAgentSpace`), the levels with their caps as data (`capabilityLevels`); the chat channels usable here as name and id (`chatChannels`), a channel name given as `channelId` (resolved among the released channels, else refused with them); a request for a connection's password or token; the Slack bot's channel and people screens (`GET connections/{id}/slack/channels`, `…/slack/users`, `addressChoices`, release taken back, unlink, `AgentConnectionSlackWorkspaceService`, "The Slack app needs channels:read" / `missing_scope`, a 429 on the workspace read, workspace events `member_joined_channel` …, the host's rights and purposes of a channel); files on outgoing mails, forwards, send-as and mail signatures (`deriveMailSignature`, `setMailSignature`, auto-append, the scope gmail.settings.basic, the tables before their DDL); a reply that went out as a new mail (no `threadId` / `inReplyToInternetMessageId`, the platform note `NEW_MAIL_TO_THREAD_SENDER_NOTE`); calendar invitations: list the open ones (`listCalendarInvitations`, widget `CalendarInvitations`), accept / maybe / decline one (`answerCalendarInvitation`: own attendee entry only, the owner's yes, outside production the organizer told only when the stage recipient rule allows) | [AgentConnections](references/agent-connections.md) |
| Permissions management of the connections (since 0.47.0): what an account is for (purpose PERSONAL / AGENT / TEAM, `AgentConnection::PURPOSE_PENDING` for a new sign-in, a row of before follows its ownership), presets, the personal cap in spaces (`HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE`), who approves (`approverRule`), the owner's explicit request (`AgentConnectionAccess::KIND_OWNER_REQUEST`), the history with revert, read boundaries and mail labels (`MailLabelsAgentConnectionAdapter`), `proposeConnectionPermission`, the Slack permission cards, the routes of `AdminAgentConnectionPermissionsTrait`; a new connection that is never used, a released personal account that suddenly asks for a yes; a refused calendar entry offered "to send", the `…Step` text keys, "through my own account" missing on a refusal; since 2.0.0 the account page and its links (`buildConnectionPageUrl()`; the permission link on the host's own route: `buildPermissionPagePath()`), the owner's standard account per capability (`isMain`, replaced `isDefaultForItsCapabilities`, data step `app:agent:connections:redesign-data-step`), confirming purposes of older accounts, a folder's step per team (`POST driveRoots/{id}/teamLevel`, `FOLDER_LEVEL`), the paged action log, sign-ins left IN_PROGRESS | [AgentConnections](references/agent-connections.md), "Permissions management (since 0.47.0)", "The account page (connections redesign)" |
| The agent as a colleague in Slack channels: a channel's behaviour (READ_WHEN_ASKED, WATCH with cooldown, ALWAYS), answers without a mention (classifier, stand-down after a correction), the space of a channel (`agentSpaceId`, member check), read-along messages as untrusted reads (also for a sub-task), posts into the own thread without a yes, the conversation's own chat connection, files from and into Slack (`chatfile/…`, the flow rule asked twice), labelled links, the model switch (`switchConversationModel`) and which model answers (`getConversationModel`), "chat schema not applied", the chat conversations admin screens, the answered step of a chat answer (`stepConfirmationId`) and its DDL; the agent does not answer in a channel although Slack got 200 (dropped events: `app:agent:connections:inbound-drops`, warning and debug levels, the issues log warning, NO_SYSTEM_CONNECTION and the stage, which posts count as a person's: a person's post through another app is read as that person's, only the agent's own and posts without a person are BOT_MESSAGE); what a new top-level conversation knows of the channel before it (its last messages, trusted from linked people and the agent's own posts, the rest untrusted: `AgentConnectionInboundService::isTrustedChannelContextAuthor()`, `AgentConnectionChatChannelContext`), a channel's recent messages (`readChatThread` without `threadId`) | [the Slack colleague mode](references/slack-colleague-mode.md) |
| A file store module serves the file tools (findFiles, readDocuments, copyFiles): ports, copyFiles into several folders with one owner step (`copies`, at most 10 targets, one result per target), references `external/<id>`, a bare provider id "is in several connected drives", rename or move an item of a connected drive (renameFile, moveItem), a mirror keeps the old name, drive roots and rule roots (the whole My Drive as one root `MY_DRIVE`, only-for-me unless the host hook `mayShareWholeMyDriveRoot()` allows a share), a root released to a space without the connection (files only, "not in effect yet", `filesLevel`; the team share follows the connection's level: `teamFilesLevel` null = as the connection, `effectiveTeamFilesLevel`, `app:agent:connections:team-shares-follow-connection` for shares stored before), `addRoot` refuses a file, a connection in ERROR missing from a list, where a root lies on the board (`path`, `section`, `lastCheckedAt`, `AgentConnectionDriveRootPathsService`, its provider calls), sheet ranges (a formula that fetches from outside the sheet, IMPORTXML or IMAGE, is refused); the owner's clear yes to a drive write is still refused (consent lines in the owner's terms), a spoofed name on the card shows `<U+202E>` or a new name is refused with NAME_UNSAFE_CHARACTERS (`AgentConnectionUnsafeNameException`), a shared drive is named `Drive`, `external/<provider id>` as `itemId`; how the agent reads files and whole folders the owner attached (`AttachedFiles`, `isFolder`: listFiles / findFiles `in`, never readDocument); a broad findFiles shows connection cards (refusal, continue in personal space) although it found files elsewhere (`findSkippedConnectionDrivesOfSearch()`); "where are the files / which folder" answered with the folder card (`showFiles`); check 30 pictures at once (`viewImages` contact sheet, `layout`, `contactSheetAbove`, `maxPerContactSheet`) | [Agent.Files and connected drives](references/agent-files-and-connected-drives.md) |
| Switch on the package's web research (search, page read); its endpoints, payer, fee booking, country; a web tool is not offered; the host serves the two endpoints itself (`WebResearchRoutesTrait`, access hook refuses by default, secret `AI_WEB_SEARCH_PERPLEXITY_API_KEY`, settings `AI.webSearch.routes`); a page's title or address outside the untrusted marks | [web research](references/web-research.md) |
| Bind the records a writing tool changes (`MCPToolWorksOnSubject`, `addWorkedSubject()`, `AIConversationOwnedSubjectInterface`); which tools never bind | [worked records](references/worked-records.md) |
| The agent should know where its tools keep files and how long they stay (`describeStorage`); state the storage of a host's or module's own files (`AgentStorageFactsProvider`); the result of `describeStorage` was "removed for security" | [storage facts](references/storage-facts.md) |
| Offer AI image generation to the agent (`Agent.ImageGeneration`: generateImages, generateImageSet (a picture set in one call; it wakes the model once, at its last end: `wakesModelPerPictureOfSet`), editImage, enhanceImage, removeBackground, listImageModels); keep files a tool makes (`AgentFileSink`); the image tools are not offered, refuse "no agent space", or the folder name; "where are the pictures" answered with the folder (`AgentGeneratedImageFiles::$folderReference`, `FOLDER_NOTE`, `showFiles`); inputs through `AgentFilePicturesService::renderPictureForImageModel()`; finished picture calls ride as one line in later turns (`MCPToolCompactedAfterTurn`); the agent reports a picture count or total of its own (every picture result ends with the turn's count and cost, `AIConversationTurnPictureTotals`); evaluate a long picture job with measured limits (template `templates/image-generation/Agent.ImageGeneration.json`) | [AI images and the file sink](references/image-generation.md) |
| Grant a flow more steps; start sub-agents from a result; write a widget or a line into the chat | [loop-control fields and tool-written messages](references/loop-control-fields-and-tool-written-messages.md) |
| Assert the schema, call the tool in a test, call it over HTTP, read a failure | [testing a tool in a host](references/testing-a-tool-in-a-host.md) |
| Before building: what bites | [traps](references/traps.md) |
| Why the layer is built this way | [design decisions](references/design-decisions.md) |

**Package maintainer**

| Task or symptom | Reference |
|---|---|
| Add a tool attribute or a gate | [tool attributes](references/tool-attributes.md), section "Adding an attribute" |
| Add a meta tool | [loop-control fields and tool-written messages](references/loop-control-fields-and-tool-written-messages.md), section "The contract every meta tool shares" |
| Change the fork-join; the batch row | [time limits and parallel calls](references/time-limits-and-parallel-calls.md) |
| Change the executor's rendering, failure texts, override points | [results and their size](references/results-and-their-size.md), [package, bundle and controller](references/package-bundle-and-controller.md) |
| Application knowledge left in the core | [traps](references/traps.md), section "Package maintainer traps" |
| The reasons and their limits | [design decisions](references/design-decisions.md) |

## Cross-references

- `ddd-module-agents-specialist` — installation, override points (`MCPToolExecutorService`, `AgentSpacesService`,
  `AIConversationEntitlementsService`), the firewall of the MCP route, the host duty table.
- `ddd-module-agents-skills-and-purposes-specialist` — skill files, the skill → package binding, purposes that block tools.
- `ddd-module-agents-context-specialist` — what the model sees, tool eviction, result clearing, the prompt cache.
- `ddd-module-agents-loop-specialist` — the turn, the step budget, the forced answer step in the loop.
- `ddd-module-agents-widgets-specialist` — widget classes and answers; `ComposedView`.
- `ddd-module-agents-autonomy-specialist` — sub-agents, background work, mandates, the package's own tool packages.
- `ddd-module-agents-decisions-and-guards-specialist` — owner consent, the screening of untrusted results.
- `ddd-module-agents-observability-specialist` — debugging a turn, recorded runs, evaluation.
- `ddd-endpoint-specialist`, `ddd-query-options-specialist` — request DTOs and query options of the framework.
