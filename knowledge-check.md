# Knowledge check 0.21.6

Version: 0.21.6
Since: v0.21.5

## Changelog entries

- **Fixed: `findFiles` keeps its guidance beside the screened result; a flagged result's text is logged at DEBUG.** —
  `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md (section "findFiles": what the
  guidance lines hold since 0.21.6, next steps, compute hints of hits and of an expanded folder, why the screening still
  covers the names they repeat, `listFiles` gives its compute hint to the platform note as well), references/results-and-their-size.md
  (platform note: `findFiles` as the example); `ddd-module-agents-decisions-and-guards-specialist`
  references/injection-defence.md (the verdict: `[AgentToolResultScreening] flagged text`,
  `FLAGGED_TEXT_TRACE_CHARACTERS`, logged in every mode through the application's logger, third-party text in the logs)
- **Added (web): entry `@mgamadeus/ddd-agents/connections/pure`.** — web/README.md (install paragraph, entry list,
  `serverLoadableSubpaths`, section "The connections without the screens" with a `fetch` example);
  `ddd-module-agents-specialist` references/admin-views.md (the entry, `buildAgentConnectionsRequests()`,
  `AgentConnectionsRequest`, the import-graph spec), references/admin-exports.md (section Connections)
- **Added (web): `./widgets` exports `parseDriveDateTimeMs`.** — web/README.md (the pure helpers of the drive file
  cards)
- **Added (web): `FilePreviewSource.readPictureUrl` receives `context: FilePreviewReadContext`.** — web/README.md
  (section "Pictures of files by reference": `registerFilePreviewSource` example, `agentSpaceKey`,
  `useFilePictureUrl` with `FilePictureUrlOptions`, `useFilePreviewAgentSpaceKey`, a source that needs the space
  rejects without it); `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md (row
  `ImageGallery`)
- **Added: `app:agent:connections:seed-fake --status=EXPIRED|PAUSED|ERROR`.** — `ddd-module-agents-specialist`
  SKILL.md (commands table); `ddd-module-agents-observability-specialist` references/console-commands.md (options,
  default `CONNECTED`, set last, exit 1 on an invalid status)
