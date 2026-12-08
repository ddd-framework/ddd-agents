# Knowledge check 0.33.0

Version: 0.33.0
Since: v0.32.1

A minor release: the agent as a colleague in the Slack channels of its bot (behaviours per channel, the classifier
for messages without a mention, read-along messages as untrusted reads, the space of a channel, posts into the own
thread, files in and out under the flow rule, labelled links, the model switch) and the conversations screens of the
web package. Hosts with Slack connections apply the DDL before the code (CHANGELOG › Unreleased, "Action").

## Changelog entries

- **Action (hosts with Slack connections): DDL before the code** — tools skill › `slack-colleague-mode.md`, "Schema,
  transport, settings, hooks"; README › "Connections that receive events (Slack)"; the messenger template's commented
  routing line; `transports-and-workers.md`; `tables-and-persisted-names.md`; `config-map.md`.
- **Added (connections): the agent as a colleague in Slack channels** — tools skill › `slack-colleague-mode.md`
  (release fields, routing, classifier and stand-down, space guard, own thread, origin chat, files, links, model
  switch, admin endpoints, tests), task row in the tools skill; web README › "The Slack bot's conversations";
  `admin-views.md` (the release rules of the web package).
- **Security (connections)** — `slack-colleague-mode.md` › "Read-along text is untrusted", "Posts into the own
  thread", "Files in and out", "Links and text in Slack"; decisions-and-guards skill › `injection-defence.md`, "The
  write after an untrusted read".
- **Changed (connections)** — `slack-colleague-mode.md` › "The space guard", "The conversation's own chat
  connection", "Routing of a message"; `agent-connections.md` › "Posting use and behaviour are independent".
- **Fixed (connections), found in the review** — `slack-colleague-mode.md` › "Read-along text is untrusted"
  (sub-task inheritance), "Files in and out" (consent at the upload), "Routing of a message" (the
  `{preCallMessage}` token); tests `AgentConnectionSlackColleagueTest`, `AgentConnectionChatReplyTextTest`.

## New symbols

221 since v0.32.1 (`ddd-knowledge-check check`): 188 named by the knowledge, 33 left out with a reason by
the existing rules of `knowledge-check.json`, 0 not named. Removed symbols: none.

## Knowledge pass (a fresh session, not the one that built the change)

Pending. To be done by a session that did not build or ingest the change, against the net diff `v0.32.1..HEAD`:
each changelog entry against the code and the named docs, the host steps (DDL list, routing, Slack scopes and events,
settings, hooks) against the code, no host or application names in code, docs, tests or commit messages.

## Runs

Filled in at release (phpunit package suite with the sink scan; web typecheck, vitest, `pnpm build` with the package
check; `ddd-knowledge-check release`).

## Open points

- Taint is per owner turn: a message read along before the previous owner turn no longer taints (the package rule for
  tool reads too).
- Before the DDL the colleague mode is off as a whole (inbound refused, conversations screens empty); everything else
  of the connections runs on the columns of 0.32 (tested against a database without the new columns and table).
- The cost figures of the conversations screen use the package's raw SQL with backtick quoting, which Core's
  PostgreSQL dialect rewrites; kept as the package's existing cost query does.
