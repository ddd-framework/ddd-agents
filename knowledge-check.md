# Knowledge check 0.26.1

Version: 0.26.1
Since: v0.26.0

Patch: three fixes of host findings and one skill text fix. No new class, route, config key, table or column; the route
`GET …/{aiConversationId}/connections` keeps its path and wire shape (its PHP signature lost the typed connections
service parameter), `textKey()` takes an optional second argument.

## Changelog entries

- **Fixed: the live connections read of `ConnectionStatus` asks the application's connections service.** —
  `ddd-module-agents-specialist` references/override-points.md ("The mechanism": a typed injection is not the lookup;
  the route's `getAgentConnectionsServiceOfConversationRoutes()`)
- **Fixed: Markdown list styles no longer reach into widgets.** — `ddd-module-agents-widgets-specialist`
  references/interaction-contracts.md ("Times in the chat and the host's look": `data-agents-widget-root`)
- **Fixed: `i18n-keys.json` lists the plain key of widget texts that an admin screen also asks with a context.** —
  `web/README.md` (texts section: a marker no translate call reaches, `textKey(key, context)`); CHANGELOG.md host step
- **Fixed: the agent loads the contacts skill for a person's address.** — `ddd-module-agents-tools-specialist`
  references/agent-connections.md ("Routing between the sub-skills"); `ddd-module-agents-skills-and-purposes-specialist`
  references/writing-good-agent-skills.md (shared words between sub-skills, no sibling's tool in a body)
- **Changed: the `ConnectionStatus` layout.** — `web/src/widgets/ConnectionStatusConversationWidget/ConnectionStatusConversationWidget.md`
  (Description: blocked step and overview); `ddd-module-agents-widgets-specialist`
  references/widget-classes-and-wire-names.md (the `ConnectionStatus` row); CHANGELOG.md host step
- **Fixed: the hour axis of `CalendarFreeSlots` no longer breaks a label.** — CSS only, no knowledge change
- **Docs: `MailThread` and `CalendarAgenda` name their canvas.** — the two widget docs' frontmatter

## New symbols

None: the new protected method `getAgentConnectionsServiceOfConversationRoutes()` of `AgentConversationConnectionsTrait`
is named in references/override-points.md; the wrapper attribute `data-agents-widget-root` in
references/interaction-contracts.md. The test fixtures (`ApplicationShareRulesAgentConnectionsService`,
`AgentConversationConnectionsFixtureController`) live in `tests/Presentation/Api/Agents/Conversations/`.

## Knowledge pass (a fresh session, not the one that built the change)

- Version 0.26.1, since v0.26.0 (commits `ba9d2dcf`, `013c3662`, `7530578c`, `b62757e1`; the skill text fix of this
  pass on top). Read: `git diff v0.26.0..HEAD` with focus on the CSS exclusion, the i18n generator and the route; then
  the changelog, references/override-points.md, references/interaction-contracts.md and `web/README.md` as the host
  developer reads them.
- Checks run: `vendor/bin/phpunit` green (9602 tests, 346 skipped, the skill lint included); web `pnpm typecheck`
  green, vitest green (299 files, 2674 tests), `node scripts/i18n-keys.mjs --check` fresh (2351 keys) on two runs and
  after a rewrite (no diff); `ddd-knowledge-check release --since v0.26.0` reports only the version of
  `composer.json` (0.26.0 until the release).
- Verified against the code:
  - Route: `getConversationConnections()` still calls `authorizeConversationAccess()` and `findVisibleConversation()`
    before any read, refuses a viewer without an account, and returns the same DTO from `buildStatusViews()` with the
    same reach; only the service lookup moved into `getAgentConnectionsServiceOfConversationRoutes()`. No other route
    or tool of the package takes `AgentConnectionsService` as a typed parameter.
  - CSS: `.agents-markdown ul:not(:where([data-agents-widget-root] *))` keeps (0,1,1); a plain reply's lists match, a
    widget's lists inside a reply do not. Markdown a widget renders (a mail body) is inside the widget root, so the
    outer and its own `.agents-markdown` rules skip it, and `:where([data-agents-widget-root]) .agents-markdown ul`
    (0,1,1) styles it; `li > ul` (0,1,2) still outranks the list margin, `> :first-child` / `> :last-child` (0,2,0)
    still clear it. Only `ConversationWidgetHost` renders widgets inside a reply, and it carries the attribute.
  - Generator: each of the 34 keys that gained `""` traced to its marker; every table is translated without a context
    (`texts.translate(...)`, `translateWithChatTexts`, button and field children), including the ladder labels of
    `ConnectionLevelLadder`, so no key is false. A marker reached through a variable (`Confirm %count% selection`) keeps
    only its call's contexts.
- Read as the host developer: missing was the skill text fix (CHANGELOG entry with the host step for a host's own copy
  of the three files) and the routing rule between the connection sub-skills. Added.
- Skills new or updated, their `description` triggers: no skill `description` changed. The agent skills
  `Agent.Connections.Contacts` (decisionCriteria and description in all three variants), `Agent.Connections.Mail`
  (body and descriptions) and `Agent.Connections.Overview` (sub-skill order, description) changed.
- References and READMEs updated in this pass: CHANGELOG.md (`## Unreleased`: the contacts routing entry); tools
  references/agent-connections.md ("Routing between the sub-skills"); skills-and-purposes
  references/writing-good-agent-skills.md (shared words between sub-skills; never a sibling's tool in a body).
- Stale knowledge removed: none found.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Our own connections service subclass is ignored by the ConnectionStatus widget." -> ddd-module-agents-specialist
    -> references/override-points.md (a typed injection is not the lookup).
  - "The agenda widget shows numbers in front of each event." -> ddd-module-agents-widgets-specialist ->
    references/interaction-contracts.md (`data-agents-widget-root`).
  - "Our text export lacks the plain key of `Calendar` in the connection widgets." -> `web/README.md` (texts section,
    `textKey(key, context)`).
  - "The agent opens the mail skill when asked for someone's address." -> ddd-module-agents-tools-specialist ->
    references/agent-connections.md ("Routing between the sub-skills").
- Findings for the code, none blocking:
  - The parent's `Overview.md` description now names one sub-skill topic as an intent ("a person's e-mail address or
    phone (contacts)"); within the rule "the root's line names intents, never a sub-skill".
  - The route's PHP signature lost a parameter: a host that calls or overrides the trait method itself must adapt;
    named in the changelog, not a wire change.

## Changed after the pass

Three widget fixes landed after the knowledge pass above, not read by it: the `ConnectionStatus` layout (blocked
connection as its own head with the buttons its status allows, the overview with one Settings and a footnote; new i18n
keys, removed title keys), the non-wrapping hour labels of `CalendarFreeSlots`, and the `canvas` field in the docs of
`MailThread` and `CalendarAgenda`. Their knowledge: the widget doc of `ConnectionStatus`, the `ConnectionStatus` row of
references/widget-classes-and-wire-names.md and the CHANGELOG entries. No new class, route or wire field; the
overview's footnote is derived from the existing `lowerLevelNote` and the levels here (the wire carries no
"read-only in this conversation" flag).
