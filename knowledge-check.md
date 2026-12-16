# Knowledge check 3.1.2

Version: 3.1.2
Since: v3.1.1

## Changelog entries

- **fix(web): a waiting step keeps its buttons in an older reply.** `OwnerStepConfirmation`, every proposal widget of `StepProposalShell` (`MailDraftPreview` bound to a step, `CalendarEventProposal`, `ContactChangeProposal`, `MailSignatureChange`) and `ScheduleOrderApproval` showed Run / Discard (Change / Discard / Approve) only while their message was interactive: the live reply, or the newest reply after a reload. A step waits `openHours` (24): once the owner wrote anything after it and reloaded, the card showed "waiting for your answer" without a button, and the step could not be confirmed at all. Their controls now follow the SERVER's state in the chat of a conversation that is not closed, whatever the message's age: new widget flag `inOpenChat` (forwarded by `ConversationMessageList` / `ConversationMessageWidgets` / `ConversationMarkdown`) and `mayUseServerGuardedControls(props)`; the click stays checked by the server (owner, OPEN, expiry, hash, compare-and-set). Expired, run, failed, discarded and replaced steps, a closed conversation, a read-only transcript and voice captions show no buttons. One-shot side effects stay on `justDelivered`; widgets whose click only posts a sentence keep `interactive`. **Hosts:** nothing to change; a host's own server-guarded widget reads `mayUseServerGuardedControls(props)` instead of `interactive`. — `ddd-module-agents-widgets-specialist` › references/interaction-contracts.md › the flag table (`inOpenChat`) and "Server-guarded controls" (`mayUseServerGuardedControls`); this pass: a trigger row in the skill's table and the flag in references/block-syntax.md; `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md (the web keeps Run / Discard on every card of an OPEN, unexpired step); the widget doc `web/src/widgets/OwnerStepConfirmationConversationWidget/OwnerStepConfirmationConversationWidget.md`; docblock of `web/src/renderer/conversation-widget-props.ts`
- **fix(consent): the agent can show a waiting step again.** The answer of a stored step told the model "do not show the step again and do not call this tool again for it while it waits", so when the owner said the card could not be clicked, the agent refused to show it. Now `OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT` says: not again in this turn; in a later turn, call the tool again with exactly the same arguments and the same waiting step is shown again. Such a call (same tool and arguments, step OPEN and not expired, asked in an earlier owner turn) stores nothing and supersedes nothing: the widget of the SAME step (same id, same hash; for a member of a list the card of its list) is written into the new reply (`AgentStepConfirmationsService::showOpenStepAgain()`, `showBundleHeadInChat()`), the step keeps the call that showed it again (`toolCallId`, `updated`; no DDL), and the model reads that the waiting step was shown again (`OwnerConsentVerdict::$isWaitingStepShownAgain`). A repeat in the same turn, also of the re-show, stays refused (`isOpenStepOfAnEarlierCall()`, `isWaitingStepShownAgainInTheSameOwnerTurn()`); an expired step is asked anew as a new step; a click on either card runs the step once. **Hosts:** nothing to change. — `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md › the stored-step paragraph (`isOpenStepOfAnEarlierCall()`, `showOpenStepAgain()`, `showBundleHeadInChat()`, `$isWaitingStepShownAgain`, `isWaitingStepShownAgainInTheSameOwnerTurn()`, `CALL_AGAIN_WHILE_WAITING_TEXT`); the skill's table row ("the agent refuses to show it again"); this pass: the quote of the step's old result in "When a step ends without running" and the `AgentStepConfirmationsService` class docblock
- **fix(consent): the owner's typed agreement works in a compacted conversation, and every skip says why.** With `AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms` on, the turn start looked for the waiting step's card (the row of its tool call) only in the turn's loaded rows. A compacted conversation loads only the rows above its cover edge, so once the card fell below the edge the owner's "yes" was silently ignored: no decision, no signal, no turn event, no log line, and the model told the owner the click was still needed. Now the card's row is found independently of the loaded rows: a new step keeps the row of its tool call (`AgentStepConfirmation::$toolCallMessageIndex`, side key `DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY` of `targetText`, no DDL), a step stored before is resolved by one bounded read (`AIConversationMessagesService::findIndexOfRowCarryingToolCallId()`, `AgentStepConfirmationsService::findToolCallMessageIndexOfStep()`), and a step shown again in a later turn points at its newest card (`markShownAgain()` writes the row in the same conditional UPDATE as the new call id). The dialogue of the decision reads up to `OwnerConsentsService::TYPED_AGREEMENT_PRECEDING_ROWS` (12) stored rows before the owner's message when the turn did not load them (`OwnerConsentsService::findTypedAgreementDialogueMessages()`), so a yes to another question of the agent is still recognised after a compaction. While a step waits, every exit before the decision writes a turn event (kind `decision`, site `ownerConsent`, payload `skipReason`: one of the `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_*` constants, e.g. `stepRowNotFound`, `conversationNotOpenToTypedAgreement`, `severalStepsWait`, `ownerMessageTooLong`); the setting off, a turn a signal started and a resumed turn write only an agent-trace line. A failure while checking goes to the issues log (WARNING) instead of only the application log. The same row lookup now also serves the repeat check of a step in the same owner turn (`isOpenStepAskedEarlierInTheSameOwnerTurn()`), and an EXPIRED step whose tool call lies below the cover edge is told to the model (before, it was never told and read again at every turn start). The trace names the outcome of a step confirmed by a typed message "Step confirmed by the owner's message" instead of "Click on a step" (signal kind `step confirmed by message`; web key `Step confirmed by the owner's message`, with a translator hint). The decision fixture `OwnerConsent.TypedAgreement.json` has compacted cases (`"compacted": "true"`, `typed.compacted.*`). **Hosts:** nothing to change; translate the new web key. A host that overrides `OwnerConsentsService::decideTypedAgreement()` builds its dialogue from `findTypedAgreementDialogueMessages()` to get the compacted case. — `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md › "typed agreement" table (the card's row `$toolCallMessageIndex` / `TARGET_TEXT_TOOL_CALL_ROW_KEY`, `findIndexOfRowCarryingToolCallId()`, `findToolCallMessageIndexOfStep()`, `TYPED_AGREEMENT_PRECEDING_ROWS`, `findTypedAgreementDialogueMessages()`, the skip reasons `TYPED_AGREEMENT_SKIP_*` as turn events, the issues-log WARNING), the trace label (`TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE`, `isSignalTextOfStepConfirmedByMessage()`), the compacted fixture cases, and "When a step ends without running" (an expired step below the cover edge is told)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationMessagesService::findIndexOfRowCarryingToolCallId()` | src/Domain/AI/Services/Conversations/AIConversationMessagesService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmation::$toolCallMessageIndex` | src/Domain/AI/Entities/Conversations/StepConfirmations/AgentStepConfirmation.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_ALREADY_ANSWERED` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_CONVERSATION_NOT_OPEN` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_NOT_OWNER_MESSAGE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_OWNER_MESSAGE_EMPTY` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_OWNER_MESSAGE_TOO_LONG` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_SECURITY_FILTERED` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_SETTING_OFF` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_SEVERAL_STEPS` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_STEP_AFTER_OWNER_MESSAGE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_STEP_ANSWERED_MEANWHILE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_STEP_CONFIRMABLE_ONLY_BY_CLICK` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_STEP_ROW_NOT_FOUND` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_VOICE_TRANSCRIPT` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_WRITTEN_BY_PLATFORM` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::findToolCallMessageIndexOfStep()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::findTypedAgreementOwnerRowRejection()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::isOpenStepOfAnEarlierCall()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::isSignalTextOfStepConfirmedByMessage()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::isWaitingStepShownAgainInTheSameOwnerTurn()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::showBundleHeadInChat()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::showOpenStepAgain()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY` | src/Domain/AI/Repo/DB/Conversations/StepConfirmations/DBAgentStepConfirmation.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `DBAgentStepConfirmation::applyStoredToolCallRow()` | src/Domain/AI/Repo/DB/Conversations/StepConfirmations/DBAgentStepConfirmation.php | left out: DB* |
| `OwnerConsentVerdict::$isWaitingStepShownAgain` | src/Domain/AI/Entities/Conversations/Agent/Decisions/OwnerConsent/OwnerConsentVerdict.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `OwnerConsentsService::TYPED_AGREEMENT_PRECEDING_ROWS` | src/Domain/AI/Services/Conversations/Agent/OwnerConsentsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `OwnerConsentsService::findTypedAgreementDialogueMessages()` | src/Domain/AI/Services/Conversations/Agent/OwnerConsentsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a fresh session that did not build the change. `git log v3.1.1..HEAD`: three commits — fix(web) (a
  waiting step keeps its buttons in an older reply), fix(consent) (the agent can show a waiting step again),
  fix(consent) (the typed agreement finds the step's card in a compacted conversation). Loaded
  `ddd-composer-update-version` (Step 5a); read `## Unreleased` and the net diff `v3.1.1..HEAD` (verdict, step entity
  and repository, messages service, step-confirmations and owner-consents services, trace service, decision-fixtures
  command, tests and fixture; web props, list, widgets, proposal shell, schedule approval, trace labels, i18n keys and
  hints; the two skill references and the widget doc).
