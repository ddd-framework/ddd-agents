# Knowledge check 0.32.1

Version: 0.32.1
Since: v0.32.0

A patch release. The web package gets a check that every widget it registers has preview fixtures or is named with
the reason it has none. `CalendarAgenda`, reported as missing by a host's image catalog, already shipped five
fixtures since 0.26.0; the host's catalog is the host's own list (the widget is not `EMAIL_RENDERABLE`). No PHP, entity,
schema or public web API change.

## Changelog entries

- **Fixed (web): every package widget has preview fixtures or a named exclusion** — web README › entries paragraph
  (the fixture rule and the spec that holds the exclusions); the spec's doc comment.

## New symbols

None: the change is one spec file (`web/src/preview/_widget-preview-fixture-coverage.spec.ts`); `public-api.json`
unchanged.

Removed symbols: none.

`ddd-knowledge-check check --dir .`: 0 new symbols, 0 not named; consistency 6186 symbols and 243 links, 0 findings.

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Runs

- web: typecheck clean; vitest 313 files, 2794 tests. The new spec fails when the `CalendarAgenda` fixture file is
  removed (checked by moving it away and back).
- phpunit: not run (no PHP change).

## Open points

- `AttachedFiles` and `ImageGallery` have no preview fixtures: the first is the owner's upload strip, the second reads
  pictures through the host's `FilePreviewSource`, which the preview does not provide.
- A host's own widget catalog (image capture, gallery) is not checked by the package; it adds each new package widget
  as an example or an exclusion on its side.
