# Knowledge check 0.50.2

Version: 0.50.2
Since: e3cb0456

## Changelog entries

- fix(reply-language): a turn without owner words keeps the conversation's reply language. A newer owner row without words (`AIConversationMessage::carriesWords()` false: an attachment alone, an empty text) no longer drops the applied decision of the earlier owner turn to the configured language (`AgentReplyLanguageDecision::carriesOverOwnerRowWithoutWords()`, in `AIConversation::getAppliedReplyLanguageDecision()` and in the language of a stopped turn). A turn a signal started (a step click) adds no owner row and keeps the stamp of the newest owner message as before. Only a conversation without an applied decision uses the configured language. Seen in a host's judged runs: German conversations answered in English (configured language) after a turn without owner words. — `ddd-module-agents-decisions-and-guards-specialist` › references/decision-sites.md, `replyLanguage`, the bullet "A turn without owner words keeps the conversation's language"; `ddd-module-agents-loop-specialist` › references/run-claims-release-and-recovery.md, "The stop text is the platform's" (this pass: the carry-over for the stopped turn).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationMessage::carriesWords()` | src/Domain/AI/Entities/Conversations/Messages/AIConversationMessage.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentReplyLanguageDecision::carriesOverOwnerRowWithoutWords()` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change.
  `ddd-module-agents-decisions-and-guards-specialist` already routes the reply-language site; its description names it.
- References and READMEs updated: decision-sites.md (with the change); run-claims-release-and-recovery.md (this pass:
  the stop text said "the decision of that turn, else the configured language", which no longer held for a newest
  owner row without words).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the protected
  reader of the newest owner row's index now returns the row (`AIConversationRunClaimsService::findNewestOwnerAuthoredMessage()`);
  no knowledge named the old one. The `replyLanguage` "When:" bullet ("not for a turn without owner words") still
  holds: no decision runs, the earlier stamp is read. No other package links the changed text.
- `ddd-standards` / untrusted input: no token, link, secret, env variable or setting; no new sink.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "A German conversation answers in English after the owner sent only a picture; why, and which stamp applies?" →
    `ddd-module-agents-decisions-and-guards-specialist` (decision-sites.md, `replyLanguage`).
  - "In which language is the 'Stopped.' text written when the owner's last row was an attachment?" →
    `ddd-module-agents-loop-specialist` (run-claims-release-and-recovery.md, the stop text).

## Review findings

- (a) holds: a newest owner row with words carries nothing (`carriesWords()` true → `carriesOverOwnerRowWithoutWords()`
  false); its own decision runs, until then `getAppliedReplyLanguageDecision()` is null. Test
  `testAnOwnerRowWithWordsIsDecidedAnewAndCarriesNothing`; the stopped-turn path by
  `AIConversationStoppedTurnFactsDatabaseTest::testADecisionOfAnEarlierTurnDoesNotNameTheLanguageOfTheStoppedTurn`.
- (b) holds: both readers require `isApplied()` (`decidedBy` jev / anchor / platform, a language code); shadow and
  `fallback:*` stamps fail it. Tested for shadow; fallback follows from the same check.
- (c) holds: a step click is a SIGNAL row written with `AUTHOR_AGENT` (`AIConversationMessagesService::appendInboundSignal()`),
  so the newest owner row stays the stamped one. Test
  `AgentReplyLanguageWithoutOwnerWordsTest::testAStepClickKeepsTheDecisionOfTheNewestOwnerMessage`.
- (d) holds: the backticks are rewritten for PostgreSQL by Core's DBAL middleware (`BacktickQuoteConnection`), as in
  the neighbouring raw reads of the service (`findRunStateById()`, `holdsRunClaim()`); `ORDER BY … DESC LIMIT 1` is
  portable and walks the unique index (`aiConversationId`, `indexInConversation`). Selecting `message` reads one row's
  text, acceptable; the trim stays in PHP (SQL `TRIM` strips spaces only). Both existing stopped-turn language tests run
  the new query; a probe with a blank owner row (carried `de`) passed on MariaDB and PostgreSQL (not committed).
- (e) holds: the configured language applies when no applied stamp exists, or when the newest owner row has words and
  no stamp of its own yet (its decision runs). A USER-ABSENT platform stamp can carry over a later attachment-only row;
  it names the configured language, so nothing changes.
- (f) holds: the `## Unreleased` entry names both symbols, the two readers, the unchanged signal case and the
  configured-language fallback; hosts need no change.
- Note (not blocking): no committed integration case for the carry-over branch of the stopped turn; the docblock line
  of `resolveLanguageCodeOfStoppedTurn()` exceeds 120 characters.
