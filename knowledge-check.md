# Knowledge check 0.40.2

Version: 0.40.2
Since: v0.40.1

A patch release without a schema change: a person's Slack post through another app (a user token) is read as that
person's message; only the agent's own messages and posts without a person stay bot messages (`BOT_MESSAGE`, debug);
`BOT_MESSAGE_WITH_PERSON` is retired (kept for 0.40.1 records). A yes posted through an app never answers a step card,
and the unknown-author line answers a post through an app once per hour.

## Changelog entries

- **Changed (behaviour): a person's post through another app is read as that person's message.** In the channels the agent is in, a Slack message whose `user` is a person and that another app posted with the person's user token (`bot_id` and a foreign `app_id`) now reaches the agent with that person as author: the same account link, the same channel behaviour (READ_WHEN_ASKED answers only a mention or a reply to the agent; WATCH and ALWAYS ask the classifier as for any person). 0.40.1 dropped it with the warning `BOT_MESSAGE_WITH_PERSON`; the adapter no longer sets that reason (`AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON` stays so that drop records of 0.40.1 still read as warnings; `SlackAgentConnectionAdapter::isBotMessageWithPerson()` is deprecated and no longer called). An application whose people post through integrations in such channels now sees those posts read and, per channel mode, answered. — `ddd-module-agents-tools-specialist` › slack-colleague-mode.md (table "Which messages are a person's", routing row in SKILL.md), agent-connections.md (reason list)
- **Changed: only the agent's own messages and posts without a person are bot messages** (`BOT_MESSAGE`, level `debug`, as before). Own (`SlackAgentConnectionAdapter::isOwnMessageOfEvent()`): `user` or `bot_profile.user_id` is the agent's user from `authorizations`, or `app_id` / `bot_profile.app_id` is the agent's app (`api_app_id`), also with a person as `user`; a `bot_id` in a delivery that names neither stays own. Without a person (`SlackAgentConnectionAdapter::isPureBotMessageOfEvent()`): the subtype `bot_message`, a `bot_id` without `user`, or a `user` that is the posting bot's own bot user (`bot_profile.user_id`). Both rules also apply to the `message` / `previous_message` of an edit or a deletion (`SlackAgentConnectionAdapter::isEventAuthoredByBotOrAgent()`, which takes the delivery's app as an optional third argument). The drop facts (`hasBotId`, `appId`, `hasUser`, `isOwnApp`, `isOwnBotUser`) are unchanged. No schema change. — `ddd-module-agents-tools-specialist` › slack-colleague-mode.md (same table: own, without a person, edits and deletions; drop levels and "posted by" rows)
- **Changed: a yes posted through an app never answers a step card.** A plain-text yes or no in the thread answers an open step only when the person wrote it in Slack itself; a message with a `bot_id` or an `app_id` (an integration posting with the owner's user token) is routed as a normal message, the step waits for the click (`AgentConnectionChatStepCardsService::isAcceptedAsTextAnswer()`, protected hook). Without `AI.ownerConsent.stepConfirmation.byButtonInChat` the decision model still reads such a message as an owner row; a host whose people let automations post with their token sets `byButtonInChat` true. — `ddd-module-agents-tools-specialist` › slack-colleague-mode.md "The approval card in the thread"; `ddd-module-agents-decisions-and-guards-specialist` › owner-consent.md "Confirmation by the owner's click (chat)"
- **Changed: the unknown-author line answers a post through an app once per hour.** Another app's bot user looks like a person posting through that app when the event carries no `bot_profile.user_id`; such a post is now read. Its author is never linked, so a mention of the agent gets the unknown-author line at most once per hour, connection and author (`AgentConnectionInboundService::claimUnknownAuthorLineOfAppPost()`, protected), so two bots never answer each other. A person writing in Slack itself gets the line every time, as before. — `ddd-module-agents-tools-specialist` › slack-colleague-mode.md (limit paragraph below the table)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `SlackAgentConnectionAdapter::isOwnMessageOfEvent()` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `SlackAgentConnectionAdapter::isPureBotMessageOfEvent()` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.40.1..HEAD`).
`CHANGELOG.md`: only `## Unreleased` changed; the `## 0.40.1` section is as tagged.

- Review of the change:
  - Spoofing a person: the event is signed by Slack, so `user` is the identity of the token that posted. A bot token
    posts as its own bot user; `chat:write.customize` changes only the shown name and icon, never `user`. A post with
    a person's `user` therefore needs that person's user token, which the owner's rule counts as the person's message.
  - The agent's own posts: by its user (`authorizations`, also `bot_profile.user_id`) or its app (`api_app_id`, also
    with a person as `user`). A `bot_id` in a delivery that names neither stays own (`isOwnMessageOfEvent()`): fail
    safe against answering itself; documented in the changelog and the reference table.
  - Edits and deletions: always dropped as SUBTYPE; the same two rules on `message` / `previous_message` set only the
    drop's level (`isEventAuthoredByBotOrAgent()`). Correct.
  - Found: another app's own bot post (bot token) carries `bot_id`, its `app_id` and `user` = its bot user; Slack's
    `bot_profile` usually has no `user_id`, so `isPureBotMessageOfEvent()` cannot tell it from a person's user-token
    post and it is now read. Its author is not linked (the people lists offered for linking leave out bot users): no turn, no classifier,
    but read along in WATCH / ALWAYS, and every mention got the unknown-author line, so two bots could answer each
    other without end. Fixed: for a post through an app (`bot_id` or `app_id`) of an unlinked author that line goes
    out once per hour, connection and author (`AgentConnectionInboundService::claimUnknownAuthorLineOfAppPost()`,
    `claimLineOncePerHour()` shared with the hourly-limit line). Test
    `AgentConnectionSlackPersonThroughAppRoutingTest::testTheFixedLineAnswersAnUnlinkedAuthorThroughAnAppOncePerHourSoTwoBotsNeverAnswerEachOther()`.
    Open for the owner: reading such bot posts along at all (telling a bot user apart needs `users.info` / `is_bot`).
  - Found (the builder's flagged risk): the plain-text yes of a step card (`answerStepByText()`) accepted any message
    of the linked owner, also one an automation posted with the owner's user token, and ran the stored write step.
    Fixed: a message with `bot_id` or `app_id` never answers by text (`AgentConnectionChatStepCardsService::isAcceptedAsTextAnswer()`,
    protected hook); it is routed as a normal message and the step waits for the click. Buttons are clicks of a person
    and unchanged; approval requests (`AgentConnectionApprovalRequestsService`) are answered only by button or admin.
    Test `AgentConnectionSlackStepCardTest::testAYesPostedThroughAnAppWithTheOwnersUserTokenNeverApproves()`.
    Remaining, documented: without `AI.ownerConsent.stepConfirmation.byButtonInChat` the consent decision model reads
    such a message like any owner row; owner-consent.md tells such hosts to set it true.
  - The text guard reads `hasBotId` / `authorAppId` of the delivery that won the shared key (`message` and
    `app_mention` share it). Not verified against a live workspace that an `app_mention` of a user-token post carries
    `bot_id` / `app_id` as the `message` event does; a thread reply that is only a yes is a `message` event in practice.
- Skills new or updated, their `description` triggers: no new skill, no description change (the tools skill's
  description routes "the agent in Slack"; its routing row now names "which posts count as a person's").
- References and READMEs updated: tools › slack-colleague-mode.md (the table of whose messages are read, the limit
  for another app's bot user, the text answer guard, drop rows), agent-connections.md (reason list); decisions ›
  owner-consent.md (a yes through an app, `byButtonInChat`).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): searched skills,
  `src`, `config`, README for `BOT_MESSAGE_WITH_PERSON`, `isBotMessageWithPerson`, "stays dropped", "user token":
  every hit says "records of 0.40.1 only" or deprecated; no symbol removed.
- Standards (`ddd-standards`): no token, signed link, secret or setting; the once-per-hour claim uses the connections'
  lock cache. Nothing to send back.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The agent ignores a message posted through an app on my behalf." → `ddd-module-agents-tools-specialist` (routing
    row "the agent does not answer in a channel although Slack got 200 … which posts count as a person's") ›
    slack-colleague-mode.md table: read since 0.40.2 as the person's; check the channel mode and the account link.
  - "Slack bot posts trigger the agent." → same skill and table: a `bot_message`, a `bot_id` without `user` or a bot's
    own bot user is BOT_MESSAGE; another app's bot user without `bot_profile.user_id` looks like a person, is never
    linked, starts no turn and gets the unknown-author line at most once per hour.
  - "An automation posting with my token answered yes to the agent's approval card." → slack-colleague-mode.md "The
    approval card in the thread" and `ddd-module-agents-decisions-and-guards-specialist` › owner-consent.md: a yes
    through an app never answers the card; set `byButtonInChat` true so the decision model cannot read it either.
  - "Our list of drops still shows BOT_MESSAGE_WITH_PERSON warnings." → slack-colleague-mode.md drop rows: records
    written by 0.40.1 only.
