# Knowledge check 0.28.0

Version: 0.28.0
Since: v0.27.3

A minor release (breaking for a host's own step-confirmation client): with click-to-confirm, the gated steps of one
turn that carry the same bundle key share one `OwnerStepConfirmation` card, which the owner runs or discards with one
click. Backend (consent request, step row, step service, routes, evaluation click) and web (widget, client, contract).

## Changelog entries

- **Several gated steps of one turn on one card** — decisions-and-guards skill, references/owner-consent.md, new
  section "Bundles: several steps of one turn on one card" (join, cap, turn, expiry, owner view, run with
  `bundleHash` and its two 409s, all-or-nothing claim, per-step outcomes, discard, supersede rule, evaluation click,
  storage in the `targetText` JSON column, keys the package sets, what is not bundled), and the section "Writes into an
  outward-visible drive space" (no longer "not bundled"); SKILL.md task row (many cards, "added to step #N", 409)
- **Web widget and client** — widgets skill, references/widget-classes-and-wire-names.md (`OwnerStepConfirmation`
  rows: the list, "Run all", the 409 notice, `executeStepConfirmation`'s `bundleHash`);
  `web/src/widgets/OwnerStepConfirmationConversationWidget/OwnerStepConfirmationConversationWidget.md`
- **Host bindings** — specialist skill, references/host-duties.md (step confirmation row: `bundleHash`) and
  references/admin-views.md
- **Evaluation click** — observability skill, references/building-evaluation-in-the-host.md (`execute()` with
  `bundleHash`)
- **Drive keys** — tools skill, references/agent-files-and-connected-drives.md ("One card per turn and drive":
  `copyFiles`, connected-drive file writes, `AgentDriveMount::buildWriteBundleKey()` for store modules)

## New symbols

- `OwnerConsentRequest::$bundleKey`, `withBundleKey()`, `buildDriveWriteBundleKey()`; `AgentDriveMount::buildWriteBundleKey()`
- `AgentStepConfirmation::$bundleStepConfirmationId`, `$bundleKey`, `$bundleTurnKey`, `isBundleHead()`,
  `isBundleMember()`, `getBundleHeadStepConfirmationId()`, `computeBundleHash()`
- `DBAgentStepConfirmation::TARGET_TEXT_STEP_BUNDLE_KEY`, `TARGET_TEXT_SIDE_KEYS`, `SIDE_PROPERTY_NAMES`, `applyStoredBundle()`
- `AgentStepConfirmationsService::MAXIMUM_STEPS_PER_BUNDLE`, `BUNDLE_SIGNAL_RESULT_CHARS`, `SIGNAL_BUNDLE_EXECUTED`,
  `SIGNAL_BUNDLE_DISCARDED`, `JOINED_AFTER_REVIEW_TEXT`, `BUNDLE_CHANGED_TEXT`, `BUNDLE_HASH_MISSING_TEXT`,
  `findTurnKeyOfCall()`, `findStepsOfBundle()`, `claimAllOpenSteps()`, `buildBundleOutcomeLine()`; `execute()` gains
  `?string $bundleHash = null`
- `OwnerConsentVerdict::$bundleHeadStepConfirmationId`, `$bundleStepCount`, `$isBundleHead`,
  `awaitingOwnerClickInBundle()`
- `AIConversationStepConfirmationGetResponseDto::$bundleSteps`, `$bundleHash`;
  `AIConversationStepConfirmationExecutePostRequestDto::$bundleHash`
- web: `ConversationStepConfirmation.bundleStepConfirmationId`, `bundleKey`, `bundleSteps`, `bundleHash`;
  `executeStepConfirmation(…, bundleHash?)`; `StepConfirmationState.isBundleChanged`, problem `bundleChanged`

`ddd-knowledge-check release --since v0.27.3`: 33 new symbols, 27 named by the knowledge, 6 left out with a reason
(request and response DTOs), 0 not named; consistency 0 findings.

## Knowledge pass (a fresh session, not the one that built the change)

- Scope: `git diff --stat v0.27.3..HEAD` (44 files): the consent request and verdict, the step row and its
  repository, `AgentStepConfirmationsService`, `OwnerConsentsService::holdStepForOwnerClick()`, the step routes and
  their DTOs, the evaluation click, `copyFiles` and connected-drive file writes, the web contract, client, mapper,
  widget and hook, tests, CHANGELOG and six skill references.
- Read: CHANGELOG `## Unreleased` against the net diff, then owner-consent.md › "Bundles", the widgets reference rows,
  the widget spec (`OwnerStepConfirmationConversationWidget.md`), host-duties, admin-views, the evaluation and drive
  references. Every rule of the "Bundles" table matches the code (join by key and turn, cap 25, head's expiry, the two
  409s, 400 for a member, all-or-nothing claim, per-step outcomes, late joiner SUPERSEDED, discard of the list,
  bundled steps never superseded by target, evaluation hash, storage under `stepBundle`).
- Security review (adversarial):
  - Nothing unseen runs: the hash covers id and lines hash of every step in order and is compared with `hash_equals`
    against the list as stored at the click; a step that joins between the read and the hash check gives 409, one that
    joins between the check and the claim is outside the claimed set and is SUPERSEDED after the run. A list of
    several steps without a hash is 409 (old clients). Two parallel clicks: one conditional UPDATE inside a
    transaction, rolled back unless every row moved; the second click moves no row (403). The hash is no secret (the
    owner's GET returns it); it guards against a changed list, not against the owner.
  - Bundle data is written by the server only: `targetText` is an `OwnerConsentLine` (top-level keys `template`,
    `replacements`; tool values sit under `replacements`), the side keys `stepPreview` and `stepBundle` are removed
    from the target line's value before the server's own values are written, and the read takes `stepBundle` from the
    top level only. Bundle keys come from the resolved mount (`store`, `spaceKey`) or the connection id, never from
    tool arguments.
  - Outside the bundle: `findStepsOfBundle()` and the join read only rows of the clicked step's conversation, so a row
    of another conversation, account or turn that names the head is never listed or run; `requireStepOfOwner()` keeps
    the conversation and owner check of the clicked head; the members share its conversation (and its `accountId`).
  - Partial claim: a member that is no longer OPEN refuses the whole click (403), as documented; in practice a member
    leaves OPEN only with its head (same expiry, no own click or discard, no supersede by target).
  - Lines and content hash per step unchanged (`computeLinesHash()`, `computeContentHash()` untouched); a row without
    `stepBundle` reads as a single step and runs the old path (`testARowWrittenBeforeBundlingReadsAndRunsAsASingleStep`).
  - Phone line and decision-model path: `isStepConfirmedByButton()` is false on the phone line, so no step is stored
    and no key is read: one yes per step. Reaper: members carry the head's `expiresAt`, one UPDATE expires both.
    Evaluation click: recomputes the list's hash right before `execute()`.
  - Unbundled steps: `supersedeOpenOfTarget()` still supersedes every OPEN step of the same tool and target without a
    key.
  - Web: every line of a bundle step goes through `ModelText` (escaped, never markup); `useStepConfirmation` sends the
    `bundleHash` of the list it rendered; a 409 re-reads the list and runs nothing.
- Run: `vendor/bin/phpunit` 9733 tests OK (360 skipped); the bundle and step-confirmation database tests on MariaDB
  and PostgreSQL 14 tests OK each; full integration suite on MariaDB 336 tests, 7 failures, none in step
  confirmations (see open points); web typecheck clean, vitest 300 files / 2689 tests OK. `ddd-knowledge-check
  release --since v0.27.3`: 33 new symbols, 27 named, 6 excepted, 0 not named; consistency 0 findings.

## Open points

- The brief asked for a column `bundleStepConfirmationId`. It is kept in the `targetText` JSON column instead: a
  mapped column the table does not have yet makes every read of `AgentStepConfirmations` fail until the DDL ran (the
  generated model selects every column), which the code-before-schema rule forbids; the JSON key needs no DDL and no
  column check.
- Two gated steps of one turn run in parallel tool processes can both find no open head and start two cards; nothing
  runs unseen (each card has its own list and hash).
- ddd-clouddrive's own write tools set no bundle key yet (its next release).
- A member whose join read the head as OPEN but whose row is written only after the click's late-joiner sweep stays
  OPEN under a head that is no longer open (`AgentStepConfirmationsService::openForStep()` → `applyBundle()`, then
  `persist()`). It never runs (a member is not clickable, its head is no longer open) and expires with the head, but the
  tool told the agent it waits. Narrow window; fail-closed.
- `supersedeOpenOfTarget()` now compares the target key in PHP (`===`) instead of in SQL: two keys that differ only in
  case or accents, which the column's collation treated as equal, no longer supersede each other; both stay visible as
  their own cards.
- The evaluation click catches `BadRequestException|ForbiddenException|NotFoundException`, not `ConflictException`;
  the sequential runner computes the hash right before the click, so a 409 cannot occur there today.
- Not covered by a test: a click by another account on a bundle, and a row of another conversation naming the head
  (both refused by the code paths above).
- The 7 failing integration tests (control panel, purposed runs, decision statistics) do not depend on the date: their
  ranges are fixed (`2026-03-01`–`2026-03-07`, `2026-11-01`–`2026-11-08`). Their fixtures mark the evaluation
  conversation with `runSettings.evalRun`, while `DBAIConversations::buildNotAnEvalRunPredicate()` reads the `evalRun`
  column since 2026-11-29, so the eval row is counted (every failure is one row too many). Not part of this release.
