# Knowledge check 0.20.0

Version: 0.20.0
Since: v0.19.0

## Changelog entries

- **Changed: a drive root released to a space works there by itself, files only.** `releaseRootToAgentSpace()`
  (`POST driveRoots/{id}/releases`, new optional `filesLevel`) keeps one release of the connection per space for its
  released roots only (`AgentConnectionRelease::isDriveRootsOnly()`, boundary kind `KIND_DRIVE_ROOTS_ONLY`,
  `AgentConnectionDriveReleasesService::syncDriveRootsOnlyRelease()`, `AgentConnectionsService::writeDriveRootsOnlyRelease()`);
  `getVisibility()` stays OWNER_ONLY, OWNER_ONLY keeps these releases (`revokeReleases(..., keepDriveRootsOnly)`). —
  `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md ("A released root works in its
  space at once", the rule-roots and "Which spaces use a root" bullets), SKILL.md (task row of the drives reference)
- **Changed: sharing a connection names what the space gets.** `POST connections/{id}/settings` takes
  `sharedCapabilities` (`setVisibility()`, `buildReadCeilingsOfCapabilities()`); the sharing dialog and the levels
  drawer tick nothing by default, the drive dialog shares FILES alone. — `ddd-module-agents-tools-specialist`
  references/agent-connections.md (the "Reach" bullet), SKILL.md (task row of the connections reference)
- **Changed (screen):** release chips "files only" / "not in effect yet" with "Put it in effect, files only", the FILES
  level in the release dialog, `driveRootsOnlyAgentSpaceIds` in the drive answer. —
  references/agent-files-and-connected-drives.md (same bullet), `ddd-module-agents-specialist`
  references/admin-exports.md (the `AgentConnectionDriveRootsResponse` row)

## New symbols

No new class or exported web symbol (the gate counts 0). The new public methods and constants are named in
agent-files-and-connected-drives.md (`AgentConnectionRelease::isDriveRootsOnly()`,
`AgentConnectionsService::writeDriveRootsOnlyRelease()`, `AgentConnectionDriveReleasesService::syncDriveRootsOnlyRelease()`,
`KIND_DRIVE_ROOTS_ONLY`, the new parameter of `revokeReleases()`) and agent-connections.md
(`AgentConnectionsService::buildReadCeilingsOfCapabilities()`). `AgentConnectionScopeBoundaries::isDriveRootsOnly()` /
`forDriveRootsOnly()` and `DRIVE_ROOTS_ONLY_VALUE` are the stored form behind `isDriveRootsOnly()` and are not named
separately. The new web component `AgentConnectionShareCapabilitiesField` is internal to the connection screens (not
exported from `./admin`). The new wire fields `AgentConnectionDriveRootReleaseArg.filesLevel` and
`AgentConnectionSettingsArg.sharedCapabilities` belong to their `Agent*Arg` types (left out by the exports map), and
`AgentConnectionDriveRootsResponse.driveRootsOnlyAgentSpaceIds` is named in admin-exports.md.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description change — the tools-specialist description
  already routes connections and connected drives; the SKILL.md task rows now name `sharedCapabilities` and "a root
  released to a space without the connection (files only, not in effect yet, `filesLevel`)".
- References and READMEs updated: in the change commit agent-files-and-connected-drives.md and agent-connections.md.
  In this pass: agent-files-and-connected-drives.md (a rule root is never released to single spaces; WHOLE_ACCOUNT
  stays possible beside releases for released roots only, since they are no share; OFF or an unknown `filesLevel` is
  refused; `POST connections/{id}/release` replaces the release too; after a whole share ends, the roots released
  there get their roots-only release again (written in the maintainer's follow-up, see below); the connection detail lists the release among `releases`; what
  "Put it in effect" sends; roots released before 0.20.0; no schema change); agent-connections.md (a capability the
  connection does not have is refused; a share chosen at connect time gets every capability at most READ; which
  screen ticks what; a roots-only release does not make the connection AGENT_SPACE); admin-exports.md
  (`AgentConnectionDriveRootsResponse` row); SKILL.md task rows; CHANGELOG.md (the "only for me" clause: a space whose
  whole share it ends gets its released roots back only with the next root release). README.md, web/README.md and
  AGENTS.md need no change (they do not describe connection releases).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none found — no
  skill, reference or README still says that a root works only while the connection itself is released to the space,
  or "the connection is not shared with this space yet" (the old wording lived only in the code comments and screen
  texts the change replaced).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "I released a Drive folder to a team space, but I don't want to share my mail and calendar with that team — does
    the folder work there, and at which level?" -> ddd-module-agents-tools-specialist ->
    references/agent-files-and-connected-drives.md ("A released root works in its space at once", `filesLevel`).
  - "The drive screen shows a folder release as 'not in effect yet' — why, and what does 'Put it in effect' do?" ->
    ddd-module-agents-tools-specialist -> references/agent-files-and-connected-drives.md (whole share ended, release
    from before 0.20.0).
  - "How do I share a connection with a space but only its calendar, via the settings route?" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md (`sharedCapabilities`,
    `buildReadCeilingsOfCapabilities()`).
- Findings and fixes: the docs did not say that a whole share replacing a roots-only release leaves the roots "not in
  effect yet" once it ends, that the connect-time share still shares every capability, that WHOLE_ACCOUNT can now sit
  beside released roots, or that an invalid `filesLevel` is refused; all fixed in docs, the CHANGELOG clause on "only
  for me" made precise.

## Open points

Not doc fixes, for the maintainer:
- Fixed before the tag (follow-up commit, with tests): OWNER_ONLY writes the roots-only release again in every space
  whose whole share it ended (`restoreDriveRootsOnlyReleases()` → `syncDriveRootsOnlyRelease()`); a connection whose
  own FILES level is OFF gets no roots-only release (it would grant nothing; the screen shows "not in effect yet").
  The docs above and the CHANGELOG say so.
- The connect flow's share (`shareTargetAgentSpaceId` in `AgentConnectionConnectsService`) calls `setVisibility()`
  without `sharedCapabilities`, so it still shares every capability at most READ, unlike the screens.
- With only roots-only releases the connection counts as OWNER_ONLY, so a WHOLE_ACCOUNT rule root may be added; the
  roots-only boundaries list only released item roots, so the rule is not reached from a space, but no test covers the
  combination.
