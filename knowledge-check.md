# Knowledge check 3.5.2

Version: 3.5.2
Since: v3.5.1

## Changelog entries

- **A typed message that asks to change a waiting step is no longer taken as its yes.** With `typedAgreementAlsoConfirms` on, "Sende das in meinem Namen." to a step that sends as someone else ran the step as stored. The `ownerAgreed` question now names a change request as a no: a message that asks for the step with another value than its step line states (another sender or name to act as, recipient, text, amount, date or status), also when it starts with an order to carry it out. Hosts whose step line states such values (the sender, the recipient) get the protection without a change. — skill `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md › the typed-agreement table, row "Below the threshold, any failure of the decision, or a message that asks for a change" (names the order with another sender, recipient, text, amount, date or status and `ArgusAgentOwnerConsentDecision::buildQuestions()`), and "What never counts" (a yes with a change, also an order that names another value than the step). The SKILL.md routing row already names "the owner typed "yes" to a waiting step and it ran, or did not (`typedAgreementAlsoConfirms`, STEP_NOT_CONFIRMED_BY_MESSAGE)"; hosts change nothing
- **A change asked for after a waiting step is issued in the same turn.** The not-confirmed signal now tells the model to call the tool again at once with the changed arguments (the changed step of the same target replaces the waiting one), and that the earlier "do not call this tool again in this turn" held only for its own turn; the step answer says the same (`SIGNAL_NOT_CONFIRMED_BY_MESSAGE`, `CALL_AGAIN_WHILE_WAITING_TEXT`). Before, a model refused to call the tool again in later turns. The changed step now replaces the waiting one whatever its target key: when this owner turn holds the not-confirmed signal and the same tool opens a step with other arguments, the step the signal names is SUPERSEDED (`AgentStepConfirmationsService::supersedeOpenStepAskedToChangeInThisTurn()`, never a step of a list). Before, a send (its key is the hash of all its arguments) left the old card clickable beside the changed one, and the next typed message met two waiting steps; the first changed call is no longer held for that step either. — same reference, same table row (the signal tells the model to call the tool again in this turn; the changed call of the same tool supersedes the step the signal names, whatever its target key, through `supersedeOpenStepAskedToChangeInThisTurn()`, `findStepIdAskedToChangeInThisOwnerTurn()`, `findStepIdOfNotConfirmedSignalText()`; without the signal in the loaded rows only `supersedeOpenOfTarget()` applies), the "A call with other arguments" row of the waiting-steps table (the step asked to change holds no changed call, `findEarlierWaitingStepOfSameToolToNameFirst()`), and the paragraph on the held call (`OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT`: a limit that ends with the turn; a change the owner asks for is called with the changed arguments) with its "show it again" sentence

## New symbols

- `AgentStepConfirmationsService::findStepIdAskedToChangeInThisOwnerTurn()` (public static, pure: the step id named by a `SIGNAL_NOT_CONFIRMED_BY_MESSAGE` row at or after the newest owner turn start of the loaded rows) — owner-consent.md › typed-agreement table, row "Below the threshold …"
- `AgentStepConfirmationsService::findStepIdOfNotConfirmedSignalText()` (public static: the step number of the single-step signal text) — same row
- `AgentStepConfirmationsService::supersedeOpenStepAskedToChangeInThisTurn()` (protected, an extension point called by `openForStep()`) — same row and the "A call with other arguments" row

The texts of `AgentStepConfirmationsService::SIGNAL_NOT_CONFIRMED_BY_MESSAGE`, `OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT` and the `ownerAgreed` criteria of `ArgusAgentOwnerConsentDecision::buildQuestions()` changed; the web side is unchanged.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: updated `ddd-module-agents-decisions-and-guards-specialist`
  (references/owner-consent.md). The SKILL.md routing row of owner-consent.md already names typed agreement and
  STEP_NOT_CONFIRMED_BY_MESSAGE; no new skill, no description change. The commit also reworded the props sentence of
  `ddd-module-agents-specialist` › references/admin-views.md (`title`, `description`, `headerActions`, `belowHeader`
  named as optional props instead of `title?` …): wording only, same content.
- Checked against the code:
  - `ArgusAgentOwnerConsentDecision::buildQuestions()`: `ownerAgreed` `true` now requires that no OWNER line asks for
    the step with another value than the step line states; `false` names "asks for this step CHANGED" with the
    examples "Sende das in meinem Namen" and "send it, but to Anna". As documented.
  - The replacement claim ("the changed step replaces the waiting one", in `SIGNAL_NOT_CONFIRMED_BY_MESSAGE` and
    `CALL_AGAIN_WHILE_WAITING_TEXT`) first held only under a condition: `supersedeOpenOfTarget()` marks SUPERSEDED only
    OPEN steps of the same tool with the same `targetKey` outside a list, and a connection operation (the send case of
    this change, file writes) passes `AgentConnectionOperation::getContentHash()`, a hash over all its step arguments,
    so a changed sender or recipient left the old card OPEN and clickable beside the new one, and the next typed message
    met two waiting steps. Found in this pass and fixed in code before the tag:
    `openForStep()` now also calls `supersedeOpenStepAskedToChangeInThisTurn()`, which supersedes the step named by the
    not-confirmed signal of the newest owner turn when the same tool opens a step with other arguments (compare-and-set
    on OPEN, not for a step of a list, not for the same content hash), and `findEarlierWaitingStepOfSameToolToNameFirst()`
    no longer holds the changed call for that step. Checked in the diff; the reference states both paths and their
    limit (only while the signal row is among the call's loaded rows of this owner turn, and only the newest such
    signal; in a later turn only `supersedeOpenOfTarget()` applies). The model-facing texts are now accurate within
    that turn, which is where they tell the model to call again.
- References and READMEs updated: owner-consent.md (four places: the held-call paragraph, the "show it again"
  sentence, the typed-agreement table row, the "A call with other arguments" row); CHANGELOG `## Unreleased` names the
  replacement for any target key. README.md (section on `typedAgreementAlsoConfirms`) describes only when the
  typed agreement runs a step, not what counts as no; no change. web/README.md and the widget description of
  `OwnerStepConfirmation` describe the card, which did not change; no change. host-duties.md (the typed-agreement row)
  stays true.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. Searched `CALL_AGAIN_WHILE_WAITING`, `SIGNAL_NOT_CONFIRMED_BY_MESSAGE`, `typedAgreementAlsoConfirms`,
  `yes with a change`, `supersede` across all .md files outside node_modules: the two sentences of owner-consent.md
  that said only "call it with exactly the same arguments in a later one" now name the change request; the rest is
  consistent. No other package's knowledge describes these texts.
