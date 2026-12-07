# Knowledge check 0.28.1

Version: 0.28.1
Since: v0.28.0

A patch release with two fixes: the eval exclusion of the conversation reads keeps legacy eval runs out (rows that
carry only the JSON mark `runSettings.evalRun`, written before the `evalRun` column existed), and the database fixtures
of seven integration tests mark their evaluation conversation as a repository write does; inside a consent bundle a
newer step for the same tool and target replaces the open one (0.28.0 ran both), and the target key is compared by
the database again.

## Changelog entries

- **Evaluation runs written before the `evalRun` column** — observability skill, references/eval-safety.md ("What
  else the marker switches": the predicate reads the column, then the JSON mark of a row the column lets through;
  the backfill is no longer needed for correctness). The docblocks of
  `DBAIConversations::buildNotAnEvalRunPredicate()` and `AgentConversationPopulation::buildConversationConditionSql()`
  say the same. No other reference names the predicate's shape: the control-panel, purposed-runs, inspect and
  decision-statistics references say "without evaluation runs", which stays true.
- **Tests** — no knowledge change (fixtures and expectations only).
- **Two steps for the same target on one card** — decisions-and-guards skill, references/owner-consent.md: section
  "Confirmation by the owner's click" (the key is compared by the database under the column's collation) and section
  "Bundles" (the row "Inside a list the same-target rule holds": replacement, 409 with the old hash, a replaced head
  hands the list over; the row "never SUPERSEDED from outside it"; the symbols `REPLACED_IN_BUNDLE_TEXT`,
  `isReplacedInBundle()`). The class docblock of `AgentStepConfirmationsService` and `openForStep()` say the same.

## New symbols

- `AgentStepConfirmationsService::REPLACED_IN_BUNDLE_TEXT`, `isReplacedInBundle()` (named in owner-consent.md);
  protected: `replaceOpenStepsOfTheSameTargetInBundle()`, `markReplacedInBundle()`, `takeOverListOfReplacedHead()`,
  `findOpenStepsOfTarget()`.

`ddd-knowledge-check release --since v0.28.0` on the working tree: consistency 5947 symbols and 242 links, 0 findings;
its version check passes once `composer.json` carries 0.28.1 (the release bumps it).

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that did not build the change, against `git diff v0.28.0..HEAD` (14 files).

- CHANGELOG `## Unreleased` against the net diff: both fixes and the test entry match the code.
- eval-safety.md against `DBAIConversations::buildNotAnEvalRunPredicate()`: the predicate is
  `evalRun = false AND (JSON mark IS NULL OR JSON mark <> 'true')`, written through the dialect on both engines.
  Checked on MariaDB and PostgreSQL: a NULL column value, `{}`, JSON null and JSON false are kept; JSON `true` and the
  JSON string `"true"` stay out on both engines (MariaDB reads JSON null as the text `null`, which is not `'true'`).
  `"TRUE"` and `1` count as no eval run on both (the runner writes a JSON bool). The two owed-turn passes and the
  open-chat lookup read the same predicate, so a legacy eval conversation with only the JSON mark is never resumed.
  No other reference says the eval mark is read from the column only; the backfill command's docblock and the host
  duties stay true.
- Index use (MariaDB `EXPLAIN` on the fixture schema): the population read still enters
  `(evalRun, environment, created)` through `evalRun` (`ref`, the same key length as before); the JSON check is a
  residual filter on the rows the index lets through. What is lost is the covering read ("Using index") of a
  population without an environment; a population with an environment was already not covering, because the
  environment predicate reads the `agentWorkingState` stamp through `COALESCE`. Recorded under open points.
- owner-consent.md › "Bundles" against `AgentStepConfirmationsService`: a member is replaced only by a step of the
  same conversation, tool, target and head (the head was joined in the same turn), so no step moves across
  conversations, turns or owners. A member points at its head by id (`bundleStepConfirmationId`), so reading the list
  without a lower id bound picks up no row of an older list; replaced rows are left out by `isReplacedInBundle()`. The
  click and the discard of the old head both answer 409 `BUNDLE_CHANGED_TEXT` before any status check; the claim of
  a list stays all or nothing, so a step listed twice or replaced after the hash check never runs twice. The
  collation is consistent: `targetKey` is `utf8mb4_unicode_ci` on MariaDB and `ddd_ci_ai` on PostgreSQL (case- and
  accent-insensitive on both; only trailing spaces differ, MariaDB pads).
- One sentence corrected: the "Bundles" row said two moves of one file always run only the newer one. That holds
  only when the tool keys the target by the file alone; a connected drive's file writes key by the whole operation
  (`AgentConnectionOperation::getContentHash()`), so two moves there stay two steps, each with its destination on the
  card.
- ddd-clouddrive: `organizeDriveFiles` keys its step `organizeDriveFiles|<path argument>` (`requireWriteAllowed()`),
  without `moveTo` or `rename`, so two moves of one file replace each other inside a list. Recorded under open points
  for that package.

## Runs

- Build session: `vendor/bin/phpunit` 9737 tests OK (364 skipped); integration MariaDB 340 OK, PostgreSQL 340 OK
  (v0.28.0: 336 tests, 7 failures on each).
- Knowledge pass, again: `vendor/bin/phpunit` 9737 tests OK (364 skipped); integration suite MariaDB 340 tests OK,
  PostgreSQL 340 tests OK. `ddd-knowledge-check release --since v0.28.0`: 2 new symbols, 2 named by the knowledge,
  0 left out, 0 not named; consistency 5948 symbols (one more: the corrected Bundles row names `AgentConnectionOperation::getContentHash()`) and 242 links, 0 findings; only the version check fails until the
  release bumps `composer.json` to 0.28.1.

## Open points

- A replaced head hands its list over in three writes (supersede the head, make the new step the head, move the open
  members), all before the new card is written, so the owner cannot click the new card in between; a click on the old
  card in that window answers 409. Two parallel tool processes that replace in the same list at once are not
  serialised (the same class of race as the open point of 0.28.0 on two parallel heads); nothing runs unseen, because
  every click checks the list's hash. The replacement fires only when the tool's `targetKey` names the target without the changing
  argument (a move keyed by the file, not by file and destination). ddd-clouddrive's own write tools (such as
  `organizeDriveFiles`) set their target and bundle keys in that package; checked in the knowledge pass: the key
  names the file alone (see the last points).
