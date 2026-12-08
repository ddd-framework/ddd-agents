# Knowledge check 0.36.0

Version: 0.36.0
Since: v0.35.1

A minor release: a FILES level per place of a connected drive (a new nullable column `filesLevel` on
`AgentConnectionDriveRoots`, the route `POST /driveRoots/{driveRootId}/filesLevel`, the control in the drives drawer),
and three web changes: the chat on a phone (opt-in `phoneLayout`), a compact density of the bound form controls, and
`useResizableSplit` clamping a remembered width to the limits of the moment.

## Changelog entries

- **Added: a FILES level per place of a connected drive.** Every drive root (`AgentConnectionDriveRoot`, a folder, shared drive or rule root) may carry its own level in the new nullable column `filesLevel`: `READ` (the agent reads, every write is refused with a text that names the place), `WRITE_WITH_APPROVAL` (every write, a trash included, asks first: the owner's consent step while the owner is there, an approval request in an unattended run, also where the connection's rule would write without a yes) or `SEND_BY_RULE` (writes and trashes without a yes while the connection's own FILES level is `SEND_BY_RULE`); null = as the connection, as before. The level the agent works with is the lower of the place's and the connection's (`AgentConnectionDriveRoot::findEffectiveFilesLevelUnder()`); a write that touches several places (a move) takes the strictest of the places of its item and its target folder (`AgentConnectionDrivePlaceLevelsService::findPlaceFilesLevelOfOperation()`, `AgentConnectionDrivePlaceLevel`). Enforced in `AgentConnectionOperationsService::runOutwardStep()` for every FILES write (`createFile`, `renameFile`, `moveItem`, `trashDriveItem`, the document and copy steps), before the stage guard and an approved request; without consent never skips the untrusted-read guard, the stage guard, the limits or the schedule gate. — skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a place" (levels and ceilings, which place decides, the gate); agent-connections.md (summary paragraph); SKILL.md description ("roots and their FILES level", "a drive folder read-only", this pass).
- **Added: `POST /driveRoots/{driveRootId}/filesLevel`** (`AdminAgentConnectionDrivesTrait::setAgentConnectionDriveRootFilesLevel()`, body `filesLevel`: `READ`, `WRITE_WITH_APPROVAL`, `SEND_BY_RULE` or null = as the connection). Whoever manages the connection, under its own rights; an active root of that connection only. **A level above the connection's FILES level is refused with 400, not clamped**; an unknown value 400; before the DDL 409. The drives answer (`AdminAgentConnectionDriveRootsGetResponseDto`, every drive route) carries per root `filesLevel` and `effectiveFilesLevel`, and `connectionFilesLevel` and `placeFilesLevelsAvailable`. — skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a place" › "Changing it", "The drives answer"; skill `ddd-module-agents-specialist` › references/admin-views.md (the `AdminAgentConnectionDrivesTrait` row).
- **Unchanged: `filesLevel` of `POST /driveRoots/{id}/releases`** stays the FILES ceiling of a space's release for its released roots and never writes the place level; in such a space the lowest of the three counts. — skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a place" › "The release of a root to a space keeps its own ceiling".
- **Added (web):** "Files here" per active root in the drives drawer (`AgentConnectionDrivePlaceLevel`): as the connection, read only, write with consent, write without consent (levels above the connection are not offered) and the effective level; shown without the control to a viewer who does not manage the connection, hidden while `placeFilesLevelsAvailable` is false. The api hook `useSetAgentConnectionDriveRootFilesLevelMutation` (optional for an api object a host builds itself), the request `setDriveRootFilesLevel`, the types `AgentConnectionDrivePlaceFilesLevel` and `AgentConnectionDriveRootFilesLevelArg`, the helpers `agentConnectionDrivePlaceFilesLevelsUnder`, `agentConnectionDrivePlaceFilesLevelChoiceOf`, `canSetAgentConnectionDrivePlaceFilesLevel`, `isAgentConnectionDrivePlaceFilesLevel` and the constants `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVELS`, `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT`, `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_LABEL`; new text keys in `i18n-keys.json` ("Files here", "As the connection", "Read only", "Write with consent", "Write without consent", "%agentName% works here at: %level%", "The level of the place could not be changed", "“%name%”: %level%"). — skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a place" › "The screen"; skill `ddd-module-agents-specialist` › references/admin-exports.md (every new export of `./admin`).
- **Changed (internal):** the code-before-schema probe of the chat schema (0.33) is now the base `AgentConnectionAddedColumnsSchemaService` with the repository traits `AgentConnectionAddedColumnsRepoTrait` / `AgentConnectionAddedColumnsRepoSetTrait`; `AgentConnectionChatSchemaService` and its traits keep their names and behaviour. `AgentConnectionDriveRootSchemaService` probes the new column the same way. — skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a place" › "Before the DDL" (the base service, both traits, the cache key).
- **DDL** (additive, nullable, no index; the code runs before it: every place is as its connection, the change answers 409). With a table prefix or a `tableNames` entry use the host's table name. - MariaDB: `ALTER TABLE AgentConnectionDriveRoots ADD COLUMN filesLevel VARCHAR(20) DEFAULT NULL;` - PostgreSQL: `ALTER TABLE "AgentConnectionDriveRoots" ADD COLUMN "filesLevel" VARCHAR(20) NULL;` — the CHANGELOG (the DDL itself); skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a place" › "Before the DDL" (code before schema, 409).
- **Host adoption:** run the DDL; a host with `DATABASE_TABLE_PREFIX` or `tableNames` regenerates its models (`app:generate-doctrine-models-for-entities`, the shipped `DBAgentConnectionDriveRootModel` has the column); a host that builds its own connections api object adds `useSetAgentConnectionDriveRootFilesLevelMutation` to show the control (without it the drawer shows the level only); a host that translates the admin texts adds the new keys. A drive store that writes through a mount of a connected drive honours the level only through `runOutwardStep()` with `itemId` / `parentFolderId` set. — skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a place" › "Writes through a mount of another package"; the DDL and the model regeneration in the CHANGELOG.
- **Added (web): the chat on a phone.** Off by default; `AgentsEnvironment.phoneLayout` (`AgentsPhoneLayout`: `{}` or `{ maxWidthPx }`, default `AGENTS_PHONE_MAX_WIDTH_PX` = 767, a media query on the window) turns it on below the breakpoint. The chat root then carries `data-agents-phone-layout` (`data-agents-keyboard-up` and `--agents-keyboard-inset` while the on-screen keyboard is up), and the package lays out for a 390 px screen: a 16 px thread gutter, 20 px between turns and 12 px inside one, messages 15 / 22, the own message at most 84 % wide (radius 20, padding 10 / 14), the step summary as a 44 px line button, widgets over the whole column (padding 12), the composer as a 44 px pill beside the 40 px paperclip that opens into the box (radius 16, text 16 / 22 for one to five lines, a tools row of 40 px controls, 8 px above the keyboard; "Return" of a touch keyboard adds a line), the attachment rows (count line, 44 px rows, the name cut in the middle, remove and `onRetryAttachment`), a 40 px round "back to the newest" 12 px above the composer, and the top fade under a host's floating row. Wider windows and hosts without the setting are unchanged. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The chat on a phone" (setting, root attributes, what the package lays out); SKILL.md task table (chat-window parts row) and description ("the chat on a phone (phoneLayout, AgentSheet)", "runs on a phone", this pass); interaction-contracts.md; web/README.md.
- **Added (web): `AgentSheet` and `AgentSheetRow`**, the bottom sheet of the phone layout (radius 28, grabber, 46 / 56 px rows, the foot with the 48 px round X; slide 240 / 180 ms, a 120 ms fade under reduced motion; drag to close below 60 %, `shouldAgentSheetCloseAfterDrag`; focus trap, Escape for the top layer only, the focus back to the opener, ↑ ↓ through the rows; test ids `agent-sheet` with `data-sheet`, `agent-sheet-close`, `agent-sheet-grabber`), and one layer at a time (`claimAgentPhoneLayer`, `closeAgentPhoneLayers`, `countOpenAgentPhoneLayers`). On a phone the attach menu of `ComposerAttachButton` is such a sheet (`agent-attach-sheet-device`, `agent-attach-sheet-<item id>`), and `AgentWindowSidePanel` is a sheet of the whole height (new props `kind` `history` | `search`, `foot`, `isOpen`). — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The chat on a phone" (`AgentSheet`, `AgentSheetRow`, the layers, the attach sheet, `AgentWindowSidePanel` as a sheet); web/README.md.
- **Added (web): `AgentSidePaneSheet`**, the side pane's tabs as a sheet a host opens from its own control (its "…" sheet); a host tab of `AgentSidePaneTabs` takes `onClose`, `closeLabel`, `closeTestId` for an X of its own. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The chat on a phone" (`AgentSidePaneSheet` with the code example, a host tab's `onClose` / `closeLabel` / `closeTestId`).
- **Added (web): the canvas on a phone** is a whole-screen dialog with back (`agent-canvas-back`), the title cut in the middle with a caption, "…" (`agent-canvas-more`) and up to two 48 px actions (`agent-canvas-actions`), without the composer. A canvas body reports the caption and the actions with `useCanvasCaption` and `useCanvasActions` (`/renderer`: `CanvasAction`, `CanvasHeadContext`, `splitCanvasPhoneActions`, `CANVAS_PHONE_SHOWN_ACTION_COUNT`). — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The chat on a phone" (the canvas head, `useCanvasCaption`, `useCanvasActions`, `splitCanvasPhoneActions`); web/README.md (`/renderer`).
- **Added (web):** `useAgentsPhoneLayout`, `useAgentsKeyboardInset`, `agentsKeyboardInsetOf`, `isAgentsPhoneWidth`, `agentsPhoneMediaQueryOf`, `resolveAgentsPhoneMaxWidthPx`, `AGENTS_KEYBOARD_UP_THRESHOLD_PX`, `MiddleEllipsisText`, `middleEllipsisPartsOf`, `MIDDLE_ELLIPSIS_KEPT_END_LENGTH`; the optional roles `--agents-own-message-fill`, `--agents-own-message-shadow`, `--agents-sheet-surface`, `--agents-sheet-shadow`, `--agents-sheet-veil`; text keys for the sheets, the canvas head and the attachment rows (`i18n-keys.json`). — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The chat on a phone" (helpers, `MiddleEllipsisText`); skill `ddd-module-agents-specialist` SKILL.md (the `--agents-own-message-*` and `--agents-sheet-*` roles); web/README.md.
- **Added (web): a density for the bound form controls.** `Checkbox`, `TextInput`, `TextArea`, `RadioGroup`, `Select`, `Tabs` and `DateInput` take an optional `size` (`AgentsControlSize`: `default` | `compact`) and `className`; the default controls draw `compact` (fields 32 px, segments 28 px, text 13 px) with a `--compact` class and put `className` on their root. The admin settings tab passes `compact` itself. A host binding maps `compact` to its library's small size and passes `className` on; a binding that ignores both keeps working, so a host no longer styles its library's internals by role to make the tab dense. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "Admin settings" › "Look" (`size: "compact"`, `AgentsControlSize`, `className`); web/README.md (the component set: `size`, `className`, the `--compact` classes); SKILL.md description ("compact controls", this pass).
- **Fixed (web): `useResizableSplit` clamps a remembered width to the limits of the moment.** After the window got narrower than when the width was saved, `aria-valuenow` reported the stored value out of range and a drag started from it, so its first pixels moved nothing. `shownWidth`, the ARIA value and the start of a drag or a key move are now clamped on every read (`clampResizableSplitWidth`); the stored value stays unclamped until the reader changes the width, so it returns when the window grows again (`width` still reports it). — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "Resizable split" › "Clamped on every read" (`clampResizableSplitWidth`); web/README.md (Resizable split row).
- **Host adoption:** set `phoneLayout: {}` (or your breakpoint); build the "…" sheet of your top row with `AgentSheet` and open the details with `AgentSidePaneSheet` (your view tab with `onClose`); render history and search with `AgentWindowSidePanel` (`kind`, `foot` for "New chat"); report a canvas body's caption and actions; pass `onRetryAttachment`; map your glass and sheet colours to the roles above. Your own top row and setup step line stay yours. A host `Markdown` or `Text` with its own font size keeps it on a phone. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The chat on a phone" (host duties); web/README.md.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENTS_KEYBOARD_UP_THRESHOLD_PX` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AGENTS_PHONE_MAX_WIDTH_PX` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVELS` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_LABEL` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AGENT_SHEET_CLOSE_MS` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AGENT_SHEET_FADE_MS` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AGENT_SHEET_KEEP_OPEN_SHARE` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AGENT_SHEET_OPEN_MS` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AdminAgentConnectionDriveRootFilesLevelPostRequestDto` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionDriveRootFilesLevelPostRequestDto.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AdminAgentConnectionDriveRootsGetResponseDto::$connectionFilesLevel` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionDriveRootsGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentConnectionDriveRootsGetResponseDto::$placeFilesLevelsAvailable` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionDriveRootsGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentConnectionDrivesTrait::setAgentConnectionDriveRootFilesLevel()` | src/Presentation/Api/Admin/Connections/AdminAgentConnectionDrivesTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionAddedColumnsRepoSetTrait` | src/Domain/AI/Repo/DB/Connections/AgentConnectionAddedColumnsRepoSetTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionAddedColumnsRepoTrait` | src/Domain/AI/Repo/DB/Connections/AgentConnectionAddedColumnsRepoTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionAddedColumnsSchemaService` | src/Domain/AI/Services/Connections/AgentConnectionAddedColumnsSchemaService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDrivePlaceFilesLevel` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentConnectionDrivePlaceLevel` | src/Domain/AI/Entities/Connections/AgentConnectionDrivePlaceLevel.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDrivePlaceLevelsService` | src/Domain/AI/Services/Connections/AgentConnectionDrivePlaceLevelsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRoot::$effectiveFilesLevel` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRoot::$filesLevel` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionDriveRoot::PLACE_FILES_LEVELS` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRoot::ceilingOfPlaceFilesLevel()` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRoot::findEffectiveFilesLevelUnder()` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRoot::isPlaceFilesLevelAboveConnection()` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRootFilesLevelArg` | web/public-api.json | left out: Agent*Arg |
| `AgentConnectionDriveRootSchemaRepoTrait` | src/Domain/AI/Repo/DB/Connections/AgentConnectionDriveRootSchemaRepoTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRootSchemaService` | src/Domain/AI/Services/Connections/AgentConnectionDriveRootSchemaService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveScopeService::findItemAndAncestorIds()` | src/Domain/AI/Services/Connections/AgentConnectionDriveScopeService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionOperationsService::PLACE_READ_ONLY` | src/Domain/AI/Services/Connections/AgentConnectionOperationsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentSheet` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `AgentSheetProps` | web/public-api.json | left out: *Props |
| `AgentSheetRow` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentSheetRowProps` | web/public-api.json | left out: *Props |
| `AgentSidePaneSheet` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `AgentSidePaneSheetProps` | web/public-api.json | left out: *Props |
| `AgentsControlSize` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentsPhoneLayout` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `CANVAS_PHONE_SHOWN_ACTION_COUNT` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `CanvasAction` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `CanvasHeadContext` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `CanvasHeadReport` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `DBAgentConnectionDriveRootModel::$filesLevel` | src/Domain/AI/Repo/DB/Connections/DBAgentConnectionDriveRootModel.php | left out: DB* |
| `MIDDLE_ELLIPSIS_KEPT_END_LENGTH` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `MiddleEllipsisText` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `MiddleEllipsisTextProps` | web/public-api.json | left out: *Props |
| `agentConnectionDrivePlaceFilesLevelChoiceOf` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `agentConnectionDrivePlaceFilesLevelsUnder` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `agentsKeyboardInsetOf` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `agentsPhoneMediaQueryOf` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `canSetAgentConnectionDrivePlaceFilesLevel` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `claimAgentPhoneLayer` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `closeAgentPhoneLayers` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `countOpenAgentPhoneLayers` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `isAgentConnectionDrivePlaceFilesLevel` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `isAgentsPhoneWidth` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `middleEllipsisPartsOf` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `resolveAgentsPhoneMaxWidthPx` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `shouldAgentSheetCloseAfterDrag` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `splitCanvasPhoneActions` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `useAgentsKeyboardInset` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `useAgentsPhoneLayout` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `useCanvasActions` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `useCanvasCaption` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.35.1..HEAD`).

- Skills new or updated, their `description` triggers: no new skill.
  - `ddd-module-agents-widgets-specialist`: the description named neither the phone layout nor the compact controls.
    This pass adds "compact controls", "the chat on a phone (phoneLayout, AgentSheet)" and the trigger "runs on a
    phone"; to stay within the limit it drops `adminDriveOverrides` (the trigger "an admin overrides the model or
    decision rows" stays), "(showsResizeHandle)" and the kit's "(nodes, bindings, sources)": 1,024 characters. The task
    table row of the chat-window parts names the phone layout (with the change).
  - `ddd-module-agents-tools-specialist`: the description did not surface the place level. This pass adds "roots and
    their FILES level" and the trigger "a drive folder read-only"; it drops "(channels, read-along, files)" after Slack
    colleague mode (the Slack trigger stays) and says "too big" for "too large": 1,024 characters.
  - Both descriptions double-quoted, no `#`, no inner double quote; `DeveloperSkillFormatTest` green.
