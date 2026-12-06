# Knowledge check 0.21.1

Version: 0.21.1
Since: v0.21.0

## Changelog entries

- **Added: values that are no secret can be committed.** `AI.agentConnections` `publicBaseUrl` and
  `adapters.GOOGLE.clientId` before their environment variables, `oAuthCallbackPath`
  (`AgentConnectionsConfiguration::getOAuthCallbackPath()`, `%s` exactly once, else `CALLBACK_PATH`), the seam
  `AdminAgentConnectionsTrait::buildOAuthCallbackReturnUrl()`. — `ddd-module-agents-tools-specialist`
  references/agent-connections.md (section "Committed values instead of env", Host hooks, Firewall: a moved callback
  is public at its own path, Tests), SKILL.md (task row of the connections reference); `ddd-module-agents-specialist`
  references/config-map.md (`agentConnections.php` row); the comments of `config/app/AI/agentConnections.php`
- **Added: the files per `AttachedFiles` block are limited.** `AI.fileSources` `attachedFiles.maxFiles` (default 12,
  `AgentFileSourceSettings::MAX_ATTACHED_FILES_CEILING` = 50), `AttachedFilesConversationWidget::getMaxFiles()` /
  `requireAttachedFilesWithinLimit()` (400 on the start and message routes), web `attachedFilesMax` / `getAttachedFilesMax()`
  (`@mgamadeus/ddd-agents/widgets`). — references/agent-files-and-connected-drives.md (after the `Agent.Files`
  preload), `ddd-module-agents-specialist` references/config-map.md (`fileSources.php` row),
  `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md (`AttachedFiles` row); the
  comments of `config/app/AI/fileSources.php`, the docblock of `AgentsEnvironment.attachedFilesMax`
- **Fixed: a signal source of a module or the application that owes no work kept the agent shown as working.**
  `furtherSignalSourcesThatOweNoWork` / `getFurtherSignalSourcesThatOweNoWork()`, `registerSignalSourcesThatOweNoWork()`,
  `isSignalSourceThatOwesNoWork()` (`@mgamadeus/ddd-agents/chat`). — `ddd-module-agents-widgets-specialist`
  references/signal-sources.md (section "The web side: sources that owe no work"), SKILL.md (task row of the signal
  sources reference)
- **Added: `@mgamadeus/ddd-agents/admin/connections-api`.** The api, wire types, values (`agent-connection-values.ts`,
  re-exported by `agent-connection-format.ts`) and OAuth helpers without screens; loads only
  `@mgamadeus/ddd-admin-ui/logic/pure`, server-loadable. — `ddd-module-agents-specialist` references/admin-views.md
  (paragraph on the subpath), references/admin-exports.md (Connections: the names are also on the new subpath);
  web/README.md (entries list, optional peers); `web/boundary.json`, `web/public-api.json`
- **Not yet: pictures in an owner message reach the model only through a tool result.** — no knowledge change (a
  statement of what is not built; the current behaviour is in agent-files-and-connected-drives.md: attached
  references go to `viewImages`).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `./admin/connections-api` | web/package.json | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `getAttachedFilesMax` | web/public-api.json | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `isSignalSourceThatOwesNoWork` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/signal-sources.md |
| `registerSignalSourcesThatOweNoWork` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/signal-sources.md |

The names exported by `./admin/connections-api` are not new (`./admin` exported them before). The new PHP members
(`getOAuthCallbackPath()`, `getMaxFiles()`, `requireAttachedFilesWithinLimit()`, `MAX_ATTACHED_FILES_CEILING`,
`AgentConnectionAdapterSettings::$clientId`, the protected seam `buildOAuthCallbackReturnUrl()`) are named in
agent-connections.md and agent-files-and-connected-drives.md.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description change — the tools-specialist description
  already routes connections and attached files, the widgets-specialist description routes signal sources. Task rows
  extended: tools-specialist SKILL.md (committed `publicBaseUrl` / `clientId`, `oAuthCallbackPath`,
  `buildOAuthCallbackReturnUrl()`), widgets-specialist SKILL.md (the chat shows the agent working after a source that
  owes no work).
- References and READMEs updated in this pass: agent-connections.md (Firewall: a callback moved by
  `oAuthCallbackPath` is public at its own path; Tests: `AgentConnectionsCommittedValuesTest`),
  agent-files-and-connected-drives.md (`getAttachedFilesMax()` named with its subpath `./widgets`),
  widget-classes-and-wire-names.md (`AttachedFiles` row: the limit and the refusal). README.md and AGENTS.md need no
  change (they do not describe connections config, attached files or signal sources on the web side); web/README.md
  already names the new subpath.
- Stale knowledge removed: none found — no reference stated a fixed limit of 12 attached files or that only the
  package's own signal sources owe no work.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Our Google client id and public URL are no secrets — can I commit them instead of setting env variables?" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md ("Committed values instead of env").
  - "We mount the connection routes under /api/client/connections — the OAuth redirect URI is wrong" ->
    ddd-module-agents-tools-specialist -> references/agent-connections.md (`oAuthCallbackPath`, Firewall).
  - "After the Google consent the browser must land on a page per audience, not the settings page" ->
    references/agent-connections.md (Host hooks: `buildOAuthCallbackReturnUrl()`).
  - "Users may attach 30 files to a message — where do I raise the limit, and why does the server answer 400?" ->
    ddd-module-agents-tools-specialist -> references/agent-files-and-connected-drives.md (`attachedFiles.maxFiles`,
    `attachedFilesMax`), ddd-module-agents-specialist references/config-map.md.
  - "After our drive module's DRIVE_FILE_CHANGED_BY_PERSON row the chat shows the agent as working forever" ->
    ddd-module-agents-widgets-specialist -> references/signal-sources.md (`registerSignalSourcesThatOweNoWork()`,
    `furtherSignalSourcesThatOweNoWork`).
  - "I build my own connections screen / a Node worker and need the connections api without React" ->
    ddd-module-agents-specialist -> references/admin-views.md (`@mgamadeus/ddd-agents/admin/connections-api`).
- Findings and fixes: the Firewall section did not say that a moved callback must be public at its new path (added);
  the Tests list missed the new test (added); `getAttachedFilesMax()` was named without its subpath (added); the
  `AttachedFiles` row of the widget table did not name the limit (added); the SKILL.md task rows did not surface the
  committed values, the callback path or the web-side signal sources (added).

## Open points

Not doc fixes, for the maintainer:
- Fixed before the tag: the start route (`AgentConversationStartTrait::buildConversationStartedResponse()`) now
  checks `requireAttachedFilesWithinLimit()` like the message route.
- The server's `attachedFiles.maxFiles` and the web's `attachedFilesMax` are two settings the host keeps equal; the
  value is not carried to the client by the backend.
