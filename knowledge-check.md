# Knowledge check 0.21.3

Version: 0.21.3
Since: v0.21.2

## Changelog entries

- **Added: seam `AdminAgentConnectionsTrait::resolveConnectShareTarget()`** (returns `AgentConnectionShareTarget`). —
  `ddd-module-agents-tools-specialist` references/agent-connections.md (section "Host hooks": the seam, its default,
  fix / create / refuse; the levels paragraph on a share chosen at connect time), SKILL.md (task row of the
  AgentConnections reference)
- **Changed: a reconsent of a disconnected connection is refused** (409 `connection_revoked`), and a reconsent without
  `requestedLevels` asks again for the current levels above OFF (400 when none). — `ddd-module-agents-tools-specialist`
  references/agent-connections.md (the "Scopes (Google)" paragraph; "Host hooks" at `resolveReconsentLevelRequests()`),
  SKILL.md (task row of the AgentConnections reference)
- **Added: `AgentConnectionsService::findAddressesOfConnection()` / `findAccountLinksOfConnection()`**, the trait's
  `findRowsOfConnection()` deprecated. — `ddd-module-agents-tools-specialist` references/agent-connections.md (section
  "Host hooks"), SKILL.md (task row of the AgentConnections reference)
- **Fixed: a PHP notice "Only variables should be passed by reference" in every connection detail.** — no knowledge
  change (no behaviour a host or reader acts on)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionShareTarget` | `src/Domain/AI/Entities/Connections/AgentConnectionShareTarget.php` | `ddd-module-agents-tools-specialist` references/agent-connections.md ("Host hooks") |

The new PHP members (`AdminAgentConnectionsTrait::resolveConnectShareTarget()`,
`AgentConnectionShareTarget::of()`, `AgentConnectionsService::findAddressesOfConnection()`,
`AgentConnectionsService::findAccountLinksOfConnection()`) are named in agent-connections.md. No web export, wire field
or config key changed.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description change — the tools-specialist description is at
  1018 of 1024 characters and already routes connected drives; the connections task row of its SKILL.md now names the
  share-target seam `resolveConnectShareTarget()`, the refused reconsent of a disconnected connection (409
  `connection_revoked`) and the renewal of the current levels, and the detail's reads (`findAddressesOfConnection()`).
- References and READMEs updated in this pass: agent-connections.md ("Scopes (Google)": the reconsent rules incl. 400
  when no level is above OFF, and that the web's reconnect is a new connect; the levels paragraph: a share chosen at
  connect time comes from the request or the seam and is still checked by `resolveShareTarget()`; "Host hooks": the
  seam's default and `AgentConnectionShareTarget::of()`, an empty `resolveReconsentLevelRequests()` asks again for the
  current levels, the detail reads without rights and `findRowsOfConnection()` is deprecated; paragraphs reflowed).
  CHANGELOG.md: the 400 for a reconsent without levels on a connection with none above OFF. README.md and AGENTS.md
  need no change (they do not describe the connection routes' seams); admin-exports / admin-views need no change (no
  web export or wire shape changed).
- Stale knowledge removed: none found — no reference stated that a reconsent of a disconnected connection works or that
  an empty reconsent asks for nothing.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Every work context of our app has its own agent space — how do I make a new Google connect always share into the
    context's space, or refuse it when the context already has one, without copying the start action?" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md ("Host hooks",
    `resolveConnectShareTarget()` returning `AgentConnectionShareTarget`).
  - "The provider lost the consent of a connection; can I renew it without naming levels, and why does the reconsent
    of a disconnected connection answer 409 `connection_revoked`?" -> ddd-module-agents-tools-specialist ->
    references/agent-connections.md ("Scopes (Google)", `AgentConnectionConnectsService::startOAuthReconsent()`).
  - "My host controller test replaces services; where does the connection detail read addresses and account links?"
    -> ddd-module-agents-tools-specialist -> references/agent-connections.md ("Host hooks",
    `AgentConnectionsService::findAddressesOfConnection()`).
- Findings and fixes: the reference did not say where the share chosen at connect time comes from now (added), nor
  the 400 for an empty reconsent of a connection without levels above OFF (added, also to the changelog), nor that an
  empty `resolveReconsentLevelRequests()` now means the current levels (added); the SKILL.md task row named none of
  the three changes (added). The web client (`web/src/admin/connections`) relies on neither case: its reconnect is a
  new connect (`connect.start` with `reconnectOf`), and every `connect.extend` call sends at least one level.

## Open points

Not doc fixes, for the maintainer:
- The request DTO docblock of `requestedLevels` (`AdminAgentConnectionOAuthStartPostRequestDto`, line 34) still reads
  "the levels to set once the provider granted their scopes" and does not say that an empty list asks again for the
  current levels; the OpenAPI text therefore omits it.
- `findRowsOfConnection()` (deprecated) has no caller left in `src/`; it can go with the next minor.
- A 409 `connection_revoked` would reach the web as a generic submit error (no dedicated text); the web does not
  start a reconsent of a REVOKED connection today.
