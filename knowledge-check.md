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

Done by a session that did not build the change, against `git diff v0.29.0..HEAD` (21 files), as an adversarial
review. Nothing blocks.

- CHANGELOG `## Unreleased` against the net diff: the five entries match the code; the new symbols are named in the
  tools skill and its references. No web change: `web/` and `web/public-api.json` are untouched.
- Pictures of a connected drive, security:
  - Reach: `external/<id>` resolves only against the mounts of the running call (`findMountsOfCall()`, ddd-clouddrive's
    `findMountOfReference()`), and the reader checks the space's reach for the acting account on every read
    (`requireReachOfSpace()`), proves the item inside the released roots (`refreshItem()`, `requireItemInsideRoots()`)
    and goes through the FILES gate of the connection (`runProviderRead()`). A guessed id of another account's or
    space's drive finds no mount and answers "not found"; nothing is read.
  - Order: the store's listing is read first (metadata only), a type that names no picture is refused before the
    reader is called; the reader's checks run before any provider download.
  - Bytes: the reader is called with `maxViewedImageSourceBytes` and refuses larger content (see Open points for when
    the cap bites on a connected drive).
  - Pixels: the size is read from the header (`RasterImageDecoder::probe()`, `pingImageBlob`) and checked against
    `maxViewedImageSourcePixels` before any decode, and checked again by Core's `renderImagePreviewOfContent()`; the
    decode is `RasterImageDecoder` (magic-byte allow-list, pinned coder), no raw Imagick in the change. A forged PNG
    header of 54 MP is refused in a test.
  - A file that claims to be a picture: the type is measured from the bytes; bytes outside the raster allow-list (SVG,
    PDF, PostScript, HTML) are no image for the facts or are refused by the render as `UnsupportedImageFormatException`
    turned into a 400; a corrupt raster becomes a 400 as well, so one bad file never fails the whole `viewImages` call.
  - HEIC is rendered as JPEG and the metadata is removed (Core's preview path, as for every picture of the store).
  - Flow rule: `decideFileFlow()` with `FileFlowTarget::forModel()`, audience PERSONAL by default (hook
    `findAudienceOfDriveFile()`), facts marked untrusted.
  - Caching: the rendered picture is never written to the picture tiers or the spool; its id (`external/<id>:<edge>:<fp>`)
    is re-resolved only inside a running tool call, with that call's rights, every check again and the fingerprint
    compared. Nothing crosses conversations or accounts in this package.
  - `UntrustedSinkScanTest` passes; the allow-list is unchanged.
- Unknown-argument refusal, blast radius:
  - Only PHP `#[MCPTool]` methods pass this gate (inline, background job, HTTP-MCP mount); the package has no outbound
    passthrough to an external MCP server, so no raw-passthrough tool exists to break.
  - Known names: builtin parameters by name, public properties of request DTOs and framework objects (inherited ones
    included), the application's name of the space argument; a parameter hidden by an overlay is still a known name.
    No tool DTO of the package renames a property for input (`OverwritePropertyName` / `Aliases` appear only in the
    schema entities).
  - A tool whose arguments are all optional and that gets only a wrapped object is now refused instead of running on
    its defaults: intended. A known argument beside unknown ones, no arguments, a tool without arguments and `_…`
    names still run. The 91 fixture files (eval, contract, command, executor) hold no wrapped-argument call; the
    full suite is green.
- Unrelated drive buttons: the withheld button is limited to the case where another connected drive's FILES level is
  not OFF in the same call; the drive is still named with its reason. The gap is documented (see Open points).
- Photo edit files: counting only, no read path changes; `viewImages` names an edit file as such.
- Public surface: no host, persona or application name, no local path in code, texts, tests or docs of the diff.

## Runs

- `vendor/bin/phpunit`: 9757 tests OK (364 skipped), 59146 assertions; `tests/Untrusted/UntrustedSinkScanTest.php` OK.
- `ddd-knowledge-check release --since v0.29.0`: coverage 10 new symbols, 10 named, 0 left out, 0 not named;
  consistency 6016 symbols and 243 links, 0 findings; only the version check fails until the release bumps
  `composer.json` to 0.30.0.

## Open points

- The byte cap on a connected drive bites after the provider download, not before it: ddd-clouddrive's
  `readForAgent()` materializes the rendition (download bounded by `EXTERNAL_MAXIMUM_FILE_BYTES`, 100 MB, then the
  intake scan, the rendition kept in the drive's own blob store) and only then compares its size with
  `maxViewedImageSourceBytes` (20 MB). The same holds for `readDocument` and is not new; the store's listing already
  carries `sizeBytes`, so a check of it in `readDriveFilePictureContent()` before the reader is called would spare
  the download of an oversized picture. Not a hole (bounded, under every check), a cost.
- The rendition the reader keeps is a durable copy inside ddd-clouddrive's store (as for `readDocument`); "never kept"
  in the changelog speaks of this package's picture tiers only.
- A restricted drive the owner actually means gets no button while another connected drive is searchable, and the
  model cannot get it by calling `findFiles` on its own (the other drive still counts). The note tells the model to
  name the drive when the asked files lie there; the owner then opens the connection settings by hand. Accepted as
  documented; a later way to ask for the button explicitly would close it.
- A positional or non-object argument list (`["a"]`) is now refused like a wrapped one; before it ran on the defaults.
