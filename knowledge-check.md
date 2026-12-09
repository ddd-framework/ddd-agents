# Knowledge check 0.41.2

Version: 0.41.2
Since: v0.41.1

A patch release: a canvas body on a phone reports one icon button for the top row beside "…"
(`useCanvasActions(actions, { primaryIconAction })`). Additive only (two `/renderer` types, one optional member of
`CanvasHeadReport`, an optional second argument); no PHP, no schema, no text key.

## Changelog entries

- **Added (web): one icon button of the canvas body beside "…" on the phone canvas's top row.** `useCanvasActions(actions, { primaryIconAction })` takes an optional `CanvasPrimaryIconAction` (`icon`, `label`, `onSelect`, `testId`, `disabled?`; new types `CanvasPrimaryIconAction` and `CanvasActionsOptions` in `/renderer`). It is drawn as the same 40 px round control as "…" (44 px target), named and titled by `label`, with `data-testid` = `testId` and `data-canvas-primary-icon-action`. Wider windows draw nothing new. The new member `CanvasHeadReport.setPrimaryIconAction` is optional, so a host's own `CanvasHeadContext` provider keeps compiling; callers of `useCanvasActions(actions)` are unchanged. The shape follows `CanvasAction`: a host passes `onSelect` and `disabled` (not `onClick` / `isDisabled`). — `ddd-module-agents-widgets-specialist` › chat-window-parts.md (the phone canvas bullet: types, placement, size, accessible name, test id, stable object, desktop, optional report member), routing row in SKILL.md; web/README.md ("The chat on a phone": Canvas row, the icon button paragraph with an example, the adoption line)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `CanvasActionsOptions` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `CanvasPrimaryIconAction` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by the ingesting session, which did not build the change (built in an application session and handed over as a
patch), checked against the code (`git diff v0.41.1..HEAD`). `CHANGELOG.md`: only `## Unreleased` changed.

- Review of the change:
  - Conventions: the handoff's shape used `onClick` / `isDisabled`; the neighbouring `CanvasAction` uses `onSelect` /
    `disabled`. Aligned in a follow-up commit (types, pane, specs, story, README, skill reference, changelog), so a
    body passes one action shape; the changelog names the shape the host must use. `icon` is required here (an icon
    button has nothing else to show), optional on `CanvasAction`. `public-api.json` lists both new types under
    `./renderer`; `check-package` is green.
  - Accessibility: `label` is `aria-label` and `title`; the glyph sits in an `aria-hidden` span; the button reuses
    `phoneRoundControl` (40 px round, 44 px target through its `::before`, focus ring) and gains a `:disabled` rule
    (opacity 0.5, default cursor) like `phoneAction`; a disabled button leaves the canvas focus trap
    (`button:not([disabled])`).
  - Backward compatibility: `useCanvasActions(actions)` with one argument reports `null` for the icon action;
    `CanvasHeadReport.setPrimaryIconAction` is optional, so a host's own `CanvasHeadContext` provider compiles and
    ignores the button (covered by `_canvas-head-context.spec.tsx`). Wide windows draw nothing new.
  - The story file (`_CanvasPane.stories.tsx`) is outside the typecheck like the package's existing story; checked by
    a one-off `tsc`: only the absent Storybook modules are unresolved, no shape error.
  - No sandbox range change: web only, no backend contract touched.
- Skills new or updated, their `description` triggers: no new skill, no description change. The widgets description
  already routes "phoneLayout" and "runs on a phone"; its routing row names `useCanvasActions` › `primaryIconAction`.
- References and READMEs updated: widgets › chat-window-parts.md, SKILL.md (routing row); web/README.md ("The chat on a
  phone").
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): searched skills,
  READMEs and the changelog for `primaryIconAction`, `CanvasPrimaryIconAction`, `onClick`, `isDisabled`: no text names
  the handoff's member names any more except the changelog's "not `onClick` / `isDisabled`". No other package links to
  the canvas head.
- Standards (`ddd-standards`): no token, secret, setting or foreign input touched. Nothing to send back.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Put a search magnifier next to the … in the phone canvas header." → `ddd-module-agents-widgets-specialist`
    (description: "runs on a phone", "phoneLayout"; routing row › chat-window-parts.md):
    `useCanvasActions(actions, { primaryIconAction: { icon, label, onSelect, testId } })`, a `useMemo`'d object.
  - "My spec's own CanvasHeadContext provider stops compiling after the update." → same skill › chat-window-parts.md:
    `setPrimaryIconAction` is optional on `CanvasHeadReport`; a provider without it keeps compiling.