- Verified against code: `mayUseServerGuardedControls()` = `interactive || inOpenChat`, exported from the `./renderer`
  entry, read by `OwnerStepConfirmation`, `StepProposalShell` (and the step-bound `MailDraftPreview`, the calendar,
  contact and signature proposals) and `ScheduleOrderApproval`; the unbound `MailDraftPreview` send button keeps
  `interactive` (its click only posts a sentence), as the reference says. `OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT`
  now reads "do not call this tool again for it in this turn … call this tool again with exactly the same arguments";
  a later-turn call reaches `OwnerConsentsService` → `isOpenStepOfAnEarlierCall()` → `showOpenStepAgain()` and sets
  `$isWaitingStepShownAgain`; a repeat in the same turn is refused (`isWaitingStepShownAgainInTheSameOwnerTurn()`).
  The typed agreement resolves the card's row through `findToolCallMessageIndexOfStep()` (stored side key, else one
  bounded read `findIndexOfRowCarryingToolCallId()`), builds the dialogue from `findTypedAgreementDialogueMessages()`
  (up to `TYPED_AGREEMENT_PRECEDING_ROWS` = 12 stored rows), records each skip as a turn event with one of the
  `TYPED_AGREEMENT_SKIP_*` reasons, and logs a check failure through `IssuesLogService::logThrowable()` (WARNING).
  `decideTypedAgreement()` is the protected hook a host overrides; the CHANGELOG names the `findTypedAgreementDialogueMessages()`
  duty.
