# Knowledge check 0.32.1

Version: 0.32.1
Since: v0.32.0

A patch release (additive CSS, no API change). The web package gets the design-language roles: optional custom
properties through which a host with a design language of its own restyles the own message of the agent chat, the answer pills and option tiles of the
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

Done against the net diff `v0.32.0..HEAD`:

- **Fallbacks.** The spec compares the widget stylesheets with literal values, not with their own fallbacks; the
  literals match the v0.32.0 sources compiled from the tag (`.pill`, `.pillChosen`, `.option`, `.optionSelected`,
  `.optionControl:focus-visible`, `.elevated`: same border, background, ring, card shadow, 1rem radius). The restated
  controls inside a widget are compared with the unchanged rules outside (`_default-components.scss` only gains
  lines). Changing one fallback (the tile's 8 % CTA tint) fails the spec.
- **Reach.** The widget scope is `:where([data-agents-widget-root], [data-surface-level])` and selects only package
  classes (`.agents-button--default` / `--muted`, `.agents-text-input input`, `.agents-text-area textarea`,
  `.agents-select`, `.agents-date-input`, `.agents-tabs`); both attributes are set by the package (the widget host's
  wrapper, `WidgetSurface`, the kit `Surface`). A host that renders the exported `WidgetSurface` on its own screen
  opts in. `:where()` keeps each restated selector at the specificity of the rule it restates; the button part sits
  before the modifiers (held by the spec), the field part after every earlier rule of the same selectors.
- **Docs.** The tables of web README › "Design-language roles" and of `interaction-contracts.md` match the code
  (roles, parts, unset values); the skill's task row names the roles. No host or application names in the diff.

## Runs

- web: typecheck clean; vitest 314 files, 2803 tests; `pnpm build` with the package check OK (`public-api.json`
  unchanged). The new spec fails when a fallback is changed (checked by changing the option tile's selected tint).
- Fallback proof: the touched stylesheets compiled before and after, every role read replaced by its fallback: no
  declaration of before is changed or removed; the additions restate, inside a widget scope or an opt-in focus
  state, the value the element already had; declarations a pill or tile had no value for sit only below the opt-in.
- phpunit: 9837 tests green (no PHP change).

## Fixed after the pass

- The answer pill declared `box-shadow: none` (rest and focus) and a hover fill it never had, so a host's global
  `button` / `button:focus-visible` shadow or hover fill stopped showing on a pill. The shadow, hover fill and focus
  ring now sit below `:where([data-agents-design-language])` (opt-in on an ancestor); without it the pill declares
  exactly the properties of v0.32.0 (held by the spec, `selector | property` list from the tag).
- The option tile's focus state `.option:has(.optionControl:focus-visible)` (0,3,0) overrode a host `InteractiveSurface`
  shadow on focus. Now `.option:where(:has(…))` / `.optionSelected:where(:has(…))` (0,1,0, the specificity of the
  rules they follow) and opt-in like the pill's; the spec checks the specificity and that no `:has()` stands outside a
  `:where()` in the touched stylesheets. No other selector of the diff raises specificity: the restatements inside a
  widget use `:where()` around the scope.

## Open points

- The light shader preset for `AgentShaderBackground` is not in the package: the component is the host's own (the
  package ships no shader), so the preset belongs to the host.
- `AttachedFiles` and `ImageGallery` have no preview fixtures: the first is the owner's upload strip, the second reads
  pictures through the host's `FilePreviewSource`, which the preview does not provide.
