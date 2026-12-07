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
- **Fixed: the top folder of My Drive no longer enters as a plain folder.** — CHANGELOG.md (`## Unreleased`);
  `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md ("The top folder of My Drive is
  never a folder"), references/agent-connections.md ("Host hooks", "Tests"), references/traps.md.
- **Fixed: the whole account is shared on no path.** — CHANGELOG.md (`## Unreleased`);
  `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md ("Rule roots", "The whole My
  Drive as one root"), references/agent-connections.md ("Host hooks"), references/traps.md.
- **Fixed (web): My Drive offered for a share as the server checks it.** — CHANGELOG.md (`## Unreleased`);
  `ddd-module-agents-specialist` references/admin-exports.md (`isAgentConnectionMyDriveShareable`);
  `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md (the dialog).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionDriveRoot::KIND_MY_DRIVE` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AgentConnectionScopeBoundary::FOLDER_RULE_MY_DRIVE` | src/Domain/AI/Entities/Connections/AgentConnectionScopeBoundary.php | tools references/agent-files-and-connected-drives.md (the `FOLDER_RULE` line) |
| `AgentConnectionDriveRootRulesService::RULE_MY_DRIVE`, `RULES_WITH_MY_DRIVE`, `RULES_WITH_SHARED_DRIVES`, `findMyDriveItem()` | src/Domain/AI/Services/Connections/AgentConnectionDriveRootRulesService.php | tools references/agent-files-and-connected-drives.md |
| `AgentConnectionsService::mayShareWholeMyDriveRoot()` (protected hook), `hasWholeMyDriveRoot()`, `isWholeMyDriveRootShareableToAgentSpace()`, `requireWholeMyDriveRootShareableToAgentSpace()`, `requireWholeMyDriveRootAllowedByShares()`, `findWholeShareAgentSpaceIds()`, `MY_DRIVE_ROOT_NAME` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | CHANGELOG.md; tools references/agent-connections.md ("Host hooks"), references/agent-files-and-connected-drives.md |
| `AgentConnectionsService::requireNoWholeMyDriveAmongFolderItemIds()`, `requireScopeBoundariesWithoutWholeMyDrive()`, `hasWholeAccountDriveRoot()`, `requireNoWholeAccountDriveRootForShare()`, `WHOLE_ACCOUNT_ROOT_NAME`; `releaseToAgentSpace()` gains `$releaseScopeBoundaries` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md, references/agent-connections.md, references/traps.md |
| `AgentConnectionDriveRootRulesService::MY_DRIVE_ALIASES`, `findMyDriveItemIdOfConnection()`, `isMyDriveTopFolderOfConnection()` | src/Domain/AI/Services/Connections/AgentConnectionDriveRootRulesService.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `MyDriveSearchingDriveAgentConnectionAdapter` (interface, `searchDriveItemsInMyDrive()`) | src/Domain/AI/Services/Connections/Adapters/MyDriveSearchingDriveAgentConnectionAdapter.php | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `GoogleDriveWorkspaceClient::searchDriveItemsInMyDrive()` | src/Domain/AI/Libs/Connections/Google/GoogleDriveWorkspaceClient.php | tools references/agent-files-and-connected-drives.md |
| `AdminAgentConnectionDriveRootPostRequestDto::ROOT_KIND_MY_DRIVE`; `AdminAgentConnectionDriveRootsGetResponseDto::$myDriveRootShareableAgentSpaceIds` | src/Presentation/Api/Admin/Connections/Dtos/ | CHANGELOG.md; tools references/agent-files-and-connected-drives.md |
| `AdminAgentConnectionDrivesTrait::findMyDriveRootShareableAgentSpaceIds()` (protected) | src/Presentation/Api/Admin/Connections/AdminAgentConnectionDrivesTrait.php | tools references/agent-files-and-connected-drives.md (`myDriveRootShareableAgentSpaceIds`) |
| `./admin`: `AGENT_CONNECTION_DRIVE_RULE_WITH_ACCOUNT_LABEL`, `isAgentConnectionMyDriveShareable`, `myDriveRootShareableAgentSpaceIdsOf`; `AgentConnectionDriveRootRuleKind` gains `MY_DRIVE` | web/src/admin/connections/agent-connection-drive-scope.ts, agent-connections-types.ts | CHANGELOG.md; ddd-module-agents-specialist references/admin-exports.md |

Left out with a reason: `AgentConnectionDriveScopeService::isMyDriveRuleRoot()` is the protected check inside
`searchInsideRoots()`, named through it. The Fake adapter's `searchDriveItemsInMyDrive()` (in
`FakeDriveAgentConnectionAdapterTrait`) implements the interface for tests. The test doubles
`MyDriveSearchRecordingFakeAgentConnectionAdapter` and `DriveRootSpacesAgentConnectionsService::$myDriveRootShareableAgentSpaceIds`
live in `tests/Support/`. The Fake drive's `myDriveItemId` (the alias `root` read as a real id, in
`FakeDriveAgentConnectionAdapterTrait::getDriveItem()`) is a test world key. No config key, route, console command or server message is new; the web i18n keys are in
`web/src/i18n-keys.json`.

## Knowledge pass (a fresh session, not the one that built the change)

- Checked: `git diff v0.23.2..HEAD` (commit `84ead007`) against the code around it. Share paths:
  `releaseToAgentSpace()` asks `requireWholeMyDriveRootShareableToAgentSpace()` after the shareable-space checks, and
  `setVisibility()` (the settings route) and `shareConnectionChosenAtConnect()` (connect time, also a connect that
  continues the owner's existing row) both reach it; the release route too. `addRuleRoot()` asks
  `requireWholeMyDriveRootAllowedByShares()` over `findWholeShareAgentSpaceIds()` (whole shares, a system connection's
  own space; roots-only releases left out) before the root is stored, also when an ended MY_DRIVE root is attached
  again. A rule root is never released to a single space (`requireActiveRootOfConnection()`), request boundaries never
  carry a `FOLDER_RULE` line (`SYSTEM_KINDS`, `normalized()`, `withSystemBoundariesOf()`), `ensureOwningSpaceRelease()`
  only writes the system connection's own space, which the add check already counts. Read paths: listing, `readDocument`,
  `copyFiles` (source and targets), the change feed and `external/<id>` references all go through
  `requireItemInsideRoots()` / `isInsideRoots()`; the root is the resolved top folder's own id, so items others shared
  (parents outside or unreadable) end outside, and the `corpora=user` search keeps only hits whose walk or folder tree
  reaches it. Old rows: no column change, `rootKind` length 24, an older version skips the unknown rule value (fail
  closed). Web: the union types, the dialog's blocker and order of saving (share first, root second, so an allowed
  share passes the add check), the drawer name. The minor bump is justified (new wire value and field, a union type a
  host's exhaustive code meets). `vendor/bin/phpunit` green (9434 tests, 335 skipped), web typecheck, vitest (2530),
  i18n check and check-package green.
- Read as the host developer: the hook's signature, default and where it is asked are in references/agent-connections.md
  ("Host hooks") and references/agent-files-and-connected-drives.md ("The whole My Drive as one root"); the web host
  step (a `Record` or exhaustive `switch` over `AgentConnectionDriveRootRuleKind` / `AgentConnectionDriveScopeChoice`
  fails the typecheck until it names `MY_DRIVE`; new i18n keys) was missing and is added to the changelog.
- Skills new or updated, their `description` triggers: no description changed; the tools skill's routing row of
  Agent.Files and connected drives names `MY_DRIVE` and `mayShareWholeMyDriveRoot()`.
- References and READMEs updated in this pass: CHANGELOG.md (`## Unreleased`: what each refusal names, the refused
  share at connect time, the fail-closed read of an older version, the hook covers MY_DRIVE only, an adapter without the
  optional interface, the web host step); references/agent-files-and-connected-drives.md and
  references/agent-connections.md (the refusal texts, MY_DRIVE only, the adapter fallback). No README names drive rule
  roots.
- Stale knowledge removed: "the refusal names the root and the space" was true for the add path only (the share path
  names the root and the account); corrected in the changelog and both references. No other stale text found with
  `grep -R` for `WHOLE_ACCOUNT` / `ALL_SHARED_DRIVES` over the skill directories.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Can an owner give the agent their whole Google My Drive, new folders included, and may a team space use it?" ->
    ddd-module-agents-tools-specialist -> references/agent-files-and-connected-drives.md ("The whole My Drive as one
    root").
  - "Our application wants My Drive roots in the team space of a person's department — which hook?" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md ("Host hooks", `mayShareWholeMyDriveRoot`).
- Findings for the code: none open. The three points this pass reported (the real id of My Drive's top folder as a
  folder root or `FOLDER` line, `WHOLE_ACCOUNT` shared at connect time, the web dialog's any-space check) are fixed in
  this release: see the three "Fixed" entries under "Changelog entries".
