# Knowledge check 0.38.4

Version: 0.38.4
Since: v0.38.3

A patch release: Slack inbound events the dispatch drops that may have cost a person's message become an issues-log
WARNING and an entry of a list of recent drops (new command `app:agent:connections:inbound-drops`); the stage of the
connections is also read from `$_SERVER`; a signed body that is no JSON object is a drop of its own; one docs fix in
chat-window-parts.md. Additive only (`dispatchInbounds()` gains an optional third argument), so a patch.

## Changelog entries

- **Added: a dropped inbound event that may have cost a person's message is visible in production.** Before, every event the inbound dispatch dropped was one debug line, so on a stage that logs from `error` a Slack mention that Slack delivered with 200 vanished without a trace. Now every NO_SYSTEM_CONNECTION, the adapter's reasons SUBTYPE, NO_USER and PAYLOAD_TYPE_NOT_HANDLED, and any other drop of a `message` or `app_mention` event (`AgentConnectionDroppedInbound::isReportedAsWarning()`) is reported by the new `AgentConnectionDroppedInboundsService`: a WARNING of the issues log (`AgentConnectionInboundDroppedException`, one error group per reason and workspace, at most one line per group every 10 minutes) and an entry of the list of recent drops (the newest 100 for a week, in the connections' lock cache). A bot's or the agent's own message, also an edit of one, stays a debug line (`AgentConnectionInbound::$isAuthoredByBotOrAgent`), and so does a SUBTYPE drop of housekeeping that carries no new message of a person (`message_changed` — edits and link unfurls —, `message_deleted`, joins and leaves, topic, purpose, name, archive, pins, `ekm_access_denied`, `reminder_add`, …: `AgentConnectionDroppedInbound::UNREPORTED_MESSAGE_SUBTYPES`); any other subtype the adapter does not read, e.g. `me_message`, still warns. A drop now names the app (`api_app_id`, `AgentConnectionInbound::$providerAppId`), how it arrived and the configured inbound mode, the stage the connections are matched against beside Core's stage, and for NO_SYSTEM_CONNECTION the lookup keys and the workspaces of the stage's system connections; never text, author or channel. `dispatchInbounds()` takes the inbound mode as an optional third argument. → `ddd-module-agents-tools-specialist` › references/slack-colleague-mode.md, section "Why the agent does not answer in a channel" (what is reported, the warning, the list, every field, the reading table); references/agent-connections.md (dropped events, how the system connection of an event is found); the tools skill's routing row for Slack colleague mode names the symptom
- **Added: `app:agent:connections:inbound-drops`** (`--limit`, default 20; `--format=json`): the recent drops for a person without access to the logs. It names the cache it reads and says so when that cache (APCu) does not reach the web processes. → `ddd-module-agents-observability-specialist` › references/console-commands.md (connections table: options, defaults, exit codes); `ddd-module-agents-specialist` SKILL.md command table ("on demand: the agent does not answer in a channel"); slack-colleague-mode.md (the list)
- **Fixed: the stage of the connections is also read from the server variables.** `AgentConnectionsConfiguration::getCurrentStage()` read the process environment and the env files only, Core's `Config::getStage()` also `$_SERVER`: a web process with the stage variable only there matched its events against the stage `local` and dropped every one as NO_SYSTEM_CONNECTION. → references/agent-connections.md ("The system connection of an event": process environment, env files, then `$_SERVER`); slack-colleague-mode.md reading table (row `stage` other than the connection's `environment`)
- **Fixed: a signed Slack delivery whose body is no JSON object is a drop** (event type `unparseable`, PAYLOAD_TYPE_NOT_HANDLED) instead of nothing at all. → slack-colleague-mode.md (`SlackAgentConnectionAdapter::UNPARSEABLE_PAYLOAD_TYPE`, reading table row PAYLOAD_TYPE_NOT_HANDLED)
- **Hosts:** nothing to change. To read the drops from the console while the web server receives the events, the connections' lock cache must be shared (`AI.agentConnections.lockCacheGroup`, or a configured `redis` group). → slack-colleague-mode.md (the list lives in the lock cache; APCu note); console-commands.md (the command's note); no host action required

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionDroppedInbound::$candidateExternalAccountIds` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$configStage` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$configuredInboundMode` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$droppedAt` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$inboundMode` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$isAuthoredByBotOrAgent` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$lookupKeys` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$providerAppId` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::$stage` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::REPORTED_EVENT_TYPES` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::UNREPORTED_MESSAGE_SUBTYPES` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::REPORTED_IGNORED_REASONS` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::buildIssuesGroupKey()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::fromStoredArray()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::getBaseEventType()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::getEventSubtype()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::isUnreportedMessageSubtype()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::isReportedAsWarning()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInbound::toStoredArray()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionDroppedInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionDroppedInboundsService` | src/Domain/AI/Services/Connections/AgentConnectionDroppedInboundsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `AgentConnectionInbound::$isAuthoredByBotOrAgent` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionInbound::$providerAppId` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionInbound.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `AgentConnectionInboundDroppedException` | src/Domain/AI/Exceptions/Connections/AgentConnectionInboundDroppedException.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `SlackAgentConnectionAdapter::UNPARSEABLE_PAYLOAD_TYPE` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `SlackAgentConnectionAdapter::findAppIdOfPayload()` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `SlackAgentConnectionAdapter::isEventAuthoredByBotOrAgent()` | src/Domain/AI/Services/Connections/Adapters/Slack/SlackAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |
| `app:agent:connections:inbound-drops` | src/Symfony/Commands/Agents/AgentConnectionsInboundDropsCommand.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.38.3..HEAD`).
`CHANGELOG.md`: only `## Unreleased` changed; the `## 0.38.3` section is as tagged.

