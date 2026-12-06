# Knowledge check 0.22.0

Version: 0.22.0
Since: v0.21.6

## Changelog entries

- **Host steps (resolveDrivePath parameter, connection tool declarations, lint of the rendered skill, overlay
  removal) and Modules (ddd-agent-sandbox conflict patch).** — CHANGELOG.md (`## Unreleased`, first two entries);
  `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md (section "Named mounts": a
  subclass adds the third parameter), references/agent-connections.md (a host's own connection package declares its
  tools, an undeclared tool is never dropped; the overlay requiring a right nobody holds goes);
  `ddd-module-agents-skills-and-purposes-specialist` references/skill-file-format.md (a host lint reads
  `getAISkillByName()`, never the raw file); README.md ("Per tool, by name": a tool above the ceiling needs no
  overlay)
- **Added: named mounts — a space the call names but did not mount.** — `ddd-module-agents-tools-specialist` SKILL.md
  (description: "named mounts"; Drive mounts: `AgentDriveNamedMountFinder`, `findNamedMountOfCall()`),
  references/agent-files-and-connected-drives.md (port row `AgentDriveNamedMountFinder`; section "Named mounts":
  `resolveDrivePath($agentDriveMounts, $argument, $callProvenance)`, the order of the stores, the mount joining the
  call, the tools that pass the call and those that do not, eval workspace read-only unless `writableMounts`,
  `getEffectiveWriteMode()`, `method_exists` compatibility; places of `in`: a name nothing matches is asked of the
  stores)
- **Added: skill passages gated on an offered tool.** — `ddd-module-agents-skills-and-purposes-specialist` SKILL.md
  (description: "ifToolOffered passages"; task row "Write a skill file"), references/skill-file-format.md (section
  "Passages gated on an offered tool": syntax, every named tool offered, else and nesting, markers on their own line or
  inside a line, `renderToolGatedPassages()` after the persona step, what is not applied — flags and rights —, the
  lint's `findMarkerProblems()`, frontmatter and purpose files)
- **Changed: the connection skills name no tool the ceiling hides.** — `ddd-module-agents-tools-specialist`
  references/agent-connections.md ("The skill prose follows": which passage of Documents, Files, Mail, Calendar,
  Contacts, Chat, Overview and Agent.Files is gated); skill-file-format.md (the Documents example)
- **Changed: a connection tool above the application's ceiling is not offered.** — `ddd-module-agents-tools-specialist`
  SKILL.md (description: "tools over capabilityLevelCeilings"; AgentConnections task row:
  `#[AgentConnectionToolOperation]`), references/agent-connections.md ("Tools above the application's ceiling are not
  offered": declaration, needed level, `ToolDefinitions::forPackages()` / `withoutToolsAboveCapabilityLevelCeilings()`,
  a skill left without tools, only the application-wide ceiling, `applyCapabilityLevelCeilings: false`,
  `requireOperationWithinToolDeclaration()`); `ddd-module-agents-skills-and-purposes-specialist`
  references/gating-by-entitlements-and-rights.md (row "the application's connection ceilings");
  `ddd-module-agents-specialist` references/config-map.md (row `agentConnections.php`); config/app/AI/agentConnections.php
  (comment of `capabilityLevelCeilings`); README.md ("Per tool, by name")
