# Knowledge check 0.33.0

Version: 0.33.0
Since: v0.32.1

A minor release: the agent as a colleague in the Slack channels of its bot (behaviours per channel, the classifier
for messages without a mention, read-along messages as untrusted reads, the space of a channel, posts into the own
thread, files in and out under the flow rule, labelled links, the model switch) and the conversations screens of the
web package. Hosts with agent connections apply the DDL of the colleague mode; the code runs before it on the columns
of 0.32 (CHANGELOG › Unreleased, "Action").

## Changelog entries

- **Action (hosts with agent connections): the DDL of the colleague mode** — tools skill › `slack-colleague-mode.md`,
  "Schema, transport, settings, hooks" (what runs before the DDL); README › "Connections that receive events
  (Slack)"; the messenger template's commented routing line; `transports-and-workers.md`;
  `tables-and-persisted-names.md`; `config-map.md`.
- **Added (connections): the agent as a colleague in Slack channels** — tools skill › `slack-colleague-mode.md`
  (release fields, routing, classifier and stand-down, space guard, own thread, origin chat, files, links, model
  switch, admin endpoints, tests), task row in the tools skill; web README › "The Slack bot's conversations";
  `admin-views.md` (the release rules of the web package).
- **Security (connections)** — `slack-colleague-mode.md` › "Read-along text is untrusted", "Posts into the own
  thread", "Files in and out", "Links and text in Slack"; decisions-and-guards skill › `injection-defence.md`, "The
  write after an untrusted read".
- **Changed (connections)** — `slack-colleague-mode.md` › "The space guard", "The conversation's own chat
  connection", "Routing of a message"; `agent-connections.md` › "Posting use and behaviour are independent" and
  "Host hooks" (`findAgentSpaceForInboundConversation()` asked only for a direct message, the breaking note for a host
  that overrode it for channels).
- **Fixed (connections), found in the review** — `slack-colleague-mode.md` › "Read-along text is untrusted"
  (sub-task inheritance, a call without loaded messages), "Files in and out" (consent at the upload), "Routing of a
  message" (the `{preCallMessage}` token, the re-checks before a debounced turn); tests
  `AgentConnectionSlackColleagueTest`, `AgentConnectionChatReplyTextTest`,
  `AgentConnectionsBeforeTheChatSchemaDatabaseTest`.

## New symbols

223 since v0.32.1 (`ddd-knowledge-check check`): 190 named by the knowledge, 33 left out with a reason by
the existing rules of `knowledge-check.json`, 0 not named. Removed symbols: none.

## Knowledge pass (a fresh session, not the one that built the change)

Done against the net diff `v0.32.1..HEAD`:

- **Changelog against the docs.** Every entry maps to the skill or reference named above; the DDL list, the routing
  of `AgentConnectionThreadTurnMessage`, the Slack scopes and events, the settings, the four hooks and the mount of
  `AdminAgentConnectionChatConversationsTrait` match the code. Nothing of the 0.32 rules that changed stays stale
  (posting only with MAY_POST replaced; the hook text of `agent-connections.md` rewritten). Both skill descriptions
  name the Slack colleague mode, under 1,024 characters.
- **Safety claims against the code.** The taint (`AgentTurnUntrustedReadsService`: signals since the previous owner
  turn, a sub-task reads its root, an unreadable root or own conversation counts as tainted), the write gate
  (`MCPToolExecutorService::findUntrustedReadToolNamesOfCurrentTurn()`) and the yes for every outward step of a
  tainted turn (`AgentConnectionOperationsService::runOutwardStep()`); the screening of read-along text
  (`AgentConnectionInboundService::screenReadAlongSignalText()`, markers neutralised by `ToolResultUntrustedSegments`);
  the text-only post into the own thread (`mayPostIntoOwnChatThreadWithoutApproval()`, after level, stage guard and
  limits); the flow rule at resolve and again before each read for the upload, nothing sent before every file passed
  (`AgentConnectionChatPostFilesService`); the space guard (INTERNAL only, set by a manager who is a member, resolved
  per message and re-checked before a debounced turn, rows ended on a change of space or audience and on a release
  taken back). Each has a test in the package suite.
- **Old schema.** First pass found that every load of an address failed before the DDL (approval requests of mail
  connections included); fixed in `75d8f852`. Re-reviewed: every reader of addresses and threads goes through the
  narrowed repositories or a guarded path (approval channels, the connections list and detail, the chat tools, the
  internal channels of the operations, the own-thread check, the Slack workspace service, the thread replies, the eval
  purge); the DQL that names new columns runs only in the inbound handling (gated) or in the conversations routes
  (empty with `schemaMissingNote`, one conversation 404). `AgentConnectionsBeforeTheChatSchemaDatabaseTest` drops the
  new columns and table and runs these paths: green on MariaDB and PostgreSQL in this pass.
- **Tool tests.** `AgentConnectionEvalExternalWriteBlockTest` and `CalendarToolsTest` now hand an empty message
  list, as the loop does; without it the new rule reads the conversation from the database and counts an unreadable
  one as tainted. The tests keep checking the eval guard and the level path; the fail-closed case has its own test.
- **Public repository.** No host or application names, local paths, or plan and board codes in code, docs, tests or
  commit messages of the diff; the examples are neutral.
- **Conventions.** `strict_types` in every file, no `private` or `final`, no out-parameters outside the framework's
  repository signatures.

## Runs

- phpunit package suite (with the sink scan): 9873 tests green, 369 skipped (database and application tests).
- Integration suite: 345 tests green on MariaDB and on PostgreSQL.
- web: typecheck clean; vitest 316 files, 2815 tests; `pnpm build` with the package check OK.
- `ddd-knowledge-check release --since v0.32.1`: 223 new symbols, 0 not named, 0 consistency findings; only the
  version complaint until the bump.

## Fixed after the pass

- The schema verdict lived in the service instance only, so in PHP-FPM every web request that read an address or a
  thread probed up to three tables (`SELECT … WHERE 1 = 0`), also after the DDL. A complete table's verdict is now
  kept in the shared cache (`Cache::instance()`, one hour, keyed per database, table and probed columns); a missing
  one is never cached (a fresh DDL is seen by the next request) and keeps its 60 s recheck in a process; a failing
  cache falls back to the probe. `AgentConnectionChatSchemaVerdictCacheTest` holds it; the old-schema database test
  stays green on MariaDB and PostgreSQL.

## Open points

- Taint is per owner turn: a message read along before the previous owner turn no longer taints (the package rule for
  tool reads too).
- Before the DDL the colleague mode is off as a whole (inbound refused, conversations screens empty); everything else
  of the connections runs on the columns of 0.32 (tested against a database without the new columns and table).
- A debounced turn still waits a few seconds after its message; a space change inside that window is caught by the
  re-check before the turn, a membership change after it by the next message.
- The cost figures of the conversations screen use the package's raw SQL with backtick quoting, which Core's
  PostgreSQL dialect rewrites; kept as the package's existing cost query does.
- Core: `DBEntitySet::find()` and the count call `self::applyQueryOptions()` / `self::applyQueryOptionsForCount()`,
  so a subclass override of either has no effect (the set repositories here override `find()` instead).
