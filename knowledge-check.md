# Knowledge check 0.46.2

Version: 0.46.2
Since: v0.46.1

## Changelog entries

- fix(connections): the agent's answer read along in another person's conversation of a chat thread (`AgentConnectionInboundService::injectReadAlongSignal()`) is written past the rights of the account whose turn posted it, for that one signal row only (snapshot and restore around `injectSignal()`). Before, a second person's running thread in the same channel made the record of the posted answer fail ("no permission to update or create AIConversationMessage"): the answer stayed owed and was posted again after the next turn, and the step card under it was never posted. — `ddd-module-agents-tools-specialist` › references/slack-colleague-mode.md › "How a message is handled", bullet "Read along" (rights sentence added in this pass: only the `injectSignal()` write is lifted, restored in `finally`, the screening stays under the caller's rights, the targets are the running conversations of `AgentConnectionInboundService::findRunningThreadsOfExternalThread()`).

## New symbols

None: no public symbol is new since v0.46.1.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change. The behaviour is a bug
  fix of the existing Slack colleague mode; `ddd-module-agents-tools-specialist` already routes "the agent as a
  colleague in Slack channels" to slack-colleague-mode.md.
- References and READMEs updated: the feature commit changed code, test and changelog only. In this pass:
  slack-colleague-mode.md, "Read along" bullet: the signal row is written past the posting turn's entity rights (one
  write, restored in `finally`), the screening runs under the caller's rights, and which conversations are targets.
  The method's docblock already says what the signal is; the inline comment names the lifted rights.
- Stale knowledge removed: no text claimed the read-along write runs under the poster's rights or that a second
  person's thread could fail the post record; nothing renamed or removed. injection-defence.md (decisions-and-guards)
  speaks only of the taint of `CHAT_MESSAGE_READ`, unchanged.
- `ddd-standards`: no token, link, secret, setting or env variable in the diff.
- Trigger questions:
  - "Two people talk to the agent in one Slack channel; the agent's answer is posted twice and the step card under it
    never appears, the log says no permission to create AIConversationMessage — why?" →
    `ddd-module-agents-tools-specialist` (Slack colleague mode, read along: the signal into the other person's
    conversation is written past the poster's rights since 0.46.2).
  - "Can the agent's answer to me end up in a conversation of someone outside this chat thread?" →
    `ddd-module-agents-tools-specialist` (slack-colleague-mode.md "Read along": only the running conversations of the
    same connection, channel, external thread and scope).

## Review findings

- No blocking finding.
- Lifted scope: in `injectReadAlongSignal()` only the `injectSignal()` call sits between
  `deactivateEntityRightsRestrictions()` and `restoreEntityRightsRestrictionsStateSnapshot()` (in `finally`). The
  conversation lookup already ran rights-free before (`findConversationIgnoringRights()`, unchanged); the screening
  (`screenReadAlongSignalText()`) was moved before the lift and runs under the caller's rights. With
  `resumesConversation: false`, `injectSignal()` only appends the signal row (`appendInboundSignal()`) and returns:
  no realtime ping, no resume under lifted rights.
- Targets: the agent-post path (`AgentConnectionThreadRepliesService::recordAgentPost()`) and the inbound read-along
  path (`appendSilentlyToOtherThreads()`) take the conversation ids from
  `AgentConnectionInboundService::findRunningThreadsOfExternalThread()`: same `agentConnectionId`, same
  `externalChannelId`, same external thread (or top level), `endedAt IS NULL`, same scope (`readByOwnerOnly`); the
  post path also skips ended rows. The third caller (`addChannelContextToNewConversation()`) writes into the author's
  own new conversation.
- Readability: the row carries the agent's post, which was already posted into that chat thread and is seen there
  by the same people; the row is written into their own conversation, nothing of the poster's conversation is read
  into it, and the returned row is used only for its index. Nothing becomes readable that was not before.
- Not blocking: `injectReadAlongSignal()` is public and trusts its caller to pass a conversation id of the thread
  (unchanged since before the fix; the lookup was already rights-free). The new test stubs `injectSignal()` and
  covers the rights state and the no-double-post outcome; it does not assert that the screening ran with rights on.

## Checks

- `php tests/Support/bin/phpunit.php`: 10,303 tests, 61,467 assertions, OK (392 skipped without a database; 8
  deprecations, 2 notices, none failing). `AgentConnectionReadAlongSignalRightsTest` alone: 1 test, 6 assertions, OK.
- `vendor/bin/ddd-knowledge-check release --since v0.46.1 --dir .` (composer.json version set to 0.46.2 for the run,
  restored after): 0 new symbols; consistency 7,382 symbols and 250 links, 0 findings; OK.
