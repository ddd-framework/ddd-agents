# Knowledge check 0.38.0

Version: 0.38.0
Since: v0.37.0

A minor release (0.x: breaking in behaviour): a place's FILES level of a connected drive binds a person's writes too
(`runPersonStep()` refuses in a READ place with 403, `AgentConnectionPlaceReadOnlyException`), with helpers for a screen
that hides the write actions; a mount's outward-write decision made by its store is kept, so a connected-drive place at
`SEND_BY_RULE` reads `rw`. No DDL (the column `filesLevel` exists since the place levels; before it nothing changes).

## Changelog entries

- **Changed (behaviour): a place's FILES level now binds a person's writes too.** `AgentConnectionOperationsService::runPersonStep()` (a person's upload, new folder, copy into, rename, move, trash or replaced content through a screen or a drive package) checks the level of the place the write touches (item and target folder, the strictest wins), as the agent's gate does: a place set to `READ` refuses with **403** (`AgentConnectionPlaceReadOnlyException`, a `ForbiddenException` with `reasonCode` `PLACE_READ_ONLY` and `agentConnectionDriveRootId`; the message names the place and the connection; audited as `REFUSED_BY_GUARD`), the connection's owner included. `WRITE_WITH_APPROVAL` and `SEND_BY_RULE` let a person's write through without a consent step; no level inherits. Before, a person's write checked only the connection's level and went through in a read-only place. Before the column `filesLevel` exists, or while no place has a level, nothing changes and no adapter is built (`AgentConnectionDrivePlaceLevelsService::hasPlaceWithOwnFilesLevel()`). **Hosts and client packages:** hide the write actions (upload, new folder, copy into, rename, move, trash) in a read-only place, and show a 403 with `reasonCode` `PLACE_READ_ONLY` as the refusal it is. — skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a place" ("The gate of a person": 403, `reasonCode`, `agentConnectionDriveRootId`, `AgentConnectionOperationsService::PLACE_READ_ONLY_FOR_PERSON`, the owner included, `hasPlaceWithOwnFilesLevel()`; the READ row of the table names the person, added in this pass; "Writes through a mount of another package" names `runPersonStep()`, this pass); references/agent-connections.md (connected drives, the place paragraph); SKILL.md (connected drives paragraph); web `agent-connections-types.ts` (`filesLevel` docblock, this pass). The CHANGELOG entry names it breaking (marked in this pass) and the host duty (hide write actions, show a 403 `PLACE_READ_ONLY`).
- **Added: the level a person works with in a place**, for a screen that hides write actions: `AgentConnectionDrivePlaceLevelsService::findPersonFilesLevelOfItem()` (READ in a read-only place, else the person's level) and `findPlaceFilesLevelOfItem()`; for a client that holds the place's level itself `AgentConnectionDriveRoot::personCeilingOfPlaceFilesLevel()` and `AgentConnectionDrivePlaceLevel::findPersonFilesLevelUnder()`. — skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a place", "Hiding the write actions of a read-only place" (all four, with the `lowerLevel()` formula); SKILL.md (`findPersonFilesLevelOfItem()`).
- **Fixed: a mount's outward-write decision made by its store is kept.** `AgentDriveStoresService` no longer overwrites `AgentDriveMount::$isOutwardWriteConsentRequired` that a store set (true or false) with `AI.drives.outwardWritesNeedConsent`; the setting and the hook `isOutwardWriteConsentRequired()` only fill a mount left null. A connected-drive place at `SEND_BY_RULE` is now described to the model as `rw`, as its writes run, not as "write with consent". — skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "Writes into an outward-visible space" (a decision the store made is kept, the connected-drive place at `SEND_BY_RULE` mounted with false); SKILL.md (file store paragraph: "unless its store set `isOutwardWriteConsentRequired` false itself (kept)"); skill `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md, "Writes into an outward-visible drive space" (rewritten in this pass: the store's own decision kept, connected-drive writes decided by the gate and the place level); `AgentDriveMount` docblocks.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionDrivePlaceLevel::findPersonFilesLevelUnder()` | src/Domain/AI/Entities/Connections/AgentConnectionDrivePlaceLevel.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDrivePlaceLevelsService::findPersonFilesLevelOfItem()` | src/Domain/AI/Services/Connections/AgentConnectionDrivePlaceLevelsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionDrivePlaceLevelsService::findPlaceFilesLevelOfItem()` | src/Domain/AI/Services/Connections/AgentConnectionDrivePlaceLevelsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDrivePlaceLevelsService::hasPlaceWithOwnFilesLevel()` | src/Domain/AI/Services/Connections/AgentConnectionDrivePlaceLevelsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRoot::personCeilingOfPlaceFilesLevel()` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionOperationsService::PLACE_READ_ONLY_FOR_PERSON` | src/Domain/AI/Services/Connections/AgentConnectionOperationsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionPlaceReadOnlyException` | src/Domain/AI/Exceptions/Connections/AgentConnectionPlaceReadOnlyException.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.37.0..HEAD`).

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-tools-specialist` already
  names "connected drives (… roots and their FILES level, mounts)" and "a drive folder read-only"; it stands at the
  1,024-character limit, so nothing was added. The other descriptions do not touch place levels or mounts.
- References and READMEs updated: with the change agent-files-and-connected-drives.md ("Writes into an
  outward-visible space", "The level of a place": the gate of a person, hiding the write actions), agent-connections.md,
  the tools SKILL.md. This pass: the READ row of the place table (a person's write refused too), "Writes through a
  mount of another package" (`runPersonStep()`, the store sets the mount from the place's level), owner-consent.md of
  `ddd-module-agents-decisions-and-guards-specialist` (it said connected drives are "unaffected" by the outward-write
  decision without saying that their store decides and is kept), the web `filesLevel` docblock (it described only the
  agent).
- Stale knowledge removed: searched skills, references, READMEs, web sources and docblocks for "person steps
  untouched", "reads and person steps", "mounted read-only", place levels for the agent only. The two hits (the agent
  gate bullet that excluded person steps, the "connected drives are mounted read-only" sentence) were already rewritten
  with the change; the place table's READ row, the web docblock and owner-consent.md were the remaining agent-only
  wordings (fixed above). No symbol renamed or removed; `findPlaceFilesLevelOfOperation()` keeps its signature.
- `CHANGELOG.md`: every entry under `## Unreleased`; the person gate now reads **Changed (behaviour, breaking)** (this
  pass) and says what a host and a client package must do: hide upload, new folder, copy into, rename, move and trash
  in a read-only place and show a 403 with `reasonCode` `PLACE_READ_ONLY` as a refusal. A 0.x minor, so 0.38.0.
