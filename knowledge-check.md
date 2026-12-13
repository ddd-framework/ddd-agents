# Knowledge check 2.17.0

Version: 2.17.0
Since: v2.16.0

## Changelog entries

- **feat (web): gallery tiles read the 960 px `TILE` picture, small tiles the thumbnail.** `FilePreviewVariant` gains `TILE` (Core's file route from ddd 4.6.0, which serves a source's ready pictures such as the drive's WebP derivatives instead of rendering on every request). An `ImageGallery` tile up to 200 CSS pixels reads `THUMBNAIL`, a wider one `TILE` (`filePreviewVariantOfTileWidth()`, `FILE_PREVIEW_THUMBNAIL_MAX_TILE_WIDTH`); the attached-files block reads `TILE` where it read `PREVIEW`; the viewer stays on `PREVIEW`. `useFilePictureUrl` reads a `TILE` the host rejects with 400 or without a status again as `PREVIEW` (`isTileVariantRefusal()`), so a host on an older Core keeps working. A host's `FilePreviewSource` passes the variant through to `variant=`; a source that maps variants itself adds `TILE`. — web/README.md › "Pictures of files by reference (`ImageGallery`, `AttachedFiles`)" (the sizes paragraph: `THUMBNAIL` / `TILE` / `PREVIEW`, `FILE_PREVIEW_THUMBNAIL_MAX_TILE_WIDTH`, `filePreviewVariantOfTileWidth()`, the gallery's start size and growth, the attached-files block, `isTileVariantRefusal()` and the fallback to `PREVIEW`; this pass: the variant comment of the `registerFilePreviewSource` example still named only THUMBNAIL and PREVIEW, now TILE too); the viewer paragraph ("`PREVIEW` on the stage, `THUMBNAIL` in the row") still holds; routed by `ddd-module-agents-widgets-specialist` (`references/widget-classes-and-wire-names.md` › `ImageGallery`: pictures of any file source by reference); CHANGELOG › Unreleased › "Host / operator" (added in this pass: Core ≥ 4.6 serves TILE, older hosts fall back to PREVIEW by themselves)

## New symbols

None: no public symbol is new since v2.16.0.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.16.0..HEAD` (8868772b, ca875c04; web only),
`## Unreleased`, web/README.md, the skills and their references, against `file-preview-source.ts`, `ImageGallery.tsx`,
`attached-files-gallery-layout.ts` and `entries/widgets.ts`.

- Skills new or updated, their `description` triggers: no new skill, no description change. The change is a size
  choice inside existing widgets; `ddd-module-agents-widgets-specialist` already routes "a widget shows nothing" and the
  file viewer, and its `ImageGallery` row points to the pictures-by-reference source. The new `/widgets` exports
  (`FILE_PREVIEW_THUMBNAIL_MAX_TILE_WIDTH`, `filePreviewVariantOfTileWidth`, `isTileVariantRefusal`, the `TILE` member
  of `FilePreviewVariant`) are named in web/README.md (the tool reports no new PHP symbol; the release is web only).
- References and READMEs updated: web/README.md sizes paragraph (in the change); the `registerFilePreviewSource`
  example's variant comment (this pass). CHANGELOG "Host / operator" added in this pass. The 2.16.0 section of the
  CHANGELOG carries no gallery or `TILE` entry (ca875c04 moved it under Unreleased; checked against the tag's
  CHANGELOG too).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the example comment
  above. No symbol renamed or removed; the viewer still reads `PREVIEW` on the stage and `THUMBNAIL` in its row, as the
  README says. ddd-clouddrive's README already names the agents' `DriveFiles` cards and tiles as readers of
  `tileUrl` / `previewUrl`: still true. `ddd-standards`: nothing concerned (no token, link, secret or setting).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Gallery tiles in the chat are blurry / load the 2048 px picture; which size does a tile ask for?" →
    `ddd-module-agents-widgets-specialist` (`ImageGallery`), then web/README.md › "Pictures of files by reference"
    (THUMBNAIL up to 200 CSS pixels, else TILE).
  - "Our host is still on an older Core; do the chat pictures break with variant=TILE?" →
    `ddd-module-agents-widgets-specialist` / web/README.md (`isTileVariantRefusal()`: a 400 or no status reads
    `PREVIEW` again); CHANGELOG › 2.17.0 › "Host / operator".
- Review of the fallback (code, not knowledge): no retry loop. The `PREVIEW` read happens once inside the same effect
  run, only for a `TILE` read, only when not aborted and the rejection is a 400 or names no status; a failing `PREVIEW`
  ends in `failed` and is not read again; the fallback changes no state the effect depends on (`reference`, `variant`,
  `agentSpaceKey`). The gallery's variant only grows (THUMBNAIL to TILE), so the resize observer cannot flip it back and
  forth. Bounded costs on an older host: every TILE read costs one refused request before the PREVIEW (not remembered
  per host), a tile grown from THUMBNAIL to TILE then shows the 2048 px PREVIEW, and a network error without a status
  is retried once as PREVIEW. No bug found.
