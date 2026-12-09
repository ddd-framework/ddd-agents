# Knowledge check 0.40.1

Version: 0.40.1
Since: v0.40.0

A patch release without a breaking change: every dropped Slack inbound event reaches the list of recent drops with a
level (`warning` / `debug`; warnings outlive debug drops in the one list of 100), the drop record says who posted it
without naming the author, a message a person posted through another app (`BOT_MESSAGE_WITH_PERSON`) warns and stays
dropped, and `app:agent:connections:inbound-drops --level`. No DDL, the command's JSON is additive.

## Changelog entries

- **Changed: every dropped inbound event reaches the list of recent drops** (`app:agent:connections:inbound-drops`), each with a level (`AgentConnectionDroppedInbound::$level`: `warning` or `debug`). Before, only drops that may have cost a person's message were kept; a bot's message, the agent's own post and housekeeping subtypes were a debug log line only. The issues log still receives only warnings, with the same rate limit. The list keeps its cap of 100 (`MAXIMUM_KEPT_DROPS`); when it is full the oldest debug drop leaves first, so a flood of debug drops never pushes a warning out (`AgentConnectionDroppedInboundsService::trimStoredDrops()`). A list written by an earlier version reads as warnings. A host subclass of `AgentConnectionInboundDispatchService` gets the new protected `keepDebugDroppedInbound()`. — `ddd-module-agents-tools-specialist` › slack-colleague-mode.md "Why the agent does not answer in a channel"; agent-connections.md (dropped events)
- **Added: who posted a dropped event, without naming the author.** Each drop record (and the command's JSON, additive) carries `hasBotId`, `appId` (the app it was posted through: Slack `app_id`), `hasUser`, `isOwnApp` (`appId` is the agent's app, `api_app_id`), `isOwnBotUser` (the user is the agent's bot user from `authorizations`) and `subtype`. Never text, the author's id or the channel. `AgentConnectionInbound` gains `hasBotId`, `authorAppId` and `providerEventSubtype`. — tools skill › slack-colleague-mode.md "Why the agent does not answer in a channel" (record fields, "posted by" row); observability › console-commands.md (JSON fields)
- **Added: a message a person posted through another app warns.** A message with a `bot_id`, a `user` that is not the agent's bot user, no `bot_message` subtype and an app other than the agent's (a person's user token used by an integration) is still dropped, now with the adapter reason `BOT_MESSAGE_WITH_PERSON` (`AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON`, `SlackAgentConnectionAdapter::isBotMessageWithPerson()`) and as a WARNING of the issues log (its own error group). Before, it was a debug line: Slack answered 200 and nothing was recorded. Another app's own bot user looks the same in the event and warns too (one line per group every ten minutes; its error group and rate limit are per app it was posted through, so one chatty app never hides another app's warning). A delivery that names neither the agent's bot user nor its app never warns (its own post cannot be ruled out). — tools skill › slack-colleague-mode.md "Why the agent does not answer in a channel" (BOT_MESSAGE_WITH_PERSON row, rate limit per app); agent-connections.md (reason list)
- **Changed: `app:agent:connections:inbound-drops`** shows the level and a "posted by" column and takes `--level=warning|debug|all` (default `all`); `AgentConnectionDroppedInboundsService::findRecentDroppedInbounds()` takes the level as an optional second argument. — `ddd-module-agents-observability-specialist` › console-commands.md; `ddd-module-agents-specialist` command table

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionDroppedInbound::$appId` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$hasBotId` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$hasUser` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$isOwnApp` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$isOwnBotUser` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$level` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$subtype` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::LEVEL_DEBUG` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::LEVEL_WARNING` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::getLevel()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionInbound::$authorAppId` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionInbound::$hasBotId` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionInbound::$providerEventSubtype` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `SlackAgentConnectionAdapter::findAuthorAppIdOfEvent()` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `SlackAgentConnectionAdapter::isBotMessageWithPerson()` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.40.0..HEAD`).
`CHANGELOG.md`: only `## Unreleased` changed; the `## 0.40.0` section is as tagged.

- Review of the change:
  - No message text, author id or channel is stored: `toStoredArray()` carries names, keys and booleans only (`appId`,
    `subtype` through `toLogName()`); `AgentConnectionDroppedInboundLevelsTest::testNoTextNoUserIdAndNoChannelReachTheRecords()`
    checks the list, the warning contexts and the warning messages.
  - Trim: `trimStoredDrops()` removes the oldest debug (or unreadable) entry first and a warning only when no debug
    entry is left; a new debug drop into a list of 100 warnings removes itself. Tested with a flood of 300.
  - An entry written before levels reads as `warning` (`fromStoredArray()`), and the trim treats an entry without a
    level as a warning. Right: before 0.40.1 only warnings were kept.
  - The agent's own posts: excluded by its bot user (`authorizations`) or its app (`api_app_id`). Found in this pass: a
    delivery that names neither could not rule out the agent's own post and would have warned. Fixed:
    `isBotMessageWithPerson()` answers false then (stays `BOT_MESSAGE`, debug). Test
    `testADeliveryThatNamesNeitherTheAgentsBotUserNorItsAppNeverWarns()`.
  - Noise: the rate limit (`claimWarningOfGroup()`) keys on `buildIssuesGroupKey()` = provider, reason, adapter reason,
    workspace. Too coarse for BOT_MESSAGE_WITH_PERSON: one chatty app's bot user posting every few minutes held the
    workspace's only group, so a second app (a real person through an integration) never warned. Fixed: for that
    reason the key adds `app=<appId>` (`none` without one); one app is one group and one issues group, at most one line
    per app every ten minutes. The keys of the other reasons are unchanged (existing issues groups stay). Test
    `testTheRateLimitGroupsByTheAppThePostCameThrough()`.
  - Changed existing fixtures: `AgentConnectionDroppedInboundWarningsTest` "a bot" and `AgentConnectionDroppedInboundsTest`
    used `bot_id` + `user` without a subtype, which is now the warning case by the owner's decision; they became a
    real bot message (`subtype: bot_message`) and the person-through-app case is covered in the levels test. The
    three new no-warning cases (bot user with `bot_message`, the agent through its app, a person through the agent's
    own app) widen the old assertion. Legitimate.
  - Fixes: `fix(connections)` commit with both changes, the reference and the changelog entry; this commit also
    updates three docblocks that still said "stays a debug line" and the exception's group description.
- Skills new or updated, their `description` triggers: no new skill, no description change (the tools skill's
  description is at 1,024 characters; its routing row "the agent does not answer in a channel although Slack got
  200" names the levels and BOT_MESSAGE_WITH_PERSON). `ddd-module-agents-specialist` command table updated.
- References and READMEs updated: tools › slack-colleague-mode.md (levels, author facts, the BOT_MESSAGE_WITH_PERSON
  row; in this pass: rate limit per app), agent-connections.md (reason list, every drop listed), observability ›
  console-commands.md (`--level`, JSON fields).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): searched `src`,
  skills, `config`, `web/src`, README for "may have been a person's message", "stays a debug line", "only drops that
  may": the command description and docblocks updated by the change; three docblocks fixed in this pass; the
  exception's "may have been a person's message" still holds (warnings only). No symbol renamed or removed.
- Standards (`ddd-standards`): no token, signed link, secret or new setting; the foreign event is read for ids and
  flags only, names cut to safe characters. Nothing to send back.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Slack answers 200 but the agent never replies in the channel." → `ddd-module-agents-tools-specialist` (routing
    row "the agent does not answer in a channel although Slack got 200") › slack-colleague-mode.md "Why the agent
    does not answer in a channel": `app:agent:connections:inbound-drops`, levels, reasons.
  - "A message posted through an app (a workflow, an integration with a user token) is ignored by the agent." → same
    section, BOT_MESSAGE_WITH_PERSON row: stays dropped by design; post as the person in Slack or through a bot that
    mentions the agent.
  - "Our issues log shows a BOT_MESSAGE_WITH_PERSON warning every ten minutes." → same section: another app's own bot
    user looks the same; one group per app, compare `appId` with the workspace's apps.
  - "How do I see only the drops that may have cost a person's message?" → `ddd-module-agents-observability-specialist`
    › console-commands.md (`--level=warning`); the entry skill's command table.
