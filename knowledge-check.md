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

PENDING — to be done by a session that did not build the change, before the tag.

- Scope: `git diff --stat v0.28.0..HEAD`.
- To check: the CHANGELOG `## Unreleased` entries against the net diff; eval-safety.md against
  `DBAIConversations::buildNotAnEvalRunPredicate()` on MariaDB and PostgreSQL; that no reference still says the eval
  mark is read from the column only; owner-consent.md › "Bundles" against `AgentStepConfirmationsService`
  (replacement of a member and of the head, 409 on the old card and the old hash, the moved members, the reaper's
  expiry of a list whose head was replaced, races between a replacement and a click).

## Runs

- `vendor/bin/phpunit`: 9737 tests OK (364 skipped).
- Integration suite: MariaDB 340 tests OK, PostgreSQL 340 tests OK (v0.28.0: 336 tests, 7 failures on each). The
  legacy eval-row test fails on the old predicate; three new bundle tests (a member replaced, the head replaced, the
  unbundled rule unchanged), the step-confirmation tests 17 OK on each engine.

## Open points

- A replaced head hands its list over in three writes (supersede the head, make the new step the head, move the open
  members), all before the new card is written, so the owner cannot click the new card in between; a click on the old
  card in that window answers 409. Two parallel tool processes that replace in the same list at once are not
  serialised (the same class of race as the open point of 0.28.0 on two parallel heads); nothing runs unseen, because
  every click checks the list's hash. The replacement fires only when the tool's `targetKey` names the target without the changing
  argument (a move keyed by the file, not by file and destination). ddd-clouddrive's own write tools (such as
  `organizeDriveFiles`) set their target and bundle keys in that package; check there that the key names the file
  alone.
- The JSON mark is read per row the index lets through (`evalRun` = false): on the admin population reads this makes
  the `evalRun`/`environment`/`created` index no longer covering. A host that ran
  `app:agent:backfill-conversation-environment` gets the same results; the read could drop the JSON branch once every
  supported host has run it.
- Two expectations of `AgentAdminOversightReadsDatabaseTest` were written against the column-only exclusion and
  counted the evaluation run (or the other environment): the control-panel statistics (failed rows 6 → 4, turns 6 →
  3, now matching the quality summary of the same week) and the spaces list (the account-level line counts 1, not 2).
  The code reads the population of the panel (this environment, no eval runs); the tests now say so.
