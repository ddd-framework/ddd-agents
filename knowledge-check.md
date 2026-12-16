# Knowledge check 3.1.0

Version: 3.1.0
Since: v3.0.1

## Changelog entries

- **fix(drives): pictures and contact sheets on hardened ImageMagick policies.** The composed picture of a transparent PNG (`AgentFilePicturesService`) is written through `RasterImageDecoder::setOutputFormat()` (upper-case `PNG`) instead of `setImageFormat('png')`: an allow-list `policy.xml` that lists upper-case names only refused the lower-case name in a fresh process. `AgentContactSheetService` logs once per process (warning, not per tile) when ImageMagick draws no text (no Freetype or no font) and the tile numbers are left out, instead of dropping them silently; new seams `annotateTileNumber()`, `logTextRenderingUnavailableOnce()`, `writeTextRenderingUnavailableLog()`. Nothing to do on update; Core's `app:untrusted-input:check-runtime` reports both conditions (`imagemagick-lower-case-output-format`, `text-rendering`) from its next release. — `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md › "Many pictures at a glance" (one warning per process, `drawTileNumber()` / `annotateTileNumber()`, Core's `text-rendering`; composed pictures written upper-case through `RasterImageDecoder::setOutputFormat()`; added in this pass); docblocks of `AgentContactSheetService`; Core skill `ddd-untrusted-input-specialist` (both runtime-check entries, policy template)
- **feat(consent): the owner's typed agreement also confirms a waiting step.** New setting `AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms` (`config/app/AI/ownerConsent.php`, default **false**: nothing changes on update). With it and `byButtonInChat` on, a gated step stays a card with its run button AND the owner's own typed agreement in the chat confirms the same stored step: at the start of the turn of the owner's next message, while exactly one step of the conversation waits, the platform (never the chat model, which has no tool for it) asks the owner-consent decision whether that message agrees to the step — the card counts as the explanation, only `minimumProbability.ownerAgreed` is judged — and at or above it runs the stored step exactly as the click does (`AgentStepConfirmationsService::execute()`: owner, hash, compare-and-set; `answeredByAccountId` = the owner). The step records how (`AgentStepConfirmation::$confirmationChannel` = `TYPED`, `$confirmingOwnerMessageIndex`, stored in the `targetText` JSON column: no DDL) and the card reads "Confirmed by your message in the chat". A question, a conditional yes, a yes to something else, a long or pasted message, a click-only step (`confirmsInDirectMessage`, chat cards) or two waiting steps run nothing; the model reads that the step still waits (signal source `STEP_NOT_CONFIRMED_BY_MESSAGE`, owes no work). Only the owner's own typed text row that starts the turn counts — never a signal, a tool result, a delegation, a row the platform wrote, a phone transcript or a filtered row. Works for any held step, the host's tools included. **To turn it on:** set `'typedAgreementAlsoConfirms' => true` under `stepConfirmation` in the host's `config/app/AI/ownerConsent.php` (with `byButtonInChat` true and `ownerConsent` `on` in `decisionModel.php`), and translate the new web key `Confirmed by your message in the chat`. Eval cases: `tests/Fixtures/Decisions/OwnerConsent.TypedAgreement.json` (`"shownAs": "stepCard"` of `app:agent:decision-fixtures`). Residual risk: when the agent asks a different question right under the card and the owner answers "yes", a misjudged decision runs the card's step (only exactly that step); measure the case `typed.no.yesToSomethingElse` on the host's decision model before switching it on (skill reference `owner-consent.md` › "The owner's typed agreement"). — `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md › "The owner's typed agreement to a stored step" (rules table; this pass added "Default and switching it on", "What never counts", "Residual risk"), routing row and description trigger "runs on a typed yes" (this pass); `ddd-module-agents-specialist` › references/host-duties.md row "Typed agreement"; README › owner consent; `config/app/AI/ownerConsent.php` docblock (this pass: prerequisites and residual risk); widget doc `OwnerStepConfirmationConversationWidget.md`; web key hint in `web/src/provider/i18n-hints.json`; fixture `tests/Fixtures/Decisions/OwnerConsent.TypedAgreement.json`

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionChatStepCardsService::isConversationAnsweredInChatThread()` | src/Domain/AI/Services/Connections/AgentConnectionChatStepCardsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmation::$confirmationChannel` | src/Domain/AI/Entities/Conversations/StepConfirmations/AgentStepConfirmation.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmation::$confirmingOwnerMessageIndex` | src/Domain/AI/Entities/Conversations/StepConfirmations/AgentStepConfirmation.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED` | src/Domain/AI/Entities/Conversations/StepConfirmations/AgentStepConfirmation.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmation::isConfirmedByTypedAgreement()` | src/Domain/AI/Entities/Conversations/StepConfirmations/AgentStepConfirmation.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::MAXIMUM_TYPED_AGREEMENT_CHARACTERS` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::SIGNAL_CHANGED_BY_MESSAGE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::SIGNAL_EXECUTED_BY_MESSAGE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::SIGNAL_FAILED_BY_MESSAGE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::SIGNAL_NOT_CONFIRMED_BY_MESSAGE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::WAITING_STEP_LINE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::answerOpenStepByTypedAgreement()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::executeConfirmedByTypedAgreement()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::findTypedAgreementOwnerRow()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `DBAgentStepConfirmation::TARGET_TEXT_CONFIRMATION_KEY` | src/Domain/AI/Repo/DB/Conversations/StepConfirmations/DBAgentStepConfirmation.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `DBAgentStepConfirmation::applyStoredConfirmation()` | src/Domain/AI/Repo/DB/Conversations/StepConfirmations/DBAgentStepConfirmation.php | left out: DB* |
| `OwnerConsentSettings::$typedAgreementAlsoConfirms` | src/Domain/AI/Entities/Conversations/Agent/Decisions/OwnerConsent/OwnerConsentSettings.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `OwnerConsentsService::STEP_CARD_LINE` | src/Domain/AI/Services/Conversations/Agent/OwnerConsentsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `OwnerConsentsService::TYPED_AGREEMENT_ACTION_KIND` | src/Domain/AI/Services/Conversations/Agent/OwnerConsentsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `OwnerConsentsService::buildTypedAgreementDialogue()` | src/Domain/AI/Services/Conversations/Agent/OwnerConsentsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `OwnerConsentsService::buildTypedAgreementRequest()` | src/Domain/AI/Services/Conversations/Agent/OwnerConsentsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `OwnerConsentsService::decideTypedAgreementToStoredStep()` | src/Domain/AI/Services/Conversations/Agent/OwnerConsentsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE` | src/Domain/AI/Entities/Conversations/SignalSources/StepConfirmationConversationSignalSource.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a fresh session that did not build the change. `git log v3.0.1..HEAD`: `6925c9d1` feat(consent),
  `14653aad` fix(drives). Loaded `ddd-composer-update-version` (Step 5a); read `## Unreleased`, the net diff
  `v3.0.1..HEAD` (services, entities, repository, command, tests, fixture, web contract and widget, skills, README,
  config) and the Core change these fixes pair with (`app:untrusted-input:check-runtime`, next Core patch).
