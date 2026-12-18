# Knowledge check 3.5.0

Version: 3.5.0
Since: v3.4.2

## Changelog entries

- feat(web): `belowHeader?` on the admin list screens that draw their own page head (`AgentConversationsScreen`, `AgentVoiceCallsScreen`, `AgentControlPanelScreen`, `AgentQualityScreen`, `AgentSkillCatalogScreen`): a node drawn under the head, before the screen's own content (`[data-slot="screen-below-header"]`). A host puts its route tabs there instead of stretching `description`. The admin views reference documents the recommended menu of the agent (Conversations and Tasks with route tabs under the head). — skill `ddd-module-agents-specialist` › references/admin-views.md › "The page head and the agent's menu" (the prop, its slot, route tabs never in `description`, the recommended menu table, a control centre without `schedulesApi` shows no schedules tab), SKILL.md (the admin-views routing row names the page head and the menu, added by the knowledge pass); web/README.md › "The agent's admin views" (the paragraph after the skill catalog example; the prop lists of `AgentVoiceCallsScreen` and `AgentSkillCatalogScreen` name `belowHeader?`, added by the knowledge pass)
- fix(web): the column chooser's "Columns" and "Shown columns" (context `agent-conversation-column`), and "Sorted by" and "leave as it is" now carry their context as a literal: a host's text export did not see a context held in a constant, so these texts stayed English. `_i18n-keys.spec.ts` refuses a literal key with a constant context. — web/README.md › "Texts and translations" (the rule: a literal key's context is a literal too, never a constant, a host's text export cannot see it; the spec refuses such a call; added by the knowledge pass, the section named only `textKey()` for keys the generator cannot see). The manifest `i18n-keys.json` now lists the contexts of these keys; hosts re-run their text export, no code change
- fix(web): typecheck with DOMPurify 3.5 (its fragment is typed nullable; an SVG that parses to nothing shows nothing). — no knowledge change: an internal type guard in `sanitizeSvgMarkup` with no new surface; skill `ddd-module-agents-widgets-specialist` › references/composed-view-node-types.md (the `Svg` node: "a sanitised vector graphic") still holds; the `dompurify` peer range `^3.4.0` in web/package.json already admits 3.5

## New symbols

None: no public symbol is new since v3.4.2 (`belowHeader?` is a prop of existing TypeScript screens; the PHP side is unchanged).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: updated `ddd-module-agents-specialist`
  (references/admin-views.md with the change; by the knowledge pass the SKILL.md routing row of admin-views.md now
  also names "the page head of the list screens (`belowHeader`, route tabs) and the recommended menu of the agent").
  The description already routes the topic: "./admin screens (control panel, …, quality, schedules, …, skill
  catalog …)" and "Use when … mounting an agent admin screen". No new skill.
- References and READMEs updated: admin-views.md and web/README.md with the change; by the knowledge pass the
  props lists of `AgentVoiceCallsScreen` and `AgentSkillCatalogScreen` in web/README.md, which listed `title?`,
  `description?`, `headerActions?` but not the new prop, now name `belowHeader?`; web/README.md › "Texts and
  translations" now states the literal-context rule (the only place that teaches how the package's keys reach the
  manifest; the skills only point hosts at `i18n-keys.json`, checked with a search for "i18n-keys" in .claude/skills). The other three screens have no
  props list in the README (checked). README.md and AGENTS.md of the PHP side name neither the screens' props nor
  DOMPurify (checked); no change.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. No text advises putting route tabs or navigation into `description` (checked admin-views.md and
  web/README.md). The menu table's claims hold against the code: `AgentControlPanelScreen` shows the schedules tab
  only with `schedulesApi`; `AgentSchedulesPanel` is exported from the admin entry; `EntityTabs` is the page-tabs
  component of `@mgamadeus/ddd-admin-ui/page` the screens already use. No text says a constant context is fine:
  `AGENT_CONNECTION_SLACK_CONTEXT` (admin-views.md › Slack) names the context's value for hosts, and the package's own
  calls with a constant context take keys from `textKey()` tables, whose markers carry the context literally. No text describes the SVG sanitizer's
  behaviour on an empty parse.
- ddd-standards: no token, link or HMAC format, no secret, no env variable, no new setting. Untrusted input: SVG markup
  still goes through the existing DOMPurify sanitizer; the guard only returns no markup when nothing parsed.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Where do I put route tabs (mine / all / Slack / calls) on the agent's conversations screen without stuffing them
    into the description?" → `ddd-module-agents-specialist` (references/admin-views.md › "The page head and the
    agent's menu": `belowHeader`, `[data-slot="screen-below-header"]`).
  - "How should the agent's admin menu be laid out — where do schedules and mandates go?" →
    `ddd-module-agents-specialist` (references/admin-views.md: the recommended menu; Tasks with
    `AgentSchedulesPanel`, a control centre without `schedulesApi` shows no schedules tab).
  - "Our text export lists 'Columns' and 'Sorted by' of the agent's conversations screen without a context, so they
    stay English. Why?" → web/README.md › "Texts and translations" (the literal-context rule) reached through
    `ddd-module-agents-specialist` (admin-views.md: texts are keys of `i18n-keys.json`); fixed in 3.5.0, hosts re-run
    their export.
  - "The web package fails to typecheck after DOMPurify 3.5: the sanitized fragment is possibly null." → changelog
    3.5.0 (fixed in the package; no host action).