- CHANGELOG host duties (checked, already present): translate the new web key "Step confirmed by the owner's message"
  (key in `web/src/i18n-keys.json` with a hint in `web/src/provider/i18n-hints.json`); a host overriding
  `OwnerConsentsService::decideTypedAgreement()` builds its dialogue from `findTypedAgreementDialogueMessages()`; a
  host's own server-guarded widget reads `mayUseServerGuardedControls(props)` instead of `interactive`.
- Gaps fixed (knowledge): (1) `ddd-module-agents-widgets-specialist` had no route for "a widget's buttons are gone in an
  older reply" — a row in the SKILL.md table now points at interaction-contracts.md › "Server-guarded controls";
  (2) references/block-syntax.md still listed "three injected flags" — `inOpenChat` added, with a link to the
  interaction contracts; (3) owner-consent.md › "When a step ends without running" quoted the step's old result as "do
  not call this tool again … waits for the owner's click" — it now quotes the current text ("… for it in this turn");
  (4) the same old quote in the class docblock of `AgentStepConfirmationsService`.
  Open (code, not knowledge): the model text of `copyFiles` when some targets ran and others wait for a click
  (`AgentFilesMCPPackage`) still says "do NOT call copyFiles again for these targets while the step waits" — in that
  mixed case a call with the same arguments would copy the finished targets again, so the waiting step cannot be shown
  again from it; a later version may offer the re-show there too.
- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-decisions-and-guards-specialist`
  (description routes "waits for a click, a step card expired, shows twice or runs on a typed yes"; at the 1,024-character
  limit, unchanged) and `ddd-module-agents-widgets-specialist` (table row added this pass; description unchanged — the
  trigger questions route through the decisions skill or the widgets skill's "a widget shows nothing"/"reading the
  owner's click").
- References and READMEs updated: owner-consent.md (in the change, one quote this pass), interaction-contracts.md (in
  the change), block-syntax.md (this pass), the `OwnerStepConfirmation` widget doc (in the change). README needs
  nothing: it names `ScheduleOrderApproval` and the step widgets only as hooks the host registers, no control rule.
- Stale knowledge removed: searched skills, references, README, widget docs, docblocks and model texts for "call this
  tool again", "while it waits", "while the message is interactive", "newest reply", "loaded rows" and "three injected
  flags". The old rule "do not call the tool again while it waits" survives only in the tests that assert the new text
  and in the `copyFiles` mixed case above (deliberate); "buttons only on the newest reply" remains true for forms,
  answer pills and the unbound mail send button (they post a sentence), as interaction-contracts.md says; "the card's
  row must be in the loaded rows" is gone from owner-consent.md (the typed-agreement table and the expiry notice now
  name the stored row and the cover edge). No renamed or removed symbol (additions only).
- Standards (`ddd-standards`): no token, link, HMAC or secret; no new env variable and no new setting (the typed
  agreement keeps `AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`); errors go through the issues log
  (`IssuesLogService::logThrowable()`), the standard. The new row index is stored in the existing `targetText` column
  (no DDL), read with a fallback for steps stored before.
- Server messages: no new exception text (the new texts are model-facing constants and turn-event reasons); see Gate.

## Trigger questions

This session, given only the skill descriptions (and the SKILL.md routing tables), picked:

| Question | Picked | Expected |
|---|---|---|
| After a reload the step card in an older reply says "waiting for your answer" but has no Run button; how does the owner confirm it? | ddd-module-agents-decisions-and-guards-specialist | ddd-module-agents-decisions-and-guards-specialist (table row → owner-consent.md; then interaction contracts) |
| Our own approval widget should keep its buttons in older replies while the server still waits; which flag do we read? | ddd-module-agents-widgets-specialist | ddd-module-agents-widgets-specialist (› "Server-guarded controls") |
| The owner says the button cannot be clicked and the agent refuses to show the step again; what changed? | ddd-module-agents-decisions-and-guards-specialist | ddd-module-agents-decisions-and-guards-specialist |
| In a long, compacted conversation the owner typed "yes" to a waiting step and nothing ran; where do we see why? | ddd-module-agents-decisions-and-guards-specialist | ddd-module-agents-decisions-and-guards-specialist (skip reasons as turn events, `app:agent:inspect`) |

## Gate

Run with `composer.json` and `web/package.json` temporarily at 3.1.2 (reverted; the release commit bumps them):

- `vendor/bin/ddd-knowledge-check release`: coverage since v3.1.1: 29 new symbols (29 members of classes the tag had), 28 named by the knowledge, 1 left out with a reason (`DBAgentStepConfirmation::applyStoredToolCallRow()`, pattern DB*), 0 not named; consistency: 9230 symbols and 267 links checked, 0 findings; OK.
- `vendor/bin/ddd-server-messages build --check`: 44 server messages, 0 problems.
- `vendor/bin/phpunit`: 11197 tests, 65201 assertions, 498 skipped, no failures or errors (deprecations and notices only).
- `web`: `npm run typecheck` clean; `npx vitest run`: 387 files, 3350 tests passed.
