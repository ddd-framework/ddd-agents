# Knowledge check 0.21.0

Version: 0.21.0
Since: v0.20.0

## Changelog entries

- **Breaking: a release or share that names nothing releases nothing.** `releaseToAgentSpace()` (`POST
  connections/{id}/release`) without `capabilityCeilings`, or with nothing above OFF, is refused; a capability not
  named stays OFF; `setVisibility()` AGENT_SPACE needs `sharedCapabilities`; a share at the OAuth connect releases the
  picked capabilities the grant covers, each at READ; the IMAP connect sends `["MAIL"]`. — `ddd-module-agents-tools-specialist`
  references/agent-connections.md (the "Reach" bullet), SKILL.md (task row of the connections reference); the web type
  `AgentConnectionReleaseArg.capabilityCeilings` docblock
- **Added: the application's highest level per capability.** `capabilityLevelCeilings` and the adapter override
  (`AgentConnectionsConfiguration::getCapabilityLevelCeiling()`), `AgentConnectionsService::findHighestAllowedLevel()`,
  `requireLevelAllowed()`, `capCeilingsToAllowedLevels()`, `allowedLevels` in the detail, the screens' level choices. —
  references/agent-connections.md (new bullet "The application's highest level per capability", host hooks),
  references/agent-files-and-connected-drives.md (the roots-only FILES level), `ddd-module-agents-specialist`
  references/config-map.md (new `agentConnections.php` row), references/admin-exports.md (`AgentConnectionDetailResponse`
  row), SKILL.md task row of the tools-specialist
- **Added: seams of the connection routes** (`resolveConnectCapabilities()`, `resolveReconsentLevelRequests()`,
  `buildReleaseCeilings()`, `resolveSharedCapabilities()`). — references/agent-connections.md (Host hooks)
- **Fixed: a `findFiles` answer without hits was removed as an injection.** `AgentDriveFindAnswer::$guidanceLines`,
  `AgentDriveFindMcpResponseDto::setGuidanceLines()` / `buildPlatformNoteForModel()`. —
  references/agent-files-and-connected-drives.md (section findFiles: the guidance is the platform note, the result
  keeps the bare `continuation:` line)
- **Added: membership in bulk** (`findMemberAgentSpaceIds()`). — references/agent-connections.md ("Reach", Host hooks)
- **Added: `seed-fake --agentSpaceId` / `--releaseLevel`.** — `ddd-module-agents-observability-specialist`
  references/console-commands.md (command row), `ddd-module-agents-specialist` SKILL.md (command row)
- **Fixed: `viewImages` pixel cap before the read** (`requireSourcePixelsWithinCap()`). —
  references/file-sources-in-the-drive-tools.md (the numbered flow, step 4; the "size" row of "Where each check sits")
- **Changed: `Agent.Files` preloads on `AttachedFiles`, names no Documents tool.** —
  references/agent-files-and-connected-drives.md (after the package table), `ddd-module-agents-widgets-specialist`
  references/interaction-contracts.md (owner-to-agent block types, the declaring skill),
  references/widget-classes-and-wire-names.md (`AttachedFiles` row)
- **Changed (tests): class-wide hides reach the application's subclass.** — test only, no knowledge change.

## New symbols

No new class or exported web symbol (the gate counts 0). The new public methods are named in agent-connections.md
(`findHighestAllowedLevel()`, `requireLevelAllowed()`, `capCeilingsToAllowedLevels()`, `findMemberAgentSpaceIds()`,
`getCapabilityLevelCeiling()`, the four protected seams of `AdminAgentConnectionsTrait`) and
agent-files-and-connected-drives.md (`AgentDriveFindAnswer::$guidanceLines`, `setGuidanceLines()`,
`buildPlatformNoteForModel()`); the protected `requireSourcePixelsWithinCap()` in file-sources-in-the-drive-tools.md.
`AgentConnectionsConfiguration::readCapabilityLevelCeiling()` is the protected reader behind
`getCapabilityLevelCeiling()` and is not named separately. The new wire field
`AgentConnectionDetailResponse.allowedLevels` is named in admin-exports.md; `AdminAgentConnectionGetResponseDto` is
covered by the `*ResponseDto` exception.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description change — the tools-specialist description
  already routes connections, connected drives and `viewImages`; its SKILL.md task row now names "a release or share
  that names nothing is refused", `capabilityLevelCeilings`, `findHighestAllowedLevel()`, `allowedLevels` and the
  route seams.
