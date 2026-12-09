# Knowledge check 0.46.1

Version: 0.46.1
Since: v0.46.0

## Changelog entries

- **Added: the retention purge of the file changes** (`app:agent:file-changes-purge`, `AgentFileChangesPurgeCommand`, options `--days`, `--batch`, `--dryRun`). `AIConversationFileChangesService::purgeOlderThanDays()` deletes the rows of `AIConversationFileChanges` older than the retention in batches on the `created` index (MariaDB and PostgreSQL) and erases the stored diff of each deleted row; it answers `AIConversationFileChangesPurge` (`deletedRowCount`, `erasedDiffCount`). Retention: the new setting `AI.fileChanges.retentionDays` (`AIConversationFileChangeSettings::$retentionDays`, default 180). **Hosts:** add the daily cron line (`templates/crons.sh` of the agents skill). No DDL: the table already has the `created` index. After a purge an older conversation reads as one without file changes (trace, workspace files, runs, sandbox chronicle). Nothing restores or rolls back a file from these rows: the drive restores from its own trash and versions. What loses its memory with a purged row: the drive's "made in this conversation" check of `trashDriveFiles` (ddd-clouddrive), so a file of a conversation older than the retention asks for consent again before it is trashed. — `ddd-module-agents-observability-specialist` › references/console-commands.md (command row: options, `purgeOlderThanDays()`, `AIConversationFileChangesPurge`) and references/debugging-a-turn.md › "File changes of a tool call" (setting `retentionDays`, what a purged conversation reads as, no restore reads these rows, the age purge beside `eraseStoredDiffsOfConversationIds()`); `ddd-module-agents-specialist` › SKILL.md command table, references/host-duties.md (purge duty), templates/crons.sh (daily line), references/config-map.md (row `fileChanges.php` with `AIConversationFileChangeSettings::DEFAULT_RETENTION_DAYS`, added in this pass) and references/tables-and-persisted-names.md (row `AIConversationFileChange`: age purge, added in this pass). The clouddrive consent effect is that package's knowledge; this changelog entry names it.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationFileChangeSettings::$retentionDays` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChangeSettings.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `AIConversationFileChangeSettings::DEFAULT_RETENTION_DAYS` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChangeSettings.php | .claude/skills/ddd-module-agents-specialist/references/config-map.md |
| `AIConversationFileChangesPurge` | src/Domain/AI/Entities/Conversations/FileChanges/AIConversationFileChangesPurge.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `AIConversationFileChangesService::purgeOlderThanDays()` | src/Domain/AI/Services/Conversations/FileChanges/AIConversationFileChangesService.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `app:agent:file-changes-purge` | src/Symfony/Commands/Agents/AgentFileChangesPurgeCommand.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-specialist` description now
  says "event or file-change tables grow" (was "event tables grow"; trimmed "the" twice to stay at 1,023 characters,
  quoted, no `#`); it already names "commands (… purges …)". The other nine descriptions are unchanged (1,013–1,024
  characters, all quoted, no `#`).
- References and READMEs updated: in the feature commit console-commands.md, debugging-a-turn.md, SKILL.md command
  table, host-duties.md, templates/crons.sh, `config/app/AI/fileChanges.php` docblock. In this pass: config-map.md had no
  row for `fileChanges.php` at all (added: key, reader, every setting incl. `retentionDays`, defaults, skill);
  tables-and-persisted-names.md row `AIConversationFileChange` (goes with its conversation and by age);
  debugging-a-turn.md (the age purge beside the conversation erase: keys read, rows deleted, diffs erased after); the
  `AIConversationFileChange` class docblock (it named only the ON DELETE CASCADE lifetime).
- Stale knowledge removed: the only lifetime statements were "the row belongs to its conversation (ON DELETE CASCADE)"
  (entity docblock) and the erase-before-delete note for hosts that delete conversations (debugging-a-turn.md); both
  now name the age purge too. No text claimed the rows live until the conversation is erased beyond these. No knowledge
  or code restores or rolls back a file from these rows: the readers are the trace, the inspect view, the workspace
  view, the documents edit recorder (write only), the sandbox's commit bookkeeping (`findConversationIdsWithUncommittedSandboxChanges()`
  completes drive version ids; a purged row is just not completed) and ddd-clouddrive's "made in this conversation"
  check of `trashDriveFiles` (`findOfConversationTree()`), as the changelog says.
- `ddd-standards`: no token, link, secret or env variable. The setting is read like its neighbours of `AI.fileChanges`
  (`Config::get()` through `AIConversationFileChangeSettings::fromConfigNode()`, package default in the VO and the
  shipped config file), not `Config::getSetting()`; same deviation as the whole `AI.fileChanges` node, not new here.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The AIConversationFileChanges table and the diff bucket keep growing on our host — what deletes old rows?" →
    `ddd-module-agents-specialist` ("purges", "event or file-change tables grow"; command table and host-duties →
    `app:agent:file-changes-purge`, crons.sh line).
  - "After a few months the workspace tab of an old conversation shows no files any more — bug?" →
    `ddd-module-agents-observability-specialist` (debugging-a-turn "File changes of a tool call": `retentionDays` 180,
    a purged conversation reads as one without file changes).

## Review findings

- No blocking finding.
- Code (MariaDB and PostgreSQL): `purgeOlderThanDays()` mirrors `AIConversationTraceEventsService::purgeOlderThanDays()`:
  a batch selects `id`, `diffStorageKey` with `created < cutoff ORDER BY created LIMIT n` (the `created` index; no
  `DELETE … LIMIT`, so it works on PostgreSQL), deletes exactly those ids (re-checking the cutoff), erases the diffs
  after the rows are gone (an erase failure leaves an orphan object, never a row without its diff; erase never throws),
  stops on a short batch or after 200 batches (1,000,000 rows per run at the default batch; a larger backlog is caught
  up on the next days). Diff keys are per row id, so no shared object is erased. Missing table answers an empty purge.
  `--dryRun` only prints the retention (no count) — matches its option text.
- Not blocking: the command's `--batch` is also capped by the service's fixed `$maxBatches` = 200, not an option.

## Checks

- `php tests/Support/bin/phpunit.php`: 10,302 tests, 61,461 assertions, OK (392 skipped without a database; 8
  deprecations, 2 notices, none failing).
- The purge, settings and command-registration tests on the integration containers: `DDD_AGENTS_TEST_DRIVER=pdo_mysql`
  and `=pdo_pgsql`, 8 tests, 85 assertions each, OK, none skipped.
- `vendor/bin/ddd-knowledge-check release --since v0.46.0 --dir .` (composer.json version set to 0.46.1 for the run,
  restored after): 5 new symbols (3 members of classes the tag had), 5 named, 0 left out, 0 not named; consistency
  7,382 symbols and 250 links, 0 findings; OK.