- References and READMEs updated (with the change): agent-files-and-connected-drives.md ("The level of a place"),
  agent-connections.md, admin-views.md, admin-exports.md (connections); chat-window-parts.md ("The chat on a phone",
  "Admin settings" › "Look", "Resizable split" › "Clamped on every read"), interaction-contracts.md, the roles table of
  `ddd-module-agents-specialist`, web/README.md (web).
- Stale knowledge removed: no symbol renamed or removed. agent-files-and-connected-drives.md said the four drive writes
  end in `runOutwardStep()` with "level, stage guard, limits" — updated with the change to name the place level. No
  text still says a root has no level of its own or that a FILES write under a rule never asks. chat-window-parts.md
  carried "one line 13 / 20", which the skill format test reads as a line number (it failed on HEAD): reworded in
  this pass ("a single row, text 13 / 20").
- The merge (the four connections commits were cherry-picked onto the three web commits): nothing lost. `CHANGELOG.md`
  `## Unreleased` holds the 46 lines of the connections side and the 48 of the web side, no line of 0.35.1 or earlier
  changed (the diff of the file deletes nothing). The skill files of the two sides do not overlap (web: widgets
  SKILL.md, chat-window-parts.md, interaction-contracts.md; connections: the tools and specialist references);
  chat-window-parts.md carries the three web sections. `web/public-api.json` and `web/src/i18n-keys.json` regenerate
  without a difference (`node scripts/i18n-keys.mjs --write`, `node scripts/check-package.mjs . --write-public-api`
  after the build): no regeneration commit was needed.
