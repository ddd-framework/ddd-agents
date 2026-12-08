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

Done against the net diff `v0.33.0..HEAD`:

- **Unset = 0.33.0.** The four touched stylesheets compiled from `v0.33.0` and from HEAD, every read of the seven new
  roles replaced by its fallback, compared declaration by declaration: outside the opt-in the same declarations with
  the same values, except the turn trace's margin, `calc(1.875rem - 1.5rem) 0` (compact `calc(1.75rem - 1.5rem) 0`),
  which computes to the `0.375rem 0` (`0.25rem 0`) of v0.33.0; with the gap set it is `g - g` = 0. The selectors of
  `.turnTrace` and `.turnTraceCompact` are unchanged, so no specificity moved. `.rowRunning` keeps its fill and inset
  line literally; `.darkBubble` keeps 1.25rem; the list's `--chat-messages-gap` keeps 1.5rem.
- **No new declaration outside the opt-in (the 0.32.1 pattern).** Outside `[data-agents-design-language]` the rules
  `.rowRunning`, `.viewModes`, `.turnTrace`, `.turnTraceCompact`, `.darkBubble` and `.chatMessages` declare the same
  properties as in v0.33.0. The new properties (`border-radius` and `color` of the running row, `box-shadow` and
  `backdrop-filter` of the level switch's track) sit only in `:where([data-agents-design-language]) …` rules of the
  followed rule's specificity, after it. Under the opt-in the row's corner restates `.row`'s 12 px and its colour is
  `currentcolor` (no colour on `.row` before; `.rowButton` inherits through `plain-button`), so only the switch's
  track changes for an opted-in host: it now takes the existing roles `--agents-control-fill` (after
  `--agents-view-modes-track`) and `--agents-control-shadow`, as the changelog says.
- **Docs against the code.** The web README table and the interaction-contracts table name the same seven roles, the
  same parts and the same unset values as the stylesheets; the opt-in-only roles (`-row-fg`, `-row-radius`, the
  track's shadow and blur) are marked as such in both (the README's `--agents-control-blur` row through the intro and
  the track paragraph below the table). The title takes `--agents-plan-running-row-fg`; the number and
  the note keep `--agents-fg-light`, as documented. The setup progress stepper is documented as the host's node
  (`progressStepperSlot` on `ConversationView` / `AgentChatController`); the package draws none. The skill task row
  names the new roles. The spec covers each fallback against the v0.33.0 literal, the property lists outside the
  opt-in and the specificity of the opt-in rules.

## Runs

- web: typecheck clean; vitest 316 files, 2820 tests; `pnpm build` with the package check OK (`public-api.json`
  unchanged). Re-run by the knowledge pass with the same result.
- `ddd-knowledge-check release --since v0.33.0`: 0 new symbols, 6409 symbols and 247 links consistent, 0 findings;
  the only complaint is the version until the release bumps `composer.json`.
- Fallback proof: the four touched stylesheets compiled from v0.33.0 and now, every role read replaced by its
  fallback: the declarations outside the opt-in are the same (433, 664, 148, 18) with the same values, except the
  turn trace's margin, now `calc(1.875rem - 1.5rem) 0` (compact `calc(1.75rem - 1.5rem) 0`), which computes to the
  0.375rem 0 (0.25rem 0) of v0.33.0 — written against the gap so that it drops to 0 once a host sets the gap.

## Open points

- The trace's margin fallback is a `calc()` that computes to the old value, not the literal itself.
- `--agents-plan-running-row-fg` colours the row's title; the step number and the note keep the light foreground.
- With `--agents-chat-message-gap` set, the voice captions inside the list follow it too (they read
  `--chat-messages-gap` after `--agents-voice-captions-gap`); unset, unchanged. Not a release blocker.
