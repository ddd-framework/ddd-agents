# Knowledge check 0.26.1

Version: 0.26.1
Since: v0.26.0

Patch: three fixes of host findings. No new class, route, config key, table or column; the route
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

## New symbols

None: the new protected method `getAgentConnectionsServiceOfConversationRoutes()` of `AgentConversationConnectionsTrait`
is named in references/override-points.md; the wrapper attribute `data-agents-widget-root` in
references/interaction-contracts.md. The test fixtures (`ApplicationShareRulesAgentConnectionsService`,
`AgentConversationConnectionsFixtureController`) live in `tests/Presentation/Api/Agents/Conversations/`.

## Knowledge pass (a fresh session, not the one that built the change)

Pending: to be done by another session before the tag (diff `v0.26.0..HEAD`, the host developer's reading of the
override-points and interaction-contracts references, the web README's texts section and the changelog, trigger
questions, findings).
