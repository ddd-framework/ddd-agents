# Knowledge check 0.27.3

Version: 0.27.3
Since: v0.27.2

A test-only release: two tests of the package passed only on Core 3.59 (the version in the package's own `vendor/`)
and failed on Core 3.60+ / 3.61+, which hosts run. No class, setting, skill or behaviour of the package changes.

## Changelog entries

- **Tests: the outward-write setting is set as an application config** (`AgentDriveOutwardWriteConsentTest`, the test
  support class `TemporaryApplicationConfigDirectory`) — CHANGELOG.md only: no skill, reference or README describes the
  tests' config handling
- **Tests: `AgentConnectionLockCacheTest` passes on Core 3.61+** (`tests/Support/bin/probe-apcu-cache-locks.php`) —
  CHANGELOG.md only; the connections reference already names Core 3.61's `CacheCapabilityUnavailableException`

## New symbols

- None below `src/`. `DDD\Tests\Agents\Support\TemporaryApplicationConfigDirectory` is a test support class (below
  `tests/`), no public surface of the package.

## Knowledge pass (a fresh session, not the one that built the change)

- Scope: `git diff --stat v0.27.2..HEAD` touches only `CHANGELOG.md`, `knowledge-check.md` and four files below
  `tests/` (the two tests, `tests/Support/TemporaryApplicationConfigDirectory.php`,
  `tests/Support/bin/probe-apcu-cache-locks.php`); nothing below `src/`, `config/`, `i18n/` or the skills.
- Read: CHANGELOG `## Unreleased` against the net diff. Both entries match: the drive test now writes `AI/drives.php`
  into a temporary application root instead of `Config::$configTree`; the APCu probe catches a throwing
  `acquireLock()` and the test accepts null or a `RuntimeException`. The connections reference
  (tools skill references/agent-connections.md) already names Core's `CacheCapabilityUnavailableException`.
- Helper isolation: `TemporaryApplicationConfigDirectory::create()` saves every listed static property of `Config`
  that exists in the installed Core (roots, the tree, the root ranks, and the per-tier caches of Core 3.60+), clears the
  read caches and adds the folder as an application root; `remove()` puts each property back and deletes the folder.
  The list covers every cache `addConfigRootDirectory()` and `forgetConfigReadSoFar()` of Core 3.62.1 touch (the stage
  roots stay empty: the folder has no `@stages/`). The test keeps the helper in a property before the read-back
  assertion and removes it in `tearDown()`, so a failing case cleans up too. A create + remove round trip leaves the
  config state equal (an uninitialized tree comes back as `[]`, which `Config` treats the same) and the folder gone; no
  `ddd-agents-app-config-*` folder is left in the temp directory after the suite.
- Run: both tests pass on the package's own Core 3.59.0 (7 and 9 tests) and on a scratch copy with Core 3.62.1
  (7 and 9 tests; the drives and connections test folders: 507 tests OK). The v0.27.2 versions of the two tests fail on
  Core 3.62.1 (one failure each), so the change is what makes them pass.

## Open points

- Other tests write `Config::$configTree` the same way for settings that are read with `Config::get()` (not
  `getSetting()`); they pass on Core 3.62. A test of a setting read through `Config::getSetting()` sets it as an
  application config (`TemporaryApplicationConfigDirectory`).
