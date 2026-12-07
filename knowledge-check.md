# Knowledge check 0.32.0

Version: 0.32.0
Since: v0.31.2

A minor release, three commits (`feat(connections): Slack workspace channels and people for the admin screens`,
`feat(connections): channel, people and log screens of the Slack bot`, and the documentation commit): the admin
screens of the agent's Slack bot read its workspace (channels with the bot's membership, people with their links),
take a release back, unlink a chat user, offer the host's rights, purposes and accounts in the forms, follow the
bot's workspace events, and the `./admin` web entry shows them in place of the connection list. No entity or schema
change.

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

## New symbols

- PHP: the routes of `AdminAgentConnectionsTrait`, `AgentConnectionSlackWorkspaceService`, the adapter reads and
  constants, `AgentConnectionMissingScopeException`, `AgentConnectionRateLimitedException`, the value objects
  `AgentConnectionSlackChannel(s)`, `AgentConnectionSlackUser(s)`, `AgentConnectionSlackChannelsRead`,
  `AgentConnectionSlackUsersRead`, `AgentConnectionSlackWorkspaceRead`, `AgentConnectionAddressChoice(s)`,
  `AgentConnectionChannelsOverview(s)`, `AgentConnectionLastActivity` / `AgentConnectionLastActivities`, the
  workspace-change members of `AgentConnectionInbound`, the last-activity reads of the threads and action targets
  services, `removeAddress()`, `unlinkAccount()` — the reference section and its table "The pieces by name".
- Web: the components, wire types, values, texts and rules of the Slack screens — `admin-views.md`, table of the
  section; request and response DTOs and `*Props` are left out by `knowledge-check.json`.

Removed symbols: none.

`ddd-knowledge-check release --since v0.31.2 --dir .`: 95 new symbols (26 members of classes the tag had), 81 named,
14 left out with a reason, 0 not named; consistency 6137 symbols and 243 links, 0 findings.

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Runs

- phpunit: 9805 tests, 59386 assertions, 364 skipped, no failure (`AdminAgentConnectionSlackTraitTest` 11 tests,
  `AgentConnectionSlackWorkspaceEventsTest` 5 tests, `SlackAgentConnectionAdapterTest` 14 tests).
- web: typecheck clean; vitest 312 files, 2761 tests; `pnpm build` with the package check; `public-api.json` adds 52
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
