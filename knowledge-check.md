# Knowledge check 2.0.0

Version: 2.0.0
Since: v1.1.9

## Changelog entries

- **BREAKING: `POST /connections/{id}/level` is removed** (404). A cell write is `POST /connections/{id}/placeLevel` with the place `owner`; the request DTO `AdminAgentConnectionLevelPostRequestDto` is deleted. — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("The account page (connections redesign)", "Steps"); web: web/README.md ("The connections pages", the request example now `setPlaceLevel`, fixed by this pass); stale web JSDoc of the removed route removed by this pass.
- **BREAKING: `POST /connections/{id}/settings` takes `displayName` and `paused` only** (pause for every provider). `visibility`, `targetAgentSpaceId`, `sharedCapabilities`, `scopeBoundaries` and `isDefaultForItsCapabilities` are no longer read: sharing is `POST …/release` or `…/placeLevel`, reading limits `POST …/readBoundary`, the standard account `POST …/main`. **BREAKING: the controller seam `resolveSharedCapabilities()` no longer exists**; a host override of it is dead code and can go. — `ddd-module-agents-tools-specialist` › references/agent-connections.md (share bullet: settings carries name and pause only; the seam list no longer names `resolveSharedCapabilities()`); agent-files-and-connected-drives.md (whole share via `release` / `placeLevel` / `setVisibility()`, fixed by this pass); admin-views.md (rename sends only `displayName`, pause via `paused`).
- **BREAKING: the standard account of the owner's own conversations is a mark per capability on the owner's permission row** (`AgentConnectionPermission::$isMain`, column `AgentConnectionPermissions.isMain`). `AgentConnection::$isDefaultForItsCapabilities` is removed. `POST /connections/{id}/main` takes `agentSpaceId` null for the owner's own conversations (`AgentConnectionMainMark::$agentSpaceId` nullable); `GET /connections/choice` takes `ownPlace=1` and answers `placeKey` with a nullable `agentSpaceId`. The MCP summary's `isDefault` and the connection picker's default come from the owner's standard account per capability. Data step `app:agent:connections:redesign-data-step` (below). — `ddd-module-agents-tools-specialist` › references/agent-connections.md (main-connection bullet: resolution falls back to `isOwnerMainOfCapability()`; "Owner's standard account"; picker default and MCP summary / status view `isDefault` = `isOwnerMainOfAnyCapability()`, added by this pass); data step and host order: `ddd-module-agents-specialist` › SKILL.md command table and CHANGELOG host steps.
- `POST /connections/purposes/confirm` (new): confirms what several older accounts are for; stores the purpose only, never a level, one PURPOSE history entry without a `fromValue` (not revertible); one refusal stores nothing (`AgentConnectionPermissionSettingsService::confirmPurpose()`, `requirePurposeConfirmable()`). — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("Purposes of older accounts").
- Every profile row names its picker steps (`AgentConnectionPermissionRow::$steps`, `AgentConnectionPermission::LEVEL_STEPS`, `stepsOfCapability()`, `stepOfLevel()`); the owner's cell carries `isMain`. — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("Steps"); web: admin-exports.md (`agentConnectionStepsOf`).
- `GET /connections/{id}/actions` (new): the action log of an account, paged (`limit` 1–200, `offset`, `totalCount`). — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("Action log"); web: the tab `history` of the account page (admin-exports.md, web/README.md).
- A folder (drive root) has its own FILES step per team: a `FOLDER_LEVEL` line in the release of that space (`AgentConnectionScopeBoundary::KIND_FOLDER_LEVEL`, `POST /driveRoots/{id}/teamLevel`), kept when the release is replaced, never taken from a request; it only lowers. The drive answers carry `placeLevels` per root (the owner and each team, `AgentConnectionDriveRootPlaceLevel`). No data step: a folder without a line works as before. — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("Folder step per team": only lowers, refusals, the folders-only release pinning other folders, history FOLDER_RELEASE, the gate; added by this pass); agent-files-and-connected-drives.md ("The screen": the folder drawer of the account page with `placeLevels`, fixed by this pass).
- The links the package builds (refusal, owner request, proposal, chat messages) open the account page `<settingsPagePath>/<id>/rights?capability=…&place=…[&cell=edit][&refusal=<id>]` (`AgentConnectionsConfiguration::buildConnectionPageUrl()`, `CONNECTION_PAGE_TAB_*`); a refusal link names its REFUSED history entry (`AgentConnectionOperation::$refusalChangeId`). — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("The account page", tabs `CONNECTION_PAGE_TAB_*`); admin-exports.md (`buildAgentConnectionsHrefs`, `readAgentConnectionAccountNotice`, `agentConnectionsRedirectOf`); config/app/AI/agentConnections.php comment of `settingsPagePath` (added by this pass).
- `app:agent:connections:sweep` ends sign-ins abandoned for a day (`AgentConnectionsService::endAbandonedSignIns()`: deleted when nothing references them, else REVOKED); `GET /connections` no longer lists IN_PROGRESS rows. — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("Abandoned sign-ins": run by `app:agent:connections:sweep`, `GET connections` without IN_PROGRESS rows, added by this pass).
- **BREAKING (web, `@mgamadeus/ddd-agents/admin`):** the account page and the new list are package components (`AgentConnectionAccountScreen`, `AgentConnectionsScreen` now from the list screen with `AgentConnectionsHostProps` and the host's `hrefOf`, `buildAgentConnectionsHrefs`, `agentConnectionsRedirectOf`, `AGENT_CONNECTION_ACCOUNT_TABS`, `AGENT_CONNECTIONS_LIST_TABS`). Removed exports: `AgentConnectionsPanel` (`AgentConnectionsPanelParts`, `AgentConnectionsPanelProps`, `AGENT_CONNECTIONS_URL_KEYS`), `AgentConnectionApproverDialog`, `AgentConnectionCardPermissions`, `AgentConnectionCompareCheckbox`, `AgentConnectionCompareSelection`, `AgentConnectionLevelArg`, `AgentConnectionPermissionCeilings`, `AgentConnectionPermissionCellEditor` (`AgentConnectionPermissionCellEdit`), `AgentConnectionPermissionChoice`, `AgentConnectionPermissionExplainer`, `AgentConnectionPermissionGroupHeading`, `AgentConnectionPermissionPresets`, `AgentConnectionPermissionProfileView`, `AgentConnectionPermissionRuleStrip`, `AgentConnectionPermissionsActions`, `AgentConnectionPermissionsComparison`, `AgentConnectionRecentlyStopped` (with their props types). The Slack bot's channels and people are tabs of its account; its conversations stay on the Slack screen. — `ddd-module-agents-specialist` › references/admin-exports.md ("Connections": the two screens, hrefs, tabs, redirects; a note that the panel and its drawers are removed and the older link helpers stay as redirect inputs; "Permissions management": the removed components, added by this pass), references/admin-views.md (reconnect, signature, Slack channels and people as account tabs); web/README.md (new section "The connections pages" with the route and redirect example; Slack, signature and transcript examples moved off `AgentConnectionsPanel` to `AgentConnectionAccountScreen` / `AgentSlackScreen`, by this pass).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENT_CONNECTIONS_LIST_TABS` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AGENT_CONNECTIONS_LIST_TAB_PARAMETER` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AGENT_CONNECTION_ACCOUNT_LINK_PARAMETERS` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AGENT_CONNECTION_ACCOUNT_TABS` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AGENT_CONNECTION_CELL_EDITOR_LINK_VALUE` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AdminAgentConnectionActionsGetRequestDto` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionActionsGetRequestDto.php | left out: *RequestDto |
| `AdminAgentConnectionActionsGetResponseDto` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionActionsGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentConnectionChoiceGetRequestDto::$ownPlace` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionChoiceGetRequestDto.php | left out: *RequestDto |
| `AdminAgentConnectionDriveRootTeamLevelPostRequestDto` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionDriveRootTeamLevelPostRequestDto.php | left out: *RequestDto |
| `AdminAgentConnectionDrivesTrait::setAgentConnectionDriveRootTeamLevel()` | src/Presentation/Api/Admin/Connections/AdminAgentConnectionDrivesTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AdminAgentConnectionPermissionsTrait::confirmAgentConnectionPurposes()` | src/Presentation/Api/Admin/Connections/AdminAgentConnectionPermissionsTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AdminAgentConnectionPurposesConfirmPostRequestDto` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionPurposesConfirmPostRequestDto.php | left out: *RequestDto |
| `AdminAgentConnectionsTrait::listAgentConnectionActions()` | src/Presentation/Api/Admin/Connections/AdminAgentConnectionsTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionAccountLabel` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentConnectionAccountNotice` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentConnectionAccountScreen` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentConnectionAccountScreenProps` | web/public-api.json | left out: *Props |
| `AgentConnectionAccountTab` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentConnectionActionsService::countOfConnection()` | src/Domain/AI/Services/Connections/AgentConnectionActionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionActionsService::findPageOfConnection()` | src/Domain/AI/Services/Connections/AgentConnectionActionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionChoiceTable::$placeKey` | src/Domain/AI/Entities/Connections/Permissions/AgentConnectionChoiceTable.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionDrivePlaceLevelsService::findTeamFolderLevelOfOperation()` | src/Domain/AI/Services/Connections/AgentConnectionDrivePlaceLevelsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionDrivePlaceLevelsService::findTeamFolderLevelsOfSpace()` | src/Domain/AI/Services/Connections/AgentConnectionDrivePlaceLevelsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionDriveReleasesService::fillPlaceLevels()` | src/Domain/AI/Services/Connections/AgentConnectionDriveReleasesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionDriveRoot::$placeLevels` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionDriveRootPlaceLevel` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRootPlaceLevel.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionDriveRootPlaceLevels` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRootPlaceLevels.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionLegacyDefaultMove` | src/Domain/AI/Entities/Connections/AgentConnectionLegacyDefaultMove.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionLegacyDefaultMoves` | src/Domain/AI/Entities/Connections/AgentConnectionLegacyDefaultMoves.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionOperation::$refusalChangeId` | src/Domain/AI/Services/Connections/AgentConnectionOperation.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionPermission::$isMain` | src/Domain/AI/Entities/Connections/AgentConnectionPermission.php | .claude/skills/ddd-module-agents-specialist/SKILL.md |
| `AgentConnectionPermission::LEVEL_STEPS` | src/Domain/AI/Entities/Connections/AgentConnectionPermission.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionPermission::stepOfLevel()` | src/Domain/AI/Entities/Connections/AgentConnectionPermission.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionPermission::stepsOfCapability()` | src/Domain/AI/Entities/Connections/AgentConnectionPermission.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionPermissionRow::$steps` | src/Domain/AI/Entities/Connections/Permissions/AgentConnectionPermissionRow.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionPermissionSettingsService::confirmPurpose()` | src/Domain/AI/Services/Connections/AgentConnectionPermissionSettingsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionPermissionSettingsService::requirePurposeConfirmable()` | src/Domain/AI/Services/Connections/AgentConnectionPermissionSettingsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionPurposeConfirmation` | src/Domain/AI/Entities/Connections/Permissions/AgentConnectionPurposeConfirmation.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionPurposeConfirmations` | src/Domain/AI/Entities/Connections/Permissions/AgentConnectionPurposeConfirmations.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionScopeBoundaries::findFolderLevel()` | src/Domain/AI/Entities/Connections/AgentConnectionScopeBoundaries.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionScopeBoundaries::withFolderLevel()` | src/Domain/AI/Entities/Connections/AgentConnectionScopeBoundaries.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionScopeBoundaries::withFolderLevelsOf()` | src/Domain/AI/Entities/Connections/AgentConnectionScopeBoundaries.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionScopeBoundary::$level` | src/Domain/AI/Entities/Connections/AgentConnectionScopeBoundary.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionScopeBoundary::KIND_FOLDER_LEVEL` | src/Domain/AI/Entities/Connections/AgentConnectionScopeBoundary.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionScopeBoundary::isFolderLevelLine()` | src/Domain/AI/Entities/Connections/AgentConnectionScopeBoundary.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionScopeBoundary::ofFolderLevel()` | src/Domain/AI/Entities/Connections/AgentConnectionScopeBoundary.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_CHANNELS` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_FOLDERS` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_HISTORY` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_PEOPLE` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_RIGHTS` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_SIGNATURE` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsConfiguration::buildConnectionPageUrl()` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentConnectionsHostProps` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentConnectionsHrefs` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentConnectionsListTab` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentConnectionsRedirect` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentConnectionsService::ABANDONED_SIGN_IN_SECONDS` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsService::LEGACY_DEFAULT_COLUMN` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsService::endAbandonedSignIns()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsService::findReleaseCoveringDriveRoot()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsService::isOwnerMainOfAnyCapability()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsService::isOwnerMainOfCapability()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsService::moveLegacyDefaultsToOwnerPlace()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsService::setOwnerMainOfCapability()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsService::setTeamFolderLevel()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `DBAgentConnectionPermissionModel::$isMain` | src/Domain/AI/Repo/DB/Connections/DBAgentConnectionPermissionModel.php | left out: DB* |
| `agentConnectionAccountTabOf` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `agentConnectionAccountTabsOf` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `agentConnectionHrefOfPermissionsLocation` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `agentConnectionStepsOf` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `agentConnectionsRedirectOf` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `app:agent:connections:redesign-data-step` | src/Symfony/Commands/Agents/AgentConnectionsRedesignDataStepCommand.php | .claude/skills/ddd-module-agents-specialist/SKILL.md |
| `buildAgentConnectionsHrefs` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `isAgentConnectionAccountTab` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `isAgentConnectionsListTab` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `readAgentConnectionAccountNotice` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change (the specialist's
  description already names the connections admin screen; the tools specialist's names "connection permissions").
  The tools specialist's routing row "Permissions management" now also names the account page, `isMain`, the data
  step, purpose confirmation, `teamLevel`, the action log and IN_PROGRESS sign-ins (this pass).
- References and READMEs updated: agent-connections.md (feature commit: "The account page (connections redesign)";
  this pass: `isDefault` of the MCP summary, status view and picker, the folder step's rules and refusals, the sweep
  and the list without IN_PROGRESS, deleted drawers and dialogs replaced by the account page's pickers);
  agent-files-and-connected-drives.md (this pass: a whole share no longer through `POST …/settings`; the folder
  screen); admin-exports.md (feature commit: new exports; this pass: removed panel and permission components, older
  link helpers as redirect inputs); admin-views.md (feature commit); web/README.md (this pass: section "The
  connections pages", every `AgentConnectionsPanel` example and `?slack=` link replaced, `requests.setLevel` →
  `setPlaceLevel`); config/app/AI/agentConnections.php (`settingsPagePath` is also the base of the account pages).
- Checked in the code: `POST /connections/{id}/level` and its DTO are gone, `setLevel` is no longer a request
  builder (`_agent-connections-api.spec.ts`); `isDefault` = `isOwnerMainOfAnyCapability()` in
  `AgentConnectionsOverviewMCPPackage` and the status view, the picker passes `isOwnerMainOfCapability()` per
  capability; `setTeamFolderLevel()` refuses OFF, a level above the connection, a folder not shared with the team,
  and above the team ceiling of a whole share; `requireTeamFolderLevel()` gates FILES writes through a release only;
  the sweep command calls `endAbandonedSignIns()`; `GET /connections` skips IN_PROGRESS; `AgentSlackScreen` still
  takes `buildConnectionHref(connectionId, channelId)`, `chat` bindings, `tab` / `chatView`.
- `ddd-standards`: no token, HMAC, secret or env read in the diff; the links are plain URLs from config
  (`publicBaseUrl`, `settingsPagePath`); no new setting in env.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): web/README.md used
  the removed `AgentConnectionsPanel` in five examples and `?slack=` links; web JSDoc named the removed route
  `POST …/level` twice (orphaned comments), the settings hook still said "visibility, boundaries, default flag",
  `AgentConnectionSummary.isDefault` still described `isDefaultForItsCapabilities`, three comments named
  `AgentConnectionsPanelProps`; agent-connections.md named the levels drawer, sharing dialog and drive scope dialog;
  agent-files-and-connected-drives.md the drives drawer and a share through `POST …/settings`. Fixed. Remaining
  mentions of the removed names are the changelog, the data step's own docs, the redirect helpers of the older links
  and tests that assert their absence. Internal work-item tags in four web comments removed. No other package links
  to the removed symbols in this repository. Web typecheck and the connections and entries tests pass after the
  comment changes.
- Public repository: the diff names no application, person or local path.
- Trigger questions (a fresh session picks the right skill):
  - "After updating to 2.0.0 our host's `POST /connections/12/level` answers 404; how does the admin change a level
    now?" → `ddd-module-agents-tools-specialist` (agent-connections.md, "The account page"): `POST
    /connections/{id}/placeLevel` with place `owner`.
  - "Which account does the agent take for mail when the owner has two and names none?" →
    `ddd-module-agents-tools-specialist` (agent-connections.md, main connection / owner's standard account `isMain`).
  - "How do I migrate the old `isDefaultForItsCapabilities` flags?" → `ddd-module-agents-specialist` (command table:
    `app:agent:connections:redesign-data-step`, between the additive DDL and the drop).
  - "Several old accounts show 'What is this account for?'; can the admin confirm them at once without changing
    levels?" → `ddd-module-agents-tools-specialist` (`POST connections/purposes/confirm`).
  - "A team may write in one shared folder but only read in another; where is that set and why is a write refused?" →
    `ddd-module-agents-tools-specialist` (agent-connections.md "Folder step per team", agent-files-and-connected-drives.md).
  - "The account's history tab shows only 50 steps; how do I page the agent's actions?" →
    `ddd-module-agents-tools-specialist` (`GET connections/{id}/actions`, `limit` / `offset` / `totalCount`).
  - "A link in a Slack refusal card opens `/connections?profile=12…` and shows the list only; what must the host route?" →
    `ddd-module-agents-specialist` (admin-exports.md / web/README.md: account route, `agentConnectionsRedirectOf()`).
  - "Connections stuck in IN_PROGRESS pile up after cancelled Google sign-ins" → `ddd-module-agents-tools-specialist`
    ("Abandoned sign-ins", `app:agent:connections:sweep`).
  - "Our admin embedded `AgentConnectionsPanel` for the Slack bot's channels; what replaces it?" →
    `ddd-module-agents-specialist` (admin-views.md, Slack channels and people as account tabs; web/README.md).
