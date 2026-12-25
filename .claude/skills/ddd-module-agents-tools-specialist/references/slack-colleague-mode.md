# The Slack colleague mode (0.33.0)

**Reader:** host developer

The agent in the Slack channels of its bot (a SLACK connection that is `AGENT_OWNED`) as a colleague: it reads a
channel as its release says, answers when it is meant, reads the rest along, takes files and posts files, and switches
its model on request. The connection's gate, levels and approvals are those of [AgentConnections](agent-connections.md);
this page is what the colleague mode adds.

## Contents

1. [A channel's release](#a-channels-release)
2. [Routing of a message](#routing-of-a-message)
3. [The classifier and the stand-down](#the-classifier-and-the-stand-down)
4. [The space guard](#the-space-guard)
5. [Read-along text is untrusted](#read-along-text-is-untrusted)
6. [Posts into the own thread](#posts-into-the-own-thread) and [the approval card in the thread](#the-approval-card-in-the-thread)
7. [The conversation's own chat connection](#the-conversations-own-chat-connection)
8. [Files in and out](#files-in-and-out)
9. [Links and text in Slack](#links-and-text-in-slack)
10. [The model switch](#the-model-switch)
11. [Schema, transport, settings, hooks](#schema-transport-settings-hooks)
12. [Admin endpoints](#admin-endpoints)
13. [Why the agent does not answer in a channel](#why-the-agent-does-not-answer-in-a-channel)
14. [Tests](#tests)

## A channel's release

`AgentConnectionAddress` (one row per released channel, `POST connections/{id}/addresses`):

| Field | Meaning |
|---|---|
| `behaviour` | `AgentConnectionAddress::BEHAVIOUR_READ_WHEN_ASKED` (only a mention or a reply to a post of the agent is read), `AgentConnectionAddress::BEHAVIOUR_WATCH` (default: a mention opens a conversation that reads every message until `$watchCooldownMinutes` after the agent's last post or mention), `AgentConnectionAddress::BEHAVIOUR_ALWAYS` (every message is read). `AgentConnectionAddress::CURRENT_BEHAVIOURS`; the values of 0.32 (`ANSWER_MENTIONS`, `MAY_POST`) read as WATCH (`AgentConnectionAddress::getEffectiveBehaviour()`) |
| `AgentConnectionAddress::$watchCooldownMinutes` | WATCH only, default `AgentConnectionAddress::DEFAULT_WATCH_COOLDOWN_MINUTES` (60), 1 minute to 7 days (`AgentConnectionAddress::getWatchCooldownMinutes()`) |
| `AgentConnectionAddress::$answersWithoutMention` | WATCH / ALWAYS: the classifier may start a turn for a message without a mention; off = such a message is only read along |
| `AgentConnectionAddress::$agentSpaceId` | the space of the channel's conversations, see [the space guard](#the-space-guard); null (and every older row) = none |
| `postingUse` | what the agent posts there on its own; since 0.33 independent of the behaviour (`setBehaviourAndPostingUse()` keeps it, `getEffectivePostingUse()` returns it) |

`AgentConnectionAddress::findInvalidSettingsReason()` refuses ALWAYS and a space for an EXTERNAL channel
(`AgentConnectionAddress::ALWAYS_REFUSED_FOR_EXTERNAL`, `AgentConnectionAddress::AGENT_SPACE_REFUSED_FOR_EXTERNAL`,
`AgentConnectionAddress::isExternal()`) and a cooldown outside its range.

## Routing of a message

The Slack adapter parses every message of a person in a public or private channel the bot is in
(`SlackAgentConnectionAdapter::READ_CHANNEL_TYPES`; the subtypes `SlackAgentConnectionAdapter::READ_MESSAGE_SUBTYPES`:
a thread broadcast and a file share; edits and joins are ignored). Which messages are a person's:

| The message | Read? |
|---|---|
| `user` is a person, no `bot_id` | yes |
| `user` is a person, posted through another app with the person's user token (`bot_id` and a foreign `app_id`; `bot_profile.user_id`, if any, is the app's bot user, not the person) | yes, as that person's message: the same author, the same account link, the same channel behaviour |
| the agent's own (`SlackAgentConnectionAdapter::isOwnMessageOfEvent()`): `user` or `bot_profile.user_id` is the agent's user (`authorizations`), or `app_id` / `bot_profile.app_id` is the agent's app (`api_app_id`; also with a person as `user`); a `bot_id` in a delivery that names neither the agent's user nor its app (its own post cannot be ruled out) | no: IGNORED (BOT_MESSAGE), level `debug` |
| a post without a person (`SlackAgentConnectionAdapter::isPureBotMessageOfEvent()`): the subtype `bot_message`, a `bot_id` without `user`, or a `user` that is the posting bot's own bot user (`bot_profile.user_id` equals `user`) | no: IGNORED (BOT_MESSAGE), level `debug` |
| an edit or a deletion (`message_changed`, `message_deleted`) | no (SUBTYPE); the same two rules on the `message` / `previous_message` it names set `AgentConnectionInbound::$isAuthoredByBotOrAgent` (`SlackAgentConnectionAdapter::isEventAuthoredByBotOrAgent()`) |

A person's post through an app is answered exactly as if the person had written it in Slack: in a READ_WHEN_ASKED
channel only when it mentions the agent or replies to it; in WATCH and ALWAYS the classifier decides as for any person
(an unlinked author is never classified: the settings say NO). No rule of its own is needed, because a post without a
person never reaches the routing. Limit: a post of another app's bot user (`user` is that app's bot, `bot_id` and
its `app_id`) looks the same when the event carries no `bot_profile.user_id`; Slack does not tell the two apart. Such
an author is never linked, so it starts no turn and is never classified; in WATCH and ALWAYS it is read along like an
unlinked person, and its mention gets the unknown-author line at most once per hour and author
(`AgentConnectionInboundService::claimUnknownAuthorLineOfAppPost()`, protected), so two bots never answer each other.
Its yes never answers a step card (see "The approval card in the thread"). The delivery carries the
bot's own user id (`SlackAgentConnectionAdapter::findAgentUserIdOfPayload()`, `AgentConnectionInbound::$agentUserId`),
`AgentConnectionInbound::$mentionsAgent`, `AgentConnectionInbound::$repliesToAgent` (a thread reply whose parent is a
post of the agent), `AgentConnectionInbound::$isThreadReply`, `AgentConnectionInbound::$channelType`,
`AgentConnectionInbound::$authorName` (`SlackAgentConnectionAdapter::findAuthorNameOfEvent()`),
`AgentConnectionInbound::$postedAtTimestamp` and `AgentConnectionInbound::$files`. A message and its `app_mention`
share one delivery key and are handled once. `AgentConnectionInbound::isAddressedByItself()` is a mention, a reply to
the agent or a direct message; `AgentConnectionInbound::findExternalThreadKey()` the thread (null at the top level).

`AgentConnectionInboundService::handle()` (the channel's release: `AgentConnectionInboundService::findAddressOfChannel()`):

- **Conversations.** One `AgentConnectionThread` per person and Slack thread: `AgentConnectionThread::$scope` is
  `AgentConnectionThread::SCOPE_THREAD`, `AgentConnectionThread::SCOPE_CHANNEL` (the top level) or
  `AgentConnectionThread::SCOPE_DIRECT` (a direct message; older rows: `AgentConnectionThread::getEffectiveScope()`).
  A running row has no `AgentConnectionThread::$endedAt` (`AgentConnectionThread::isEnded()`); its unique key frees with
  `AgentConnectionThread::$openKey`. `AgentConnectionInboundService::findRunningThreadsOfExternalThread()`,
  `AgentConnectionInboundService::endThread()`.
- **Addressed** (`isAddressedByItself()`): an unlinked author gets the fixed unknown-user line; an author over
  `inboundRunsPerSenderPerHour` gets `AgentConnectionAdapterSettings::$hourlyLimitLine` once per hour (a claim in the
  lock cache, never a silent drop); an author without the channel's required right gets the not-allowed line. Else the
  author's conversation opens or continues and a turn is scheduled.
- **Not addressed:** READ_WHEN_ASKED and direct messages read nothing. WATCH reads only while a conversation of the
  thread runs within its cooldown (`AgentConnectionThread::isWithinWatchCooldown()` from
  `AgentConnectionThread::$lastAgentActivityAt`, an older row from `lastInboundAt`); a cooled-down row ends. ALWAYS opens
  the writer's conversation from the first message. A linked writer with the right goes to the classifier; a turn starts
  on SURE, UNSURE or a correction, otherwise the message is read along.
- **Read along:** the message reaches every running conversation of the thread as a signal
  `ChatConnectionConversationSignalSource::CHAT_MESSAGE_READ` that starts no turn
  (`AgentConnectionInboundService::buildSilentSignalText()`, `AgentConnectionInboundService::injectReadAlongSignal()`);
  the agent's own post reaches the other people's conversations of the thread the same way, through
  `AgentConnectionInboundService::injectReadAlongSignalIntoThread()` (the conversation of the stored running thread,
  read anew by its id; an ended or unknown thread gets nothing). The signal row is written
  past the entity rights of whoever's turn posted it (the target is another person's conversation): only the
  `injectSignal()` write, restored in `finally`; the screening of the text still runs under the caller's rights. The
  targets are the running conversations of the same connection, channel, external thread and scope
  (`AgentConnectionInboundService::findRunningThreadsOfExternalThread()`), so the signal carries only what that thread
  already shows its readers.
- **The turn.** `AgentConnectionThreadTurnMessage` waits `AgentConnectionInboundService::getTurnDebounceSeconds()`
  (`chatTurnDebounceSeconds`, default `AgentConnectionInboundService::DEFAULT_TURN_DEBOUNCE_SECONDS`) so a burst of one
  author becomes one turn; `AgentConnectionThreadTurnHandler` calls `AgentConnectionInboundService::runDueTurn()`,
  which first re-checks the row (not ended meanwhile) and the writer (still a member of the row's space), then claims
  the author's waiting messages and drives ONE turn under the author's rights with
  `AgentConnectionInboundService::buildTurnText()` (author, channel `AgentConnectionInboundService::buildChannelLabel()`,
  how it was addressed, the files as `AgentConnectionInboundService::buildAttachedFilesBlock()`).
- **The channel before a new top-level conversation.** A conversation opened at the top level of a channel (scope
  CHANNEL: a mention, a classifier verdict, an ALWAYS channel) first reads the channel's last messages before the
  message that opened it (`AgentConnectionInboundService::addChannelContextToNewConversation()`, through
  `ChatChannelHistoryAgentConnectionAdapter::readChatChannelHistory()`; Slack `conversations.history` with `latest` =
  that message, exclusive). Each message is trusted or not (`AgentConnectionInboundService::isTrustedChannelContextAuthor()`,
  a protected host hook; default: the agent's own earlier posts (its own chat user; another bot, also another agent, is
  not the agent, its line reads `AgentConnectionInboundService::CHANNEL_CONTEXT_OWN_POST_LABEL`) and a person with a
  STORED account link (`AgentConnectionInboundService::findStoredLinkedAccountId()`: no e-mail lookup, no new link),
  never a pure bot or integration post (`AgentConnectionChatMessage::$isFromPureBot`; a person's post through an app
  with their user token is theirs). The public static `AgentConnectionInboundService::buildChatChannelContext()`
  builds two parts in one budget and returns the value object `AgentConnectionChatChannelContext`
  (`AgentConnectionChatChannelContext::$trustedText`, `AgentConnectionChatChannelContext::$untrustedText`, each null
  without a message; `AgentConnectionChatChannelContext::isEmpty()`, `AgentConnectionChatChannelContext::fromTexts()`).
  Each part has a header (channel and id, a pointer to the other part) and one line per message, oldest first, with
  its time: the trusted messages as plain text in a signal
  `ChatConnectionConversationSignalSource::CHAT_CONTEXT_READ_TRUSTED` (not screened, no untrusted read), the others
  (unlinked people, other bots, foreign apps) marked untrusted in one read-along signal
  `CHAT_MESSAGE_READ` (screened, taints the first turn). A context of linked people and the agent's own posts only leaves the first turn as
  trusted as the owner's message. A message with replies names its `threadId` and `AgentConnectionChatMessage::$replyCount`, so a short follow-up after an ended
  conversation of the channel ("try again") has its context. Limits: `operationLimits.chatChannelContextMessages`
  (default 8, 0 = off), `chatChannelContextMaxCharacters` (4,000; the oldest leave first),
  `chatChannelContextMaxAgeMinutes` (1,440). A thread or a direct message gets none (the turn names the `threadId`;
  the agent reads it with `readChatThread`). A failed read is recorded like a failed name lookup
  (`recordLookupFailure()`) and the conversation opens without it.
  More of the channel: `readChatThread` without `threadId` (the newest top-level messages, oldest first,
  `operationLimits.chatChannelHistoryMaxMessages`, default 30, at most 100; same connection, channel and level gates as a
  thread read). Slack keeps a plain message and the subtypes of `SlackAgentConnectionAdapter::HISTORY_MESSAGE_SUBTYPES`
  (a person's broadcast or file post, an app's post, a `/me` line), never joins or topic changes. A chat adapter
  without `ChatChannelHistoryAgentConnectionAdapter` reads threads only and refuses a read without `threadId`; the
  context of a new conversation is then left out.
- **Messages.** Every message a conversation handles is an `AgentConnectionThreadMessage` (set
  `AgentConnectionThreadMessages`; `AgentConnectionThreadMessagesService`) with a marker
  (`AgentConnectionThreadMessage::MARKER_MENTION`, `MARKER_ADDRESSED_SURE`, `MARKER_ADDRESSED_UNSURE`,
  `MARKER_READ_SILENT`, `MARKER_FILE_TAKEN`, `MARKER_CORRECTION`, `MARKER_AGENT_POST`) and who decided
  (`AgentConnectionThreadMessage::DECIDED_BY_MENTION`, `DECIDED_BY_CLASSIFIER`, `DECIDED_BY_FALLBACK`,
  `DECIDED_BY_SETTINGS`, `DECIDED_BY_STAND_DOWN`). The row counts `AgentConnectionThread::$messagesRead`,
  `AgentConnectionThread::$answersPosted`, `AgentConnectionThread::$filesTaken`, `AgentConnectionThread::$corrections`.
- **Answers** (`AgentConnectionThreadRepliesService`): the new agent texts after a settled turn, each as
  `AgentConnectionThreadRepliesService::buildPostTextOfMessage()` (the model's `{preCallMessage}` token removed, as on
  the web); a status line that an answer follows in the same batch is not posted. A provider lookup that only adds to a
  message (the author's name `SlackAgentConnectionAdapter::findDisplayNameOfUser()`, the permalink
  `SlackAgentConnectionAdapter::findPermalink()`) never pauses the connection
  (`AgentConnectionsService::recordLookupFailure()`; only a revoked or expired grant counts).

## The classifier and the stand-down

`AgentConnectionChatAddressedService` asks the System One decision `ArgusAgentChatAddressedDecision` (prompt
`AgentAIPromptNames::APP_AI_AGENT_CHAT_ADDRESSED_DECISION`, file `config/app/AI/Prompts/AI/Agent/ChatAddressedDecision.md`)
two questions over the recent transcript (`AgentConnectionChatAddressedService::buildTranscriptLines()`): addressed?
correction? `AgentConnectionChatAddressedVerdict::fromProbabilities()`: at or above
`AgentConnectionChatAddressedVerdict::SURE_THRESHOLD` (0.80) `AgentConnectionChatAddressedVerdict::ADDRESSED_SURE`,
from `AgentConnectionChatAddressedVerdict::UNSURE_THRESHOLD` (0.50) `AgentConnectionChatAddressedVerdict::ADDRESSED_UNSURE`,
below `AgentConnectionChatAddressedVerdict::ADDRESSED_NO`; a correction from
`AgentConnectionChatAddressedVerdict::CORRECTION_THRESHOLD` starts a short turn. Without an answer (timeout, open
breaker) the fallback rule (`AgentConnectionChatAddressedVerdict::fromFallbackRule()`) is UNSURE when the text names the
agent as a word (`AgentConnectionChatAddressedVerdict::namesAgent()`), else NO.

**Stand-down:** after a correction ("that was not for you"), every message that neither mentions nor names the agent is
read along (`AgentConnectionChatAddressedService::isStandingDown()`, `AgentConnectionChatAddressedVerdict::standDown()`,
`DECIDED_BY_STAND_DOWN`) until a mention or the agent's name; a new correction still gets its acknowledgement.

## The space guard

A channel or thread conversation works in a space only when all hold
(`AgentConnectionInboundService::findEffectiveAgentSpaceIdOfChannel()`):

1. the address names `agentSpaceId` explicitly, and the channel is INTERNAL (`AgentConnectionAddress::findEffectiveAgentSpaceId()`);
2. the writer is a member of the space (`isAccountMemberOfAgentSpace()`), asked for every message.

Otherwise the turn runs with the writer's own rights: no space connections, no recall from space conversations, and no
drive at all (the drive tools say that an admin sets the space of the channel). Only an account that may manage the
connection and is a member of the space may set the field (`AgentConnectionConnectsService::upsertAddress()`; EXTERNAL
plus a space is refused). The space is resolved per message: a running conversation of another space ends and a new one
opens (`AgentConnectionThread::$agentSpaceId`, `AgentConnectionThread::$agentSpaceKey`). A change of a channel's space
or audience, and its release taken back, end every running row of the channel at once
(`AgentConnectionInboundService::endRunningThreadsOfChannel()`). A direct message stays personal: the host hook
`findAgentSpaceForInboundConversation()` decides it (default: the space owning the bot, for a member).

## Read-along text is untrusted

A read-along message is third-party text. `AgentTurnUntrustedReadsService` counts the signals of
`AgentTurnUntrustedReadsService::isUntrustedReadSignalSource()` (default `CHAT_MESSAGE_READ`; a host with signal sources
of its own adds them there) appended since the owner turn before the current one as an untrusted read
(`AgentTurnUntrustedReadsService::findUntrustedReadsOfCall()`, `findUntrustedSignalLabelsOfCall()`,
`hasUntrustedReadInTurnOfCall()`, `findUntrustedReadToolNamesOfCurrentTurn()`; named
`AgentTurnUntrustedReadsService::CHAT_READ_ALONG_LABEL`). A delegated sub-task also counts the signals of its root
conversation's current owner turn (`AgentTurnUntrustedReadsService::isDelegatedCall()`; an unreadable root is
`AgentTurnUntrustedReadsService::ROOT_CONVERSATION_UNREADABLE_LABEL`, read from the newest
`AgentTurnUntrustedReadsService::ROOT_CONVERSATION_MESSAGES_READ` messages). A call whose loop handed no messages reads
its own conversation the same way; an unreadable one is `AgentTurnUntrustedReadsService::CONVERSATION_UNREADABLE_LABEL`.
Such a turn:

- holds writes under the write gate after an untrusted read like a tool read (skill
  `ddd-module-agents-decisions-and-guards-specialist`, injection-defence);
- needs the owner's yes for every outward connection step, SEND_BY_RULE included;
- schedules no model-switch continuation.

The text is screened like a tool result before it is appended (site `toolResultInjection`, as
`AgentConnectionInboundService::READ_ALONG_SCREENING_SOURCE`; `on` replaces a flagged passage
`AgentConnectionInboundService::MARKED_SEGMENT_PATTERN` by `AgentConnectionInboundService::READ_ALONG_TEXT_REMOVED`,
`shadow` records only; a verdict is kept for `AgentConnectionInboundService::MAXIMUM_REMEMBERED_SCREENINGS` texts of the
process). A failed screening keeps the text, marked and tainting. The limit is per owner turn like a tool read: a message
read before the previous owner turn no longer taints.

## Posts into the own thread

`postChatMessage` into the thread its conversation runs in (`AgentConnectionsService::isOwnChatThreadOfConversation()`:
same connection, conversation, opener, channel and thread, the row not ended) sets
`AgentConnectionOperation::$isAnswerInOwnChatThread`. It goes out without a yes only when
`AgentConnectionOperationsService::mayPostIntoOwnChatThreadWithoutApproval()`: a text post (never files), from the
conversation itself (never a sub-task), in a turn without an untrusted read. Level, stage guard and limits run first;
removals and every other target keep the approval: the step is stored for the owner's click and gets its
[approval card in the thread](#the-approval-card-in-the-thread). Outside the own thread, `postChatMessage` carries
`MCPToolRequiresOwnerConfirmation`: a post the owner ordered in the message of the turn (in the app's chat, not in a
chat thread) goes out on the order, also after the channel was read; a file the flow rule wants a yes for
(`AgentConnectionChatPost::hasFileRequiringOwnerConsent()`) keeps the card (skill
`ddd-module-agents-decisions-and-guards-specialist` › owner-consent).

## The approval card in the thread

A turn of a chat conversation that stores a step for the owner's click (`AgentStepConfirmation`, the consent step's
`byButtonInChat`; skill `ddd-module-agents-decisions-and-guards-specialist`, owner-consent) gets one card per open step
in its thread, posted by the bot after the turn's answer (`AgentConnectionChatStepCardsService::postCardsOfOpenSteps()`,
called by `AgentConnectionThreadRepliesService::postNewAnswers()`; Slack only, `SlackAgentConnectionAdapter::postStepCard()`, Block Kit by
`SlackAgentConnectionAdapter::buildStepCardBlocks()`):

- **What it shows** (`AgentConnectionChatStepCardsService::buildCardMrkdwn()`, built and escaped by the core): the title
  of the action (`AgentConnectionStepApprovalSettings::findActionOfTool()`: POST for `postToolNames`, REMOVE for a DELETE
  tool, else APPROVE), and per step — a post: the target channel as `<#C…>`, "in the thread", the quoted text (at most
  `AgentConnectionChatStepCardsService::MAXIMUM_PREVIEW_CHARACTERS`), the file names (the step preview
  `AgentStepPreview::KIND_CHAT_POST` that `postChatMessage` writes, `AgentConnectionChatPost::buildStepPreviewData()`:
  channel, thread, `connectionName`, `provider`, the whole `text` and the files; a text that would take the data over
  `AgentStepPreview::MAX_DATA_BYTES` is cut until `AgentStepPreview::fitsDataLimit()` holds and marked `isTextCut`; the
  `OwnerStepConfirmation` widget draws it in the app);
  an older step names its references); any other step its two lines; a list (bundle) each step, numbered.
- **Buttons** (`AgentConnectionChatStepCardsService::buildCardButtons()`): the values approval, the token and APPROVE or
  REJECT, joined by colons; the token random (32 hex), never an id. The card is kept on the step
  (`AgentStepConfirmation::$chatCard`, `AgentStepChatCard`, key `chatCard` of the `targetText` JSON column:
  `DBAgentStepConfirmation::TARGET_TEXT_CHAT_CARD_KEY`, no DDL; hidden from the API) and in the trace
  (`AgentConnectionThreadMessage::MARKER_STEP_CARD`).
- **A click** (`AgentConnectionInboundService::answerButton()` → `AgentConnectionChatStepCardsService::answerCardButton()`
  when no approval request has the token): the card is found by its message and the token (constant-time compare).
  Only the step's owner — the linked account of the clicking Slack user — answers; a foreign, expired, closed or unknown
  click answers only the clicker (`SlackAgentConnectionAdapter::postEphemeralLine()`) and changes nothing
  (`AgentConnectionChatStepCardsService::findRefusalLineOfStep()`).
- **A plain-text yes or no** (`AgentConnectionChatStepCardsService::answerStepByText()`, asked first in
  `handleChannelMessage()` for a linked author): only the author's own running conversation of this thread, only while
  EXACTLY ONE step of it is open and its card is in this channel and this thread, only a message posted after the card
  (`AgentConnectionChatStepCardsService::isPostedAfter()`, fail-closed), only a whole message that is one of `yesWords` /
  `noWords` (`AgentConnectionStepApprovalSettings::matchAnswer()`: lower case, single spaces, a comma followed by one space, no closing `.`/`!`; no
  other normalisation, so markup, emoji, invisible characters and look-alike letters never match; never the
  classifier), never with files, never a message posted through an app (a `bot_id` or an `app_id`: an integration
  with the owner's user token is read as the owner's message, but its yes is no click;
  `AgentConnectionChatStepCardsService::isAcceptedAsTextAnswer()`, a protected hook, routes it as a normal message).
  Edits (the subtype message_changed) and the bot's own messages are never read. Several open steps: the person is asked (ephemeral) to use the buttons, and
  that message is not routed. Anyone else's yes, and every read-along message, is routed as a normal message. The
  owner's yes counts in a channel thread too, while other people read along: it is a weaker signal than a click (a yes
  meant for a colleague answers the card); a host that wants clicks only sets `textAnswersEnabled` false.
- **The answer** goes through the owner's port (`AgentStepConfirmationsService::execute()` / `discard()`, under the
  owner's account): the SAME stored step the admin card runs, once; the outcome signal resumes the waiting turn, the
  answer itself starts no turn. The thread owes the resumed turn's answer first
  (`AgentConnectionChatStepCardsService::beforeStepAnswer()`, also before an answer in the admin). The card is updated
  in place (`chat.update`): the buttons give way to "Approved by @X (button|text|in the admin)" /
  "Cancelled by …" (an account without a linked chat user is `ownerLabel`, never its number) (`AgentConnectionChatStepCardsService::buildOutcomeMrkdwn()`, `updateCardToOutcome()`;
  `afterStepAnsweredInAdmin()` from `AgentConversationStepConfirmationsTrait`). The trace row is
  `AgentConnectionThreadMessage::MARKER_STEP_APPROVED` / `AgentConnectionThreadMessage::MARKER_STEP_CANCELLED`, decided
  by `AgentConnectionThreadMessage::DECIDED_BY_BUTTON` / `AgentConnectionThreadMessage::DECIDED_BY_TEXT`; the row names the step it
  answered (`AgentConnectionThreadMessage::$stepConfirmationId`, written by `recordAnswerMessage()` for a click and a
  text answer). The admin's conversation view shows the card with its stored outcome (who, when, `BUTTON` / `TEXT`)
  and folds an answer row without an author into it.
- **The step's own gates stay**: a turn with read-along text needs the owner's answer (a button, the strict text yes, or the admin) for every
  outward step; the flow rule of
  files is asked again right before the upload.
- **Settings** `adapters.SLACK.stepApproval` (`AgentConnectionAdapterSettings::$stepApproval`, an
  `AgentConnectionStepApprovalSettings`; `AgentConnectionAdapterSettings::getStepApprovalSettings()` gives the defaults
  when it is not set):
  `cardsEnabled` and `textAnswersEnabled` (both true by default; `textAnswersEnabled` false = buttons only), `yesWords`,
  `noWords` (input words; the package default is English; a configured list REPLACES the default list, so a host that
  wants its own language and English lists both),
  `postToolNames`, and the wording (package default English, neutral): `postTitle`, `removeTitle`, `approveTitle`,
  `postButton`, `removeButton`, `approveButton`, `cancelButton`, `whereLabel`, `inThreadSuffix`, `textLabel`,
  `filesLabel`, `stepsLabel`, `answerHint`, `approvedLine`, `failedLine`, `cancelledLine` (`%1$s` who, `%2$s` how),
  `viaButton`, `viaText`, `viaAdmin`, `ownerLabel`, `notYoursLine`, `expiredLine`, `closedLine`, `unknownLine`, `refusedLine`,
  `severalOpenLine`.
- **Who and where:** a click is read only from a delivery signed with the app's signing secret inside the time window
  (`SlackAgentConnectionAdapter::verifyAndParseDelivery()`, the same check as the events; Socket Mode only outside
  production), and only for the connection of its workspace (`team.id`); the clicker is the linked account of the
  signed `user.id`, the card is found by the connection, its channel and its message, the token is compared in constant
  time. One answer wins: the port's conditional update from OPEN; a second click or a later yes answers only the clicker.
- **Slack app (host step):** Interactivity on, with the Request URL on the same inbound route as the Events API (the
  deliveries are signed with the same signing secret); with Socket Mode (outside production) the socket delivers
  `block_actions`. Scope chat:write (also `chat.postEphemeral` and `chat.update`).

## The conversation's own chat connection

A conversation that came in through a chat connection reaches that connection without a release
(`AgentConnectionAccess::asOriginChat()`, `AgentConnectionAccess::KIND_ORIGIN_CHAT`): only CHAT (every other capability
OFF), only for the account that opened the row, only the conversation's own channels
(`AgentConnectionsService::findOriginChannelIdsOfConversation()`), capped by the connection's level. It is asked only
for a call of a chat turn (`AgentConnectionReach::$originChatConversationId`, set when the owner message came through a
chat connection, and for a step approved there) and only for CHAT (`AgentConnectionsService::isOriginChatConnectionOfConversation()`).

## Files in and out

- **In.** A message's files (`SlackAgentConnectionAdapter::buildChatFilesOfEvent()`, at most
  `AI.agentConnections.operationLimits.slackMaxFilesPerMessage`, default 10,
  `SlackAgentConnectionAdapter::getMaximumFilesPerMessage()`; each further file is a WARNING of the issues log, error
  group `agentConnectionChatFilesDropped`, never silent; `AgentConnectionChatFiles` of `AgentConnectionChatFile`)
  reach the conversation as `chatfile/<threadMessageId>-<fileId>` (file source `AgentConnectionChatFileSourceService`,
  see [file sources in the drive tools](file-sources-in-the-drive-tools.md)): readable only by a tool call of the
  conversation the message went into; the bytes downloaded on each read with the bot token in a header from Slack's file
  host only (`SlackAgentConnectionAdapter::FILE_BASE_URL`, `SlackAgentConnectionAdapter::isSlackFileUrl()`,
  `SlackAgentConnectionAdapter::downloadChatFile()` → `AgentConnectionChatFileDownload`), under
  `mailAttachmentMaxBytes`; type and size measured from the bytes, the name cut and escaped (Core's
  `UnsafeNameCharacters`), audience INTERNAL, content untrusted. The writer's own turn may also keep a copy in the
  application's drive (host hook `AgentConnectionInboundService::storeChatFileInDrive()`, default none;
  `AgentConnectionChatFile::$driveReference`); the read path stays `chatfile/…`.
- **Out.** `postChatMessage` takes `files` (up to `AI.agentConnections.operationLimits.chatPostMaxFiles`, default 20, together at most
  `chatPostMaxTotalBytes`, default 100 MB; Slack carries 10 per message, the rest follow in groups of 10): references of any file source or paths of the own drive,
  resolved under the caller's rights (`AgentConnectionChatPostFilesService::resolvePostFiles()`,
  `AgentConnectionChatPost::$files`, an `AgentConnectionChatPostFiles` of `AgentConnectionChatPostFile`, `AgentConnectionChatPost::hasFiles()`). Each
  file asks the application's flow rule (`FileFlowPolicyService::decideFileFlow()`) with the target
  `AgentConnectionChatPostFilesService::buildFileFlowTargetOfChannel()`: store
  `AgentConnectionChatPostFilesService::FILE_FLOW_STORE_NAME`, audience INTERNAL for an internal channel, SHARED for an
  EXTERNAL or unnamed one, the channel's label. A refused file is never posted; one the rule wants confirmed makes the
  post wait for a yes (`AgentConnectionChatPost::hasFileRequiringOwnerConsent()`). Right before the upload the rule is
  asked again and the bytes are read again (`AgentConnectionChatPostFilesService::readUploads()` →
  `AgentConnectionChatUploads` of `AgentConnectionChatUpload`); a file the rule now wants confirmed is refused
  (`AgentConnectionChatPostFilesService::FILE_FLOW_CONSENT_NOW_REQUIRED`). One message through Slack's external upload
  (`SlackAgentConnectionAdapter::postChatMessageWithFiles()`, scope files:write): an upload URL outside Slack's file
  host is refused before a byte leaves. Names: `AgentConnectionChatPostFilesService::buildPostedFileName()`.

## Links and text in Slack

`SlackAgentConnectionAdapter::escapeTextAsMrkdwn()` turns the model's Markdown into Slack mrkdwn after escaping (code
stays as it is): a host path (`/admin/…`) becomes a labelled link on `publicBaseUrl`; an http(s) link keeps its label
only for a URL an owner message or a tool result showed (`AgentConnectionChatLinksService`,
`AgentConnectionChatPost::$labelledLinkUrls`, read from the newest
`AgentConnectionThreadRepliesService::MESSAGES_READ_FOR_SHOWN_URLS` messages), any other link is posted as the raw URL.
`showFiles` writes each file's open link with the file name only as text (`AgentFilesMCPPackage::buildOpenLinkText()`);
the path is only in the target, which is a host screen behind its login.

## The model switch

`switchConversationModel` (`AgentModelMCPPackage`, skill `Agent.Model`, `AISkill::AGENT_MODEL`) stores a model of the
picker list as the conversation's model from its next run (`AgentConversationModelSwitchesService`,
`AgentConversationModelSwitchesService::resolveSelectableModel()` takes a name or a short form). Who may switch is the
host hook `AgentConversationModelSwitchesService::mayAccountSwitchConversationModel()` (default: nobody). With
`restOfRequest` the rest runs right after the turn on the new model: `AgentConversationModelSwitchContinuationsService`
keeps an `AgentConversationModelSwitchContinuation` for 15 minutes in the connections' lock cache (none without a
shared cache), takes it once after the chat replies, marks the waiting chat threads as owing an answer
(`AgentConnectionThreadRepliesService::findThreadIdsOwingAnswer()`, `AgentConnectionThreadRepliesService::markThreadsOwingAnswer()`)
and injects `ModelSwitchConversationSignalSource::MODEL_SWITCH_CONTINUE`. The signal names the rest as the agent's own
note, never the owner's words; a turn with an untrusted read schedules none.

Telling the model: `getConversationModel` (`AgentModelInfoMCPPackage`, package id `agent.model.info`, READ, no
arguments, bound to `Agent.Model` beside the switch) names the model of the message that called it
(`AIConversationMessage::$aiModelName`) and the model of a pending switch (the root conversation's
`AIConversation::$aiModelNameOverride`), each as the picker list's display name, else the catalog name; with no
recorded model it tells the agent to say it cannot tell. It reveals the model's name only (no key, endpoint or
provider setting). It is available to everyone: where `mayAccountSwitchConversationModel()` refuses — asked for the
signed-in account on every read of the binding (`AgentModelMCPPackage::isAvailableToAuthenticatedAccount()`), never
cached for a worker's life — `Agent.Model` keeps this package alone, the skill's switch passage is gated out (`ifToolOffered: switchConversationModel`) and its
routing texts come from `whenToolsNotOffered`.

## Schema, transport, settings, hooks

- **Schema (host DDL; the code runs before it):** `AgentConnectionAddresses` gains `watchCooldownMinutes`,
  `answersWithoutMention`, `agentSpaceId` (`behaviour` default WATCH); `AgentConnectionThreads` gains `scope`,
  `agentSpaceId`, `agentSpaceKey`, `lastAgentActivityAt`, `endedAt`, `openKey`, `messagesRead`, `answersPosted`,
  `filesTaken`, `corrections` and a new unique index; new table `AgentConnectionThreadMessages`. Until they exist
  (`AgentConnectionChatSchemaService::isChatSchemaComplete()`: a complete table is kept for the process and in the
  shared cache, `Cache::instance()`, for `AgentConnectionChatSchemaService::COMPLETE_VERDICT_CACHE_TTL_SECONDS`, keyed
  per database and table, so a web request after the DDL probes nothing; a missing table is never cached and is probed
  again every `AgentConnectionChatSchemaService::MISSING_SCHEMA_RECHECK_SECONDS` in a process; a failing cache falls
  back to the probe):
  - the repositories of addresses and threads (`AgentConnectionChatSchemaRepoTrait`, `AgentConnectionChatSchemaRepoSetTrait`)
    select only the columns the table has (`AgentConnectionChatSchemaService::narrowSelectToStoredColumns()`), map no
    missing one (`AgentConnectionChatSchemaService::isMissingColumnOfModel()`: the entity keeps its default, the
    behaviour of 0.32, no `agentSpaceId`) and write none (`AgentConnectionChatSchemaService::removeMissingColumnsFromModel()`);
    approval requests, the connections list and detail and the chat tools work as in 0.32;
  - a row has no end: ending rows and the own-thread check skip `endedAt`, a post records no counters;
  - the inbound handling answers `chat schema not applied: …` and handles no event;
  - the conversations lists answer empty with `schemaMissingNote`, one conversation answers 404 `chat_schema_not_applied`;
  - the eval purge leaves out the missing table of the chat messages.

  After the DDL, `AgentConnectionChatSchemaService::forgetProbedSchema()` (or a worker restart) makes a running process
  see it at once; otherwise it does within the recheck interval.
- **The answered step (host DDL of 0.42; the code runs before it):** `AgentConnectionThreadMessages` gains the
  nullable integer `stepConfirmationId` (no default, no index). Until it exists
  (`AgentConnectionThreadMessageStepSchemaService::canAnswerRowsNameTheirStep()`, the probe and cache of
  `AgentConnectionAddedColumnsSchemaService`) the repositories (`AgentConnectionThreadMessageStepSchemaRepoTrait`,
  `AgentConnectionAddedColumnsRepoSetTrait`) read and write the other columns, an answer row is stored without its step
  and reads null. The admin's view then finds the step of such a row (and of every row written before) from the
  step's stored answer: the card step its author answered closest to the row's time, within
  `AgentConnectionChatConversationsService::ANSWER_MATCH_SECONDS` (120 s); a row that names its step wins. An agent
  post also stores the index of the conversation row it came from (`conversationMessageIndex`, column of 0.33), so the
  view renders the post through that row; older posts are matched by their text.
- **Transport:** `AgentConnectionThreadTurnMessage` on `agent_connections_inbound` (the commented line of the Messenger
  template).
- **Settings** (`config/app/AI/agentConnections.php`): `adapters.SLACK.hourlyLimitLine`, `limits.inboundRunsPerSenderPerHour`,
  `limits.chatTurnDebounceSeconds`, `publicBaseUrl` (links of host paths), `lockCacheGroup`.
- **Slack app:** scopes files:read and files:write for files, users:read for names; the events `message.channels`
  and `message.groups` for reading along; channels:history and groups:history for a thread and for a channel's
  history (`readChatThread`, the context of a new top-level conversation).
- **Hooks:** `AgentConnectionInboundService::storeChatFileInDrive()`, `AgentConnectionInboundService::findAgentSpaceForInboundConversation()`,
  `AgentConversationModelSwitchesService::mayAccountSwitchConversationModel()`,
  `AgentTurnUntrustedReadsService::isUntrustedReadSignalSource()`.
- **Today's figures** of the conversations screen count from midnight in the time zone of the connection's space
  (`AgentConnectionChatConversationsService::findStartOfToday()`, `findTimezoneOfConnection()`).

## Admin endpoints

`AdminAgentConnectionChatConversationsTrait`, mounted beside `AdminAgentConnectionsTrait` (its access checks):

| Route | Answer |
|---|---|
| `GET connections/{id}/chatConversations` (`channelId`, `scope`, `state`, `accountId`, `aiModelName`, `from`, `to`, `limit`) | `AgentConnectionChatConversationSummaries` of `AgentConnectionChatConversationSummary` and `AgentConnectionChatConversationMetrics` (filter `AgentConnectionChatConversationFilter`); before the DDL empty with `schemaMissingNote` |
| `GET connections/{id}/chatChannels/{channelId}/conversations` | one channel's conversations |
| `GET connections/{id}/chatConversations/{conversationId}` | one conversation: its messages with markers and `AgentConnectionChatTurnTraces` of `AgentConnectionChatTurnTrace` per turn; `renderings` (`AgentConnectionChatMessageRenderings` of `AgentConnectionChatMessageRendering`: the person's files as `AttachedFiles`, the agent's post as its conversation row with the turn's unposted widgets, a card as the `OwnerStepConfirmation` block of its step, an answer with `answersStepConfirmationId`; `AgentConnectionChatConversationsService::buildMessageRenderings()`), `aiConversationId`, `isRunning` |
| `GET …/chatConversations/{conversationId}/stepConfirmations/{stepConfirmationId}` | one stored step of the conversation, read-only, with `answeredByName` (hook `findChatConversationAccountLabels()`, none by default) and `answeredVia` |
| `GET …/chatConversations/{conversationId}/activity` | the running turn's step lines without a narrator call, its run state, open background jobs |
| `GET …/chatConversations/{conversationId}/realtimeToken` | the host's grant of the change signal (`buildChatConversationRealtimeTokenResponse()`; 404 by default) |

The text of a DIRECT conversation is shown to its own person only: its renderings are empty, and the step, activity
and realtime routes answer 404 for anyone else (`requireReadableChatConversationText()`). The card rows find their
steps among the conversation's newest steps, read once per transcript
(`AgentStepConfirmationsService::findNewestStepsOfConversationIgnoringRights()`, at most
`AgentStepConfirmationsService::MAXIMUM_CHAT_CARD_STEPS`, then `AgentStepConfirmationsService::findStepOfChatCard()`).
The service is `AgentConnectionChatConversationsService`. The read-only transcript and its live view:
`ddd-module-agents-specialist` › admin-views.md, "Read-only conversation views and the live view". The screens: web README, "The Slack bot's conversations".

## Why the agent does not answer in a channel

Slack answers 200 to every delivery the signature passes, also when the dispatch drops it; nothing then reaches the
queue `agent_connections_inbound`. Every drop is kept by `AgentConnectionDroppedInboundsService` with a level
(`AgentConnectionDroppedInbound::$level`, `AgentConnectionDroppedInbound::getLevel()`). Level `warning`
(`AgentConnectionDroppedInbound::LEVEL_WARNING`) is a drop that may have cost a person's message
(`AgentConnectionDroppedInbound::isReportedAsWarning()`): every `REASON_NO_SYSTEM_CONNECTION`, the adapter's reasons in
`AgentConnectionDroppedInbound::REPORTED_IGNORED_REASONS` (SUBTYPE, NO_USER, PAYLOAD_TYPE_NOT_HANDLED;
BOT_MESSAGE_WITH_PERSON only in records written by 0.40.1), and any other drop of a `message` or `app_mention` event. Level `debug`
(`AgentConnectionDroppedInbound::LEVEL_DEBUG`) is everything else: a post without a person and the agent's own, also an
edit of one (`AgentConnectionInbound::$isAuthoredByBotOrAgent`), and a SUBTYPE drop of housekeeping that carries no new
message of a person (`AgentConnectionDroppedInbound::UNREPORTED_MESSAGE_SUBTYPES`, checked by
`AgentConnectionDroppedInbound::isUnreportedMessageSubtype()`). The dispatch sets the level from its protected hook
`isDroppedInboundReportedAsWarning()`; a warning goes to `AgentConnectionDroppedInboundsService::reportDroppedInbound()`,
a debug drop to `AgentConnectionDroppedInboundsService::rememberDroppedInbound()` (through the dispatch's protected
`keepDebugDroppedInbound()`).

- **a WARNING of the issues log**, for warnings only (`AgentConnectionInboundDroppedException`, never thrown): one error group per reason,
  adapter reason and workspace (`AgentConnectionDroppedInbound::buildIssuesGroupKey()`; a BOT_MESSAGE_WITH_PERSON
  record of 0.40.1 also per app it was posted through), at most
  one line per group every `AgentConnectionDroppedInboundsService::WARNING_INTERVAL_SECONDS` (10 minutes), section HTTP (Events API) or
  CLI (Socket Mode), context `agentConnectionInboundDrop`;
- **the list of recent drops**, both levels, read by `app:agent:connections:inbound-drops` (`--limit`, default 20;
  `--level=warning|debug|all`, default all; `--format=json`), for a person without access to the logs: at most
  `AgentConnectionDroppedInboundsService::MAXIMUM_KEPT_DROPS` (100), newest first, for a week, in one document of the
  cache of the connections' locks and counters (`lockCacheGroup`, else Redis or Valkey when configured). When the list
  is full, the oldest debug drop leaves first and a warning only when nothing but warnings is left
  (`AgentConnectionDroppedInboundsService::trimStoredDrops()`, protected): a flood of housekeeping subtypes or bot posts
  never pushes a warning out, and debug drops fill the room the warnings leave. One list rather than two keeps the
  cache document, its key and the override points (`readStoredDrops()`, `writeStoredDrops()`) as they were; a
  document written before levels existed reads as a warning. With APCu the console does not see the web server's
  drops; the command says so.

A drop names reason and adapter reason, event type and subtype (`AgentConnectionDroppedInbound::getBaseEventType()`,
`AgentConnectionDroppedInbound::getEventSubtype()`), the workspace (`team_id`), the app
(`AgentConnectionDroppedInbound::$providerAppId` from `AgentConnectionInbound::$providerAppId`, read by
`SlackAgentConnectionAdapter::findAppIdOfPayload()` from `api_app_id`), how it arrived
(`AgentConnectionDroppedInbound::$inboundMode`: `EVENTS_API` or `SOCKET_MODE`) and the configured inbound mode
(`AgentConnectionDroppedInbound::$configuredInboundMode`), the stage the connections are matched against
(`AgentConnectionDroppedInbound::$stage`) beside Core's `Config::getStage()` (`AgentConnectionDroppedInbound::$configStage`),
when (`AgentConnectionDroppedInbound::$droppedAt`), whether a bot or the agent wrote it
(`AgentConnectionDroppedInbound::$isAuthoredByBotOrAgent`, set by `SlackAgentConnectionAdapter::isEventAuthoredByBotOrAgent()`),
who posted it without naming the author (`AgentConnectionDroppedInbound::$hasBotId`: the event carries a `bot_id`;
`AgentConnectionDroppedInbound::$appId`: the app it was posted through, Slack `app_id` or `bot_profile.app_id`, read by
`SlackAgentConnectionAdapter::findAuthorAppIdOfEvent()`; `AgentConnectionDroppedInbound::$hasUser`: it names a user;
`AgentConnectionDroppedInbound::$isOwnApp`: `appId` equals `api_app_id`, the agent's app;
`AgentConnectionDroppedInbound::$isOwnBotUser`: the user is the agent's bot user from `authorizations`;
`AgentConnectionDroppedInbound::$subtype`: Slack's `subtype` as sent, also on a BOT_MESSAGE drop; the adapter reads
them into `AgentConnectionInbound::$hasBotId`, `AgentConnectionInbound::$authorAppId` and
`AgentConnectionInbound::$providerEventSubtype`), and for
NO_SYSTEM_CONNECTION the lookup keys (`AgentConnectionDroppedInbound::$lookupKeys`) and the workspaces of the
stage's system connections (`AgentConnectionDroppedInbound::$candidateExternalAccountIds`). Never text, author or
channel. The event types besides the listed reasons: `AgentConnectionDroppedInbound::REPORTED_EVENT_TYPES`. The list
keeps each drop as a document (`AgentConnectionDroppedInbound::toStoredArray()`, read back with
`AgentConnectionDroppedInbound::fromStoredArray()`; the same document is the command's JSON and the warning's
context). A signed body that is no JSON object is a drop of the event type `unparseable`
(`SlackAgentConnectionAdapter::UNPARSEABLE_PAYLOAD_TYPE`).

Reading it:

| The list shows | Cause, way out |
|---|---|
| NO_SYSTEM_CONNECTION, `stage` other than the connection's `environment` | the web process reads another stage than the process that connected the bot (the stage variable missing in PHP-FPM, whose pool clears the environment by default, or a different `.env`): give FPM the same `APP_STAGE` |
| NO_SYSTEM_CONNECTION, `candidateExternalAccountIds` empty | no `AGENT_OWNED` SLACK connection of this stage that is not REVOKED |
| NO_SYSTEM_CONNECTION, another workspace in `candidateExternalAccountIds` | the event comes from another workspace than the bot's connection (another app, an organisation-wide install) |
| IGNORED (EVENT_TYPE_NOT_HANDLED) on `message` | a channel type the adapter does not hand on (`SlackAgentConnectionAdapter::READ_CHANNEL_TYPES`: channel, group) |
| IGNORED (SUBTYPE) | a subtype the adapter does not read (only `SlackAgentConnectionAdapter::READ_MESSAGE_SUBTYPES`: `thread_broadcast`, `file_share`) that can carry a person's new message: `me_message`, `file_comment`, `huddle_thread`, a subtype Slack added later. Housekeeping is level `debug` (listed, no issues log warning; `--level=warning` hides it): `message_changed` (edits and link unfurls), `message_deleted`, `message_replied`, joins and leaves, topic, purpose, name, archive (`channel_*` and `group_*`), `channel_posting_permissions`, `pinned_item`, `unpinned_item`, `ekm_access_denied`, `reminder_add` (`UNREPORTED_MESSAGE_SUBTYPES`; a host reports another set by overriding the protected `isDroppedInboundReportedAsWarning()` in its subclass of `AgentConnectionInboundDispatchService`) |
| IGNORED (PAYLOAD_TYPE_NOT_HANDLED) | an interactivity payload that is no approval button, or `unparseable` |
| IGNORED (BOT_MESSAGE_WITH_PERSON), level `warning` | only in a list written by 0.40.1: a person's post through another app, dropped then. Since 0.40.2 such a post is read as the person's message and never dropped (`AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON` stays for these records; `SlackAgentConnectionAdapter::isBotMessageWithPerson()` is deprecated and no longer called) |
| IGNORED (BOT_MESSAGE), level `debug`, `isOwnApp` or `isOwnBotUser` true | the agent's own post (also a person's post through the agent's own app); expected |
| IGNORED (BOT_MESSAGE), level `debug`, both false | a post without a person: a `bot_message`, a `bot_id` without `user` (`hasUser` false), or a bot's own bot user (`hasUser` true). Expected; to reach the agent, post as a person or through a user token |
| nothing, but no answer | the drop list is empty: the event reached the worker; see the transport and its worker in [AgentConnections](agent-connections.md) |

The configured `inboundMode` decides nothing at the Events API route: the route dispatches whatever arrives signed.

## Tests

`AgentConnectionDroppedInboundWarningsTest` (which drops are reported, the lookup, no content),
`AgentConnectionDroppedInboundsServiceTest` (one warning per group, the list), `AgentConnectionsInboundDropsCommandTest`,
`AgentConnectionsCurrentStageTest`, `AgentConnectionSlackColleagueTest` (space guard, own thread, taint and screening, sub-task taint, flow rule, origin
lookup, schema check, links), `AgentConnectionSlackColleagueRulesTest` (delivery parsing, behaviours, cooldown,
classifier, stand-down, mrkdwn, upload guard, file names, model switch), `AgentConnectionChatReplyTextTest` (the
`{preCallMessage}` token), `AgentConnectionSlackStepCardTest` (the card, the click, the text answer, foreign and expired
clicks, the signed delivery, a foreign workspace, replay and race, edits and the bot's messages, a yes before the card or
in another thread, escaping of names and text), `AgentConnectionSlackChannelContextTest` (the channel's history read,
`readChatThread` without `threadId`, the context of a new top-level conversation and its limits). Doubles in `tests/Support/Connections/SlackColleague*`.
