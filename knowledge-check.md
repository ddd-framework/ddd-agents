# Knowledge check 0.38.1

Version: 0.38.1
Since: v0.38.0

A patch release: read-only facts `writesNeedConsent` / `deletesNeedConsent` per root of the drive answers, computed by
the outward gate's own level functions (the levels part of `runOutwardStep()` moved into
`AgentConnectionDrivePlaceLevel`, no behaviour change), and the drives drawer naming them.

## Changelog entries

- **Added: whether the agent asks before a write and before a delete, per place of a connected drive.** Every root of the drives answer (`AdminAgentConnectionDriveRootsGetResponseDto`, all drive routes) carries the read-only facts `writesNeedConsent` and `deletesNeedConsent` (`AgentConnectionDriveRoot`, never stored; `true` asks, `false` runs without a yes, `null` = the agent does not make that step there). They tell apart two places that both show "write without asking": a place left as a `SEND_BY_RULE` connection still asks before a delete (trash), a place set to `SEND_BY_RULE` does not. Computed by the outward gate's own function (`AgentConnectionDrivePlaceLevel::findConsentNeedOfFileStepUnder()` on `levelsRequireConsentForStep()` and `placeDecidesWithoutConsentUnder()`, which `AgentConnectionOperationsService::runOutwardStep()` now calls for the levels part of its decision); no behaviour changes. Before the column `filesLevel` exists every root reads as its connection. Web: the types (`AgentConnectionDriveRoot`) and the drives drawer, which names the difference beside the effective level ("Ada writes without asking, asks before deleting"; new text keys in the context `agent-connection-drive`). → `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md, "The level of a place" (bullet "Whether the agent asks there", with the connection × place table); the web types carry the docblocks.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionDrivePlaceLevel::findConsentNeedOfFileStepUnder()` | src/Domain/AI/Entities/Connections/AgentConnectionDrivePlaceLevel.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDrivePlaceLevel::levelsRequireConsentForStep()` | src/Domain/AI/Entities/Connections/AgentConnectionDrivePlaceLevel.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDrivePlaceLevel::placeDecidesWithoutConsentUnder()` | src/Domain/AI/Entities/Connections/AgentConnectionDrivePlaceLevel.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRoot::$deletesNeedConsent` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionDriveRoot::$writesNeedConsent` | src/Domain/AI/Entities/Connections/AgentConnectionDriveRoot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.38.0..HEAD`).

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-tools-specialist` already
  names "connected drives (… roots and their FILES level …)" and "a drive folder read-only"; it stands at the
  1,024-character limit, so nothing was added. No other description touches place levels.
- References and READMEs updated: with the change agent-files-and-connected-drives.md ("Whether the agent asks there":
  the facts, the connection × place table, the gate functions, the drawer texts). This pass: agent-connections.md
  said "A rule never covers a removal" and "a removal always waits for a yes" without the exception a drive place at
  `SEND_BY_RULE` makes (since 0.36.0; it is what `deletesNeedConsent` false shows) — both now name it and link the
  place level. No web README names the drawer's lines; the web types carry docblocks.
- Stale knowledge removed: searched skills, references, READMEs and docblocks for `needsConsentForWrites`,
  `allowsWritesWithoutConsent`, "removal always", "always asks", the place table rows. The VO methods stay (still
  used by the person gate and the store), the place table (`SEND_BY_RULE`: "writes, a trash included, without a yes")
  agrees with the new table; the two agent-connections.md sentences were the only contradiction (fixed above). No
  symbol renamed or removed.
- `CHANGELOG.md`: one entry under `## Unreleased`, accurate (no behaviour change, verified below). A patch, so 0.38.1.
- Standards (`ddd-standards`): read-only computed properties on an existing answer, no token, signed link, secret,
  setting or env variable, no foreign input handled; the web texts go through `t()` with keys in `i18n-keys.json`
  (`i18n-keys.mjs --check` green in the build). Nothing to send back.
- Trigger questions (a fresh session picks the right skill):
  - "The screen shows 'write without asking' for two folders, but in one the agent still asks before a delete — why?"
    → `ddd-module-agents-tools-specialist` ("connected drives … roots and their FILES level") →
    agent-files-and-connected-drives.md, "Whether the agent asks there": a place left as a `SEND_BY_RULE` connection
    keeps the connection's rule (a removal asks, `deletesNeedConsent` true); a place set to `SEND_BY_RULE` trashes
    without a yes (false). Store `SEND_BY_RULE` on the place to stop the delete asking.
  - "What does `writesNeedConsent: null` mean in the drives answer?" → same skill and section: the agent does not
    write there at all (a `READ` place or an unknown stored value, the connection below `WRITE_WITH_APPROVAL`, a root
    not active); the drawer shows no consent line then. (A host session with the drive client package may open
    `ddd-module-clouddrive-specialist` first; it links the connected-drive places here.)

