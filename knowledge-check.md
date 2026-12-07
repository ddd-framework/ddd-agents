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

- Pending.

## Open points

- Other tests write `Config::$configTree` the same way for settings that are read with `Config::get()` (not
  `getSetting()`); they pass on Core 3.62. A test of a setting read through `Config::getSetting()` sets it as an
  application config (`TemporaryApplicationConfigDirectory`).
