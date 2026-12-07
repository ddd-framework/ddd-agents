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
- **Changed: Slack `not_authed` is no revoked grant.** — CHANGELOG.md; references/agent-connections.md ("Connection
  board …").
- **Added: `app:agent:connections:seed-fake --status=GRANT_REVOKED`.** — CHANGELOG.md; `ddd-module-agents-specialist`
  SKILL.md (console commands); `ddd-module-agents-observability-specialist` references/console-commands.md.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnection::STATUS_GRANT_REVOKED`, `RECONNECT_NEEDED_STATUSES`, `needsReconnect()` | src/Domain/AI/Entities/Connections/AgentConnection.php | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionGrantRevokedException` | src/Domain/AI/Exceptions/Connections/AgentConnectionGrantRevokedException.php | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionsService::markGrantRevoked()`, `setMainConnectionOfAgentSpace()`, `findMainConnectionOfAgentSpace()`, `findActiveReleasesToAgentSpace()`, `findMainMarksOfConnection()`, `buildCapabilityLevels()`; `resolveConnectionForCapability()` gains `$agentSpaceId` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionOperationsService::buildGrantRevokedText()` | src/Domain/AI/Services/Connections/AgentConnectionOperationsService.php | CHANGELOG.md; tools references/agent-connections.md |
| `GoogleAgentConnectionAdapter::REFUSED_REFRESH_ERRORS`, `fetchTokenAnswerWithRefreshToken()` (protected) | src/Domain/AI/Services/Connections/Adapters/Google/GoogleAgentConnectionAdapter.php | CHANGELOG.md; tools references/agent-connections.md |
| `SlackAgentConnectionAdapter::REVOKED_GRANT_ERRORS` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionCapabilityCeiling::$isMainInAgentSpace`; `AgentConnectionCapabilityCeilings::getMainCapabilities()`, `isMainForCapability()`, `withMainCapability()`, `withMainCapabilitiesOf()`; `AgentConnectionRelease::isMainForCapability()` | src/Domain/AI/Entities/Connections/ | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionMainMark`, `AgentConnectionMainMarks`, `AgentConnectionCapabilityLevel`, `AgentConnectionCapabilityLevels` | src/Domain/AI/Entities/Connections/ | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionDriveRoot::SECTION_*`, `SECTIONS`, `$path`, `$section`, `$lastCheckedAt` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRootPathsService` (`describeRoots()`, `findSectionOfStoredKind()`, `markRootChecked()`, `findLastCheckedAt()`, `forgetPlaces()`, `PLACE_TTL_SECONDS`, `RESOLUTION_TTL_SECONDS`, `LAST_CHECKED_TTL_SECONDS`, `MAXIMUM_PATH_DEPTH`, `PATH_SEPARATOR`, `SHARED_WITH_ME_NAME`) | src/Domain/AI/Services/Connections/AgentConnectionDriveRootPathsService.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AdminAgentConnectionsTrait::setAgentConnectionMainInAgentSpace()` (route `POST connections/{connectionId}/main`); `AdminAgentConnectionDrivesTrait::buildAccountLabelsFromConnectionIdentity()` (protected), `findAccountLabelsOfDriveRoots()` gains `$agentConnection`; `AdminAgentConnectionDriveRootsGetResponseDto::$mainFilesAgentSpaceIds`; `AgentConnectionSummaryDto::$capabilityLevels`, `$mainInAgentSpaces` | src/Presentation/ | CHANGELOG.md; tools references/agent-connections.md, references/agent-files-and-connected-drives.md |
| `./admin`: `AgentConnectionStatus`, `AgentConnectionCapabilityLevelEntry`, `AgentConnectionMainMark`, `AgentConnectionCapabilityCeiling`, `AgentConnectionDriveRootSection`, `AGENT_CONNECTION_RECONNECT_STATUSES`, `needsAgentConnectionReconnect`, `agentConnectionLevelsWithCeilingsOf`, `AgentConnectionLevelWithCeiling`, `agentConnectionMainCapabilitiesIn`, `AGENT_CONNECTION_DRIVE_ROOT_SECTION_LABEL` (the types and values but the label also in `./admin/connections-api` and `./connections/pure`); `AgentConnectionsApi.useSetAgentConnectionMainMutation` (optional) | web/src/admin/connections/ | CHANGELOG.md; ddd-module-agents-specialist references/admin-exports.md |

Left out with a reason: `AgentConnectionDriveRootPathsService`'s protected helpers (`applyPlaceOfRoot()`,
`findSectionOfTopItem()`, `hasDrive()`, `readItem()`, `findDriveAdapter()`, `getLastCheckedKey()`, `getPlacesKey()`,
`readCachedPlaces()`, `writeCachedPlaces()`) are named through `describeRoots()`; `getPlacesCache()` is named in
references/agent-files-and-connected-drives.md; `AgentConnectionDriveReleasesService::getDriveRootPathsService()` and
`AdminAgentConnectionDrivesTrait::getDriveRootPathsServiceOfEndpoints()` are service getters;
`AgentConnectionsService::USABLE_LIST_STATUSES` is the list behind `findUsable()` / `findListed()`;
`AdminAgentConnectionMainPostRequestDto` is a request DTO (coverage exception). The test doubles
`BoardAgentConnectionsService`, `ProviderCallAgentConnectionOperationsService`, `ReconnectAgentConnectionsService`,
`ReconnectAgentConnectionConnectsService`, `FixedAdapterAgentConnectionAdaptersService` and
`GrantingGoogleAgentConnectionAdapter` live in `tests/Support/`. No config
key, console command or server message is new; the web i18n keys are in `web/src/i18n-keys.json`.
`web/public-api.json` now also declares the three `./admin` names of 0.24.0 the check reported as undeclared
(`AGENT_CONNECTION_DRIVE_RULE_WITH_ACCOUNT_LABEL`, `isAgentConnectionMyDriveShareable`, `myDriveRootShareableAgentSpaceIdsOf`).

## Knowledge pass (a fresh session, not the one that built the change)

- Checked: `git diff v0.24.1..HEAD` (commits `a48c65e0`, `aaf006b4`, `1b58a760` and the merge `12710914` of 0.24.1)
  against the code around it. Rights of `POST connections/{id}/main`: `requireManageableConnection()`, then
  `findShareableAgentSpaceIdsOfAccount()` AND `mayShareToAgentSpace()` (the same pair as a share), then an active
  release to the space with the capability above OFF; the former main connection is cleared only on releases to that
  space and only for that capability (`withMainCapability($capability, false)`); a request's ceilings cannot carry the
  flag (`normalized()` on the share path, a roots-only release builds its own). `GRANT_REVOKED`: set only from Google
  `invalid_grant` / `unauthorized_client`, Slack's refused-token answers and Core's `OauthTokenRefreshRefusedException`
  (Core 3.26.0, below the `^3.59.0` floor); a missing refresh token stays `EXPIRED`, a transient failure changes no
  status; `markExpired()` cannot turn a `GRANT_REVOKED` row back into `EXPIRED`; a refused refresh re-reads the stored
  refresh token (`findOfConnection()` reads the row, no entity registry) and retries with a rotated one; a reconsent
  (any status but `REVOKED`) or a new connect of the same account (`findOfStage()`, every status but `REVOKED`) sets
  `CONNECTED` again. Every `STATUS_EXPIRED` site of the connections handles both states. Old rows: no column, a stored
  ceiling without the flag reads false (tested). The merge keeps 0.24.1's `refreshAccessTokenUnderLock()` with
  `canCacheHoldLocks()` and the lock cache, and both paths (lock refused, lock held) reach the new refusal handling
  (tests on a cache that refuses locks). `vendor/bin/phpunit` green (9466 tests, 335 skipped); web typecheck and
  vitest green (280 files, 2534 tests); `src/i18n-keys.json` fresh (2165 keys); `ddd-knowledge-check release --since
  v0.24.1` reports only the version of `composer.json` (0.24.1 until the release).
- Read as the host developer: the changelog named the wire changes and the host step for `GRANT_REVOKED`. Missing
  were: that with the default share hooks nobody can set a main connection (the route needs the overrides sharing
  needs), that setting it clears another account's main connection in that space, that ending the share of the whole
  connection drops the mark, the real cost of the root paths (remembered in memory, so per web request: one provider
  call per active item root and per parent level on every drive answer) and that a failed parent read (also a
  transient one) shows the root as SHARED_WITH_ME. Added to CHANGELOG.md and both references; the reconnect deep link
  of references/admin-views.md now names `GRANT_REVOKED` and `needsAgentConnectionReconnect()`.
- Skills new or updated, their `description` triggers: no description changed (the tools skill's is near its limit);
  the routing rows of the tools skill now name `GRANT_REVOKED` / "Access revoked" / `AgentConnectionGrantRevokedException`,
  the main connection route and `capabilityLevels` (AgentConnections row) and the root `path` / `section` /
  `lastCheckedAt` (Agent.Files row).
- References and READMEs updated in this pass: CHANGELOG.md (`## Unreleased`: main-connection rights and limits, the
  cost and the section of a root path); tools references/agent-connections.md ("Connection board …": default hooks,
  clearing across owners, unshare drops the mark); tools references/agent-files-and-connected-drives.md ("Where a root
  lies": memory per process, provider calls, failed parent read); ddd-module-agents-specialist
  references/admin-views.md (reconnect deep link); tools SKILL.md (two routing rows). No README names the connection
  board.
- Stale knowledge removed: "remembered per connection for five minutes" read as a cache across requests; it is the
  service's memory (one process), corrected in the changelog and the reference. "A screen that finds a connection
  expired" for the reconnect link now includes `GRANT_REVOKED`.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Our connection shows 'Access revoked' instead of 'Expired' — what changed and what must our screen do?" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md ("Connection board …");
    ddd-module-agents-specialist -> references/admin-exports.md (`needsAgentConnectionReconnect`).
  - "Two mailboxes are shared with a space; how do we make one the agent's default there?" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md (`POST connections/{id}/main`).
  - "The drive drawer is slow since the update — why?" -> ddd-module-agents-tools-specialist ->
    references/agent-files-and-connected-drives.md ("Where a root lies": provider calls per answer).
  - "Where does the 'At most: Read' under a level come from?" -> ddd-module-agents-tools-specialist ->
    references/agent-connections.md ("Levels as data").
- Findings for the code (see the release report), still open: a parent read refused by the provider does not mark
  the connection `GRANT_REVOKED` (the admin path calls the adapter directly); the summary's `mainInAgentSpaces` on a
  management view lists every space with a mark (as `connectionAgentSpaceIds` of the drive answer already does).
- Fixed after the pass:
  - BLOCKING, fixed: `web/src/entries/admin.ts` exports `AgentConnectionStatus`, `AgentConnectionCapabilityLevelEntry`,
    `AgentConnectionMainMark`, `AgentConnectionCapabilityCeiling`, `AgentConnectionDriveRootSection`,
    `AgentConnectionMainArg`, `AgentConnectionLevelWithCeiling`, `AGENT_CONNECTION_RECONNECT_STATUSES`,
    `needsAgentConnectionReconnect`, `agentConnectionLevelsWithCeilingsOf`, `agentConnectionMainCapabilitiesIn` and
    `AGENT_CONNECTION_DRIVE_ROOT_SECTION_LABEL`; `web/public-api.json` declares them under `./admin`.
  - Path cost: a resolved path and section are kept per connection and item in the shared cache for ten minutes
    (`AgentConnectionDriveRootPathsService::PLACE_TTL_SECONDS`, the group of the connection locks); the last check
    lives in the same group; a cache that refuses leaves the process memory. CHANGELOG.md and
    references/agent-files-and-connected-drives.md ("Where a root lies") rewritten.
  - A failed parent read (also a transient one) leaves path and section unresolved and is not kept; SHARED_WITH_ME
    comes only from an answer (a top item without a parent that the account does not own).
  - Slack `not_authed` (no token sent) is a provider error, not `GRANT_REVOKED`
    (`SlackAgentConnectionAdapter::REVOKED_GRANT_ERRORS`: `invalid_auth`, `account_inactive`, `token_revoked`;
    `token_expired`, `missing_scope` and the like stay provider errors).
  - `app:agent:connections:seed-fake --status=GRANT_REVOKED`.
  - Tests: `AgentConnectionGrantRevokedReconnectTest` (a reconsent and a new connect of the same account take a
    `GRANT_REVOKED` row back to `CONNECTED`); `AdminAgentConnectionDrivesTraitTest` (the shared cache of places with its
    TTL and last check, a failed parent read not kept, a refusing cache); `SlackAgentConnectionAdapterTest` (which Slack
    errors revoke).
