# Knowledge check 0.33.1

Version: 0.33.1
Since: v0.33.0

A patch release (additive CSS, no API change). The web package gets the second round of design-language roles: the
running step row of the work plan, the gap of the message list and of a turn's trace, the corner of the own message,
and, below `data-agents-design-language`, the level switch's track as a control on the chat (fill, shadow, backdrop
filter). The package defines none of them; unset, every part keeps exactly the value of 0.33.0. The setup progress
stepper is the host's own node (`progressStepperSlot`): no package part, no roles. No PHP, entity, schema or public
web API change.

## Changelog entries

- **Added (web): design-language roles, round 2** — web README › Stylesheet and theme, "Design-language roles" (the
  table: role, part, value unset; the paragraph on the level switch's track and the stepper slot); skill
  `ddd-module-agents-widgets-specialist` › interaction contracts (the same table) and its task table row; the spec
  `web/src/styles/_design-language-roles.spec.ts` (each fallback against the value of v0.33.0, the rule property lists
  outside the opt-in, the specificity of the opt-in rules).

## New symbols

None: CSS custom properties and SCSS only, plus spec cases; `public-api.json` unchanged.

Removed symbols: none.

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Runs

- web: typecheck clean; vitest 316 files, 2820 tests; `pnpm build` with the package check OK (`public-api.json`
  unchanged).
- Fallback proof: the four touched stylesheets compiled from v0.33.0 and now, every role read replaced by its
  fallback: the declarations outside the opt-in are the same (433, 664, 148, 18) with the same values, except the
  turn trace's margin, now `calc(1.875rem - 1.5rem) 0` (compact `calc(1.75rem - 1.5rem) 0`), which computes to the
  0.375rem 0 (0.25rem 0) of v0.33.0 — written against the gap so that it drops to 0 once a host sets the gap.

## Open points

- The trace's margin fallback is a `calc()` that computes to the old value, not the literal itself.
- `--agents-plan-running-row-fg` colours the row's title; the step number and the note keep the light foreground.