- Review of the change:
  - No message text, author or channel reaches the log or the list: `toStoredArray()` (the list document, the JSON
    and the warning's context) carries names and keys only, each provider value filtered to `[A-Za-z0-9_.:-]` and cut;
    the warning's message is `describe()` (event type, reason, workspace). `AgentConnectionDroppedInboundWarningsTest`
    asserts it with a text and a user id in the delivery.
  - No cache configured: Core falls back to the Apc group; with APCu missing every cache call throws and is caught —
    the list stays empty, the throttle lets every drop warn (less dedup, no lost warning), the command says
    "unavailable" and "not shared". Added in this pass: `testWithoutAUsableCacheEveryDropIsWarnedAndNothingThrows`
    (`test(connections)` commit, `UnavailableCacheAgentConnectionDroppedInboundsService`). The throttle is
    check-then-set, not atomic: two processes may both write the first line of a group; acceptable for a diagnosis aid.
  - Stage precedence: kept as built, `getenv()` > env files / `$_ENV` (`Config::getEnv()`) > `$_SERVER` > `local`.
    Core's `Config::getStage()` reads env files / `$_ENV` > `$_SERVER` > `getenv()`. The orders differ only when the
    real process environment and an env file disagree; then the real environment should win (Symfony's Dotenv never
    overrides a variable the process already has), so the package's order is the more correct one, and the drop
    records both (`stage` beside `configStage`), which makes such a disagreement visible. The fix's actual case (the
    variable only in `$_SERVER`) now agrees with Core. Not changed.
  - The command follows the CLI rules: `app:agent:<area>:<action>` name, `#[AsCommand]` with a description, options as
    constants, base `AgentConsoleCommand`, read-only, `Command::INVALID` (2) for a bad `--format` or `--limit`, JSON
    mode prints only the JSON document on stdout.
  - A bot's or the agent's own message never warns: `isReportedAsWarning()` returns false for `isAuthoredByBotOrAgent`
    (a `bot_id`, `bot_message`, the agent's user id, also on the `message` / `previous_message` an edit or deletion
    names) and for `IGNORED_BOT_MESSAGE`; tested.
  - Issues log per the standard (`ddd-standards` › errors → `IssuesLogService`): `logThrowable()` at WARNING (an
    expected degradation), never-thrown carrier implementing `IssuesGroupDiscriminatorInterface` like Core's
    `CronFailedException`, discriminator free of volatile parts (reason, adapter reason, workspace), context ids only,
    section HTTP or CLI by the way the event arrived; a failing log falls back to `error_log` and never stops the
    dispatch.
  - Noise of housekeeping subtypes (found in this pass, fixed in a `fix(connections)` commit with tests): every edit
    or link unfurl (`message_changed`), deletion and join note of a person was a SUBTYPE warning, so an active
    workspace kept that group warm every 10 minutes. Now a SUBTYPE drop warns only when the subtype can carry a new
    message of a person the agent would miss. Checked against Slack's message subtype list and
    `SlackAgentConnectionAdapter::READ_MESSAGE_SUBTYPES` (`thread_broadcast`, `file_share`: read, never a drop):
    `AgentConnectionDroppedInbound::UNREPORTED_MESSAGE_SUBTYPES` holds the housekeeping the coordinator named
    (`message_changed`, `message_deleted`, `channel_join` / `_leave`, `group_join` / `_leave`, `channel_topic` /
    `_purpose` / `_name` / `_archive` / `_unarchive`, `pinned_item`, `unpinned_item`, `ekm_access_denied`,
    `reminder_add`) plus, by the same rule, `message_replied` (the note on a parent; the reply is its own event), the
    `group_*` twins of topic, purpose, name, archive and unarchive, and `channel_posting_permissions`. Still warning:
    `me_message`, `file_comment`, `huddle_thread`, `assistant_app_thread`, any subtype Slack adds later, and
    `file_share` / `thread_broadcast` should the adapter stop reading them. Public constant read through `static::`
    (`isUnreportedMessageSubtype()`); a host reports another set through the protected
    `AgentConnectionInboundDispatchService::isDroppedInboundReportedAsWarning()` (tested with a host subclass).