## Review of the diff (this pass)

- **The gate's decision is unchanged: verified case by case.** Old (v0.38.0): A `place?->needsConsentForWrites()`
  (place = `WRITE_WITH_APPROVAL`) → ask; B `place?->allowsWritesWithoutConsent() && level === SEND_BY_RULE` → ask only
  on an untrusted read; C `level !== SEND_BY_RULE || removal || untrusted || chat file needing consent || !ruleCovered`.
  New: A' `levelsRequireConsentForStep()` = (place `WRITE_WITH_APPROVAL`) → true; else (place `SEND_BY_RULE` and level
  `SEND_BY_RULE`) → false; else `level !== SEND_BY_RULE || removal`. B' `placeDecidesWithoutConsentUnder()` = the same
  condition as B. C' `untrusted || chat file || !ruleCovered`. Place `WRITE_WITH_APPROVAL` (any level): A = A' → ask.
  Place and level `SEND_BY_RULE`: A' false, B' = B → untrusted only. Every other case (no place level, place
  `SEND_BY_RULE` under a lower level; `READ` / unknown is refused earlier by `requirePlaceAllowsWrites()`): A' ∨ C' =
  C, with the same evaluation order (levels, then untrusted, then chat file, then rule), so no signal lookup runs that
  did not run before. `$drivePlaceLevel === null` ↔ `$placeFilesLevel === null` (the VO's `filesLevel` is a non-null
  string). Connection levels below SEND_BY_RULE always ask (A' true) as before through C. Covered by the 70
  data-set test `AgentConnectionDrivePlaceConsentFactsTest` (every connection level × place level × column present or
  not, against the real `runOutwardStep()` with the level refusal of `requireLevel()`) and the unchanged gate tests.
- **The facts match the gate's place lookup:** `findDecidingPlaceFilesLevelOfRoot()` returns null before the DDL and
  for a root without a level, an unknown stored value as `READ` (fail closed), as `findPlaceFilesLevelOfItemIds()`
  does; inactive roots get null. The facts use the connection's level, not a space release's lower ceiling —
  documented ("a release to a space may lower the level there").
- **The builder's note (point 5): no gap, and unchanged by this patch.** Under a place at `SEND_BY_RULE` and a
  connection at `SEND_BY_RULE` the gate skips `isCoveredByRule()` and the chat-file check (branch B, introduced with
  place levels in 0.36.0 and identical through 0.38.0; this patch only moved its condition into a function). Both
  skipped checks are vacuous for every step that can reach that branch: a place level exists only for a FILES write
  (`findPlaceFilesLevelOfOperation()` returns null for every other capability and for reads), and no FILES step ever
  carries recipients (recipients are set only by the mail, calendar and chat tool packages and from a stored mail
  draft or event of an approval) or a `chatPost`. For a FILES step without recipients `areAllRecipientsInternal()` is
  true, so `isCoveredByRule()` is always true and the chat check always false: branch C would decide exactly as B
  does. No outward step reaching people can reach branch B. Residual, theoretical: a host's own tool that built a
  FILES operation with recipients would skip the rule check there; hardening (keep the rule and chat checks in B) is an
  open point, not a defect of this release.
- **Web:** the drawer shows the line only when `writesNeedConsent` is not null, so an older server (no facts) and a
  read-only place show nothing; two specs pin it. Five text keys with context `agent-connection-drive`.
- No defect found that needed a `fix:` commit.

## Runs

- `vendor/bin/phpunit`: 10,069 tests green (380 database tests skipped without a driver; the flaky voice delegation
  test passed).
- Connection integration tests (`--testsuite integration --filter AgentConnection`, own compose project and ports,
  stopped afterwards): MariaDB 8 tests green, PostgreSQL 8 tests green.
- Web: typecheck green; vitest 339 files, 2,990 tests green; build green (i18n-keys check, package check).
- `ddd-knowledge-check release --since v0.38.0 --dir .`: 5 new symbols, 5 named, 0 left out, 0 not named;
  consistency 6,645 symbols and 247 links, 0 findings; only complaint the version (`composer.json` names 0.38.0 until
  the release bump).

## Open points

- Hardening for host extensions: branch B of `runOutwardStep()` could keep `isCoveredByRule()` and the chat-file check
  (vacuous for the package's own FILES steps), so a FILES operation that ever carries recipients cannot skip the rule.
- The facts describe the connection's own level; where a space's release ceiling is lower, the agent in that space
  may ask (or be refused) where the fact says it writes without asking (documented on the property).
