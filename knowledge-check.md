# Knowledge check 0.23.0

Version: 0.23.0
Since: v0.22.5

## Changelog entries

- **Added: whole folders attached to a message.** — CHANGELOG.md (`## Unreleased`: optional `AttachedFile.isFolder`
  of `./widgets`, a folder reference `drive/<folderId>`; `readAttachedFiles` keeps it and never marks a folder as a
  picture; the chip shows a folder icon and reads no thumbnail; the agent lists it with `listFiles` `path` or searches
  it with `findFiles` `in`; a file without the flag is unchanged); `AttachedFilesConversationWidget` (`SUMMARY`,
  `WHEN_TO_USE`, class doc); the agent skill `config/app/AI/Skills/Agent/Files.md` ("Files the owner attached");
  web/README.md ("Pictures of files by reference"); `ddd-module-agents-widgets-specialist`
  references/widget-classes-and-wire-names.md (`AttachedFiles` row) and references/interaction-contracts.md (blocks
  that travel from the owner); `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md
  (`preloadOnWidgetTypes` paragraph) and its routing row.
- **BREAKING (web): new icon name `folder`** in `AGENTS_ICON_NAMES` / `AgentsIconName`. — CHANGELOG.md (host step: map
  `folder` in an exhaustive `Record<AgentsIconName, …>`; a fallback for unknown names needs nothing); web/README.md
  (the `Icon` replacement line beside `DEFAULT_AGENTS_COMPONENTS`); `ddd-module-agents-widgets-specialist`
  references/interaction-contracts.md (a host's own `Icon`, after the design roles) and its routing row.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| — | — | — |

No new exported symbol. New optional field of an existing export: `AttachedFile.isFolder`
(web/src/widgets/AttachedFilesConversationWidget/attached-files.ts). New value of an existing contract: the icon name
`folder` (web/src/provider/components/icon-names.ts, drawn in web/src/styles/_default-components.scss). The PHP change
is texts only (`AttachedFilesConversationWidget::SUMMARY`, `WHEN_TO_USE`, docblocks); no class, config key, route,
server message or composed `Icon` node name (`IconComposedViewNode::ICON_NAMES`) changed. The test allowlist line
(`tests/Contract/developer-skill-names-allowlist.txt`: `FILE_INTAKE_IGNORED_NAMES`) names a constant of the admin UI
package that the developer skills cite since 0.22.5.

## Knowledge pass (a fresh session, not the one that built the change)

- Checked the diff `v0.22.5..HEAD` (attached-files.ts and its folder spec, AttachedFilesStrip.tsx and its folder spec,
  icon-names.ts, the default glyph and line drawing, AttachedFilesConversationWidget.php, Agent/Files.md, the three
  skill references, web/README.md, the allowlist) against the code the agent calls: `listFiles` `path` and `findFiles`
  `in` both go through `AgentDriveStoresService::resolveDrivePath()`, which takes `drive/<id>` (the `path` field of
  `AgentDriveFilesListRequestDto` names "a reference `drive/<id>`"); `buildAttachedFilesComposerWidget()` spreads each
  file, so a host's `isFolder` reaches the fence.
- Read as the model: the `Agent.Files` text said "each file's reference is the file; pass it to … `readDocument`" and
  then "a folder is listed", without saying a folder is never read. Sharpened: a folder (`isFolder: true`) is no
  document, never `readDocument` it; `listFiles` (`path`) or `findFiles` (`in`), then read the files the owner means.
  The widget's `SUMMARY` / `WHEN_TO_USE` name `isFolder` and both tools; they stay as built.
- Skills new or updated, their `description` triggers: no description changed (all ten are at 1009–1022 characters,
  none can take a trigger more); the routing tables carry the new knowledge instead:
  `ddd-module-agents-widgets-specialist` (interaction-contracts row: "a host `Icon` that maps every `AgentsIconName`")
  and `ddd-module-agents-tools-specialist` (Agent.Files row: "files and whole folders the owner attached").
- References and READMEs updated in this pass: references/interaction-contracts.md, new paragraph on a host's `Icon`
  and new icon names (breaking for an exhaustive map, 0.23.0 `folder`); references/agent-files-and-connected-drives.md
  ("never read with `readDocument`"); web/README.md, new line on the `Icon` replacement and `AGENTS_ICON_NAMES`.
  CHANGELOG.md agrees with the code and names the host step.
- Stale knowledge removed: none found (no doc said an attached reference is always a file).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The owner drops a whole folder into the chat and the agent answers that the document cannot be read — how should
    it read an attached folder?" -> ddd-module-agents-tools-specialist -> references/agent-files-and-connected-drives.md
    (`isFolder`: `listFiles` `path` / `findFiles` `in`) and `config/app/AI/Skills/Agent/Files.md`.
  - "Our composer attaches folders; which field marks one and what does the chip show?" ->
    ddd-module-agents-widgets-specialist -> references/widget-classes-and-wire-names.md (`AttachedFiles` row) and
    web/README.md ("Pictures of files by reference").
  - "After updating ddd-agents our `Icon` map no longer compiles: Property 'folder' is missing" ->
    ddd-module-agents-widgets-specialist -> references/interaction-contracts.md (a host's own `Icon`) and CHANGELOG.md
    (0.23.0 BREAKING).
- Findings and fixes: the host side of the breaking icon name was only in the changelog (no README or skill said how an
  `Icon` replacement meets new names; added to web/README.md, interaction-contracts.md and the widgets routing row);
  the `Agent.Files` text did not forbid `readDocument` on a folder (added); no skill routed attached folders (tools
  routing row added).

## Open points

Not doc fixes, for the maintainer:
- `src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php:1116`: `readDocument` on a folder reference reaches the
  drive store's `readDriveFileContent()` without a package check; what the model gets back (a clear "is a folder: list
  it with listFiles" or a generic failure) depends on the store. A guard with that hint would back the skill text.
- `src/Domain/AI/Entities/Conversations/Widgets/AttachedFilesConversationWidget.php:77` and
  `web/src/widgets/AttachedFilesConversationWidget/attached-files.ts` (`buildAttachedFilesComposerWidget`): the fence
  is sent as the host built it, so a host file with `isImage: true` beside `isFolder: true` reaches the model with
  both flags; only the web reader (`readAttachedFiles`) drops `isImage` for a folder.
- `web/src/styles/_default-components.scss:238`: the text glyph of `folder` is the same as `folderAdd` (`▱`); the line
  drawings differ.
- PHPUnit, typecheck and `vitest run` in `web/` pass; `ddd-knowledge-check release --since v0.22.5` passes the
  knowledge part (the version check waits for the bump).
