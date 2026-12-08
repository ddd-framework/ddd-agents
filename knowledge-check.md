# Knowledge check 0.34.0

Version: 0.34.0
Since: v0.33.2

A minor release. A stored step of a Slack conversation (the owner's click) gets an approval card in its thread: a
button, or the linked owner's strict whole-message yes or no while exactly one step of their conversation is open,
answers the same stored step the admin card runs (`AgentStepConfirmationsService::execute()` / `discard()`). The card
is stored on the step under the key `chatCard` of the `targetText` JSON column (no DDL). Settings and wording come from
`adapters.<PROVIDER>.stepApproval`; the package default words and wording are English.

## Changelog entries

- **Added: approvals in the Slack thread** — skill `ddd-module-agents-tools-specialist` ›
  references/slack-colleague-mode.md, "The approval card in the thread" (what the card shows, buttons and token, the
  click, the text answer and its rules, the answer through the owner's port, the step's own gates, who and where,
  settings, the Slack app's host step) and "Posts into the own thread" (the old sentence "Slack shows no button for the
  step card" replaced); skill `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md,
  "Confirmation by the owner's click (chat)" (pointer); the tests
  `tests/Domain/AI/Connections/AgentConnectionSlackStepCardTest.php` (doubles `tests/Support/Connections/SlackStepCard*`);
  web: `agent-connection-chat.ts` labels and `_agent-connection-chat.spec.ts`, `web/src/i18n-keys.json`.
- **Added: settings, card storage, preview kind, adapter calls, trace markers** — the same reference, section "The
  approval card in the thread".
- **Action (host, Slack)** and **Action (host)** — the same reference, "Slack app (host step)" and "Settings".
- **Host note (routing double)** — changelog only (a test double of a host).

## New symbols

- `AgentConnectionChatStepCardsService` (with `postCardsOfOpenSteps()`, `answerCardButton()`, `answerStepByText()`,
  `beforeStepAnswer()`, `afterStepAnsweredInAdmin()`, `updateCardToOutcome()`, `buildCardMrkdwn()`,
  `buildOutcomeMrkdwn()`, `buildCardButtons()`, `findRefusalLineOfStep()`, `isPostedAfter()`),
  `AgentConnectionStepApprovalSettings`, `AgentStepChatCard`, `AgentStepConfirmation::$chatCard`,
  `DBAgentStepConfirmation::TARGET_TEXT_CHAT_CARD_KEY`, `AgentStepPreview::KIND_CHAT_POST`,
  `AgentConnectionChatPost::buildStepPreviewData()`, `AgentConnectionAdapterSettings::$stepApproval` /
  `getStepApprovalSettings()`, `SlackAgentConnectionAdapter::postStepCard()` / `postEphemeralLine()` /
  `buildStepCardBlocks()`, `AgentConnectionThreadMessage::MARKER_STEP_CARD` / `MARKER_STEP_APPROVED` /
  `MARKER_STEP_CANCELLED` / `DECIDED_BY_BUTTON` / `DECIDED_BY_TEXT`: named in slack-colleague-mode.md.
- web: `AGENT_CONNECTION_CHAT_STEP_ANSWER_VIA_LABEL`, `isAgentConnectionChatAgentMessage` (internal to the connections
  screens); the union types `AgentConnectionChatMarker` / `AgentConnectionChatDecidedBy` gain values.

Removed symbols: none.

## Ingest review (the session that landed the change)

The change came as a host handoff and was reviewed as an ingest (security-relevant: approvals from Slack).

- **Delivery authenticity.** `block_actions` reach the core only through `AgentConnectionInboundDispatchService::acceptDelivery()`
  → `SlackAgentConnectionAdapter::verifyAndParseDelivery()`: signing secret and time window checked before the body is
  read (unchanged, shared with the events); Socket Mode only outside production. The connection is the one of the
  payload's `team.id`; the clicker is the linked account of the signed `user.id`.
- **Token.** A random 32-hex nonce stored on the step (no signature, so no own HMAC format; the signed-tokens standard
  lists stored random approval tokens as out of its scope), compared with `hash_equals`, valid only on its own card
  message of its connection and channel. Single use and expiry come from the step: the port's conditional update from
  OPEN, `requireStepOfOwner()` expiring an old step.
- **Fixed in the ingest:** package default yes/no words were English and German (now English, hosts set their own);
  an outcome line named an unlinked account by its number (now `ownerLabel`); file names on the card were not escaped
  for text-direction and invisible characters (now `UnsafeNameCharacters`); a text yes was not bound to the card's
  thread nor to being written after the card (now both, fail-closed); a host channel name in a test. Added tests:
  signed delivery (forged, missing, changed body, old), foreign workspace, second click and a yes after the click,
  a lost race, edits and the bot's own messages, a yes before the card or in another thread, markup and bidi in names.

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Runs

- phpunit, full suite: 9908 tests, 0 failures, 0 errors (369 skipped, deprecations and notices as before).
- web: `pnpm typecheck` clean; `pnpm test` 316 files, 2826 tests passed; `pnpm build` with the i18n and package checks
  OK.
- `ddd-knowledge-check check --dir .`: 17 new symbols, all named; 6460 symbols and 247 links consistent, 0 findings.

## Open points

- A list (bundle) that gains a step after its card was posted keeps the old card: its click is refused (409, the list
  changed) and the owner answers in the admin.
- An answer in the admin marks the conversation's Slack threads as owing an answer before the port is asked; a refused
  admin answer leaves that mark, so the next settled turn of that conversation also posts into its thread.
- A whole-message yes is a weaker signal than a click (a yes meant for a colleague in the same thread while exactly one
  step waits). The rules bind it to the owner, the thread, the time after the card and one open step; a host that
  wants clicks only sets `textAnswersEnabled` false.