- References and READMEs updated in this pass: agent-connections.md (Reach rewritten: releases and shares name what
  the space gets, the connect-time share, the IMAP connect, the bulk membership hook; new bullet on the application's
  limits; Host hooks with `findMemberAgentSpaceIds`, `findHighestAllowedLevel` and the four seams; Tests),
  agent-files-and-connected-drives.md (findFiles guidance as platform note; roots-only FILES level capped by the
  application; `Agent.Files` preload on `AttachedFiles`), file-sources-in-the-drive-tools.md (pixel cap before the
  read), console-commands.md and the specialist SKILL.md (seed-fake options), config-map.md (`agentConnections.php`
  row, missing before), admin-exports.md (`allowedLevels`), interaction-contracts.md and
  widget-classes-and-wire-names.md (`AttachedFiles` preloads `Agent.Files`; the owner-to-agent block types now name
  `AttachedFilesConversationWidget` beside the entity mention). Docblocks: `getEffectiveLevel()` names the
  application's limit, `buildReadCeilingsOfCapabilities()` says `setVisibility()` passes an empty list for null, the
  web type `AgentConnectionReleaseArg.capabilityCeilings` no longer says "left out = every capability, at most READ".
  README.md, web/README.md and AGENTS.md need no change (they do not describe connections, `findFiles` or
  `viewImages`).
- Stale knowledge removed: "none named = READ" and "left out, every capability at most READ, which is also what a
  share chosen at connect time gets" (agent-connections.md); "A fruitless search answers with the stop rule in its
  text" (agent-files-and-connected-drives.md); "`null` / left out = every capability, at most READ"
  (agent-connections-types.ts); "`EntityMentionConversationWidget` is the package's one such type"
  (interaction-contracts.md).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Our application must never let the agent send mail by rule or write to drives — how do I cap that for every
    connection, and only for Google?" -> ddd-module-agents-tools-specialist -> references/agent-connections.md
    (`capabilityLevelCeilings`, `adapters.GOOGLE.capabilityLevelCeilings`, `findHighestAllowedLevel()`).
  - "After the update `POST connections/{id}/release` answers 400 — what must the client send now?" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md ("Reach": `capabilityCeilings` required).
  - "Membership in our spaces is one SQL query; listing connections asks it once per space — can I batch it?" ->
    references/agent-connections.md (`findMemberAgentSpaceIds()`).
  - "The agent's findFiles answer with no hits was blocked as an injection" -> references/agent-files-and-connected-drives.md
    (findFiles: guidance is the platform note).
  - "How do I seed a FAKE connection already released to a team space for an evaluation?" ->
    ddd-module-agents-observability-specialist -> references/console-commands.md (`--agentSpaceId`, `--releaseLevel`).
- Findings and fixes: config-map.md had no row for `agentConnections.php` (added); the widgets references did not name
  `AttachedFiles` as an owner-to-agent block nor `Agent.Files` as its preloading skill (added). All other findings
  were the stale statements above, fixed in docs and docblocks.

## Open points

Not doc fixes, for the maintainer:
- Fixed before the tag: `explainLowerLevel()` names the application's limit ("this application allows X at most …")
  when it is the reason; `seed-fake --agentSpaceId` answers a refused release with an error line and exit 1.
- Kept on purpose: the next-step lines, the compute hint and the batch read hint of `findFiles` stay in the screened
  result. They carry file names and references (foreign text); in the unscreened platform note a file name could
  carry an injection past the screening. Only static guidance without file names moved.
