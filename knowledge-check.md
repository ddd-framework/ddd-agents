# Knowledge check 0.30.0

Version: 0.30.0
Since: v0.29.0

A minor release (new public members): the gaps a host test of "slides with team-event photos from my Google Drive"
found in the file tools. `viewImages` shows pictures of a connected drive, the route of such pictures into a deck or
the sandbox (`copyFiles` into the own drive) is named, a call whose arguments name none of the tool's is refused at
dispatch, an unrelated restricted connected drive gets no owner button, and edit files of photo apps are named as such.

## Changelog entries

- **`viewImages` shows pictures of a connected drive** — tools skill (SKILL.md, file area paragraph),
  references/agent-files-and-connected-drives.md ("Pictures of a connected drive"), references/file-sources-in-the-drive-tools.md
  (the other way beside the tiers, the worked flow), references/traps.md (file tools).
- **The route into slides or the sandbox** — agent skills Agent.Files and Agent.Connections.Files;
  references/agent-files-and-connected-drives.md; the sandbox side is ddd-agent-sandbox (its own Unreleased entry).
- **The unknown-argument refusal** — references/schema-and-dtos.md ("How the arguments reach a request DTO"); the
  tools SKILL.md names it.
- **No button for an unrelated connected drive** — references/agent-files-and-connected-drives.md (findFiles,
  connected drives the gate refuses); agent skill Agent.Files (a skipped drive).
- **Edit files of photo apps** — references/agent-files-and-connected-drives.md ("Pictures and edit files"); agent
  skill Agent.Files.

## New symbols

- `AgentFilePicturesService::readDriveFilePictureContent()`, `AgentFilePicturesService::renderDriveFilePictureForModel()`,
  `AgentFilePicturesService::buildNoPictureText()` (protected: `resolveDriveFilePicture()`,
  `buildMeasuredFactsOfDriveFile()`, `findAudienceOfDriveFile()`).
- `AgentPictureFileKinds` (`SIDECAR_FILE_EXTENSIONS`, `PICTURE_FILE_EXTENSIONS`, `isSidecarFileName()`,
  `isPictureFile()`, `buildPictureCountLine()`).
- `AgentFilesMCPPackage::buildConnectedPicturesHint()`, `AgentFilesMCPPackage::buildCopyIntoOwnDriveExample()`.
- `MCPToolExecutorService::findArgumentNamesOfToolMethod()`, `MCPToolExecutorService::CLIENT_META_ARGUMENT_PREFIX`
  (protected: `refuseCallWithOnlyUnknownArguments()`).
- `AgentConnectionOperation::$withholdsOwnerButtons`, `AgentDriveSkippedConnectionDrive::$isLeftOutBesideSearchedDrives`.

## Knowledge pass (a fresh session, not the one that built the change)

Pending.