- **Added: `AgentDriveMounts::$omissionNotes` / `addOmissionNote()`.** — `ddd-module-agents-tools-specialist`
  SKILL.md (Drive mounts: a place a store does not mount goes into `addOmissionNote()`),
  references/agent-files-and-connected-drives.md (port row `AgentDriveStore`, paragraph "Places a store does not mount
  for the call": kept by `findMountsOfCall()`, given to the model in the platform note of `listFiles` and of a `findFiles` without hits; row
  `AgentDriveMounts` in the value objects)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionsRequest` | web/src/admin/connections/agent-connections-requests.ts | web/README.md, admin-views.md |
| `AgentConnectionsRequests` | web/src/admin/connections/agent-connections-requests.ts | web/README.md |
| `buildAgentConnectionsRequests` | web/src/admin/connections/agent-connections-requests.ts | web/README.md, admin-views.md |
| `parseDriveDateTimeMs` | web/src/widgets/DriveFilesConversationWidget/shared/drive-files.ts | web/README.md |
| `FilePreviewReadContext` | web/src/widgets/_shared/file-preview-source.ts | web/README.md |
| `FilePictureUrlOptions` | web/src/widgets/_shared/file-preview-source.ts | web/README.md |
| `useFilePreviewAgentSpaceKey` | web/src/widgets/_shared/file-preview-source.ts | web/README.md |

New PHP members (no new class): `AgentDriveMounts::$omissionNotes` and `addOmissionNote()`,
`AgentToolResultScreeningService::FLAGGED_TEXT_TRACE_CHARACTERS` (4000),
`AgentConnectionsSeedFakeCommand::SEEDABLE_STATUSES`; named in the references above or the changelog. New web subpath
`./connections/pure` (package.json `exports`, `boundary.json` server-loadable). No config key, wire field or route
changed.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description change — the tools specialist already routes
  `Agent.Files` tools and drive stores, the decisions-and-guards specialist "a tool result was removed for security",
  the agents specialist the web entries and console commands.
- References and READMEs updated in this pass: agent-files-and-connected-drives.md (the findFiles paragraph said the
  guidance lines were "static texts without file names" and that the batch hint stayed in the result — both stale;
  the omission notes in the port row, a paragraph of their own and a value-object row); injection-defence.md (the
  DEBUG log carries third-party text, retention and level); web/README.md (`FilePictureUrlOptions`, a source that
  needs the agent space rejects without it). README.md and AGENTS.md need no change (they list neither the drive
  ports, the screening log nor the web entries in detail).
- Stale knowledge removed: "static texts without file names" for `AgentDriveFindAnswer::$guidanceLines`; "the batch
  hint in the result" for `findFiles`.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The injection screening removed a clean `findFiles` answer (a short price list) — why, and how do I see what the
    classifier read?" -> ddd-module-agents-tools-specialist -> references/agent-files-and-connected-drives.md
    ("findFiles", guidance in the platform note) and ddd-module-agents-decisions-and-guards-specialist ->
    references/injection-defence.md (`[AgentToolResultScreening] flagged text`).
  - "Our drive store leaves out a connected drive set 'Only for me' — how does the agent learn why it is missing?" ->
    ddd-module-agents-tools-specialist -> SKILL.md (Drive mounts) and references/agent-files-and-connected-drives.md
    (`addOmissionNote()`, `Not mounted here: …`).
  - "We need an eval case where the mailbox connection is expired." -> ddd-module-agents-observability-specialist ->
    references/console-commands.md (`seed-fake --status=EXPIRED`); ddd-module-agents-specialist -> SKILL.md
    (commands).
  - "Our host has no admin-ui but wants to call the connection routes from a worker." -> ddd-module-agents-specialist
    -> references/admin-views.md and web/README.md (`/connections/pure`, `buildAgentConnectionsRequests`).
  - "Our picture route lives below the agent space — how does `readPictureUrl` know which one?" -> web/README.md
    ("Pictures of files by reference", `FilePreviewReadContext`); ddd-module-agents-widgets-specialist ->
    references/widget-classes-and-wire-names.md (`ImageGallery`).
- Findings and fixes: `FilePictureUrlOptions` was named by no knowledge (added to web/README.md); the findFiles
  reference contradicted the change (fixed); the omission notes were named only in the tools SKILL.md (port,
  paragraph and value object added); the DEBUG log's data exposure was undocumented (added).

## Open points

Not doc fixes, for the maintainer:
- `AgentDriveFindMcpResponseDto.php:19`: the docblock of `$guidanceLines` still says "static texts, no file names";
  since this change the lines carry references, folder paths (`AgentFilesMCPPackage.php:212`, the folder path twice),
  file extensions taken from file names (`AgentFilesMCPPackage.php:204`, `:151`) and, for a hit without reference,
  its path (`AgentFilesMCPPackage.php:861`). These texts are not screened as part of the note; they repeat names the
  screened result carries (`Inside %s/` at `:1001`, the hit lines), and `ToolCall::removeResultForSecurity()` clears
  the note, so the screening still covers them — but before the verdict and under `shadow` the note reaches the model
  as the result does. Docblock to correct; worth a guard if a later change puts a name into the note that the result
  does not carry.
- `AgentToolResultScreeningService.php:163-175`: the DEBUG log writes up to 4000 characters of third-party text in
  every site mode, independent of `AGENT_TRACE`, through the application's general logger; a removed result's text
  thereby survives in log storage. Consider gating it on the trace switch or a setting.
- Fixed before the tag: the omission notes and the `listFiles` compute hint go into the platform note (not screened); a
  `findFiles` without hits carries the notes too; the docblock of `AgentDriveStore::findMountsOfCall()` names them.
- Verified: the platform note stays out of the screened text — `ToolResultUntrustedSegments::buildTextToScreen()`
  reads `ToolCall::$result` only (`ToolResultUntrustedSegments.php:120`), `ToolCall::$platformNoteForModel` is set
  apart from the result and joined only when the model's content is built (`ToolCall.php:906`).
