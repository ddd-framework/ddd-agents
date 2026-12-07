# Knowledge check 0.25.0

Version: 0.25.0
Since: v0.24.1

Minor, not a patch: a new value of the wire's connection `status` (`GRANT_REVOKED`), new fields on the connection
summary, the drive roots and the drive answer, a new route and a new optional mutation hook of the web api.

## Changelog entries

- **Added: a refused grant is its own state, `GRANT_REVOKED`.** — CHANGELOG.md (`## Unreleased`);
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Connection board: revoked grants, main
  connection, levels as data", "Tests"); `ddd-module-agents-specialist` references/admin-exports.md
  (`AgentConnectionStatus`, `AGENT_CONNECTION_RECONNECT_STATUSES`, `needsAgentConnectionReconnect`, `AGENT_CONNECTION_STATUS`).
- **Added: the main connection of a capability in an agent space.** — CHANGELOG.md; references/agent-connections.md
  ("Connection board …"); references/agent-files-and-connected-drives.md ("Where a root lies": `mainFilesAgentSpaceIds`);
  references/admin-exports.md (`AgentConnectionMainMark`, `AgentConnectionCapabilityCeiling`,
  `agentConnectionMainCapabilitiesIn`).
- **Added: the levels as data.** — CHANGELOG.md; references/agent-connections.md ("Connection board …");
  references/admin-exports.md (`AgentConnectionCapabilityLevelEntry`, `agentConnectionLevelsWithCeilingsOf`).
- **Added: where a drive root lies.** — CHANGELOG.md; references/agent-files-and-connected-drives.md ("Where a root
  lies"); references/admin-exports.md (`AgentConnectionDriveRootSection`, `AGENT_CONNECTION_DRIVE_ROOT_SECTION_LABEL`).
- **Changed: default labels of the accounts of a drive answer.** — CHANGELOG.md; references/agent-connections.md
  ("Connection board …"); references/agent-files-and-connected-drives.md ("Where a root lies").
- **Changed: `GoogleAgentConnectionAdapter::fetchTokenAnswerWithRefreshToken()`.** — CHANGELOG.md.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnection::STATUS_GRANT_REVOKED`, `RECONNECT_NEEDED_STATUSES`, `needsReconnect()` | src/Domain/AI/Entities/Connections/AgentConnection.php | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionGrantRevokedException` | src/Domain/AI/Exceptions/Connections/AgentConnectionGrantRevokedException.php | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionsService::markGrantRevoked()`, `setMainConnectionOfAgentSpace()`, `findMainConnectionOfAgentSpace()`, `findActiveReleasesToAgentSpace()`, `findMainMarksOfConnection()`, `buildCapabilityLevels()`; `resolveConnectionForCapability()` gains `$agentSpaceId` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionOperationsService::buildGrantRevokedText()` | src/Domain/AI/Services/Connections/AgentConnectionOperationsService.php | CHANGELOG.md; tools references/agent-connections.md |
| `GoogleAgentConnectionAdapter::REFUSED_REFRESH_ERRORS`, `fetchTokenAnswerWithRefreshToken()` (protected) | src/Domain/AI/Services/Connections/Adapters/Google/GoogleAgentConnectionAdapter.php | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionCapabilityCeiling::$isMainInAgentSpace`; `AgentConnectionCapabilityCeilings::getMainCapabilities()`, `isMainForCapability()`, `withMainCapability()`, `withMainCapabilitiesOf()`; `AgentConnectionRelease::isMainForCapability()` | src/Domain/AI/Entities/Connections/ | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionMainMark`, `AgentConnectionMainMarks`, `AgentConnectionCapabilityLevel`, `AgentConnectionCapabilityLevels` | src/Domain/AI/Entities/Connections/ | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionDriveRoot::SECTION_*`, `SECTIONS`, `$path`, `$section`, `$lastCheckedAt` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRootPathsService` (`describeRoots()`, `findSectionOfStoredKind()`, `markRootChecked()`, `findLastCheckedAt()`, `forgetPlaces()`, `RESOLUTION_TTL_SECONDS`, `LAST_CHECKED_TTL_SECONDS`, `MAXIMUM_PATH_DEPTH`, `PATH_SEPARATOR`, `SHARED_WITH_ME_NAME`) | src/Domain/AI/Services/Connections/AgentConnectionDriveRootPathsService.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AdminAgentConnectionsTrait::setAgentConnectionMainInAgentSpace()` (route `POST connections/{connectionId}/main`); `AdminAgentConnectionDrivesTrait::buildAccountLabelsFromConnectionIdentity()` (protected), `findAccountLabelsOfDriveRoots()` gains `$agentConnection`; `AdminAgentConnectionDriveRootsGetResponseDto::$mainFilesAgentSpaceIds`; `AgentConnectionSummaryDto::$capabilityLevels`, `$mainInAgentSpaces` | src/Presentation/ | CHANGELOG.md; tools references/agent-connections.md, references/agent-files-and-connected-drives.md |
| `./admin`: `AgentConnectionStatus`, `AgentConnectionCapabilityLevelEntry`, `AgentConnectionMainMark`, `AgentConnectionCapabilityCeiling`, `AgentConnectionDriveRootSection`, `AGENT_CONNECTION_RECONNECT_STATUSES`, `needsAgentConnectionReconnect`, `agentConnectionLevelsWithCeilingsOf`, `AgentConnectionLevelWithCeiling`, `agentConnectionMainCapabilitiesIn`, `AGENT_CONNECTION_DRIVE_ROOT_SECTION_LABEL` (also in `./admin/connections-api` and `./connections/pure`); `AgentConnectionsApi.useSetAgentConnectionMainMutation` (optional) | web/src/admin/connections/ | CHANGELOG.md; ddd-module-agents-specialist references/admin-exports.md |

Left out with a reason: `AgentConnectionDriveRootPathsService`'s protected helpers (`applyPlaceOfRoot()`,
`findSectionOfTopItem()`, `hasDrive()`, `readItem()`, `findDriveAdapter()`, `getLastCheckedKey()`) are named through
`describeRoots()`; `AgentConnectionDriveReleasesService::getDriveRootPathsService()` and
`AdminAgentConnectionDrivesTrait::getDriveRootPathsServiceOfEndpoints()` are service getters;
`AgentConnectionsService::USABLE_LIST_STATUSES` is the list behind `findUsable()` / `findListed()`;
`AdminAgentConnectionMainPostRequestDto` is a request DTO (coverage exception). The test doubles
`BoardAgentConnectionsService` and `ProviderCallAgentConnectionOperationsService` live in `tests/Support/`. No config
key, console command or server message is new; the web i18n keys are in `web/src/i18n-keys.json`.
`web/public-api.json` now also declares the three `./admin` names of 0.24.0 the check reported as undeclared
(`AGENT_CONNECTION_DRIVE_RULE_WITH_ACCOUNT_LABEL`, `isAgentConnectionMyDriveShareable`, `myDriveRootShareableAgentSpaceIdsOf`).

## Knowledge pass (a fresh session, not the one that built the change)

Pending: to be done by another session before the tag (diff `v0.24.1..HEAD`, the host developer's reading of the
two references and the changelog, trigger questions, findings).
