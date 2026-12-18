# Knowledge check 3.5.1

Version: 3.5.1
Since: v3.5.0

## Changelog entries

- fix(web): `belowHeader` sits where admin-ui's `PageFrame` puts its own on every screen: 12 px under the page head and 24 px over the screen's first block. In 3.5.0 the voice calls, quality, control centre and skill screens drew it 24 px under the head (the screen's spacing instead of the frame's offset), and the conversations screen left only 12 px over its tiles; route tabs moved by 12 px between a host's `PageFrame` pages and these screens. Internal `ScreenHead` (`[data-slot="screen-head"]`) wraps the head and the block. — skill `ddd-module-agents-specialist` › references/admin-views.md › "The page head and the agent's menu" (the slot is placed like `PageFrame`'s `belowHeader` on every screen: 12 px under the head, 24 px over the screen's first block, so route tabs keep their place between a host's `PageFrame` pages and the packaged screens); web/README.md › "The agent's admin views" (the `belowHeader?` paragraph after the skill catalog example names the same geometry). `ScreenHead` is internal (not exported from any entry, checked in web/src/entries/), so no knowledge names it beyond the changelog; hosts change nothing

## New symbols

None: no public symbol is new since v3.5.0 (`ScreenHead` and `SCREEN_BELOW_HEADER_CLASS` in web/src/admin/shared/ScreenHead.tsx are internal, not exported from `./admin` or any other entry; the PHP side is unchanged).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: updated `ddd-module-agents-specialist`
  (references/admin-views.md with the change). The SKILL.md routing row of admin-views.md already names "the page head
  of the list screens (`belowHeader`, route tabs) and the recommended menu of the agent"; the description routes the
  topic ("./admin screens …", "Use when … mounting an agent admin screen"). No new skill, no description change.
- Geometry checked against the code (`@mgamadeus/ddd-admin-ui` 0.21.0 in web/node_modules, Tailwind 4):
  - `PageFrame` renders `PageHeader` (whose root carries `mb-6`, 24 px) and then `belowHeader` in a
    `-mt-3 mb-6` wrapper: 12 px under the head, 24 px over the children.
  - `ScreenHead` (voice calls, quality, control centre, skill catalog): without `belowHeader` it returns the head alone
    (unchanged layout); with it, a `flex flex-col mb-6` box holds the head (its `mb-6` does not collapse in a flex
    column) and `[data-slot="screen-below-header"]` with `-mt-3`: 12 px under the head, 24 px to the next block. The
    box's `mb-6` wins over the containers' `space-y-4` / `space-y-6` (Tailwind 4 puts `space-y` in a zero-specificity
    `:where()` rule on the margin-block-end), so the first block sits 24 px below on every screen.
  - `AgentConversationsScreen` is an `EntityListPage` (`PageFrame` underneath): the frame's own wrapper gives the
    12 px under the head; the host's block now carries `mb-6` before the metric tiles (24 px), where 3.5.0 had it inside
    the tiles' `space-y-3` (12 px). This screen does not use `ScreenHead`, so it has no `[data-slot="screen-head"]`;
    the knowledge names only `[data-slot="screen-below-header"]`, which all five screens carry. Covered by
    web/src/admin/shared/_ScreenHead.spec.tsx.
- References and READMEs updated: admin-views.md and web/README.md with the change. The props lists in web/README.md
  (`AgentVoiceCallsScreen`, `AgentSkillCatalogScreen`) already name `belowHeader?` (3.5.0); the geometry is stated once,
  in the paragraph on the five screens. README.md and AGENTS.md of the PHP side name no screen props (checked); no
  change.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. No text states another offset for the slot (searched `belowHeader`, `screen-below-header`, `screen-head`
  across all .md files of the repository outside node_modules: only admin-views.md, web/README.md, SKILL.md's routing
  row and the changelog, all consistent). No other package's knowledge describes these screens' head.
- ddd-standards: no token, link or HMAC format, no secret, no env variable, no new setting. Untrusted input: not
  touched (layout only).
- Trigger questions (a fresh session picks the right skill):
  - "Our route tabs jump by 12 px between our own `PageFrame` pages and the agent's voice calls / quality screens —
    where should `belowHeader` sit?" → `ddd-module-agents-specialist` (references/admin-views.md › "The page head and
    the agent's menu": placed like `PageFrame`'s `belowHeader`, 12 px under the head, 24 px over the first block; fixed
    in 3.5.1, hosts update the package, no code change).
  - "On the agent's conversations screen the tabs I pass in `belowHeader` crowd the metric tiles." →
    `ddd-module-agents-specialist` (same section; 3.5.1 leaves 24 px over the tiles).
