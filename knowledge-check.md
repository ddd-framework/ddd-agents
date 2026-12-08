# Knowledge check 0.35.1

Version: 0.35.1
Since: v0.35.0

A patch release of the web package, no PHP behaviour change. `ResizableSplitHandle` takes a `testId`;
`useResizableSplit` follows a changed `storageKey`, so a host remembers one width per layout state (a pane without and
with a canvas); the docs say where a host finds the text keys of the side pane's admin settings tab. No new public
symbol, no schema, no route, no setting.

## Changelog entries

- **Added (web): `ResizableSplitHandle` takes `testId`** (its `data-testid`, default `resizable-split-handle` as before), so a page with two handles can tell them apart. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "Resizable split" (`ResizableSplitHandleProps`: `testId`); SKILL.md task table (chat-window parts row); web/README.md, Resizable split row.
- **Changed (web): the `storageKey` of `useResizableSplit` may change.** While the hook keeps the width, a new key shows the width kept under it (none, or a stored value that is no positive number: the default, i.e. the `defaultWidth` passed for that state) and every later change writes there; each key keeps its own width, also for the page when the browser has no storage or its access throws. A drag that runs while the key changes ends there, so it does not carry the old state's width into the new key. A host remembers one width per layout state (a pane without and with a canvas) by passing one key per state. Nothing changes for a host whose key stays the same. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "One width per layout state" (with the code example; the drag rule added in this pass); the `storageKey` doc comment of `UseResizableSplitOptions`; SKILL.md task table; web/README.md, Resizable split row.
- **Docs (web):** where a host finds the text keys of the side pane's admin settings tab and of the split handle: every key is in `@mgamadeus/ddd-agents/i18n-keys.json` with its English default (`usedIn` `src/chat/parts/AgentAdminSettingsPane.tsx`, `src/chat/parts/AgentSidePane.tsx`, `src/chat/ResizableSplit/ResizableSplitHandle.tsx`); the package ships English only. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "Translating the tab"; SKILL.md task table ("its text keys in `i18n-keys.json`", added in this pass); web/README.md, the text keys section (`i18n-keys.json`: `key`, `defaultText`, `usedIn`).

## New symbols

None: no public symbol is new since v0.35.0 (`testId` is a new optional prop of the existing `ResizableSplitHandleProps`).

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.35.0..HEAD`).

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-widgets-specialist`: the
  description (1,022 characters, at the limit) already names `useResizableSplit`, "admin settings tab" and "resizes a
  pane"; left as is. Its task table row for the chat-window parts gained the text keys of the admin tab, one width per
  layout state through `storageKey` and the handle's `testId` (this pass).
- References and READMEs updated: chat-window-parts.md ("Translating the tab", "One width per layout state", `testId`)
  and web/README.md (Resizable split row) with the change; in this pass chat-window-parts.md and the CHANGELOG got the
  drag rule (see the review), SKILL.md the task table row.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. The `storageKey` doc comment said "read once on mount" — changed with the feature to "read when the key is
  first used". No text still says the key is read only once or that the handle's test id is fixed.
- Standards (`ddd-standards`): no token, signed link, HMAC, env variable or setting. Browser storage holds only a
  per-viewer convenience (a split width), every access guarded.
- Trigger questions (a fresh session picks the right skill):
  - "Our page has two resize handles; the e2e test cannot tell them apart" → `ddd-module-agents-widgets-specialist`
    ("resizes a pane", `useResizableSplit`) → chat-window-parts.md, `ResizableSplitHandle` `testId`.
  - "The right pane should remember one width without the canvas and another with it" → the same skill ("resizes a
    pane") → chat-window-parts.md, "One width per layout state": one `storageKey` and `defaultWidth` per state.
  - "Where do I find the texts of the admin settings tab to translate them into German?" → the same skill ("admin
    settings tab") → chat-window-parts.md, "Translating the tab": `i18n-keys.json`, `usedIn` of the three files.

## Review of the diff (this pass)

- **Key switch mid-drag: defect, fixed.** A drag captures its start width and start point at pointer down; the moves
  wrote `startWidth + moved` under the key of the latest render. When the layout changed during the drag (the canvas
  opens), the first further move overwrote the width kept under the new key with a width derived from the old state.
  Fixed: a changed key ends a running drag (an effect on `storageKey`, plus a guard in the move handler for a move
  before the effect); the old key keeps the width the drag reached, the new key shows its own. Test "ends a drag when
  the storage key changes" (failed before the fix). `setWidth` called by the host still writes under the current key.
- **The per-key map: no defect.** It holds one entry per key the hook was given on this page (a host passes one per
  layout state), lives as long as the component and is not shared; a host that builds keys from unbounded values
  (a conversation id) would grow it by one number per id, harmless.
- **Every admin-tab text in `i18n-keys.json`: holds.** Every literal handed to `translateText` / `textKey` in
  `AgentAdminSettingsPane.tsx` (40 keys: section titles, row labels, choice words, notes, `Mode: %mode%`), the tab label
  `Settings` (`AgentSidePane.tsx`) and `Resize` are in the manifest with that `usedIn`; the build's `i18n-keys --check`
  keeps it so. Not keys, as expected: the resolved lines of the decision layer and the mode value come from the server,
  the model labels from the host or the client's model list, the titles of the host's `extraSections` from the host.
- **Setting state during the render on a key change:** guarded (only while the stored key differs), so it settles in
  one extra render; the ref map read in it is idempotent under a double render.

## Runs

- web `npm run typecheck`: 0 errors.
- web `npm test` (vitest): 321 files, 2862 tests, all green.
- web `npm run build` (clean, i18n-keys check, vite, tsc, package check): green.
- `ddd-knowledge-check release --since v0.35.0 --dir .`: 0 new symbols; only complaint the version (`composer.json`
  names 0.35.0 until the release bump).

## Open points

- A key switch does not call `onWidthChange` with the new key's width: a host that mirrors the width through
  `onWidthChange` while the hook keeps it should read `shownWidth` of the returned split instead. Not documented yet;
  no host is known to rely on it.
