# Knowledge check 0.33.0

Version: 0.33.0
Since: v0.32.0

A minor release. The web package gets the design-language roles: optional custom properties through which a host
with a design language of its own restyles the own message of the agent chat, the answer pills and option tiles of the
setup and choice widgets, the controls inside a widget and the corner of top-level widget frames. The package defines
none of them; unset, every part keeps exactly the value it had. It also carries the preview-fixture coverage spec
(unreleased since 0.32.0). No PHP, entity, schema or public web API change.

## Changelog entries

- **Added (web): design-language roles** — web README › Stylesheet and theme, "Design-language roles" (the table:
  role, part, value unset); skill `ddd-module-agents-widgets-specialist` › interaction contracts (the same table) and
  its task table row; the spec `web/src/styles/_design-language-roles.spec.ts` (each fallback against the value before
  the role).
- **Fixed (web): every package widget has preview fixtures or a named exclusion** — web README › entries paragraph
  (the fixture rule and the spec that holds the exclusions); the spec's doc comment.

## New symbols

None: CSS custom properties and SCSS only, plus two spec files; `public-api.json` unchanged.

Removed symbols: none.

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Runs

- web: typecheck clean; vitest 314 files, 2801 tests; `pnpm build` with the package check OK (`public-api.json`
  unchanged). The new spec fails when a fallback is changed (checked by changing the answer pill's fill fallback).
- Fallback proof: the touched stylesheets compiled before and after, every role read replaced by its fallback: no
  declaration of before is changed or removed; the only additions restate, inside a widget scope or a `:has()` focus
  state, the value the element already had.
- phpunit: not run (no PHP change).

## Open points

- The light shader preset for `AgentShaderBackground` is not in the package: the component is the host's own (the
  package ships no shader), so the preset belongs to the host.
- `AttachedFiles` and `ImageGallery` have no preview fixtures: the first is the owner's upload strip, the second reads
  pictures through the host's `FilePreviewSource`, which the preview does not provide.