- Standards (`ddd-standards`): the refusal is the framework's `ForbiddenException` (403 JSON through the kernel's
  exception listener, no own error format); the place name and the connection label are provider and user text and go
  through `UnsafeNameCharacters::escapeUnsafeNameCharacters()` before message and audit; no token, signed link, secret
  or setting added; the outward-write decision keeps the existing setting `AI.drives.outwardWritesNeedConsent` (config,
  no env variable).
- Trigger questions (a fresh session picks the right skill):
  - "After the update a person's upload into a connected-drive folder answers 403 PLACE_READ_ONLY — why, and how do we
    hide the button?" → `ddd-module-agents-tools-specialist` ("connected drives … roots and their FILES level", "a
    drive folder read-only") → agent-files-and-connected-drives.md, "The level of a place": the gate of a person;
    `findPersonFilesLevelOfItem()` / `AgentConnectionDriveRoot::personCeilingOfPlaceFilesLevel()`. (A host session
    with the drive client package may open `ddd-module-clouddrive-specialist` first, "a drive call answers 4xx"; that
    package owns the screen and links here.)
  - "Our connected drive place is set to write without consent, but the agent's state line says write with consent" →
    `ddd-module-agents-tools-specialist` ("connected drives", "mounts") → "Writes into an outward-visible space": the
    store's own `isOutwardWriteConsentRequired` false is kept since 0.38.0; or `ddd-module-agents-decisions-and-guards-specialist`
    › owner-consent.md, which points there.

