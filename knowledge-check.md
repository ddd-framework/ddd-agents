# Knowledge check 0.28.1

Version: 0.28.1
Since: v0.28.0

A patch release: the eval exclusion of the conversation reads keeps legacy eval runs out (rows that carry only the
JSON mark `runSettings.evalRun`, written before the `evalRun` column existed), and the database fixtures of seven
integration tests mark their evaluation conversation as a repository write does.

## Changelog entries

- **Evaluation runs written before the `evalRun` column** — observability skill, references/eval-safety.md ("What
  else the marker switches": the predicate reads the column, then the JSON mark of a row the column lets through;
  the backfill is no longer needed for correctness). The docblocks of
  `DBAIConversations::buildNotAnEvalRunPredicate()` and `AgentConversationPopulation::buildConversationConditionSql()`
  say the same. No other reference names the predicate's shape: the control-panel, purposed-runs, inspect and
  decision-statistics references say "without evaluation runs", which stays true.
- **Tests** — no knowledge change (fixtures and expectations only).

## New symbols

None. `ddd-knowledge-check release --since v0.28.0`: 0 new symbols; consistency 5945 symbols and 242 links, 0
findings.

## Knowledge pass (a fresh session, not the one that built the change)

PENDING — to be done by a session that did not build the change, before the tag.

- Scope: `git diff --stat v0.28.0..HEAD`.
- To check: the CHANGELOG `## Unreleased` entry against the net diff; eval-safety.md against
  `DBAIConversations::buildNotAnEvalRunPredicate()` on MariaDB and PostgreSQL; that no reference still says the eval
  mark is read from the column only.

## Runs

- `vendor/bin/phpunit`: 9734 tests OK (361 skipped).
- Integration suite: MariaDB 337 tests OK, PostgreSQL 337 tests OK (v0.28.0: 336 tests, 7 failures on each; the new
  test fails on the old predicate).

## Open points

- The JSON mark is read per row the index lets through (`evalRun` = false): on the admin population reads this makes
  the `evalRun`/`environment`/`created` index no longer covering. A host that ran
  `app:agent:backfill-conversation-environment` gets the same results; the read could drop the JSON branch once every
  supported host has run it.
- Two expectations of `AgentAdminOversightReadsDatabaseTest` were written against the column-only exclusion and
  counted the evaluation run (or the other environment): the control-panel statistics (failed rows 6 → 4, turns 6 →
  3, now matching the quality summary of the same week) and the spaces list (the account-level line counts 1, not 2).
  The code reads the population of the panel (this environment, no eval runs); the tests now say so.
