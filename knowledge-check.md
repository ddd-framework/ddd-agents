# Knowledge check 0.39.0

Version: 0.39.0
Since: v0.38.4

A minor release with a breaking change (package below 1.0): a team share of a connected-drive place (the release of a
connection to a space for its released drive roots) follows the connection's FILES level instead of keeping a snapshot;
a team share level above the connection's is refused with 400; a first release without a level gets the connection's
level instead of READ. No DDL; a conversion command for shares stored before; the drives drawer shows the share kind.

## Changelog entries

- **Changed (behaviour): a team share of a connected-drive place follows the connection.** The release of a connection to a space for the drive roots released there (`POST driveRoots/{id}/releases`, the "files only" share) stored its FILES level as a snapshot capped at write time, so a later change of the connection's FILES level was not followed. Now (`AgentConnectionsService::buildTeamShareFilesCeiling()`): - a `filesLevel` equal to the connection's own FILES level, or none for the space's first root, is stored "as the connection": the agent works in the space with the connection's FILES level of the moment, up and down (lowered by a place's own level as before); - a `filesLevel` below the connection's level is a fixed cap that stays (capped at read time while the connection is lower); - a `filesLevel` above the connection's level is **refused with 400** (`AgentConnectionRefusedException`), as a place's own level is; it was clamped before; - **a release without `filesLevel` for a space's first root gets the connection's level, no longer READ.** A release without it for a space that has a share keeps the stored level; the share restored when "only for me" ends a whole share stays a fixed READ (also while the connection is at READ: a later raise does not reach it). Stored in the existing JSON column `capabilityCeilings` of the releases: "as the connection" is the ceiling that caps nothing (`AgentConnectionRelease::CEILING_AS_CONNECTION`, `SEND_BY_RULE`, as a system connection's release to its own space has always been stored). **No DDL.** An older version reads such a row the same way. → `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, section "The level of a team share" (the write rule as a table, the effective level at read time, storage, OFF, the restored share); the roots-only release paragraph and "The level of a place" link to it; the tools skill's routing row for connected drives names `teamFilesLevel`
- **Added: `teamFilesLevel` and `effectiveTeamFilesLevel`** on every root release of the drives answer (`AgentConnectionDriveRootRelease`, not stored, `AgentConnectionDriveReleasesService::fillTeamFilesLevels()`): the share as stored (null = as the connection, else the fixed level) and what the agent works with in that space on that root (the lowest of the connection's FILES level, `teamFilesLevel` and the root's `filesLevel`; `OFF` while no release of the connection stands there). New: `AgentConnectionRelease::findExplicitCeilingOfCapability()`, `AgentConnectionsService::findOwnLevelOfCapability()`, `findActiveReleasesOfEveryConnection()`. → `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a team share" (bullet "The drives answer" names both fields; every new method named in the section)
- **Added: `app:agent:connections:team-shares-follow-connection`** (`AgentConnectionsTeamSharesFollowConnectionCommand`). A share stored before reads as a fixed cap and never changes by itself: a stored level equal to the connection's level of now may be a snapshot or an explicit choice. The command lists those shares (a dry run, the default; `--connectionId=<id>` for one connection; `findTeamSharesAtTheirConnectionsLevel()`), and with `--apply` lets each follow its connection (`makeTeamShareFollowConnection()`, audited on the connection, main mark kept). Idempotent. → `ddd-module-agents-observability-specialist` › references/console-commands.md (connections table: options, defaults, exit codes); `ddd-module-agents-specialist` SKILL.md command table ("once, after the update"); agent-files-and-connected-drives.md bullet "Shares stored before"
- **Changed (web): the drives drawer shows a files-only share "· as the connection" or its fixed level**, and the release dialog offers the fixed levels below the connection's FILES level and "As the connection" (which sends no `filesLevel`). New from `/admin`: `agentConnectionDriveTeamShareFilesLevelChoicesUnder`, `isAgentConnectionDriveTeamShareAsConnection`, `AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS`, `AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION`; `AgentConnectionDriveRootRelease.teamFilesLevel` / `effectiveTeamFilesLevel`, `AgentConnectionDriveSpaces.connectionFilesLevel`. A fixed level the dialog does not offer (DRAFT, SEND_WITH_APPROVAL, written by an API client) shows its level name. → `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a team share" bullet "The screen" (every new export named)
- **Hosts:** no DDL. After the update, run `app:agent:connections:team-shares-follow-connection` (dry run) and look at the listed shares; run it with `--apply` when they should follow their connection (once; a second run changes nothing). A client that sends a team share `filesLevel` above the connection's level gets 400 now; one that relied on a release without `filesLevel` giving READ sends `READ`. → the CHANGELOG entry itself (host steps); console-commands.md and the entry skill's command table (the command); the docblock of `AdminAgentConnectionDriveRootReleasePostRequestDto::$filesLevel` (generated API docs: 400 above the connection, none = as the connection)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveReleasesService::fillTeamFilesLevels()` | src/Domain/AI/Services/Connections/AgentConnectionDriveReleasesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRootRelease::$effectiveTeamFilesLevel` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRootRelease.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRootRelease::$teamFilesLevel` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRootRelease.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionRelease::CEILING_AS_CONNECTION` | src/Domain/AI/Entities/Connections/AgentConnectionRelease.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionRelease::findExplicitCeilingOfCapability()` | src/Domain/AI/Entities/Connections/AgentConnectionRelease.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionsService::buildTeamShareFilesCeiling()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionsService::findActiveReleasesOfEveryConnection()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionsService::findOwnLevelOfCapability()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionsService::findTeamSharesAtTheirConnectionsLevel()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `AgentConnectionsService::makeTeamShareFollowConnection()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `agentConnectionDriveTeamShareFilesLevelChoicesUnder` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `app:agent:connections:team-shares-follow-connection` | src/Symfony/Commands/Agents/AgentConnectionsTeamSharesFollowConnectionCommand.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `isAgentConnectionDriveTeamShareAsConnection` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.38.4..HEAD`).
`CHANGELOG.md`: only `## Unreleased` changed; the `## 0.38.4` section is as tagged.

- Review of the change:
  - The read-time rule min(connection, share, place) holds on every enforcement path: each reads
    `AgentConnectionsService::getEffectiveLevel()` (the connection's level, lowered to the application's limit and to
    the release's ceiling through `AgentConnectionAccess::getCeiling()`; "as the connection" = `SEND_BY_RULE` caps
    nothing): the agent's outward gate (`requireLevel()`, the place's consent rule under that level), `runPersonStep()`,
    the drive package's person helpers (`findLevel()` / `requireLevelFor()` call `getEffectiveLevel()`, the place
    through `findPersonFilesLevelOfItem()`), approvals, `buildCapabilityLevels()`, `explainLowerLevel()` and teammates
    (`getAccessOfAccount()` picks the release with the highest ceiling; with the min that is still the highest
    effective level). The drive answer's root facts `writesNeedConsent` / `deletesNeedConsent` stay under the
    connection's own level, as documented before; in a space the gate decides with the lower level. Noted in the
    reference, not changed.
  - A share stored before keeps working as an explicit cap: `findExplicitCeilingOfCapability()` returns its stored
    level, a release without `filesLevel` keeps it, only the command converts it. A stored `SEND_BY_RULE` is
    indistinguishable from "as the connection" and reads so: the same levels (that cap never capped), not listed by the
    command. Noted in the reference.
  - Rollback: an older version reads `SEND_BY_RULE` through `lowerLevel(connection, ceiling)` = the connection's level,
    as for a system connection's own release; its rewrite of a share (a root release without a level) stores the capped
    snapshot again. No escalation.
  - The command: dry run by default, `--apply` converts through `makeTeamShareFollowConnection()` (idempotent: false and
    nothing written for a converted, whole, revoked or foreign release), one audit line per change
    (`recordSettingChange`, VISIBILITY, the previous level named), main mark kept; console account, rights lifted, exit
    2 for a bad `--connectionId`. Covered on MariaDB and PostgreSQL (`AgentConnectionTeamSharesFollowConnectionDatabaseTest`).
  - Found and fixed in this pass:
    - `fix(connections)`: the share restored when "only for me" ends a whole share was stored "as the connection" while
      the connection itself was at READ, so a later raise reached it. Now a fixed READ (`isFixedFilesLevel` on
      `syncDriveRootsOnlyRelease()`, `writeDriveRootsOnlyRelease()`, `buildTeamShareFilesCeiling()`), with a test.
    - `fix(web)`: a team share fixed at DRAFT or SEND_WITH_APPROVAL read "Read only" in the drawer; it shows the level
      name now (spec added).
    - `test`: the console listing test still counted 54 visible package commands (55 with the new one).
  - The CHANGELOG names the breaking changes (follows the connection, 400 above, first release at the connection's
    level) and the host steps (no DDL, the command dry run then `--apply`, clients send `READ` explicitly).