- Standards (`ddd-standards`): no token, signed link, HMAC, secret or env variable. The new level is stored data, not a
  setting. Names people read (the place's name in `PLACE_READ_ONLY` and in the 400 of a level above the connection)
  go through `UnsafeNameCharacters::escapeUnsafeNameCharacters()`. The schema probe is the existing code-before-schema
  pattern of 0.33, now a shared base (`AgentConnectionAddedColumnsSchemaService`), not a second variant. The web side
  keeps per-viewer state only (the sheets, the keyboard inset); no browser storage added.
- Trigger questions (a fresh session picks the right skill):
  - "Our chat looks broken on an iPhone; how do I get a mobile layout?" → `ddd-module-agents-widgets-specialist` ("the
    chat on a phone (phoneLayout, AgentSheet)", "runs on a phone") → chat-window-parts.md, "The chat on a phone":
    `phoneLayout: {}`.
  - "On a phone our ‘…’ menu and the details pane should be bottom sheets" → the same skill → "The chat on a phone":
    `AgentSheet`, `AgentSidePaneSheet`, `AgentWindowSidePanel` (`kind`, `foot`).
  - "The canvas on a phone needs a caption and two action buttons in its head" → the same skill (`canvasLayout`, "the
    chat on a phone") → "The chat on a phone": `useCanvasCaption`, `useCanvasActions`.
  - "The admin settings tab is too large with our MUI binding; how do I make it dense?" → the same skill ("compact
    controls", "admin settings tab") → chat-window-parts.md, "Admin settings" › "Look": map `size: "compact"` to the
    library's small size.
  - "After shrinking the window the split handle starts dragging from a width it does not show" → the same skill
    ("resizes a pane", `useResizableSplit`) → "Resizable split" › "Clamped on every read".
  - "The agent may read a shared folder but must never write in it" → `ddd-module-agents-tools-specialist` ("a drive
    folder read-only", "roots and their FILES level") → agent-files-and-connected-drives.md, "The level of a place":
    `READ`.
  - "Which level counts when a file moves from a read-only folder into a writable one, and with a space release?" →
    the same skill → "Which place decides a write" (the strictest of item and target) and "The release of a root to a
    space" (the lowest of the three).
  - "We deployed 0.36 without the DDL; why does setting the level answer 409, and what is the ALTER TABLE?" → the same
    skill ("roots and their FILES level") → "Before the DDL" (409, `placeFilesLevelsAvailable: false`, nothing else
    changes) and the DDL of the CHANGELOG (MariaDB and PostgreSQL). Also `ddd-module-agents-specialist` (the router's
    tables and ownership) points here through admin-views.md.

## Review of the diff (this pass)

- **The level of a place: the minimum holds.** `findEffectiveFilesLevelUnder()` is the lower of the connection's FILES
  level (permission lowered by the application's limit) and the place's ceiling (READ → READ, WRITE_WITH_APPROVAL →
  SEND_WITH_APPROVAL, all with approval; SEND_BY_RULE / null → none; unknown → READ). The gate adds the space: the
  "without consent" branch runs only while `$level` of `requireLevel()` — the level already lowered by the release
  the agent reaches the connection through — is `SEND_BY_RULE`; otherwise the old rule asks. A place above a lowered
  connection never lifts it (`requireLevel()` runs first).
- **Every write path: covered.** `runOutwardStep()` asks for the place of every FILES step that is no read and no
  person step: `createFile` / upload / copy batch (`parentFolderId`), `renameFile` and `trashDriveItem` (`itemId`),
  `moveItem` (`itemId` and the target as `parentFolderId`: the strictest of both chains wins, so a move out of or into
  a READ place is refused), native document edits and comments (`itemId`). A delete counts as a write: WRITE_WITH_APPROVAL
  asks for a trash too, READ refuses it. An approved request is checked again at execution (the level may have
  been lowered). The `SEND_BY_RULE` branch deliberately drops the rule cover and the always-ask of removals; it keeps
  the untrusted-read guard, the stage guard, the limits and the schedule gate. Tests: `AgentConnectionDrivePlaceLevelGateTest`,
  `AgentConnectionDrivePlaceLevelsTest`, `AdminAgentConnectionDrivesTraitTest`.
- **Before the column: no 500 found.** Reads of a single root (`buildFindQueryBuilder`, `mapPropertyToEntity`), of
  the set (`AgentConnectionAddedColumnsRepoSetTrait::find()`) and the writes (`mapToRepository` drops the column) are
  narrowed; the lazy load of a release's root goes through the same repository; no query joins the root model
  directly. The gate returns null before any provider read, the drives answer says `placeFilesLevelsAvailable: false`,
  the route answers 409. `AgentConnectionDrivePlaceLevelsDatabaseTest` (with and without the column) passes on
  MariaDB and on PostgreSQL in this pass (the backtick probe works on PostgreSQL through Core's backtick rewriter).
- **The phone layout: desktop unchanged.** Every new rule is scoped under `:where([data-agents-phone-layout])` or a
  phone-only class; the root gets the attributes and the inset only while `useAgentsPhoneLayout()` is true, which is
  false without `phoneLayout`. The components that branch (`ComposerAttachButton`, `AgentWindowSidePanel`,
  `CanvasPane`) keep their old markup outside the phone layout; the one shared change (a host tab's X in
  `AgentSidePaneTabs`) appears only with `onClose`. The compact density is global but opt-in (`size: "compact"`), only
  the admin settings tab passes it.
- **Fixed in this pass:** chat-window-parts.md "one line 13 / 20" made `DeveloperSkillFormatTest::testNoSkillTextCarriesALineNumber`
  fail (introduced by the phone commit); reworded.

## Runs

- `vendor/bin/phpunit` (package suite): 9,981 tests, green after this pass's doc fix (before it, 1 failure:
  `DeveloperSkillFormatTest::testNoSkillTextCarriesALineNumber`). The flaky voice delegation test passed in both full
  runs; alone it failed 3 of 6 runs. On v0.35.1 the full run is green as well (9,946 tests, the voice test passed).
- Integration suite (persistence touched): MariaDB 350 tests green, PostgreSQL 350 tests green.
- web `npm run typecheck`: 0 errors.
- web `npm test` (vitest): 328 files, 2,905 tests green (one earlier run timed out a dynamic import of `./widgets`
  after 5 s while the PHP suite ran beside it; green alone and in the rerun).
- web `npm run build` (clean, i18n-keys check, vite, tsc, package check): green; `public-api.json` and
  `i18n-keys.json` regenerate without a difference.
- `ddd-knowledge-check release --since v0.35.1 --dir .`: 64 new symbols, 56 named, 8 left out with a reason, 0 not
  named; consistency 0 findings; only complaint the version (`composer.json` names 0.35.1 until the release bump).

## Open points

- A root revoked and attached again keeps its stored `filesLevel` (the row is reused, like `restrictedToAgentSpaces`).
  Conservative, but not documented.
- The drawer shows an unknown stored `filesLevel` (only possible by hand in the database) as "As the connection", while
  the server reads it as `READ`; the effective level beside it shows the truth.
- The added-columns probe of 0.33 (now the shared base) runs a failing `SELECT` while the column is missing; on
  PostgreSQL a failing statement inside an open transaction aborts that transaction. No drive-root read inside a
  transaction was found; worth a savepoint or an `information_schema` probe in a later version.
- `AgentLiveVoiceSessionDelegationTest::testASecondDelegationIsQueuedAndStartedOnceTheFirstAnswerIsHandedOver` is
  flaky in isolation too (3 of 6 single runs failed: `requestChars` 45 instead of 19, the other queued request started
  first); unrelated to this release (no voice change).
