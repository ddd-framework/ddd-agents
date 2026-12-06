# Knowledge check 0.21.4

Version: 0.21.4
Since: v0.21.3

## Changelog entries

- **Added: seam `AdminAgentConnectionsTrait::isProviderOffered()`** (400 `provider_not_offered` otherwise). —
  `ddd-module-agents-tools-specialist` references/agent-connections.md (section "Host hooks": the seam, its default,
  `requireProviderOffered()`, which routes ask it and which do not), SKILL.md (task row of the AgentConnections
  reference)
- **Fixed: a reconsent without levels failed on a level stored above today's limit.** —
  `ddd-module-agents-tools-specialist` references/agent-connections.md (the "Scopes (Google)" paragraph: lowered to
  `findHighestAllowedLevel()`, a capability allowed only at OFF left out), SKILL.md (task row of the AgentConnections
  reference)
- **Changed: `Agent.Files` is chosen for a fact a named file states.** — `ddd-module-agents-tools-specialist`
  references/agent-files-and-connected-drives.md (section "The two tool packages": the routing of `decisionCriteria`);
  the criteria themselves live in `config/app/AI/Skills/Agent/Files.md` (188 of 200 characters)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| none (no new class) | — | — |

The new PHP members (`AdminAgentConnectionsTrait::isProviderOffered()`, `AdminAgentConnectionsTrait::requireProviderOffered()`)
are named in agent-connections.md. No web export, wire field or config key changed; the error text
`provider_not_offered` is new.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description change — the tools-specialist description is at
  1018 of 1024 characters and already routes connected drives and file tools; the connections task row of its SKILL.md
  now names the offered-providers seam `isProviderOffered()` (400 `provider_not_offered`), the reconsent's levels
  lowered to the allowed level, and that a committed `publicBaseUrl` fits one host only.
- References and READMEs updated in this pass: agent-connections.md ("Host hooks": `isProviderOffered()` with its
  example, `requireProviderOffered()`, and that `connectableProviders` of the list and the Slack bot connect do not ask
  it; "Scopes (Google)": `findHighestAllowedLevel()` named; the `publicBaseUrl` sentence reworded and reflowed);
  agent-files-and-connected-drives.md (the `decisionCriteria` of `Agent.Files` for a fact a named file states).
  README.md and AGENTS.md need no change (they do not describe the connection routes' seams or the package skills'
  criteria); admin-exports / admin-views need no change (no web export or wire shape changed); the skills-and-purposes
  references describe the `decisionCriteria` format, not one skill's text.
- Stale knowledge removed: none found — no reference stated that every configured provider is always offered or that
  a reconsent asks for a stored level above the limit.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "We mount the connection routes a second time for one work context that may only connect Google — how do I refuse
    IMAP and Microsoft there without copying the start action?" -> ddd-module-agents-tools-specialist ->
    references/agent-connections.md ("Host hooks", `isProviderOffered()`).
  - "We lowered `capabilityLevelCeilings`; why did renewing a lost consent fail before, and what levels does it ask
    for now?" -> ddd-module-agents-tools-specialist -> references/agent-connections.md ("Scopes (Google)",
    `AgentConnectionConnectsService::startOAuthReconsent()`).
  - "The owner asks for a price 'laut Preisliste' and the agent answers from our database skill instead of reading
    the file — which skill decides that?" -> ddd-module-agents-tools-specialist ->
    references/agent-files-and-connected-drives.md (`Agent.Files` `decisionCriteria`).
  - "We have dev workspaces and stages with their own hosts; may we commit `publicBaseUrl`?" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md (committed values).
- Findings and fixes: the SKILL.md task row named none of the changes (added); the reference did not say which routes
  the new seam guards and which not (added), nor which limit a reconsent lowers to by name (added); no reference
  described the new `Agent.Files` routing for a fact of a named file (added).

## Open points

Not doc fixes, for the maintainer:
- Fixed before the tag: the seam is now also asked for the list's `connectableProviders`, by the connection's own
  provider before a reconsent, and for the Slack bot connect.