- Skills new or updated, their `description` triggers: no new skill, no description changed.
  `ddd-module-agents-tools-specialist` (description at the limit) routes "wiring a file store or connected drive"; its
  routing row for connected drives names `teamFilesLevel`, `effectiveTeamFilesLevel` and the command.
  `ddd-module-agents-specialist` (command table) and `ddd-module-agents-observability-specialist` (console-commands.md)
  name the command.
- References and READMEs updated: agent-files-and-connected-drives.md (new section "The level of a team share", the
  roots-only release paragraph, "The level of a place"; in this pass: a stored `SEND_BY_RULE`, the restored fixed READ,
  the consent facts of a root), console-commands.md (command row).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): searched the skills,
  references, `web/README.md` and the drive package's skill for "default READ", "FILES READ", "clamped" and the root
  release route; the old statements (default READ, capped at write time) were replaced in the feature commit. The
  drive package's skill speaks of a person's level following the connection's level, still true. No symbol renamed or
  removed.
- Standards (`ddd-standards`): no token, signed link, secret or new setting; the refusal escapes the connection's label
  (`UnsafeNameCharacters`). Nothing to send back.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "We raised the FILES level of a connected Google Drive, but the agent in the team space still only reads the
    released folder. Why?" → `ddd-module-agents-tools-specialist` (connected drives) → agent-files-and-connected-drives.md
    "The level of a team share": a share stored before is a fixed cap; `app:agent:connections:team-shares-follow-connection`.
  - "Releasing a drive folder to a space with filesLevel SEND_BY_RULE answers 400 now." → same skill and section: a
    team share above the connection's level is refused; leave `filesLevel` out to follow the connection.
  - "What do `teamFilesLevel` and `effectiveTeamFilesLevel` in the drives answer mean, and how does the drawer show
    them?" → same skill and section (bullets "The drives answer", "The screen").
  - "Which command converts the old drive team shares after the update, and is it safe to run twice?" →
    `ddd-module-agents-observability-specialist` (console command reference) or `ddd-module-agents-specialist`
    (command table): dry run by default, `--apply`, idempotent.
