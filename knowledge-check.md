# Knowledge check 0.38.3

Version: 0.38.3
Since: v0.38.2

A patch release of additive web work on the composer's files: one stable order of files and uploads, the host's
upload preview, `data-key` / `data-slot` hooks and two room roles, and a file of an owner's message not stored yet
opens again (anchored on the page). Nothing breaking (checked below).

## Changelog entries

- **Changed (web): the composer's files and uploads are one ordered list.** `AttachedFilesComposerTiles` drew the stored files before the uploads, so a tile jumped when its upload finished. Each tile now keeps the place it first appeared at, and a file takes the place of the upload it came from: the file named by the upload's new optional `fileReference`, else a new file of the gone upload's name (`orderAttachedFilesComposerTiles`, `AttachedFilesComposerTile`, `AttachedFilesComposerSlot`, `AttachedFilesComposerOrder`). New tiles go to the end, new files before new uploads, so a first render is unchanged. The chips without the design language keep their order. → `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (row "Composer tiles, order"); web/README.md (the composer's tiles paragraph); this pass: an upload that named its file never takes another by name (fix commit, changelog, both docs)
- **Added (web): `AttachedFileUpload.previewUrl`,** the host's preview of a picture upload (e.g. an object URL): the composer tile's thumbnail instead of the type mark. Drawn only as the `src` of an `<img>`, only for `blob:`, `data:image/…`, `https:`, `http:` or a same-origin path (`attachedFileUploadPreviewUrlOf`); a picture that does not load falls back to the type mark. → `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (row "Composer tiles, host state", `previewUrl`); web/README.md (same paragraph); this pass: the same-origin path rule tightened (`/\` and tab or line break refused) in code, changelog, both docs
- **Added (web): `data-key` on every composer tile and chip** (the file's reference or the upload's key), e.g. for the host to move the focus after a removal. → `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (row "Composer tiles, host hooks"); web/README.md (`data-key` example)
- **Added (web): `data-slot="attached-files-composer-tiles"` on the composer's tile list** (`ATTACHED_FILES_COMPOSER_TILES_SLOT`) and the optional roles `--agents-composer-tiles-padding` (default 8 px 8 px 0) and `--agents-composer-tiles-gap` (default 10 px). → `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (row "Composer tiles, host hooks"), references/interaction-contracts.md (design-language roles table); web/README.md (paragraph and roles table)
- **Fixed (web): a file of an owner's message that is not stored yet opens again.** The default opening of `AttachedFilesStrip` needed the message id, so right after sending a file opened nothing. Without a message id it now opens the store's canvas by the reference alone, anchored on the page of the chat's agent space (`driveFileCanvasTargetOf` takes an optional fourth argument `pageAnchorAgentSpaceKey`); with the id it stays anchored on the message. Without an agent space it still opens nothing. → `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (row "Opening"); web/README.md (attached-files opening, `pageAnchorAgentSpaceKey`); the `AttachedFilesStrip` `messageId` docblock and the `driveFileCanvasTargetOf` docblock
- **Hosts:** nothing to change; set `fileReference` on an upload once its file's reference is known, and `previewUrl` for picture uploads, to use the new parts. → the rows above (each names the host's part); no host action required

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `ATTACHED_FILES_COMPOSER_TILES_SLOT` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AttachedFilesComposerOrder` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AttachedFilesComposerSlot` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AttachedFilesComposerTile` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `attachedFileUploadPreviewUrlOf` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `orderAttachedFilesComposerTiles` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.38.2..HEAD`).
`CHANGELOG.md`: only `## Unreleased` changed; the `## 0.38.2` section is as tagged. Additive only, so a patch: 0.38.3.

- Review of the change (fixed in this pass, `fix(web)` commit with tests that fail without it):
  - `attachedFileUploadPreviewUrlOf` took `/\other.example/…` and a path with a tab or line break inside as a
    same-origin path; the browser's URL parser reads both as `//other.example/…`. Now refused. `http:` stays taken:
    on an https page an `<img>` is passive mixed content (auto-upgraded or blocked by the browser, then the type mark
    via `onError`), and the URL is the host's own. `data:image/svg+xml` in an `<img>` is script-inert (SVG as an image
    runs no script and loads no sub-resource); `data:text/html` and `javascript:` stay refused.
  - `orderAttachedFilesComposerTiles`: a gone upload that carried `fileReference` but whose file was not there yet
    fell back to the name and could take the file (and slot) of another upload of the same name. An upload that named
    its file no longer matches by name.
- Reviewed, no defect: the order is stable across re-renders (a second call with the slots of the first returns the
  same slots, so StrictMode's double render is idempotent), duplicate references and keys are dropped, React keys are
  `file:` / `upload:` prefixed so a file and an upload of one key never collide. The first render is files, then
  uploads, as before; test ids unchanged, `data-key` / `data-slot` and the roles additive. The page-anchor fallback
  only applies without a message id and only anchors: the agent space is the chat's (`chatAgentSpaceKey`, else the
  active one), the canvas body reads the file by its reference through the store with the server's rights, so no
  file of another space or owner becomes readable. The composer is not affected: its tiles and chips have no opening,
  only the message's gallery uses the default opening.
- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-widgets-specialist`'s
  description is at the 1,024-character limit and already routes these questions ("binds a chat-window part",
  "shows upload progress", "a sent file opens nothing"); left unchanged.
- References and READMEs updated: chat-window-parts.md (rows "Composer tiles, host state", "Composer tiles, order",
  "Composer tiles, host hooks", "Opening"), interaction-contracts.md (the two roles), web/README.md; this pass
  sharpened the preview-path and name-match rules in both and in the changelog.
- Stale knowledge removed: searched skills, references, READMEs and docblocks for "uploads after files", "a file opens
  nothing by default" and "the composer) a file opens nothing"; the old docblocks of `AttachedFilesComposerTiles` and
  `AttachedFilesStrip.messageId` were rewritten with the change, no other hit. No symbol renamed or removed.
- Standards (`ddd-standards`): no token, signed link, secret, setting or env variable. Foreign input: `previewUrl` is
  the host's own value, drawn only as an `<img>` `src` after the scheme check, never as markup. Nothing to send back.
- Trigger questions (a fresh session picks the right skill):
  - "The composer's tile jumps to the front when its upload finishes — how do I keep it in place?" →
    `ddd-module-agents-widgets-specialist` ("binds a chat-window part", "shows upload progress") → chat-window-parts.md,
    "Composer tiles, order": set `fileReference` on the upload.
  - "How do I show a thumbnail of the picked picture while it uploads?" → same skill → "Composer tiles, host state":
    `previewUrl` (object URL, revoked by the host).
  - "After removing a file from the composer, how do I move the focus to its neighbour, and change the tiles' gap?" →
    same skill ("takes the host's look (--agents-* roles)") → "Composer tiles, host hooks": `data-key`,
    `--agents-composer-tiles-gap`.
  - "The file I just sent opens nothing until I reload." → same skill ("a sent file opens nothing") → "Opening": page
    anchor via `pageAnchorAgentSpaceKey`, needs an agent space.