- Verified against code (consent): `AgentStepConfirmationsService::answerOpenStepByTypedAgreement()` returns at once
  unless `OwnerConsentSettings::$typedAgreementAlsoConfirms` (default false); without `byButtonInChat` no step is
  stored, so nothing is judged; `OwnerConsentsService::decideTypedAgreementToStoredStep()` fails closed (site not `on`,
  delegation, no live owner, synthesised owner text, no eligible newest owner row, any error); the request sets the
  step-explained threshold 0 and judges `minimumProbability.ownerAgreed`; the run goes through `execute()` (owner,
  hash, compare-and-set); the channel is a side key of `targetText` (no DDL); message cap
  `AgentStepConfirmationsService::MAXIMUM_TYPED_AGREEMENT_CHARACTERS` 300.
- Consent docs check: default false — stated (reference, README, CHANGELOG, config); how to turn it on (with
  `byButtonInChat`, site `ownerConsent` `on`) — CHANGELOG and host-duties had it, the reference did not: added
  "Default and switching it on"; what never counts — stated in the table, now also as one list; residual risk (a yes
  meant for a different question the agent asked right under the card) — stated nowhere: added to the reference
  (bounded to the card's exact step, measured with fixture case `typed.no.yesToSomethingElse`), the CHANGELOG entry
  and the config docblock.
- Verified against code (drives): `AgentFilePicturesService` writes the composed PNG through
  `RasterImageDecoder::setOutputFormat()`; `AgentContactSheetService::drawTileNumber()` catches a throwing
  `annotateTileNumber()` and logs once per process (protected static flag; logger failure swallowed). Note: a build
  that draws nothing without throwing logs nothing; the reference says "the failure", not "no text".
- Gaps fixed (knowledge): the contact-sheet reference did not mention the log line or the upper-case write (added);
  the consent gaps above; the decisions skill description gained the trigger "runs on a typed yes" (1,024 characters,
  limit 1,024, no hash character; wording shortened, no capability dropped). CHANGELOG: the blank line between the
  two Unreleased entries removed (the report read only the first entry).
- Skills new or updated, their `description` triggers: no new skill; `ddd-module-agents-decisions-and-guards-specialist`
  (description, reference), `ddd-module-agents-tools-specialist` (reference; description already routes "checking 30
  pictures at once"), `ddd-module-agents-specialist` (host-duties row, in the change).
- References and READMEs updated: owner-consent.md, host-duties.md, agent-files-and-connected-drives.md, README,
  widget doc, config docblock.
- Stale knowledge removed: searched skills, references, README and web docs for "only the click", "byButtonInChat",
  `setImageFormat`, "font for the numbers"; no text claims a typed yes can never run a stored step without the
  setting's qualification, except `ddd-module-agents-observability-specialist` › building-evaluation-in-the-host.md
  ("a typed yes runs nothing"): qualified with the setting in this pass; agent-connections.md (chat-thread steps are
  click-only) stays true. The contact-sheet sentence extended, not contradicted. No renamed or removed symbol
  (`git diff v3.0.1 -- src web/src`: additions only, `drawTileNumber()` body moved into `annotateTileNumber()`).
- Standards (`ddd-standards`): the new setting is a config setting (`config/app/AI/ownerConsent.php`, read by
  `OwnerConsentSettings` from config like its siblings), no env variable, no secret, no token or HMAC format; the step
  runs through the existing hash and compare-and-set, no own signature.
- Server messages: no new exception text; see Gate.

## Trigger questions

A session given only the skill descriptions; the skill it picked:

| Question | Picked | Expected |
|---|---|---|
| The owner typed "ja" under a step card and nothing ran; can a typed yes run the waiting step, and how do I switch it on? | ddd-module-agents-decisions-and-guards-specialist | ddd-module-agents-decisions-and-guards-specialist |
| After enabling typed confirmation a step ran although the owner answered "yes" to another question of the agent. Is that expected? | ddd-module-agents-decisions-and-guards-specialist | ddd-module-agents-decisions-and-guards-specialist |
| The viewImages contact sheet has no numbers under its tiles and the log says "contact sheets carry no tile numbers". What is missing? | ddd-module-agents-tools-specialist | ddd-module-agents-tools-specialist |

## Gate

Run with `composer.json` and `web/package.json` temporarily at 3.1.0 (reverted; the release commit bumps them):

- `vendor/bin/ddd-knowledge-check release`: coverage since v3.0.1: 24 new symbols (24 members of classes the tag
  had), 23 named by the knowledge, 1 left out with a reason (`DBAgentStepConfirmation::applyStoredConfirmation()`,
  DB*), 0 not named; consistency: 9182 symbols and 266 links checked, 0 findings; OK.
- `vendor/bin/ddd-server-messages build --check`: 44 server messages, 0 problems.
- `vendor/bin/phpunit`: 11174 tests, 65116 assertions, 484 skipped, no failures.
- `web`: `npm run typecheck` clean; `npm test`: 386 files, 3342 tests passed.
