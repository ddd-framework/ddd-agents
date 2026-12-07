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

Pending.

## Open points

- The brief asked for a column `bundleStepConfirmationId`. It is kept in the `targetText` JSON column instead: a
  mapped column the table does not have yet makes every read of `AgentStepConfirmations` fail until the DDL ran (the
  generated model selects every column), which the code-before-schema rule forbids; the JSON key needs no DDL and no
  column check.
- Two gated steps of one turn run in parallel tool processes can both find no open head and start two cards; nothing
  runs unseen (each card has its own list and hash).
- ddd-clouddrive's own write tools set no bundle key yet (its next release).