- The JSON mark is read per row the index lets through (`evalRun` = false): on the admin population reads this makes
  the `evalRun`/`environment`/`created` index no longer covering. A host that ran
  `app:agent:backfill-conversation-environment` gets the same results; the read could drop the JSON branch once every
  supported host has run it.
- Two expectations of `AgentAdminOversightReadsDatabaseTest` were written against the column-only exclusion and
  counted the evaluation run (or the other environment): the control-panel statistics (failed rows 6 → 4, turns 6 →
  3, now matching the quality summary of the same week) and the spaces list (the account-level line counts 1, not 2).
  The code reads the population of the panel (this environment, no eval runs); the tests now say so.
- `findStepsOfBundle()` now reads every step row of the conversation (no lower bound), on every join (the member
  count of the verdict), every step route read and every click. Correct, but linear in the conversation's steps. A safe
  lower bound exists without a new column: every member of a list was created while its first head was open, so
  `created >= <head's created> - stepConfirmationOpenHours` holds also for a member that moved to a newer head.
- A takeover of the head is three writes without a transaction. A process that dies between them leaves the old
  head SUPERSEDED and its members (or the new step) OPEN under it with no card: they never run and expire with the
  list's expiry (`expireOpenSteps()`). A new step that joins in the window between a click's claim and its
  joined-after-review pass stays OPEN as a member of a list already run; it never runs either and expires likewise
  (same class as the join race of 0.28.0).
- `isReplacedInBundle()` recognises a replaced step by the prefix of `REPLACED_IN_BUNDLE_TEXT` in the result
  excerpt: a host that overrides the constant hides its old replaced rows no longer.
- Not covered by a test: the discard of a replaced head (409 by the code), and two target keys equal only under the
  collation.
- ddd-clouddrive `organizeDriveFiles`: the key uses the path argument as written, not the resolved node, so one file
  named two ways (a path and a node reference, another spelling) does not replace; keying by space and node id would.
  Its target line names only the path, not `moveTo` or `rename`, so the owner cannot tell the destination from the
  card; the destination belongs in the target or consequence line (not in the key). A rename and a move of one file in
  one turn are one target and the newer replaces the older; the package should say so in its tool text or split the
  key by kind if both are meant to run.
- Pre-existing, not part of this release: the environment predicate wraps the column in `COALESCE`, so the population
  index is entered through `evalRun` only (key length 1) and cannot seek on `environment` or `created`. And the first
  owed-turn pass has no tree check: a delegated child does not carry its eval root's `runSettings`, so a child of a
  legacy eval run with an owed turn is not kept out by this predicate.