- Skills new or updated, their `description` triggers: no new skill, no description changed.
  `ddd-module-agents-tools-specialist` (description at the limit) already routes "the agent in a Slack channel"; its
  routing row now names "the agent does not answer in a channel although Slack got 200".
  `ddd-module-agents-specialist`'s command table names the command with that symptom. `ddd-module-agents-observability-specialist`
  documents every package console command ("a console command is looked up").
- References and READMEs updated: slack-colleague-mode.md (new section, tests list, the SUBTYPE row naming the housekeeping subtypes and the host hook), agent-connections.md
  (dropped events, the system connection lookup and stage order), console-commands.md (the command row),
  chat-window-parts.md (`data-slot` named by its attribute selector).
- Stale knowledge removed: searched skills and references for "debug level" drops, `getCurrentStage`, "env files
  only" and the drop line; agent-connections.md still says the Events API path writes a debug line, which stays true
  (the warning is in addition). No symbol renamed or removed.
- Standards (`ddd-standards`): no token, signed link, secret or new setting; errors through `IssuesLogService`;
  the Slack body is foreign input only parsed as JSON, values filtered before log and cache. Nothing to send back.
- Trigger questions (a fresh session picks the right skill):
  - "The agent does not answer in a Slack channel, although Slack shows the delivery with 200." →
    `ddd-module-agents-tools-specialist` ("the agent in a Slack channel") or `ddd-module-agents-specialist`
    ("adding the agent to … a Slack channel", routes on) → slack-colleague-mode.md "Why the agent does not answer in a
    channel": `app:agent:connections:inbound-drops`, the reading table.
  - "Every Slack event is dropped as NO_SYSTEM_CONNECTION in the web process but works in Socket Mode." → same skill →
    the reading table row `stage` other than the connection's `environment`; agent-connections.md "The system
    connection of an event".
  - "Which console command shows the dropped Slack events, and why does it see none from the web server?" →
    `ddd-module-agents-observability-specialist` (console command reference) → console-commands.md: APCu is per
    process family, set `AI.agentConnections.lockCacheGroup` or a `redis` group.
  - "The issues log warns about a dropped Slack SUBTYPE event; is a person's message lost, and how do I silence edits?"
    → `ddd-module-agents-tools-specialist` → slack-colleague-mode.md reading table, row IGNORED (SUBTYPE): only
    subtypes that can carry a new message warn; another set through `isDroppedInboundReportedAsWarning()`.
