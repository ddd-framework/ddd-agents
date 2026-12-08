# Knowledge check 0.38.2

Version: 0.38.2
Since: v0.38.1

A patch release of additive web work: the files of the owner's message find their store's canvas opener by the
reference, the composer's files carry the host's upload state, the design language switches per surface, and the file
viewer's default veil rests on a new darkest neutral. Nothing breaking (checked below).

## Changelog entries

- **Fixed (web): the files of the owner's message open in the canvas of a store named otherwise than their references' source.** The default opening of `AttachedFilesStrip` looked the opener up by the reference's source only (`drive` of `drive/812`), while a store registers under its store name (e.g. `clouddrive`), so the file opened nothing. The lookup now has one key, the reference (`driveFileStoreOfReference`): the opener under the source, else the store the host mapped the source to (`registerDriveFileReferenceSource(source, store)`, new), else the store that declared the source with its opener (`registerDriveFileCanvasOpener(store, opener, { referenceSources })`, new optional third argument, `DriveFileCanvasOpenerOptions`). New from `/widgets`: `readDriveFileCanvasOpenerOfReference`, `referenceSourceOf`, `unregisterDriveFileReferenceSource`; `driveFileCanvasTargetOf` takes `null` as store to resolve by the reference. A `DriveFiles` row keeps its block's store; `onOpenFile` / `canOpenFile` keep winning. **Hosts:** until the store package declares its sources, call `registerDriveFileReferenceSource("drive", "<store>")` (and `"external"` for connected drives) next to the store's registration. → `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (rows "Opening" and "The store of a file"); web/README.md › "Drive file cards" and the attached-files paragraph; DriveFilesConversationWidget.md (row vs. message file, this pass)
- **Added (web): the host's upload state on the composer's files.** `AttachedFileUpload` takes `progress` (0–1) or `sentBytes` / `totalBytes` (the tile's line fills to the share and the state names it, "Uploading… 42%"; `attachedFileUploadProgressOf`), `canRetry` (false drops the retry of one refused upload) and `testId` (its tile). `AttachedFilesStrip` / `AttachedFilesComposerTiles` take `onCancelUpload` (a remove button on a running upload), `testIdOfFile` and `statusLine` (`AttachedFilesStatusLine` with an optional `AttachedFilesStatusLineAction`: one line of the host's below the composer's files, e.g. a check it runs with a button; `AttachedFilesStatusLineView`). New text key "Uploading… %progress%". **Hosts:** nothing changes without the new fields; translate the new key. → `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (row "Composer tiles, host state"); web/README.md (the host's state of an upload, with an example)
- **Added (web): the design language per surface.** The markup switch read the opt-in only on `body` and the root element, so a surface that set `data-agents-design-language` on its own element got the new styles with the old markup. `AgentsDesignLanguageScope` (`isOn`, a box-less wrapper that carries the attribute and tells the switch through context) switches one surface; `useScopedAgentsDesignLanguage()` (`{ isOn, ref }`) reads the nearest ancestor with the attribute — once when the element mounts and again only when the attribute changes (one shared observer), never per render — and `isAgentsDesignLanguageOn(element)` answers for one element. `AttachedFilesStrip` reads its own place; `AttachedFilesGallery` and `AttachedFilesComposerTiles` take `rootRef`. `useAgentsDesignLanguage()` and `isAgentsDesignLanguageOn()` answer as before (plus an enclosing scope). **Hosts:** nothing to change; a host that switched a surface by the attribute now gets the markup there too. → `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (row "Markup switch" and the setup example); web/README.md › "The design language switches the markup"
- **Changed (web): the file viewer's default veil is the design's dark veil.** The fallback of `--agents-viewer-veil` was 90 % of `--agents-neutral-900`, which a host that maps the neutral scale to its own (or flips it in dark mode) lightened until the page showed through. It is now 90 % of the new token `--agents-neutral-950` (`#081018` in light and dark, with its triplet `--agents-neutral-950-rgb`): rgba(8, 16, 24, 0.9). **Hosts:** a host that sets `--agents-viewer-veil` keeps its veil; one that wants another base sets `--agents-neutral-950`. → `ddd-module-agents-widgets-specialist` › references/interaction-contracts.md (design-language roles table, `--agents-viewer-veil`); web/README.md (roles table)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentsDesignLanguageScope` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentsDesignLanguageScopeProps` | web/public-api.json | web/README.md |
| `AgentsScopedDesignLanguage` | web/public-api.json | web/README.md |
| `AttachedFilesStatusLine` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AttachedFilesStatusLineAction` | web/public-api.json | web/README.md |
| `AttachedFilesStatusLineView` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AttachedFilesStatusLineViewProps` | web/public-api.json | left out: *Props |
| `DriveFileCanvasOpenerOptions` | web/public-api.json | web/README.md |
| `attachedFileUploadProgressOf` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `driveFileStoreOfReference` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `readDriveFileCanvasOpenerOfReference` | web/public-api.json | web/README.md |
| `referenceSourceOf` | web/public-api.json | web/README.md |
| `registerDriveFileReferenceSource` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `unregisterDriveFileReferenceSource` | web/public-api.json | web/README.md |
| `useScopedAgentsDesignLanguage` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.38.1..HEAD`).
`CHANGELOG.md`: `git diff v0.38.1 -- CHANGELOG.md` shows only the four entries added under `## Unreleased`; the
`## 0.38.1` section is as tagged. Nothing breaking, so a patch: 0.38.2.

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-widgets-specialist`: the
  description now also names the look "per page or surface", "shows upload progress" and "a sent file opens nothing"
  (room made by dropping the parenthesised group words before `appendWidget`, `ShownConversationWidgets` and
  `phoneLayout`, whose symbols stay); 1,024 characters, no hash character. The body's chat-window row names
  `AgentsDesignLanguageScope` / `useScopedAgentsDesignLanguage`, `driveFileStoreOfReference` /
  `registerDriveFileReferenceSource` and the upload-state props.
- References and READMEs updated: with the change chat-window-parts.md, interaction-contracts.md and web/README.md (see
  the mapping above). This pass: web/src/widgets/DriveFilesConversationWidget/DriveFilesConversationWidget.md said only
  how a row finds its opener; it now says a row uses the block's `store` only and a file of the owner's message is
  resolved by its reference.
- Stale knowledge removed: searched skills, references, READMEs and docblocks for "the store is the reference's
  source", `storeOfReference`, "store = the reference", "markup follows the page-wide attribute", "styles below it
  only", "on `body` or the root element" (as the only carriers) and `--agents-neutral-900` as the veil's base. The old
  statements in chat-window-parts.md ("store = the reference's source"), web/README.md (the store is the reference's
  source; markup only page-wide) and the old `design-language.ts` docblock ("An opt-in set on an inner element switches
  the styles below it only; the markup follows the page-wide attribute") are gone with the change; no other hit. The
  remaining `--agents-neutral-900` uses (sheet veil, shadows) are other roles and stay. No symbol renamed or removed
  (`design-language.ts` became `.tsx`, same exports plus the new ones). The sister store package (ddd-clouddrive)
  documents its declared `referenceSources` on its own side.
- Standards (`ddd-standards`): no token, signed link, secret, setting or env variable; no foreign input interpreted —
  the host's status-line text, action label and test ids are rendered as React text and attributes, never as HTML.
  The new text key "Uploading… %progress%" goes through `translateText` and is in `i18n-keys.json` (the build's
  `i18n-keys.mjs --check` is green). Nothing to send back.
- Trigger questions (a fresh session picks the right skill):
  - "A file the owner attached to the message (`drive/812`) opens nothing in the canvas, though our cloud drive
    registered its opener under `clouddrive` — why?" → `ddd-module-agents-widgets-specialist` ("a sent file opens
    nothing") → chat-window-parts.md, "The store of a file": declare `referenceSources: ["drive", "external"]` with
    the opener or call `registerDriveFileReferenceSource("drive", "clouddrive")`. (A host session with the drive client
    package may open `ddd-module-clouddrive-specialist` first.)
  - "How do I show upload percentage and a cancel button on the composer's file tiles?" → same skill ("shows upload
    progress") → "Composer tiles, host state": `progress` or `sentBytes` / `totalBytes`, `onCancelUpload`.
  - "Our new look is on for the chat panel only (`data-agents-design-language` on its section), but the composer still
    shows the old chips — how?" → same skill ("takes the host's look … per page or surface") → "Markup switch":
    `AgentsDesignLanguageScope` or `useScopedAgentsDesignLanguage`; `AttachedFilesStrip` reads its own place as of
    0.38.2.
  - "The file viewer's backdrop is see-through in our dark mode." → same skill ("takes the host's look (--agents-*
    roles)") → interaction-contracts.md: `--agents-viewer-veil`, default 90 % of `--agents-neutral-950`.

## Review of the diff (this pass)

- **Nothing breaking; old props and calls behave the same.** `registerDriveFileCanvasOpener(store, opener)` with two
  arguments: the third defaults to `{}`, the store's opener is set as before (and a former declaration is cleared).
  `driveFileCanvasTargetOf(store, …)` with a string store reads that store's opener only, as before; only `null`
  resolves by the reference (a spec pins that a block's store gets no fallback). `AttachedFilesStrip` formerly looked
  up the opener under the reference's source; `driveFileStoreOfReference` tries that store first, so every former hit
  still hits, and a reference without a slash still finds none. `AttachedFileUpload` without the new fields: no
  progress (the running line as before), retry offered when `onRetryUpload` is passed (`canRetry` defaults to true), no
  remove on a running upload unless `onCancelUpload` is passed (as before), the dismiss on a refused one unchanged, test
  ids default as before; the state text is still "Uploading…" through `translateText`. `isAgentsDesignLanguageOn()`
  without an argument and `useAgentsDesignLanguage()` read `body` and the root element as before (plus an enclosing
  scope, which only exists where a host adds one). The new `neutral-950` token is additive; a host that set
  `--agents-viewer-veil` keeps its veil — the only visible change is the default veil's base for hosts that did not.
- **The shared observer:** one `MutationObserver` for all readers (`useAgentsDesignLanguage` via
  `useSyncExternalStore` with a module-level subscribe, and each `useScopedAgentsDesignLanguage` element), observing
  the document with an `attributeFilter`, created on the first subscription and disconnected when the last listener
  leaves; a new reader after that creates a fresh one. No test pinned it: added
  `the observer of the attribute` in `_design-language.spec.tsx` (four readers → one observer, unmount → one
  disconnect, a later reader → a new one). Not a defect, so a `test:` commit.
- **`progress` clamping:** `attachedFileUploadProgressOf` clamps `progress` to 0–1, ignores a non-finite one (NaN,
  Infinity) and falls back to `sentBytes / totalBytes` (finite, total above 0, clamped), else null; a refused upload is
  always null. The tile's fill width is therefore 0–100 %. Covered by the spec.
- **Cancel and retry:** a running upload's remove calls `onCancelUpload`, a refused upload's remove calls
  `onDismissUpload` (chips and tiles alike); retry only on a refused upload, with `onRetryUpload` and `canRetry !==
  false`. The host keeps the upload's `key` across retry, so the tile changes state in place. Covered by the specs.
- **A `DriveFiles` row uses only its block's store:** both calls in `DriveFilesConversationWidget.tsx` pass the
  block's `store` (a string), never `null`.
- No defect found that needed a `fix:` commit.

## Runs

- Web: typecheck green; vitest 343 files, 3,020 tests green (with the added observer test); build green (i18n-keys
  check, package check: every subpath of `public-api.json` exported); `public-api.json` and `i18n-keys.json` unchanged
  by the build.
- No PHP changed since v0.38.1 (web, docs and changelog only), so no PHPUnit or integration run for this patch.
- `ddd-knowledge-check release --since v0.38.1 --dir .`: 15 new symbols, 14 named, 1 left out (`*Props`), 0 not named;
  consistency 6,657 symbols and 247 links, 0 findings; only complaint the version (`composer.json` names 0.38.1 until
  the release bump).

## Open points

- The drive client package (ddd-clouddrive) declares its `referenceSources` in its own next release; until a host is on
  it, the host maps the sources (`registerDriveFileReferenceSource`), as the changelog says.
- `useScopedAgentsDesignLanguage` reads the ancestors when its element mounts and when the attribute changes; an
  element moved under another ancestor without an attribute change keeps its answer until then (documented: "read when
  the element mounts and when the attribute changes").