## Review of the diff (this pass)

- **The connection's owner is refused too in a READ place: intended and documented.** The changelog, the reference and
  the test (`testTheStricterPlaceOfItemAndTargetDecidesAPersonsMove`, owner's reach) say so; the message tells where
  the level is changed (the owner changes the place in the drive settings), so the owner is never stuck.
- **No extra cost before the column or without levels: holds.** `findPlaceFilesLevelOfOperation()` asks
  `hasPlaceWithOwnFilesLevel()` before it builds an adapter; before the DDL the schema verdict (cached complete, a
  missing one rechecked per process after 60 s) answers false, without levels one roots query and no provider read
  (`testBeforeTheColumnExistsAPersonsWriteRunsAsBefore`). The agent's gate got the same early exit (before, it built the
  adapter first). With a level set the roots are queried twice per write (once in the early check, once in the
  strictest-place walk): a small database read, no provider call; left as an open point.
- **403 JSON: holds.** `AgentConnectionPlaceReadOnlyException` is a `ForbiddenException` (code 403); the kernel's
  exception listener answers `toJSON()` with the code, and the public `reasonCode` and `agentConnectionDriveRootId`
  are in that JSON — pinned in this pass (`testTheRefusalReachesAScreenAs403JsonWithItsReasonCode`). The package has no
  controller that runs a person step; the drive client package calls `runPersonStep()` (upload, new folder, copy,
  rename, move, trash, replace content) and does not catch the exception around those calls; where it walks folders
  for a copy it turns a `ForbiddenException` of a read into a refused line, as before.
- **Nested places: the stricter one wins, both ways.** Pinned in this pass (`testNestedPlacesTheStricterOneDecidesAPersonsWrite`:
  an outer READ over an inner without consent and the reverse both refuse, naming the READ root; two writable levels
  let it through).
- **The store's consent decision is kept both ways: holds.** `applyOutwardWriteConsentDecision()` returns early on a
  non-null value; `testADecisionTheStoreMadeIsKeptSoTheStateLineMatchesThePlace` covers false under the default true and
  true under the setting false, `testTheHookIsNotAskedForAMountTheStoreDecided` the hook. The drive client package's
  external store sets false only for a READ_WRITE mount (a place at `SEND_BY_RULE`).
- No defect found that needed a `fix:` commit; the two tests are one `test:` commit.

## Runs

- `vendor/bin/phpunit`: 9,996 tests green (380 database tests skipped without a driver; the flaky voice delegation test
  passed).
- Connection integration tests (`--testsuite integration --filter AgentConnection`, own compose project and ports,
  stopped afterwards): MariaDB 8 tests green, PostgreSQL 8 tests green.
- `ddd-knowledge-check release --since v0.37.0 --dir .`: 7 new symbols, 7 named, 0 left out, 0 not named; consistency
  6,639 symbols and 247 links, 0 findings; only complaint the version (`composer.json` names 0.37.0 until the release
  bump).

## Open points

- With a place level set, a write queries the connection's roots twice (`hasPlaceWithOwnFilesLevel()` and the walk);
  one read could serve both.
- A host session with the drive client package may route a `PLACE_READ_ONLY` question to that package's skill first;
  its knowledge should name the code and link the place levels here on its next release.
- The drive client package ingests an upload (blob, scan) before `runPersonStep()` refuses it in a read-only place;
  the blob is discarded (`finally`), but a pre-check with `findPersonFilesLevelOfItem()` would spare the work.
