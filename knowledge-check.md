# Knowledge check 2.24.0

Version: 2.24.0
Since: v2.23.0

## Changelog entries

- **feat(web): a text file's card shows its first lines.** `DriveFileCard.previewExcerpt` (optional, plain text: the first lines of a text, code, CSV or Markdown file the store read, at most 8 lines / 600 characters) is drawn in a `DriveFiles` row's tile when the card has no picture: a text node in a small monospace `<pre>` (test id `drive-files-widget-excerpt`), clipped by the tile; never markup, never Markdown. A picture wins over it. `driveFileExcerptOf()` (with `DRIVE_FILE_EXCERPT_MAX_LINES`, `DRIVE_FILE_EXCERPT_MAX_CHARACTERS`) says what a tile draws. Office documents with a first-page picture of the store (`tileUrl`) show it like a PDF, no change needed. Host: nothing to change; a card source that passes the drive's `previewExcerpt` on shows it, without it the type tile stays. — web/README.md › "Drive file cards (`DriveFiles`)"; web/src/widgets/DriveFilesConversationWidget/DriveFilesConversationWidget.md (per-row tile); specs `_drive-files.spec.ts`, `_DriveFilesConversationWidget.spec.tsx`

## New symbols

None: no public symbol is new since v2.23.0.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.23.0..HEAD` (0efeaa5c, web only), `## Unreleased`,
web/README.md › "Drive file cards (`DriveFiles`)", the widget's own `DriveFilesConversationWidget.md`, the widgets
skill (`ddd-module-agents-widgets-specialist`), against `shared/drive-files.ts`, the widget and its two specs, and the
card source of `@mgamadeus/ddd-clouddrive` 2.8.0 (`DriveFileCard.previewExcerpt`).

- **Version:** 2.24.0 (web only: one optional card field and a tile drawing; no PHP change). No breaking change.
- Skills new or updated, their `description` triggers: none needed. The widget's tile drawing is taught where the
  widget is: `DriveFilesConversationWidget.md` and web/README.md (both with the change); the widgets skill routes to
  `DriveFiles` for stores and openers only and keeps its trigger list.
- References and READMEs updated: web/README.md › Drive file cards (first lines as plain text, `driveFileExcerptOf()`);
  `DriveFilesConversationWidget.md` (per-row tile: picture, else excerpt, else type tile). Nothing added in this pass.
- Stale knowledge removed: web/README.md said "a PDF or document too, and the type tile without one": replaced with
  the change (Office first page; excerpt before the type tile). Nothing else names the tile's content.
- Standards: no token, secret or setting; the excerpt is foreign text drawn as a text node in a `<pre>`, never markup
  (the spec asserts a `<script>` line stays text).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The DriveFiles card of a Markdown file only shows a type icon" → `ddd-module-agents-widgets-specialist` (routes to
    the DriveFiles widget; web/README.md › Drive file cards; the store must pass `previewExcerpt`, ddd-clouddrive 2.8.0).
  - "Can a drive card show a text file's content safely?" → same skill and web/README.md (plain text in `<pre>`).
- Review findings: none. `driveFileExcerptOf()` and its two constants are internal to the widget (not exported), so
  `ddd-knowledge-check report` counts 0 new public symbols.
- Gates: `ddd-knowledge-check release` OK; web typecheck, 3291 tests, build (export check) OK; `ddd-server-messages
  build --check` 0 problems.
