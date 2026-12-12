# Knowledge check 2.6.0

Version: 2.6.0
Since: v2.5.0

## Changelog entries

- feat(web): `AgentSpaceChip` (`@mgamadeus/ddd-agents/chat`): where the agent works, as the chip in the composer's bottom row after the attach button, with the list of the host's spaces (`AgentSpaceChoice`: `key`, `label`, `description`, `icon`) above it and a check at the chosen one. Props: `spaces`, `chosenSpaceKey` (null draws nothing), `onChoose` (absent, or fewer than two spaces: the chip names the space and opens nothing), `ofConversation` (the heading "Space of this conversation"), `hint`, `isIconOnly` (absent: icon only while the row around the chip is narrower than `iconOnlyBelowRowWidth`, default `AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH` 480 px), `listSide` (`above` by default, `below`), `renderTooltip`, `testId`. `AgentSpaceSwitchNote`: the host's note after a switch, above the text field, in a `status` region. Keyboard: the open list takes the focus at the chosen space, a pick or Escape returns it to the chip. Roles `--agents-space-chip-fill`, `--agents-space-chip-fill-hover`; four new text keys ("Space: %space%", "Space of the new conversation", "Space of this conversation", "The agent works in this space for the whole conversation."). Generic over the host's spaces; the start parameter and what a pick does to a running conversation stay the host's. — `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md ("Placement standard", "Space chip — `AgentSpaceChip`"), references/interaction-contracts.md (roles row), SKILL.md routing row and description ("space chip"); web README › "Chat window parts" table row, "Chat controls: placement", roles table.
- feat(web): `AgentModelPicker` takes `listSide` (`below` by default, `above` for the composer's bottom row). — `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (model picker props table, `listSide`), SKILL.md routing row; web README › parts table row, "Chat controls: placement".
- docs(web): README › "Chat controls: placement": the one placement standard of the agent window (composer: no top row; attach, space chip, record chip left and context ring, model picker, voice / send right in the bottom row; header: name, trace view, Details, gear; phone and floating window). — `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md ("Placement standard"), SKILL.md routing row and description ("binds or places a chat-window part"); web README › "Chat controls: placement".
- Host steps for the chat controls: optional, nothing breaks without them (`AgentModelPicker` keeps `listSide="below"` by default). To follow the placement standard, move the gear and the trace view switch out of the composer into the header, put `AgentModelPicker` with `listSide="above"` right in the bottom row, mount `AgentSpaceChip` after the attach button and `AgentSpaceSwitchNote` in `inputTopSlot` (web README › "Chat controls: placement"); set the roles `--agents-space-chip-fill(-hover)` only for an own look; re-run the text export for the four new keys. No peer range changes. — web README › "Chat controls: placement" (by this pass, CHANGELOG line); chat-window-parts.md points there.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentSpaceChip` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `AgentSpaceChipListSide` | web/public-api.json | web/README.md |
| `AgentSpaceChipProps` | web/public-api.json | web/README.md |
| `AgentSpaceChoice` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `AgentSpaceSwitchNote` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `AgentSpaceSwitchNoteProps` | web/public-api.json | web/README.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: `ddd-module-agents-widgets-specialist` updated (no new skill). Its description (by this
  pass, 1017 of 1024 characters, no `#`) names "space chip" in the chat-window parts and the trigger "binds or places a
  chat-window part"; to make room "admin settings tab" became "admin tab" and `useResizableSplit` left the description
  (the routing row still names it). The feature commit extended the routing row (placement standard, `AgentSpaceChip`,
  `AgentSpaceChoice`, `isIconOnly`, `AgentSpaceSwitchNote`, `listSide`).
- References and READMEs updated: with the feature — chat-window-parts.md ("Placement standard", "Space chip", the
  model picker's `listSide`), interaction-contracts.md (roles `--agents-space-chip-fill(-hover)`), web README (parts
  table, "Chat controls: placement", roles table), `public-api.json`, `i18n-keys.json` (four keys, `usedIn`
  `src/chat/parts/AgentSpaceChip.tsx`); by this pass — README: the model picker "draws nothing with fewer than two
  models" corrected to "without selectable models" (the code returns null only for an empty list), the switch note's
  region test id and the plain chip's tooltip (README and chat-window-parts.md); CHANGELOG host-steps line.
- Checked in the code: every listed prop exists on `AgentSpaceChipProps` (`spaces`, `chosenSpaceKey`, `onChoose`,
  `ofConversation`, `hint`, `isIconOnly`, `iconOnlyBelowRowWidth`, `listSide`, `renderTooltip`, `className`,
  `triggerClassName`, `testId`); `AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH` = 480; the automatic mode measures the
  chip box's parent with a `ResizeObserver` (0 width keeps the name); a space without icon always shows its name;
  `data-icon-only` on the trigger; disclosure button with `aria-expanded` / `aria-controls`, list `role="group"`
  labelled by its heading, focus to the `aria-pressed` option on open and back to the trigger on pick / Escape; the
  switch note's `status` region stays mounted; role defaults `--agents-bg-var` / `--agents-bg-hover-primary` in
  `chat-parts.module.scss`; `AgentModelPicker` `listSide` default `below`. Specs cover each (`_AgentSpaceChip.spec.tsx`,
  `_AgentModelPicker.spec.tsx`). No peer range change (`web/package.json` untouched since v2.5.0); no breaking change.
- `ddd-standards`: no own token, secret, setting, env variable or foreign-input sink; the spaces, labels and the note
  are the host's texts rendered as React text nodes.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none renamed or
  removed. The trace view docs (observability skill, web-trace-exports.md: `TraceViewModeSwitch`, `TraceViewModeMenu`
  for a narrow bar) agree with the placement standard (header, narrow: the menu). No sibling package documents a
  composer placement.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "Where does the space selector go in the
  composer?" → `ddd-module-agents-widgets-specialist` ("space chip", "binds or places a chat-window part") › chat-window-parts.md, Placement standard and
  Space chip; web README › "Chat controls: placement". "The space chip only shows an icon, how do I get the name
  back?" → same skill › chat-window-parts.md, Space chip (`isIconOnly={false}` or a smaller
  `iconOnlyBelowRowWidth`; automatic below 480 px row width). "The model picker's list opens below the composer and
  leaves the window" → same skill (model picker) › chat-window-parts.md, `listSide="above"`.
