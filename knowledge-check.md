# Knowledge check 0.24.1

Version: 0.24.1
Since: v0.24.0

Patch: three fixes of locks and counters on a cache that refuses them (APCu loaded but switched off for the CLI), one
new optional setting with a safe default, no schema change, no wire change.

## Changelog entries

- **Fixed: a worker without APCu refreshed no Google token.** — CHANGELOG.md (`## 0.24.1`);
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Locks and counters of the connections");
  `ddd-module-agents-specialist` references/config-map.md (`agentConnections.php` row: `lockCacheGroup`);
  `config/app/AI/agentConnections.php` (`lockCacheGroup`).
- **Fixed: invalidating the read cache of a connection took no effect, and threw in a worker without APCu.** —
  CHANGELOG.md (`## 0.24.1`, with the removed protected `getGeneration()`); `ddd-module-agents-tools-specialist`
  references/agent-connections.md ("Locks and counters of the connections", the table, "Limits a host should know").
- **Fixed: the voice attach lease and the activity narrator lock on a cache that refuses every lock.** — CHANGELOG.md
  (`## 0.24.1`); `ddd-module-agents-voice-specialist` references/call-life-and-session-worker.md (the lease
  paragraph); `ddd-module-agents-tools-specialist` references/agent-connections.md ("Limits a host should know").

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionLockCacheService` (`getLockAndCounterCache()`, `resolveLockAndCounterCacheGroup()`, `canCacheHoldLocks()`, `canCacheCount()`, `PROBE_KEY_PREFIX`; protected `getAgentConnectionsConfiguration()`, `isCacheGroupConfigured()`, `$canHoldLocksByCacheObjectId`, `$canCountByCacheObjectId`) | src/Domain/AI/Services/Connections/AgentConnectionLockCacheService.php | CHANGELOG.md; tools SKILL.md (AgentConnections row); tools references/agent-connections.md ("Locks and counters of the connections": group order, probes, only a yes remembered, probe keys) |
| `AgentConnectionsConfiguration::getLockCacheGroup()`; config key `AI.agentConnections.lockCacheGroup` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php, config/app/AI/agentConnections.php | CHANGELOG.md; tools references/agent-connections.md; config-map.md |
| `GoogleAgentConnectionAdapter::REFRESH_LOCK_POLL_MILLISECONDS`; protected `getRefreshLockCache()`, `canCacheHoldLocks()`, `waitForRefreshLock()`, `acquireRefreshLock()`, `refreshAndStoreAccessTokenWhenDue()`, `getAgentConnectionLockCacheService()` | src/Domain/AI/Services/Connections/Adapters/Google/GoogleAgentConnectionAdapter.php | tools references/agent-connections.md (override points) |
| `AgentConnectionReadCacheService::GENERATION_TTL_SECONDS`; protected `findGeneration()` (replaces the removed protected `getGeneration()`), `getCounterCache()`, `getResultCache()`, `getAgentConnectionLockCacheService()` | src/Domain/AI/Services/Connections/AgentConnectionReadCacheService.php | CHANGELOG.md (the removed `getGeneration()`); tools references/agent-connections.md (override points) |
| protected `AgentLiveVoiceSessionsService::canCacheHoldLocks()` | src/Domain/AI/Services/Voice/SessionWorker/AgentLiveVoiceSessionsService.php | voice references/call-life-and-session-worker.md |
| protected `AgentActivityLinesService::canCacheHoldLocks()` | src/Domain/AI/Services/Conversations/AgentActivityLinesService.php | tools references/agent-connections.md ("Limits a host should know") |

Left out with a reason: the test doubles under `tests/Support/Connections/LockCache/`, the probe script
`tests/Support/bin/probe-apcu-cache-locks.php` and the new fields of the voice test double `LeaseAndCounterCacheDouble`
are test code. `AgentRealtimeChannelService::acquireMailboxLock()` is unchanged: a refused mailbox lock already means
"write without it" after five 20 ms tries, never a wait that fails. No route, console command, server message or web
symbol is new.

## Building session notes

- Checked: `git diff v0.24.0..HEAD` against the code around it. Every `acquireLock()` of the package:
  the Google refresh (now probed, group by `lockCacheGroup` → `redis` → default), the voice attach lease (probed on
  the first refusal only, so a held lease still waits 20 s and is skipped), the activity narrator lock (probed only
  when the lock is refused and the call and line caps are not reached; the release skips a null token), the realtime
  mailbox lock (unchanged, reason above).
- The read cache: `invalidateConnection()` and `remember()` use the same cache and the counter key space
  (`increment()` / `getCounter()`); results live in that cache, so a host with Redis shares results and generations
  across processes; a cache that cannot count is never read. The probe answers are remembered per cache instance only
  when yes, so an outage is probed again.
- Real APCu: `AgentConnectionLockCacheTest` runs Core's `Apc` in a PHP process with `-d apc.enable_cli=0` and with
  `=1` (skipped without APCu or in a hosted run).
- Core floor stays `^3.59.0`: the setting is read through `AgentConnectionsConfiguration` (`Config::get()`), not
  `Config::getSetting()`, which arrived in Core 3.60.0.

## Knowledge pass (a fresh session, not the one that built the change)

- Checked: `git diff v0.24.0..HEAD` (commit `02329018`) against the code around it and Core's cache (`Apc`,
  `RedisAtomicCounterTrait`: `acquireLock()` is one `SET NX EX` / `apcu_add`, `increment()` and `getCounter()` share
  the `ddd.ctr.` key space, `increment()` sets the TTL only on creation). The Google refresh: a refused
  `acquireLock()` (or one that throws) is probed with a fresh key; a working Redis that answers "held" passes the
  probe and the caller waits as before; a probe that fails while a real lock is held only lets a second refresh run,
  which is harmless (the old refresh token is kept when Google returns none). Only a yes is remembered, per cache
  instance; a later outage then waits 20 s and fails as before (documented). Read cache: `remember()` and
  `invalidateConnection()` use one cache and one key space; the access fingerprint keeps the reach in the key, so a
  stale read can only be stale in content or state. `invalidateConnection()` catches the counter step;
  `persistIgnoringRights()` calls it first and no longer fails on APCu switched off for the CLI. Probe keys: TTL 1 s
  (locks, released at once) and 5 s (counter, deleted at once). Voice and narrator probes: the same pattern on the
  `redis` group. `vendor/bin/phpunit` green (9448 tests, 335 skipped), the new tests including the real-APCu runs with
  `apc.enable_cli=0` and `=1` green; `ddd-knowledge-check release --since v0.24.0` OK.
- Read as the host developer: what a host must do (nothing, or `lockCacheGroup` when its shared group has another
  name) is in the changelog and the config file; missing were the limits of a host without any shared group (no
  invalidation across processes, the voice lease off, the narrator caps not counted) and that the voice lease and the
  narrator lock ignore `lockCacheGroup`. Added to the changelog, references/agent-connections.md ("Limits a host
  should know") and references/call-life-and-session-worker.md.
- Skills new or updated, their `description` triggers: no description changed (the tools skill's is near its limit);
  the tools skill's AgentConnections routing row names `lockCacheGroup`, `AgentConnectionLockCacheService` and the
  error text "Another call is refreshing the Google token".
- References and READMEs updated in this pass: CHANGELOG.md (`## 0.24.1`: boundaries and releases were never stale,
  the removed `getGeneration()`, the voice and narrator limits, hosts without a shared group);
  references/agent-connections.md (corrected staleness sentence, all override points, "Limits a host should know");
  references/call-life-and-session-worker.md (the lease group); tools SKILL.md (routing row). No README names the
  connection caches.
