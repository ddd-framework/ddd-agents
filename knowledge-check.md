# Knowledge check 0.37.0

Version: 0.37.0
Since: v0.36.1

A minor release (0.x: breaking for a host `Icon` that maps every name exhaustively): the package's file viewer
(`FileViewer`) for every picture, with "Download" and "Show in Files" as the app's hooks; the own message's picture
block and file tiles under the design language; `messageId` for the widgets of the owner's message; `size` and
`modifiedAt` on `AttachedFile`; the drive file canvas an attached file opened restores after a reload. Web only, no
DDL; one PHP docblock.

## Changelog entries

- **Added (web): the file viewer, `FileViewer`** (`/widgets`): every picture of the package over the whole page on a dark veil — the head with name, "2 of 4", zoom, full screen, "Download", "Show in Files" and close; the stage with round arrows; the thumbnails. Zoom fit / 100 / 200 / 400 % by + and −, the wheel and a pinch at the pointer, a double tap between fit and 100 %, a mini map while zoomed; keys ← → (pan while zoomed), PageUp / PageDown, Home / End, + − 0 1, Esc; loading and failed states with "Try again"; a modal dialog with the focus kept inside and given back to the opener; reduced motion fades; in the phone layout swipes, a swipe down to close and the actions as two pills. Pictures (`FileViewerPicture`) by `reference` (the `FilePreviewSource`), `url` or `readUrl`. The pure parts are exported (`fileViewerKeyActionOf`, `FILE_VIEWER_KEY_ACTIONS`, `fileViewerFitScaleOf`, `nextFileViewerZoomStepOf`, …; web README › "The files of the own message and the file viewer"). — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The files of the own message and the file viewer" (parts, test ids, viewer behaviour, layer); web README › "The files of the own message and the file viewer" (zoom, keys, picture reading, every exported pure part); SKILL.md task table (chat-window parts row) and description ("file viewer", "the picture viewer").
- **Added (web): "Download" and "Show in Files" as the app's hooks:** `AgentsEnvironment.downloadFile` and `showFileInFiles` (`AgentsFileTarget`: `reference`, `name`, `agentSpaceKey`; `canDownloadFile`, `downloadFile`, `canShowFileInFiles`, `showFileInFiles`). Without them the viewer shows neither; a picture without a reference never. — web README › "The files of the own message and the file viewer" (the `setAgentsEnvironment` example, `AgentsFileTarget`, `canDownloadFile()`, `downloadFile()`, `canShowFileInFiles()`, `showFileInFiles()`, `onDownload` / `onShowInFiles`); skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The files of the own message and the file viewer" (the host example; false keeps the viewer open).
- **Changed (web): one viewer.** `ImageGallery`'s enlarge opens the file viewer (its test id stays `<testId>-lightbox`; the old lightbox and its styles are gone); a picture of a `DriveFiles` block whose store has no canvas opens it (`drive-files-widget-open-viewer`, read through the store's `readFileContent`) instead of a new tab; `openImageGallery` without the app's own `openImageGallery` opens it over the page (`openFileViewerOverPage`) instead of the start image in a new tab. An app's own lightbox still wins. — web README › "The files of the own message and the file viewer" (the four entry points, `openFileViewerOverPage`, `closeFileViewerOverPage`, `fileViewerPicturesOfGalleryImages`, the app's lightbox wins); skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The files of the own message and the file viewer", "Routed to it"; web README › "Links, entities and default components" (`onNavigate` gets a gallery image only when neither lightbox nor viewer can open it; rewritten in this pass), the `AgentsEnvironment.openImageGallery` docblock.
- **Added (web): the files of the own message under the design language.** `AttachedFilesStrip` keeps its API; while `data-agents-design-language` is set on `body` or the root element (`useAgentsDesignLanguage`, `isAgentsDesignLanguageOn`, `AGENTS_DESIGN_LANGUAGE_ATTRIBUTE`: the markup switch of the same opt-in the stylesheet reads) it draws the picture block (`AttachedFilesGallery`: one picture 4:3 or a portrait 3:4, two, three, four, "+N" from five) with file tiles (`AttachedFileTile`, type mark and facts) in the message, and 64 px tiles (`AttachedFilesComposerTiles`: remove, progress line, a refused upload's red line and retry) in the composer. New optional props `onRetryUpload`, `onOpenPicture`, `onOpenFile`, `canOpenFile`, `messageId`. A picture opens the file viewer; a file the canvas of its store's opener (`registerDriveFileCanvasOpener`) anchored on the owner's message. Without the attribute the chips are unchanged. The layout is exported (`attachedFilesGalleryLayoutOf`, `attachedFileTypeMarkOf`, `splitAttachedFilesIntoPicturesAndFiles`, …). — web README › "The files of the own message and the file viewer", "The design language switches the markup" (`useAgentsDesignLanguage()`, `isAgentsDesignLanguageOn()`, `AGENTS_DESIGN_LANGUAGE_ATTRIBUTE`, the picture block shapes, file tiles, composer tiles, test ids, the opening defaults); skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The files of the own message and the file viewer" (the `AttachedFilesStrip` row: old API unchanged, new optional props; "Markup switch").
- **Added (web): the message id for the widgets of the owner's message.** `ConversationMessageUser` takes `messageId` (the message list passes it) and hands it to every widget of the message, as an assistant reply's widgets get theirs. — web README › "The files of the own message and the file viewer" (`messageId` reaches every widget of the owner's message); skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The files of the own message and the file viewer", "Message id".
- **Fixed (web): a drive file canvas an attached file opened restores after a reload.** A canvas kind opened by `DriveFiles` counts `AttachedFiles` as an opener too (`DRIVE_FILE_CANVAS_OPENER_WIDGET_NAMES`, `withDriveFileCanvasOpenerWidgetNames`); a `turn` canvas anchored on an owner's message lasts until the next owner message. — web README › "The files of the own message and the file viewer" (`DRIVE_FILE_CANVAS_OPENER_WIDGET_NAMES`, `withDriveFileCanvasOpenerWidgetNames`, the turn canvas anchored on an owner's message); skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The files of the own message and the file viewer", "Opening".
- **Added (web): `size` and `modifiedAt` on `AttachedFile`** (optional: a whole number of bytes; an offsetless UTC `Y-m-d H:i:s` or ISO date-time), read from the block when valid and shown in the file tile's facts. The composer writes them when it knows them; the server passes the block's fields on as they are (no server change). — web README › "The files of the own message and the file viewer" (the facts kind · size · day of `AttachedFileTile`); skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The files of the own message and the file viewer" (host duties: the composer writes them, the server passes them on); the `AttachedFilesConversationWidget::$files` docblock.
- **Added (web): the icon names `chevronLeft`, `zoomIn`, `zoomOut`** (the default draws each). **Breaking for a host `Icon` that maps every `AgentsIconName` exhaustively:** it maps the three; `chevronLeft` must point left. — skill `ddd-module-agents-widgets-specialist` › references/interaction-contracts.md, the icon paragraph (0.37.0: the three names, `chevronLeft` points left; fixed from "0.36.0" in this pass); web README › "Links, entities and default components" (the `Icon` replacement, same fix); skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The files of the own message and the file viewer", "Host duties".
- **Added (web): the optional roles `--agents-viewer-veil`** (default 90 % of `--agents-neutral-900`), **`--agents-accent-on-dark`** (default `--agents-fg-on-dark`) and **`--agents-file-viewer-layer`** (default 1100). — skill `ddd-module-agents-widgets-specialist` › references/interaction-contracts.md, design roles table (the three rows); web README › "Stylesheet and theme", design-language roles table; `_design-language-roles.spec.ts` lists the three roles.
- **Added (web):** text keys of the viewer and the tiles in `i18n-keys.json` ("Show in Files", "Fit", "Zoom in", "Loading picture …", "%count% picture", …). — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The files of the own message and the file viewer", "Host duties" (translate the new keys, their `usedIn`); web README › "Texts and translations" (the `i18n-keys.json` contract, unchanged).
- **Host adoption (files and viewer):** drop a host copy of the picture block, the file tiles, the composer tiles and the picture viewer and render `AttachedFilesStrip` (or the package's `AttachedFiles` widget); set `downloadFile` and `showFileInFiles`; set `data-agents-design-language` where the design language is on (one attribute for styles and markup); map `chevronLeft`, `zoomIn`, `zoomOut` in your `Icon`; map your veil, on-dark accent and viewer layer to the three roles; translate the new keys of `i18n-keys.json`; a host whose own widget opened a drive file canvas from the own message with a page anchor can rely on the message anchor and the restore now. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The files of the own message and the file viewer" (the host example and "Host duties": hooks, attribute, icons, roles, keys, the message anchor of a drive file canvas); web README › "The files of the own message and the file viewer".

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENTS_DESIGN_LANGUAGE_ATTRIBUTE` | web/public-api.json | web/README.md |
| `ATTACHED_FILES_GALLERY_SHAPES` | web/public-api.json | web/README.md |
| `ATTACHED_FILES_GALLERY_TILES_MAX` | web/public-api.json | web/README.md |
| `ATTACHED_FILE_TYPE_MARK_TONES` | web/public-api.json | web/README.md |
| `AgentsFileTarget` | web/public-api.json | web/README.md |
| `AttachedFileTile` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AttachedFileTileProps` | web/public-api.json | left out: *Props |
| `AttachedFileTypeMark` | web/public-api.json | web/README.md |
| `AttachedFileTypeMarkTone` | web/public-api.json | web/README.md |
| `AttachedFilesComposerTiles` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AttachedFilesComposerTilesProps` | web/public-api.json | left out: *Props |
| `AttachedFilesGallery` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AttachedFilesGalleryLayout` | web/public-api.json | web/README.md |
| `AttachedFilesGalleryProps` | web/public-api.json | left out: *Props |
| `AttachedFilesGalleryShape` | web/public-api.json | web/README.md |
| `AttachedFilesSplit` | web/public-api.json | web/README.md |
| `AttachedFilesStripProps` | web/public-api.json | web/README.md |
| `DRIVE_FILE_CANVAS_OPENER_WIDGET_NAMES` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `FILE_VIEWER_KEY_ACTIONS` | web/public-api.json | web/README.md |
| `FILE_VIEWER_KEY_PAN_STEP_PX` | web/public-api.json | web/README.md |
| `FILE_VIEWER_MAX_SCALE` | web/public-api.json | web/README.md |
| `FILE_VIEWER_ZOOM_STEPS` | web/public-api.json | web/README.md |
| `FileViewer` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `FileViewerFrame` | web/public-api.json | web/README.md |
| `FileViewerKeyAction` | web/public-api.json | web/README.md |
| `FileViewerPicture` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `FileViewerPoint` | web/public-api.json | web/README.md |
| `FileViewerProps` | web/public-api.json | left out: *Props |
| `FileViewerSize` | web/public-api.json | web/README.md |
| `attachedFileTypeMarkOf` | web/public-api.json | web/README.md |
| `attachedFilesGalleryLayoutOf` | web/public-api.json | web/README.md |
| `attachedFilesGalleryTileVariantOf` | web/public-api.json | web/README.md |
| `canDownloadFile` | web/public-api.json | web/README.md |
| `canShowFileInFiles` | web/public-api.json | web/README.md |
| `clampFileViewerOffset` | web/public-api.json | web/README.md |
| `clampFileViewerScale` | web/public-api.json | web/README.md |
| `closeFileViewerOverPage` | web/public-api.json | web/README.md |
| `downloadFile` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `fileViewerFitScaleOf` | web/public-api.json | web/README.md |
| `fileViewerKeyActionOf` | web/public-api.json | web/README.md |
| `fileViewerOffsetAfterZoomAt` | web/public-api.json | web/README.md |
| `fileViewerPictureKeyOf` | web/public-api.json | web/README.md |
| `fileViewerPicturesOfGalleryImages` | web/public-api.json | web/README.md |
| `fileViewerScaleAfterWheel` | web/public-api.json | web/README.md |
| `fileViewerVisibleFrameOf` | web/public-api.json | web/README.md |
| `fileViewerZoomPercentOf` | web/public-api.json | web/README.md |
| `isAgentsDesignLanguageOn` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `isFileViewerPictureUrl` | web/public-api.json | web/README.md |
| `isFileViewerZoomedIn` | web/public-api.json | web/README.md |
| `nextFileViewerZoomStepOf` | web/public-api.json | web/README.md |
| `openFileViewerOverPage` | web/public-api.json | web/README.md |
| `previousFileViewerZoomStepOf` | web/public-api.json | web/README.md |
| `showFileInFiles` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `splitAttachedFilesIntoPicturesAndFiles` | web/public-api.json | web/README.md |
| `useAgentsDesignLanguage` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `useFileViewerPictureUrl` | web/public-api.json | web/README.md |
| `withDriveFileCanvasOpenerWidgetNames` | web/public-api.json | web/README.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.36.1..HEAD`).

- Skills new or updated, their `description` triggers: no new skill.
  - `ddd-module-agents-widgets-specialist`: the change added the viewer to the chat-window parts row of the task table
    but not to the description, which stood at 1,024 characters. This pass names "file viewer" among the chat-window
    parts and "binds a chat-window part or the picture viewer" in "Use when"; to stay within the limit it drops
    "compact controls" (in the body), shortens "WIDGET_TYPE names" and "the chat on a phone" and says "reading the
    owner's click": 1,017 characters, double-quoted, no `#`.
- References and READMEs updated: chat-window-parts.md (new section, contents line), interaction-contracts.md (roles,
  icons), web README (new section "The files of the own message and the file viewer", the `Icon` note, the roles
  table, `registerFilePreviewSource`'s `PREVIEW` comment), with the change. This pass: the icon notes in
  interaction-contracts.md and the web README named the names "0.36.0" (released without them): now 0.37.0; the
  `onNavigate` paragraph of the web README and its `AgentsEnvironment` docblock still said that a gallery image without
  a lightbox opens in a new tab: now only when neither the app's lightbox nor the file viewer can open it; the viewer's
  "keys never reach the page" now says keys and clicks (the fix below).
- Stale knowledge removed: the old `ImageGalleryLightbox` and its styles are gone from code; no skill, reference or
  README names it (the kept test id `<testId>-lightbox` is documented as kept). No text says any more that
  `openImageGallery` opens the start image in a new tab by default (the docblock, the README and `onNavigate` now name
  the viewer; the new tab stays as the fallback without a document). The kit's media docblocks ("the app's image
  lightbox") still hold: they call `openImageGallery`, which an app may still route to its own lightbox.
  `AttachedFileUpload` moved to `attached-files.ts` and is re-exported from `AttachedFilesStrip`: no import path
  changed. No other symbol renamed or removed.
- `CHANGELOG.md`: every entry under `## Unreleased`; the `openImageGallery` change is named ("Changed (web): one
  viewer … instead of the start image in a new tab"), the icon addition as **Breaking for a host `Icon` that maps
  every `AgentsIconName` exhaustively** with what to change: a 0.x minor, so 0.37.0.
- Standards (`ddd-standards`, untrusted input): the viewer puts an address into an `<img>` only through
  `isFileViewerPictureUrl` (`^(https?:|blob:|data:image/(png|jpe?g|gif|webp|avif);)`, case-insensitive, after trim):
  applied to `url`, `thumbnailUrl` and what `readUrl` resolves; `javascript:`, `vbscript:`, `file:`, protocol-relative,
  `data:image/svg+xml` and `data:text/html` are refused (the stage shows "The picture cannot be loaded right now.").
  Checked in code and now pinned by `_file-viewer-picture.spec.ts` (this pass). A picture read by reference goes
  through the host's `FilePreviewSource` as before. `openImageGallery`'s images (composed views, model-shaped data)
  now reach the same check instead of `window.open`. "Download" and "Show in Files" hand a reference, never a URL, to
  the app's hooks (no own token, signed link or secret). File names are rendered as text (`translate={false}`), not
  HTML. `size` / `modifiedAt` are validated on read (safe integer ≥ 0, a parsable date-time).
- Trigger questions (a fresh session picks the right skill):
  - "Where do I wire Download and Show in Files for the picture viewer?" → `ddd-module-agents-widgets-specialist`
    ("file viewer", "binds a chat-window part or the picture viewer") → chat-window-parts.md, "The files of the own
    message and the file viewer": `AgentsEnvironment.downloadFile`, `showFileInFiles`.
  - "Our own message shows chips but the design shows a picture block — how do we switch?" → the same skill (takes the
    host's look, chat-window parts) → the same section, "Markup switch": `data-agents-design-language` on `body`;
    `AttachedFilesStrip` under `useAgentsDesignLanguage`.
  - "After the update our Icon replacement no longer compiles (chevronLeft missing)" → the same skill (takes the host's
    look) → interaction-contracts.md, the icon paragraph: map `chevronLeft`, `zoomIn`, `zoomOut`.
  - "The picture viewer opens under our app's modal" → the same skill → interaction-contracts.md, design roles:
    `--agents-file-viewer-layer` (default 1100, above the sheets' 1000 and the canvas' 900).
  - "openImageGallery used to open a new tab, now an overlay appears" → the same skill ("the picture viewer") → web
    README › "The files of the own message and the file viewer": set `AgentsEnvironment.openImageGallery` for an own
    lightbox.

## Review of the diff (this pass)

- **Icons: breaking, named, minor.** `AGENTS_ICON_NAMES` gains `chevronLeft`, `zoomIn`, `zoomOut`; a host
  `Record<AgentsIconName, …>` stops compiling. The changelog marks it **Breaking** with the adoption step; for a 0.x
  package that makes 0.37.0 a minor, as planned. The docs named the wrong version (0.36.0): fixed in this pass.
- **Focus trap and Escape: hold.** The root takes the focus on open and gives it back to the opener (when still
  connected). Tab and Shift+Tab cycle over the laid-out controls (hidden phone pills skipped). `onKeyDown` stops every
  key first: React's propagation (the viewer is a portal inside a sheet, a canvas or a message, whose own Escape and
  Tab handlers are React handlers) and the native bubbling from `body` to `document` (the `document` listeners of
  `useDismissableLayer`, `AgentChatContextDialog`, `Popover`); tested for `document`. A capture listener of a host on
  `window` still sees the key (out of the package's reach).
- **Clicks through the portal: fixed in this pass.** React carries a portal's events up the component tree: a tap on
  the picture or the veil reached the message row's `onClick` behind it and toggled its tapped time (touch devices with
  message times), and any opener with an `onClick` heard every click in the viewer. The root now stops click
  propagation (`fix(web): a click in the file viewer no longer reaches the component that opened it`, test "keeps its
  clicks from the component that opened it", red without the fix). Pointer-down still bubbles, so an open menu of the
  page closes as before.
- **Layer: holds.** The viewer is portalled to `body` at `z-index: var(--agents-file-viewer-layer, 1100)`, above the
  canvas (900) and the sheets (1000); the canvas and sheets stay open beneath it.
- **URL validation: holds** (see Standards); added the missing unit test.
- **Old `AttachedFilesStrip` props: hold.** `files`, `uploads`, `onRemove`, `onDismissUpload`, `inComposer`, `testId`
  keep their meaning; without the attribute the chip markup is unchanged; `AttachedFileUpload` is re-exported. The
  default opening reads `useConversationWidgetContext()`, whose default context works outside a chat (the composer
  slot).
- **`openImageGallery`: named.** The changelog says it now opens the viewer over the page instead of a new tab; an
  app's own `openImageGallery` still wins; without a document or when the viewer module fails to load, the old new tab.
- **Hard-coded colours: none outside role fallbacks.** The stylesheets read `--agents-*` roles; the only literal is
  `#000` as the fallback of `--agents-neutral-900` inside `color-mix`, the pattern the sheets use. The old lightbox's
  `#fff` texts are gone; the viewer draws its text with `--agents-fg-on-dark`. The roles spec covers the three new
  roles (unset, nothing changes).

## Runs

- `npm run typecheck`: green. `npm test` (web): 339 files, 2,988 tests green (with the two new tests).
- `npm run build`: green; `public-api.json` and `i18n-keys.json` unchanged by the build.
- `vendor/bin/phpunit`: 9,987 tests green (380 database tests skipped without a driver; the skill tests with the new
  description included); the flaky voice delegation test passed.
- `ddd-knowledge-check release --since v0.36.1 --dir .`: 57 new symbols, 53 named, 4 left out (`*Props`), 0 not named;
  consistency 6,630 symbols and 247 links, 0 findings; only complaint the version (`composer.json` names 0.36.1 until
  the release bump).

## Open points

- The viewer's stop of key and click propagation also stops them at `document` for a host's own bubbling listeners
  while it is open; intended for a modal, worth a line if a host reports it.
- `http:` picture addresses are accepted (mixed content is the browser's call); a stricter host passes `readUrl`.
