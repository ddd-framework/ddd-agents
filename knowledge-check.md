# Knowledge check 0.24.0

Version: 0.24.0
Since: v0.23.2

Minor, not a patch: the change adds a value to the wire's `rootKind` (`MY_DRIVE`), a field to the drive answer
(`myDriveRootShareableAgentSpaceIds`) and a choice to the web dialog and drawer.

## Changelog entries

- **Added: the whole My Drive as one drive root.** — CHANGELOG.md (`## Unreleased`: the rule kind, its resolution, the
  listing and the search over the own corpus, new folders without a new root, only-for-me by default, the host hook
  `mayShareWholeMyDriveRoot()`, the refusals, folders of My Drive released to a space, the drive answer field, the web
  dialog and drawer, no schema change); `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md
  ("Drive roots of a connection": `addRoot()`, rule roots, "The whole My Drive as one root"; value objects table),
  references/agent-connections.md ("Drives of a connection", "Host hooks", "Tests"), references/traps.md, SKILL.md
  (routing row of Agent.Files and connected drives); `ddd-module-agents-specialist` references/admin-exports.md (the
  dialog, the rule kind type, the scope helpers).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionDriveRoot::KIND_MY_DRIVE` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AgentConnectionScopeBoundary::FOLDER_RULE_MY_DRIVE` | src/Domain/AI/Entities/Connections/AgentConnectionScopeBoundary.php | tools references/agent-files-and-connected-drives.md (the `FOLDER_RULE` line) |
| `AgentConnectionDriveRootRulesService::RULE_MY_DRIVE`, `RULES_WITH_MY_DRIVE`, `RULES_WITH_SHARED_DRIVES`, `findMyDriveItem()` | src/Domain/AI/Services/Connections/AgentConnectionDriveRootRulesService.php | tools references/agent-files-and-connected-drives.md |
| `AgentConnectionsService::mayShareWholeMyDriveRoot()` (protected hook), `hasWholeMyDriveRoot()`, `isWholeMyDriveRootShareableToAgentSpace()`, `requireWholeMyDriveRootShareableToAgentSpace()`, `requireWholeMyDriveRootAllowedByShares()`, `findWholeShareAgentSpaceIds()`, `MY_DRIVE_ROOT_NAME` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | CHANGELOG.md; tools references/agent-connections.md ("Host hooks"), references/agent-files-and-connected-drives.md |
| `MyDriveSearchingDriveAgentConnectionAdapter` (interface, `searchDriveItemsInMyDrive()`) | src/Domain/AI/Services/Connections/Adapters/MyDriveSearchingDriveAgentConnectionAdapter.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `GoogleDriveWorkspaceClient::searchDriveItemsInMyDrive()` | src/Domain/AI/Libs/Connections/Google/GoogleDriveWorkspaceClient.php | tools references/agent-files-and-connected-drives.md |
| `AdminAgentConnectionDriveRootPostRequestDto::ROOT_KIND_MY_DRIVE`; `AdminAgentConnectionDriveRootsGetResponseDto::$myDriveRootShareableAgentSpaceIds` | src/Presentation/Api/Admin/Connections/Dtos/ | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AdminAgentConnectionDrivesTrait::findMyDriveRootShareableAgentSpaceIds()` (protected) | src/Presentation/Api/Admin/Connections/AdminAgentConnectionDrivesTrait.php | tools references/agent-files-and-connected-drives.md (`myDriveRootShareableAgentSpaceIds`) |
| `./admin`: `AGENT_CONNECTION_DRIVE_RULE_WITH_ACCOUNT_LABEL`, `isAgentConnectionMyDriveShareable`, `myDriveRootShareableAgentSpaceIdsOf`; `AgentConnectionDriveRootRuleKind` gains `MY_DRIVE` | web/src/admin/connections/agent-connection-drive-scope.ts, agent-connections-types.ts | CHANGELOG.md; ddd-module-agents-specialist references/admin-exports.md |

Left out with a reason: `AgentConnectionDriveScopeService::isMyDriveRuleRoot()` is the protected check inside
`searchInsideRoots()`, named through it. The Fake adapter's `searchDriveItemsInMyDrive()` (in
`FakeDriveAgentConnectionAdapterTrait`) implements the interface for tests. The test doubles
`MyDriveSearchRecordingFakeAgentConnectionAdapter` and `DriveRootSpacesAgentConnectionsService::$myDriveRootShareableAgentSpaceIds`
live in `tests/Support/`. No config key, route, console command or server message is new; the web i18n keys are in
`web/src/i18n-keys.json`.

## Knowledge pass (a fresh session, not the one that built the change)

Pending: to be filled in by a session that did not build the change, before the tag.
