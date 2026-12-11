# Knowledge check 1.1.6

Version: 1.1.6
Since: v1.1.5

## Changelog entries

- **Tenants of a worker that switches database scopes are kept apart in the shared caches by key, never by clearing a cache.** No host step. Every cache, lock and counter key the package builds from database content (an id of an account, space, conversation, connection or call, or a value read from a table) gets the active scope in front: `AgentDatabaseScopeCacheKeys::buildScopeKeyPart()` / `buildScopedKey()` (new static library `DDD\Domain\AI\Libs\Caches\`), `scope-<16 hex>.`, the scope without its generation. Without an active scope (every host that does not switch) the keys are byte-identical. Covered: the base system prompt, its template, the space context and the inputs versions; the admin read cache; the realtime mailboxes and the client presence statements; the activity lines (locks, budgets, turn feed); live tool phases; model switch continuations; the connection read cache and its generations, the Google token refresh lock, the drive root places, the Slack workspace reads and the once-per-hour line claims; the voice end-after-goodbye and answering-client keys; the runtime settings (cache group and process memo); the cursors of the snapshot strip and the capabilities compaction; the `Agent.UI` screen counters; the evaluation screens. The MariaDB session lock of the message index takes the scope like Core's named locks (`AIConversationMessagesService::buildMessageIndexServerLockName()`). New key builders: `AgentClientPresenceService::buildPresenceKey()`, `AgentUIMCPPackage::buildCounterKeyOfUserTurn()`, `AgentRuntimeSettingsService::buildSettingsCacheKey()` / `buildEnvironmentMemoKey()`, `AgentBaseSystemPromptCacheService::buildInputsVersionKey()`. Content-addressed, configuration, random-id, provider-id and platform-wide keys stay as they are; the list: skill `ddd-module-agents-specialist` › `references/transports-and-workers.md`. Requires `mgamadeus/ddd` ^4.1.0. — `ddd-module-agents-specialist` › references/transports-and-workers.md (section "Several tenant databases in one worker"), SKILL.md task table row, source-ownership.tsv (`Libs/Caches`); `ddd-module-agents-tools-specialist` › references/agent-connections.md (Google refresh lock); `ddd-module-agents-widgets-specialist` › references/agent-ui-and-system-tools.md (mailbox key).
- **The process memo of root purposes is kept per database scope** (added by the knowledge pass): a worker that switched tenants read the purpose of the other tenant's root conversation with the same id outside a run, and with it the blocked tools of a delegation child. `AIConversationPurposesService::buildRootConversationMemoKey()`; unchanged without a scope. A host that already switches scopes deploys this version without overlap of old and new workers (old and new processes use different keys for the overlap). — `ddd-module-agents-specialist` › references/transports-and-workers.md (table row, rolling-deploy paragraph, process memos paragraph).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationMessagesService::buildMessageIndexServerLockName()` | src/Domain/AI/Services/Conversations/AIConversationMessagesService.php | .claude/skills/ddd-module-agents-specialist/references/transports-and-workers.md |
| `AIConversationPurposesService::buildRootConversationMemoKey()` | src/Domain/AI/Services/Conversations/Purposes/AIConversationPurposesService.php | .claude/skills/ddd-module-agents-specialist/references/transports-and-workers.md |
| `AgentBaseSystemPromptCacheService::buildInputsVersionKey()` | src/Domain/AI/Services/SystemPrompts/AgentBaseSystemPromptCacheService.php | .claude/skills/ddd-module-agents-specialist/references/transports-and-workers.md |
| `AgentClientPresenceService::buildPresenceKey()` | src/Domain/AI/Services/ClientTools/AgentClientPresenceService.php | .claude/skills/ddd-module-agents-specialist/references/transports-and-workers.md |
| `AgentDatabaseScopeCacheKeys` | src/Domain/AI/Libs/Caches/AgentDatabaseScopeCacheKeys.php | .claude/skills/ddd-module-agents-specialist/references/transports-and-workers.md |
| `AgentRuntimeSettingsService::buildEnvironmentMemoKey()` | src/Domain/AI/Services/Conversations/RuntimeSettings/AgentRuntimeSettingsService.php | .claude/skills/ddd-module-agents-specialist/references/transports-and-workers.md |
| `AgentRuntimeSettingsService::buildSettingsCacheKey()` | src/Domain/AI/Services/Conversations/RuntimeSettings/AgentRuntimeSettingsService.php | .claude/skills/ddd-module-agents-specialist/references/transports-and-workers.md |
| `AgentUIMCPPackage::buildCounterKeyOfUserTurn()` | src/Presentation/Mcp/Client/Agents/AgentUIMCPPackage.php | .claude/skills/ddd-module-agents-specialist/references/transports-and-workers.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. The `ddd-module-agents-specialist` description
  is at the 1,024-character limit and names "workers" but not database scopes; a scope question reaches Core's
  `ddd-service-specialist` (its description names "a worker serves several tenant databases"), and the agents skill's
  task table routes to transports-and-workers.md. No description change.
- References and READMEs updated: transports-and-workers.md, SKILL.md task row, source-ownership.tsv,
  agent-connections.md, agent-ui-and-system-tools.md (feature commit). Completed by this pass: the purpose memo row,
  the rolling-deploy note for hosts that already switch scopes, the paragraph on process memos vs per-job memos;
  CHANGELOG entry for the fix. Fixed: transports-and-workers.md named Core's reference as a backticked local path
  (`DeveloperSkillNamesExistTest` failed: no such file); now plain text after the skill name.
- Checked in the code (adversarial review):
  - (a) Byte-identical without a scope: every changed site wraps exactly the v1.1.5 expression in
    `AgentDatabaseScopeCacheKeys::buildScopedKey()`, which prepends `''` when `EntityManagerFactory::getActiveScope()`
    is null (checked per site in the diff against v1.1.5; literals pinned for ten sites in
    `AgentDatabaseScopeCacheKeySitesTest`). Message index lock: `MariaDbLockService::buildScopedServerLockName(null, $name)`
    returns the name unchanged; acquire, release and the job-reset release (`forgetClaimFencedWriteStateForNewJob()`)
    all use the builder on the raw name kept in `AIConversationMessageIndexLock`, so no double prefix. With a scope the
    session lock now carries the same server name as Core's transaction-lock branch (`MariaDbDialect::acquireTransactionLock()`,
    raw scope without generation), so the two lock modes still exclude each other. Realtime mailbox: writer
    (`changeMailbox()`), its cache lock and reader (`findOpenMessages()`) go through the one `buildMailboxKey()`; no
    other process reads the key. Rolling deploy: a host without scopes sees identical keys and lock names; a host that
    already switches scopes has an overlap window with different keys (documented: deploy without overlap).
  - (b) Missed sites in `src/` (grep of `Cache::instance`, `acquireLock`, `GET_LOCK`, `RELEASE_LOCK`, `increment(`,
    `getCounter(`, apcu): none left among shared caches. Unscoped on purpose and verified: client tool requests and
    answers and the answer claim (`random_int` ids), probe keys (random), voice session leases and billed seconds
    (provider session id), tool pictures and document texts (sha256), MCP documentation (code), decision circuit
    breaker (platform), inbound drops (platform diagnostics, no text), schema verdicts (keyed by driver, host, port,
    dbname of the active connection), entry-point start and delegation locks (Core `LockService` /
    `acquireTransactionLock`, scoped by Core). Defect found and fixed: the process memo
    `AIConversationPurposesService::$purposeNameByRootConversationId` (outside a run, kept across jobs, not cleared by
    the job reset) was keyed by the bare root id; a worker that switched tenants answered a child's root purpose (and
    so its blocked tools) from the other tenant. Now keyed by `buildRootConversationMemoKey()` (test). Observation, not
    changed: L3 objects of the tool picture store are `<prefix><space id or account-id>/<sha256>` in the store the host
    names; with one bucket for several tenants an erase of one tenant's conversation can delete an object another
    tenant's space with the same id shows with identical bytes (a placeholder then stands in; no content crosses
    tenants because the key holds the sha256). A per-tenant object store (Core `createObjectStorageFromSettings()`)
    avoids it.
  - (c) `DDD\Domain\AI\Libs\Caches\` is in `AgentsModule::OWNED_NAMESPACES` (returned by `getOwnedNamespaces()`);
    no other installed package ships `Domain/AI/Libs`. `tests/Contract/ModuleNamespacesTest.php` passes.
  - (d) Process memos: `AgentRuntimeSettingsService` memo and its read-time map share `buildEnvironmentMemoKey()`,
    invalidation (`forget…`) builds the same key in the scope of the writer; the APC group key uses
    `buildSettingsCacheKey()` on read and delete. Correct. Other static memos are code or config (skills, purposes,
    catalogs) or reset per job (`MCPToolExecutorService::resetToolBlocksForNewJob()`, run tokens, held message index
    locks); `GoogleContactsAgentConnectionAdapterTrait::$warmedUpContactSources` keyed by connection id only skips a
    warm-up request (harmless).
- `ddd-standards`: no own token, secret, setting or foreign-input sink in the diff.
- Stale knowledge removed: none found (no reference names the old unscoped key forms as the only form).
- Public repository: the diff names no application, person or local path.
- Trigger questions (a fresh session picks the right skill):
  - "Our Messenger worker switches tenant databases with setActiveScope(); can the agent package mix caches or locks
    of two tenants?" → `ddd-service-specialist` (database-scopes.md) → `ddd-module-agents-specialist`
    (transports-and-workers.md, "Several tenant databases in one worker").
  - "Which agent cache keys stay platform-wide and why does the tool picture cache not carry the scope?" →
    `ddd-module-agents-specialist` (transports-and-workers.md, "Unchanged on purpose").