- Stale knowledge removed: "a changed level, boundary or release could be answered from a cached read" — boundaries
  and releases are part of the access fingerprint; corrected in the changelog and the reference. The orphaned doc
  comment above `AgentActivityLinesService::canCacheHoldLocks()` moved back to `cache()` and now says that Core
  answers its default group when `redis` has no settings.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Our worker fails with 'Another call is refreshing the Google token of this connection' every hour — why?" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md ("Locks and counters of the connections").
  - "Our Redis group is called `valkey`; where do the connection locks go?" -> ddd-module-agents-tools-specialist ->
    references/agent-connections.md (`lockCacheGroup`); ddd-module-agents-specialist -> references/config-map.md.
  - "Two workers wrote every voice transcript row twice" -> ddd-module-agents-voice-specialist ->
    references/call-life-and-session-worker.md (the lease, the `redis` group).
- Findings for the code (none blocking for this patch; see the release report): `invalidateConnection()` resolves the
  cache (`getCounterCache()`) outside its `try`, so a throwing service lookup or cache construction would still
  escape (today `Cache::instance()` does not connect, so it does not); the remembered yes keeps a refresh waiting 20 s
  during a later cache outage instead of refreshing without the lock; a generation counter expires
  `GENERATION_TTL_SECONDS` after its creation (a bump never extends it), so a cached read younger than 120 s could be
  served again in the instant the counter restarts at the same number; the voice lease and the narrator lock ignore
  `lockCacheGroup`.
