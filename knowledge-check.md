# Knowledge check 0.23.2

Version: 0.23.2
Since: v0.23.1

## Changelog entries

- **Added: the level of a share is a host hook.** — CHANGELOG.md (`## Unreleased`: the hook
  `buildShareCeilingsOfCapabilities()`, its READ default, the clamp `buildCappedShareCeilingsOfCapabilities()` to the
  connection's own level, both share paths, the connect-time share staying READ on a new connection, who answers an
  approval in the shared space, the web dialog text); `ddd-module-agents-tools-specialist` references/agent-connections.md
  (section "Share ceilings (0.23.2)" with the override example; "Rules the code keeps" › Reach; "Host hooks"; "Tests"),
  SKILL.md (routing row of AgentConnections).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionsService::buildShareCeilingsOfCapabilities()` (protected hook) | src/Domain/AI/Services/Connections/AgentConnectionsService.php | CHANGELOG.md; tools references/agent-connections.md ("Share ceilings", "Host hooks", "Reach"); tools SKILL.md |
| `AgentConnectionsService::buildCappedShareCeilingsOfCapabilities()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | CHANGELOG.md; tools references/agent-connections.md ("Share ceilings", "Reach") |
| `AgentConnectionConnectsService::shareConnectionChosenAtConnect()` (protected) | src/Domain/AI/Services/Connections/AgentConnectionConnectsService.php | CHANGELOG.md; tools references/agent-connections.md ("Reach") |

Left out with a reason: `AgentConnectionsService::findShareableLevelsOfCapabilities()` is the protected validation
both `buildReadCeilingsOfCapabilities()` and `buildCappedShareCeilingsOfCapabilities()` share (the connection's level
per named capability, the refusals unchanged), named through them. The test doubles
`LiftedShareCeilingsAgentConnectionsService` and `InMemoryPermissionsAgentConnectionConnectsService::shareConnectionChosenAtConnectForTest()`
live in `tests/Support/`. No class, config key, route, console command, server message or web export is new; `web/` is
unchanged (its sharing dialog text "for reading only" is the package default, see the reference).

## Knowledge pass (a fresh session, not the one that built the change)

- Checked: the uncommitted diff (AgentConnectionsService.php, AgentConnectionConnectsService.php,
  AdminAgentConnectionsTrait.php, AdminAgentConnectionSettingsPostRequestDto.php, the new test and doubles) against
  the code around it: `setVisibility()` -> `buildCappedShareCeilingsOfCapabilities()` -> the hook, clamped per named
  capability with `lowerLevel()` to the connection's level capped by `findHighestAllowedLevel()`; an added capability
  is ignored (the loop runs over the named ones), OFF drops out of `fromLevelsByCapability()`, an empty result throws;
  `shareConnectionChosenAtConnect()` runs after `ensurePermissions()` and the reconsent levels and calls `setVisibility()`
  through the container service; `getEffectiveLevel()` takes the lower of the connection's level and the stored
  ceiling; `runOutwardStep()` (attended consent through `OwnerConsentsService`, unattended approval request) and
  `mayApprove()` (the requesting account, or an account at WRITE_WITH_APPROVAL or higher across its member spaces).
  The CHANGELOG entry and "Share ceilings (0.23.2)" are true to the code, with two gaps fixed below. The new test
  `AgentConnectionShareCeilingsHookTest` passes (6 tests).
- Read as the host developer: the signature, the default, the clamp and a full override example are in one section;
  the class to extend and the namespaces of the types the example uses were missing (added), and the pointer to the
  override rule named a section that is called "Overrides by same-path subclass" (fixed).
- Skills new or updated, their `description` triggers: no description changed; the tools skill description already
  routes "connected drive", "capabilityLevelCeilings" and AgentConnections; its routing row now names the hook.
- References and READMEs updated in this pass: references/agent-connections.md ("Share ceilings": the reconnect
  exception at connect time, the class and namespaces of the override, the SEND_BY_RULE paragraph, the section name
  of the override rule); CHANGELOG.md (`## Unreleased`: the reconnect exception and the SEND_BY_RULE sentence). No
  README names share levels.
- Stale knowledge removed: none found; `grep -R` over every skill directory finds no other text that caps a share at
  READ (the drive-root releases in references/agent-files-and-connected-drives.md are a separate path with their own
  `filesLevel`). The web dialog text "for reading only" stays the package default and the reference says so.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Members of a shared space should draft and file mails through a shared mailbox, but the share always gives READ —
    how does the application lift it?" -> ddd-module-agents-tools-specialist -> references/agent-connections.md
    ("Share ceilings (0.23.2)").
  - "We lifted mail to WRITE_WITH_APPROVAL for shared spaces — who approves a write the agent makes there at night?" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md ("Share ceilings", "Who says yes to a write
    in the shared space").
- Findings and fixes: (1) "a new connection starts at READ, so a lifted share chosen at connect stays READ" holds for a
  new row only: a connect of an external account the owner already connected continues the existing row with its
  levels, so the lifted level applies at once (added to the reference and the changelog). (2) The "who says yes"
  paragraph covered approval levels only; a hook that answers SEND_BY_RULE lets rule-covered steps (no recipients,
  e.g. a file write, or internal recipients only) run without anyone's yes, also in the shared space and unattended
  (added). (3) The override example lacked the class to extend and its imports (added). No untrue claim about
  `mayApprove()`, the attended consent or the clamp.