- ddd-standards: no token, link or HMAC format, no secret, no env variable, no new setting. Untrusted input: the owner's
  message is read by the decision model as before (prompt criteria only); no new sink.
- Trigger questions (a fresh session picks the right skill):
  - "The owner answered the send card with 'send it in my name' and the agent sent it as the other sender — why did a
    typed message run the step?" → `ddd-module-agents-decisions-and-guards-specialist` (references/owner-consent.md ›
    typed agreement: since 3.5.2 an order that names another value than the step line is a change request, not a yes;
    the step stays OPEN and the model is told to call the tool again with the changed arguments).
  - "After the owner asked for another recipient, the old send card was still clickable beside the new one." →
    same skill and section (since 3.5.2 the changed call of the same tool in the turn of the not-confirmed signal
    supersedes the step the signal names, whatever its target key: `supersedeOpenStepAskedToChangeInThisTurn()`).

## Tests

Full `vendor/bin/phpunit`: 11330 tests green; integration suite (`phpunit.integration.xml`) 476 tests green on MariaDB
and on PostgreSQL. New pins: `ArgusAgentOwnerConsentDecisionTest::testAChangeRequestIsNeverAYesEvenWhenItStartsWithTheOrder()`
(the `ownerAgreed` criteria name the change request, the "Sende das in meinem Namen" example and the sender case, and
the `true` side excludes a line that asks for another value); `OwnerConsentTypedAgreementTest` (the not-confirmed
signal says "call the tool again NOW, in this turn" and that the earlier limit "held only for the turn it was said in";
`CALL_AGAIN_WHILE_WAITING_TEXT` says "this limit ends with the turn"); the database test
tests/Integration/Conversations/StepConfirmations/AgentStepConfirmationChangeRequestDatabaseTest.php (`testTheChangedStepReplacesTheStepTheOwnerAskedToChange`,
`testWithoutTheSignalTheCallIsHeldForTheWaitingStep`, `testASignalAboutAnotherStepSupersedesNothing`,
`testTheStepNumberIsReadFromTheSignalText`).
