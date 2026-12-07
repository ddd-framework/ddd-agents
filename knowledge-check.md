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
  CHANGELOG.md (`## 0.24.1`); `ddd-module-agents-tools-specialist` references/agent-connections.md ("Locks and
  counters of the connections", the table).
- **Fixed: the voice attach lease and the activity narrator lock on a cache that refuses every lock.** — CHANGELOG.md
  (`## 0.24.1`); `ddd-module-agents-voice-specialist` references/call-life-and-session-worker.md (the lease
  paragraph); `ddd-module-agents-tools-specialist` references/agent-connections.md (last paragraph of the section).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionLockCacheService` (`getLockAndCounterCache()`, `resolveLockAndCounterCacheGroup()`, `canCacheHoldLocks()`, `canCacheCount()`, `PROBE_KEY_PREFIX`) | src/Domain/AI/Services/Connections/AgentConnectionLockCacheService.php | CHANGELOG.md; tools references/agent-connections.md |
| `AgentConnectionsConfiguration::getLockCacheGroup()`; config key `AI.agentConnections.lockCacheGroup` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php, config/app/AI/agentConnections.php | CHANGELOG.md; tools references/agent-connections.md; config-map.md |
| `GoogleAgentConnectionAdapter::REFRESH_LOCK_POLL_MILLISECONDS`; protected `getRefreshLockCache()`, `canCacheHoldLocks()`, `waitForRefreshLock()`, `acquireRefreshLock()`, `refreshAndStoreAccessTokenWhenDue()`, `getAgentConnectionLockCacheService()` | src/Domain/AI/Services/Connections/Adapters/Google/GoogleAgentConnectionAdapter.php | tools references/agent-connections.md (override points) |
| `AgentConnectionReadCacheService::GENERATION_TTL_SECONDS`; protected `findGeneration()`, `getCounterCache()`, `getResultCache()`, `getAgentConnectionLockCacheService()` | src/Domain/AI/Services/Connections/AgentConnectionReadCacheService.php | tools references/agent-connections.md |
| protected `AgentLiveVoiceSessionsService::canCacheHoldLocks()` | src/Domain/AI/Services/Voice/SessionWorker/AgentLiveVoiceSessionsService.php | voice references/call-life-and-session-worker.md |
| protected `AgentActivityLinesService::canCacheHoldLocks()` | src/Domain/AI/Services/Conversations/AgentActivityLinesService.php | tools references/agent-connections.md (last paragraph) |

Left out with a reason: the test doubles under `tests/Support/Connections/LockCache/`, the probe script
`tests/Support/bin/probe-apcu-cache-locks.php` and the new fields of the voice test double `LeaseAndCounterCacheDouble`
are test code. `AgentRealtimeChannelService::acquireMailboxLock()` is unchanged: a refused mailbox lock already means
"write without it" after five 20 ms tries, never a wait that fails. No route, console command, server message or web
symbol is new.

## Knowledge pass (the building session; a fresh pass follows before the tag)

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
