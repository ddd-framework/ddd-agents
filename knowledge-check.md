# Knowledge check 0.32.0

Version: 0.32.0
Since: v0.31.2

A minor release. The admin screens of the agent's Slack bot read its workspace (channels with the bot's membership,
people with their links), take a release back, unlink a chat user, offer the host's rights, purposes and accounts in
the forms, follow the bot's workspace events, and the `./admin` web entry shows them in place of the connection list.
After a host's live Slack test: the inbound transport is documented and checked by `app:agent:check-installation`,
dropped inbound events are logged, the post card names the channel, and a chat conversation works in the space that
owns the connection. No entity or schema change.

## Changelog entries

- **Added: the Slack bot's channels and people for the admin screens** — tools `references/agent-connections.md` ›
  "Slack channels and people of the admin screens (0.32.0)" (routes, reads, merge, last activity, the pieces by name).
- **Added: host hooks of the channel and link forms** — the same section ("Host hooks") and the hook list of
  `AdminAgentConnectionsTrait` in the reference.
- **Added: workspace reads degrade instead of failing** — the same section ("Cache", "Rate limits", "Missing scopes
  degrade, never fail").
- **Added: Slack workspace events** — the same section ("Workspace events").
- **Added (web `./admin`): the Slack bot's screens** — `references/admin-views.md` › "The Slack bot's channels and
  people (0.32.0)"; web README › "The Slack bot's channels and people".
- **Fixed: a Slack event whose `user` is an object** — the changelog (a parse guard, no documented rule changes).
- **Changed: channel names reach the model and consent cards escaped** — the reference section ("Names are foreign
  text").
- **Changed (web): writes on addresses and links refresh the workspace reads** — the changelog; the cache tag in the
  api's doc comment.
- **Changed: a posting use only where the agent may post** — the reference section ("Posting only with MAY_POST").
- **Added: `mayUnlinkChatUserFromAccount()`** — the reference section ("Unlinking") and the hook list.
- **Fixed: `channelsOverviews` only for the system right** — the reference section ("The list's overview is
  management").
- **Added: check `connectionsInbound`** — the connections reference › "Inbound: the transport and its worker";
  `transports-and-workers.md`; `installation.md` step 10.
- **Docs: the inbound transport is part of the installation** — README › "Connections that receive events", the
  messenger template and `examples/workers.yaml` (commented blocks, checked by
  `ConnectionsInboundTransportInTheHostTemplatesTest`).
- **Added: dropped inbound events are logged** — the connections reference › "Inbound: the transport and its worker"
  ("Dropped events are logged").
- **Changed: the `postChatMessage` card names the channel** — the reference section of 0.32.0 ("The post card names
  the channel").
- **Changed: a direct message with the bot works in the space that owns the connection** (channels stay at account
  level, with the reason) — the reference › "Host hooks" (`findAgentSpaceForInboundConversation`).
- **Fixed: exposure of channel settings and account links in the connection detail** — the reference section of
  0.32.0 ("The list's overview is management", the detail sentence).

## New symbols

- PHP: the routes of `AdminAgentConnectionsTrait`, `AgentConnectionSlackWorkspaceService`, the adapter reads and
  constants, `AgentConnectionMissingScopeException`, `AgentConnectionRateLimitedException`, the value objects
  `AgentConnectionSlackChannel(s)`, `AgentConnectionSlackUser(s)`, `AgentConnectionSlackChannelsRead`,
  `AgentConnectionSlackUsersRead`, `AgentConnectionSlackWorkspaceRead`, `AgentConnectionAddressChoice(s)`,
  `AgentConnectionChannelsOverview(s)`, `AgentConnectionLastActivity` / `AgentConnectionLastActivities`, the
  workspace-change members of `AgentConnectionInbound`, the last-activity reads of the threads and action targets
  services, `removeAddress()`, `unlinkAccount()` — the reference section and its table "The pieces by name".
- PHP, after the live test: `AgentConnectionAddress::setBehaviourAndPostingUse()` / `getEffectivePostingUse()`,
  `AdminAgentConnectionsTrait::mayUnlinkChatUserFromAccount()`, `AgentConnectionsInboundInstallationCheckService`,
  `AgentConnectionDroppedInbound(s)`, the `IGNORED_*` constants, `$providerEventType` and `$ignoredReason` of
  `AgentConnectionInbound`, `AgentConnectionInboundDispatchService::getDroppedInboundsOfLastDispatch()`,
  `SlackSocketModeRunner::QUIET_ENVELOPE_TYPES`, `AgentConnectionSlackWorkspaceService::findChannelName()`,
  `SlackAgentConnectionAdapter::findChannelName()`, `AgentConnectionOperation::$recipientLabels` — the connections
  reference (sections of 0.32.0, "Inbound: the transport and its worker", "Host hooks").
- Web: the components, wire types, values, texts and rules of the Slack screens — `admin-views.md`, table of the
  section; request and response DTOs and `*Props` are left out by `knowledge-check.json`.

Removed symbols: none.

`ddd-knowledge-check release --since v0.31.2 --dir .`: 112 new symbols (40 members of classes the tag had), 98 named,
14 left out with a reason, 0 not named; consistency 6186 symbols and 243 links, 0 findings (the release mode refuses
only because `composer.json` still reads 0.31.2 until the bump).

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that did not build the change, over the whole range since v0.31.2 (three review rounds; the
findings of the first two were fixed by the builder before this record):

- **Access.** Every new route asks the host's access hook first (`requireConnectionsAccount()`), then
  `requireManageableConnection()`; the workspace reads also `requireSlackSystemConnection()`. A foreign or other-stage
  connection id answers 404, a readable but not manageable one 403; removals act only on the connection's own rows and
  are audited (SETTINGS / UNLINK). Found and fixed: `channelsOverviews` of the list and the detail's `addresses` /
  `accountLinks` reached a space member who sees a system connection only through a release (the detail since before
  0.32.0); both are now management data (`mayManageSystemConnections()`, `mayManageConnection()`). No other read path
  carries them: the address and link repositories restrict reads to the connection's owner, the model sees only the
  released channel names and ids behind the reach.
- **Data exposure.** The people read leaves out deleted users, bots, app users and Slackbot; every cache key carries the
  connection id (reads, bot identity, channel events, retry wait, channel names).
- **Workspace events.** `WORKSPACE_CHANGE` returns from `handle()` before any conversation; deliveries pass the Slack
  signature (or Socket Mode, refused in production) and the exact workspace match; the bot is recognised by
  `auth.test`'s `user_id`. A forged event could at most flip the cached view of the matching connection.
- **Rate limits.** A 429 is counted once; the kept wait is asked before every Slack call (`refresh` and the card's
  `conversations.info` included), so screen loads during the wait are not counted. A missing scope is not counted.
  Cache times agree with the docs: reads fresh 5 minutes and kept a day, channel event marks 30 days.
- **Names.** Channel names to the model and the consent card are escaped (tested); the screens render them as text.
  The post card resolves the channel label on each call (address name, cache, then `conversations.info`), not stored
  with the step: a label that changes between card and click (a name unknown under a rate limit, known later) asks
  the owner again; it never sends a different step.
- **Space default.** Found and fixed: the first version put channel threads into the owning space, which would let
  space content (releases, recall) reach a channel's readers. Now only a new conversation opened by a direct message
  (`channel_type` `im`; a group DM is no direct message) from a member works in the space. A thread is found by
  connection, channel and thread id, so a channel follow-up never continues a direct-message conversation; it opens
  its own conversation at account level. The agent posting from a direct message into a released channel stays an
  outward step behind the owner's consent.
- **Entities and wire.** No entity, model or schema change. `AdminAgentConnectionGetResponseDto::$addresses` became
  optional and nullable: the package's web types already read it as `addresses?: … | null`; a host that generates
  strict types from the OpenAPI document gets an optional field and needs a null guard (named in the changelog entry
  and the open points). `public-api.json` only adds; `i18n-keys.json` removes no key (five keys gained the context
  `agent-connection-slack`); no German strings, host names or local paths in the package.
- **Installation check.** `connectionsInbound` reports nothing while connections are off or no event-receiving adapter
  is enabled (Slack is off by default; FAKE does not count).
- **Dropped-event lines** carry provider, reason, event type and workspace id only, kept to safe characters; no text,
  no user id.

## Runs

- phpunit: 9837 tests, 59467 assertions, 364 skipped, no failure (`AdminAgentConnectionSlackTraitTest` 15 tests,
  `AgentConnectionSlackWorkspaceEventsTest` 5, `SlackAgentConnectionAdapterTest` 14, `AgentConnectionAddressPostingUseTest` 3,
  `AgentConnectionsInboundInstallationCheckTest` 5, `ConnectionsInboundTransportInTheHostTemplatesTest` 2,
  `AgentConnectionDroppedInboundsTest` 4, `SlackSocketModeDroppedEventsTest` 2, `AgentConnectionSlackChannelNameTest` 4,
  `AgentConnectionInboundSpaceTest` 5, `AgentConnectionChatChannelNamesTest` 14).
- Rerun by the knowledge pass on the last code commit: phpunit 9837 tests, 59467 assertions, 364 skipped, OK; web
  typecheck clean, vitest 312 files / 2761 tests, `pnpm build` with the package check; the release gate's only
  refusal is the version (0.31.2 until the bump).
- web (unchanged since the web commit): typecheck clean; vitest 312 files, 2761 tests; `pnpm build` with the package check; `public-api.json` adds 52
  names to `./admin` and removes none; `i18n-keys.json` fresh (2505 keys, 113 new, none removed).

## Open points

- Not run against a real Slack workspace: paging, `users.conversations` for private channels, the `Retry-After`
  header and the workspace events are covered by scripted answers only.
- The workspace events need the host's Slack app to subscribe to them (and `channels:read` / `groups:read`); an
  installation without them relies on the cache times (5 minutes fresh, `refresh` on demand).
- The channel events (`botJoinedAt`, archived) live in the cache only (30 days), not in a table: a cache flush forgets
  when the bot was invited.
- `findAccountLinkChoices()` defaults to the signed-in account alone (as `mayLinkChatUserToAccount()`): a host that
  links others widens both hooks.
- A stored ANSWER_MENTIONS row with a posting use other than NONE (written before 0.32.0 through the API) keeps it
  when read, so existing approval channels keep working; new writes store NONE. Reports and escalations have no
  package reader yet.
- German texts of the new keys are the host's (the package ships English keys only).
- `connectionsInbound` sees the workers only through the framework's worker list; a host whose workers live only in
  supervisor files gets no consumer finding (the transport and routing findings still apply).
- The dropped-event log of the Events API path is at debug level: a host sees it only with a debug-level handler for
  the application logger.
- A `postChatMessage` card shown before the update and clicked after it is shown anew (its lines hash now carries the
  channel name).
- The inbound space default covers direct messages only and needs the host's `isAccountMemberOfAgentSpace()`
  (package default: no member); channel threads stay at account level unless the host overrides the hook and accepts
  that space content can reach the channel's readers.
- `AdminAgentConnectionGetResponseDto::$addresses` is nullable now (it was required): a client that read it without a
  guard must treat a missing list as empty (the package's web does).
- Not run against a real Slack workspace: `conversations.info` and the dropped-event lines are covered by scripted
  answers only.