- **Added: eval requirement `usableAgentConnection`.** — `ddd-module-agents-observability-specialist` SKILL.md (task
  row "Write an evaluation case": `requires: ["usableAgentConnection"]`, `connectionNotAvailable`),
  references/evaluation-fixtures.md (case key `requires`: the module's own name, the reason, checked after the
  application's hook, the hook's reason wins)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionToolOperation` | src/Domain/AI/Entities/Connections/AgentConnectionToolOperation.php | agent-connections.md, gating-by-entitlements-and-rights.md, config-map.md, tools SKILL.md, README.md |
| `AISkillToolGatedPassages` | src/Domain/AI/Entities/Skills/AISkillToolGatedPassages.php | skill-file-format.md |
| `AgentDriveNamedMountFinder` | src/Domain/AI/Services/Drives/AgentDriveNamedMountFinder.php | agent-files-and-connected-drives.md, tools SKILL.md |

New PHP members (no further class): `AgentEvalCase::REQUIREMENT_USABLE_AGENT_CONNECTION` and
`requiresUsableAgentConnection()`, `AgentEvalNotApplicableReason::REASON_CONNECTION_NOT_AVAILABLE`,
`ToolDefinitions::withoutToolsAboveCapabilityLevelCeilings()` and the parameter `applyCapabilityLevelCeilings` of
`forPackages()`, `MCPTool` / `ToolDefinition` `$connectionCapability` and `$connectionNeededLevel` (hidden, never on
the wire), `AISkill::isEmptiedByCapabilityLevelCeilings()`, `AISkills::filterByCapabilityLevelCeilings()`,
`AISkillsService::renderToolGatedPassages()` and `findOfferedToolNamesAmong()`,
`AgentDriveStoresService::findNamedMountOfCall()` and the third parameter of `resolveDrivePath()`,
`AgentConnectionsBaseMCPPackage::requireOperationWithinToolDeclaration()`; named in the references above or the
changelog. New offer step `capabilityLevelCeilings` (`OfferedSkillCatalog::$rejectedSkillNamesByStep`). No config key,
wire field, route or web export changed (`web/` untouched).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: `ddd-module-agents-tools-specialist` now names "named mounts"
  and "tools over capabilityLevelCeilings" (1020 characters); `ddd-module-agents-skills-and-purposes-specialist`
  already names "ifToolOffered passages"; `ddd-module-agents-observability-specialist` routes eval case keys (no
  description change).
- References and READMEs updated in this pass: CHANGELOG.md (host steps, sandbox conflict patch); README.md (a tool
  above the ceiling needs no overlay); agent-files-and-connected-drives.md (places of `in` point to "Named mounts");
  config-map.md (row `agentConnections.php`); observability SKILL.md (task row of evaluation cases). web/README.md
  needs no change (no web change).
- Stale knowledge removed: none found; the restricted-capabilities and offer-step descriptions already include the new
  step.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "We set `capabilityLevelCeilings` FILES => READ, but the agent still lists `trashDriveItem` as restricted for the
    user — how do we hide it?" -> ddd-module-agents-tools-specialist -> references/agent-connections.md ("Tools above
    the application's ceiling are not offered", `#[AgentConnectionToolOperation]`).
  - "Our own connection package's write tool is still offered under the ceiling." -> ddd-module-agents-tools-specialist
    -> references/agent-connections.md (declare the tool; an undeclared tool is never dropped).
  - "A skill sentence names a tool that this application never offers — how do I write an alternative?" ->
    ddd-module-agents-skills-and-purposes-specialist -> references/skill-file-format.md ("Passages gated on an offered
    tool").
  - "Our lint of the skill files flags `editGoogleDoc` although the model never sees it." ->
    ddd-module-agents-skills-and-purposes-specialist -> references/skill-file-format.md (read `getAISkillByName()`).
  - "The agent writes `drivespaces/Archive/…` for a space that exists but is not mounted, and gets 'names no mounted
    space'." -> ddd-module-agents-tools-specialist -> references/agent-files-and-connected-drives.md ("Named mounts",
    `AgentDriveNamedMountFinder`).
  - "An eval case about the mailbox fails in a space without a connection; it should be skipped." ->
    ddd-module-agents-observability-specialist -> references/evaluation-fixtures.md (`requires:
    ["usableAgentConnection"]`).
- Findings and fixes: the changelog named the host steps only inside the entries and the sandbox conflict patch not at
  all (a "Host steps" and a "Modules" entry added); it did not say that an undeclared tool of a host package stays
  offered (added); the tools specialist's description named neither named mounts nor the ceiling (added); README.md
  did not tell a host that the overlay workaround is unnecessary (added); the places of `in` did not point to the
  named-mount lookup, the config map and the eval task row did not name the new behaviour (added).

## Open points

Not doc fixes, for the maintainer:
- `AISkill.php:777-784` (`isEmptiedByCapabilityLevelCeilings()`), called per skill by `AISkills::filterByCapabilityLevelCeilings()`
  (`AISkills.php:212`) in every offer and `AIConversationEntitlement::filterSkills()`, and again per skill in
  `buildRestrictedCapabilitiesMarkdown()` (`AISkills.php:241`): each call clones the memoised catalog twice and reads
  `AgentConnectionsConfiguration::current()`. Correct, but repeated per skill per turn; a per-process memo keyed by the
  package list and the ceilings would remove it if profiling shows the cost.
- `AgentConnectionsBaseMCPPackage.php:105-113`: the declaration lookup uses the `$toolName` passed to
  `createOperation()`; a step whose tool name is not the method name finds no declaration and is not checked (silently).
  All shipped packages pass the method name; worth a test or a check that the name is a `#[MCPTool]` method.
- `AgentDriveStoresService.php:307`: a named mount is asked only when `$callProvenance` is passed; a caller on the
  old two-argument signature (e.g. a store module resolving a workspace path) keeps the refusal, by design. A dependent
  module that resolves a path the model wrote should pass the call.
- Verified: every tool named by an `ifToolOffered` marker in `config/` is an `#[MCPTool]` method of the package; every
  call of `resolveDrivePath()` in `src/` passes the call's provenance; `knowledge-check` coverage names the three new
  classes.
