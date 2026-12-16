# Knowledge check 2.28.4

Version: 2.28.4
Since: v2.28.3

## Changelog entries

- **fix(connections): a system connection reads its secret through the configured variable.** A system connection's credentials row (ENVIRONMENT_REFERENCE) stores the variable name it was made with; after the env-key rename of the 1.0 line those names were stale (`AGENT_CONNECTIONS_SLACK_BOT_TOKEN` while the host configures `AI_AGENT_CONNECTIONS_SLACK_BOT_TOKEN`), every adapter call threw "The system secret of this connection (…) is not set in this stage", and the connection still showed CONNECTED and usable. Now the variable the adapter is configured with (`adapters.SLACK.botTokenEnvironmentVariable`, `AgentConnectionAdapterSettings::getSystemSecretEnvironmentVariable()`) is read first, the stored name only when that one has no value (a warning once per process and connection); with neither set the error names both variables. Such a connection is no longer usable (`AgentConnection::isUsable()`, new `isSystemSecretUnreadable()`), the gate refuses it before the provider call and the connection lists show `lastErrorKind` `SYSTEM_SECRET_MISSING` (new `AgentConnection::LAST_ERROR_KIND_SYSTEM_SECRET_MISSING`; the admin screens have no summary of their own for it yet and show the generic provider-error summary, the variable names in the detail). New installation check `connectionSystemSecrets` (`AgentConnectionSystemSecretsInstallationCheckService`). Logs, errors and findings name variables, never a value. **Hosts:** no data step needed; stale names self-heal; `app:agent:check-installation` lists them (a stale stored name as WARNING, neither variable set as BLOCKING). **CI:** a host whose suite runs `AgentInstallationCheckTestCase` against a test database holding a Slack system connection (Slack adapter enabled) with neither variable set in the test environment now gets a BLOCKING `connectionSystemSecrets` finding and a red test: set the configured variable in the test environment (any non-empty value), or return `AgentConnectionSystemSecretsInstallationCheckService::CHECK_NAME` from `getCheckNamesNotFailingTheTest()` (a suite without a database only gets the WARNING that the check could not run). — `ddd-module-agents-tools-specialist` › references/agent-connections.md › "The secret of a system connection is read through the configured variable" (order configured → stored, one warning, both names in the error, `isUsable()` / `isSystemSecretUnreadable()`, the gate, `lastErrorKind`, the public pieces; this pass: computed not stored, the admin screens show the generic summary, names never values) and › "The last error on the screens" (this pass: the new kind); `ddd-module-agents-specialist` › references/installation-check.md › table row `connectionSystemSecrets` and (this pass) "A system connection in the test database" under the `AgentInstallationCheckTestCase` section; docblocks of `AgentConnectionCredentials::$environmentVariableName`, `SlackAgentConnectionAdapter` and the `botTokenEnvironmentVariable` line of `config/app/AI/agentConnections.php` (this pass)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnection::LAST_ERROR_KIND_SYSTEM_SECRET_MISSING` | src/Domain/AI/Entities/Connections/AgentConnection.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnection::isSystemSecretUnreadable()` | src/Domain/AI/Entities/Connections/AgentConnection.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionAdapterSettings::getSystemSecretEnvironmentVariable()` | src/Domain/AI/Entities/Connections/AgentConnectionAdapterSettings.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCredentialSetsService::SYSTEM_SECRET_NOT_SET` | src/Domain/AI/Services/Connections/AgentConnectionCredentialSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCredentialSetsService::SYSTEM_SECRET_NOT_SET_UNDER_EITHER_NAME` | src/Domain/AI/Services/Connections/AgentConnectionCredentialSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCredentialSetsService::buildSystemSecretNotSetText()` | src/Domain/AI/Services/Connections/AgentConnectionCredentialSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCredentialSetsService::findConfiguredSystemSecretVariableName()` | src/Domain/AI/Services/Connections/AgentConnectionCredentialSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCredentialSetsService::findStoredSystemSecretVariableName()` | src/Domain/AI/Services/Connections/AgentConnectionCredentialSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCredentialSetsService::findSystemSecretUnreadableText()` | src/Domain/AI/Services/Connections/AgentConnectionCredentialSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCredentialSetsService::isSystemSecretReadable()` | src/Domain/AI/Services/Connections/AgentConnectionCredentialSetsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionSystemSecretsInstallationCheckService` | src/Domain/AI/Services/Connections/Installation/AgentConnectionSystemSecretsInstallationCheckService.php | .claude/skills/ddd-module-agents-specialist/references/installation-check.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a fresh session that did not build the change. `git log v2.28.3..HEAD`: one commit,
  fix(connections) (a system connection reads its secret through the configured variable). Loaded
  `ddd-composer-update-version` (Step 5a); read `## Unreleased` and the net diff `v2.28.3..HEAD` (credential sets
  service, entity, adapter settings, connects service, operations gate, overview MCP package and summary DTO, the new
  installation check, tests and test supports, two skill references).
- Verified against code: `AgentConnectionCredentialSetsService::readSecrets()` for ENVIRONMENT_REFERENCE reads
  `AgentConnectionAdapterSettings::getSystemSecretEnvironmentVariable()` first, then the stored name when it differs
  and the configured one is empty (warning once per process and connection id + name, names only), else throws
  `AgentConnectionCredentialsUnavailableException` with `buildSystemSecretNotSetText()` (both names when they differ);
  `AgentConnection::isUsable()` = CONNECTED and not `isSystemSecretUnreadable()` (agent-owned only; an unreadable row
  counts as readable so `readSecrets()` reports the real failure); the gate (`requireReadableSystemSecret()` after
  the status checks) refuses with REFUSED_BY_GUARD; `AgentConnectionsOverviewMCPPackage` overrides `lastErrorText` /
  `lastErrorKind` for a CONNECTED system connection only and leaves it out of the usable chat channels; the check
  (`AgentConnectionSystemSecretsInstallationCheckService`) walks the stage's connections of enabled adapters: BLOCKING
  when unreadable, WARNING when the stored name differs; a check that throws (no database) becomes a WARNING
  "could not run" through `AgentInstallationCheckService`. New connections store the configured name
  (`connectSlackBot()`).
- Gaps fixed (knowledge): (1) CHANGELOG said "screens of older versions show it as a provider error"; the web screens
  of this version have no `SYSTEM_SECRET_MISSING` summary either (`AGENT_CONNECTION_LAST_ERROR_SUMMARY` falls back to
  PROVIDER_ERROR) — CHANGELOG and reference now say so; (2) the CI consequence for hosts running
  `AgentInstallationCheckTestCase` with a Slack system connection in the test database and neither variable set
  (BLOCKING, red test) and the two ways out — added to the CHANGELOG and installation-check.md; (3) "names, never a
  value" stated in the CHANGELOG and the reference; (4) the new kind added to "The last error on the screens".
  Open (code, not knowledge): a translated web summary for `SYSTEM_SECRET_MISSING` would need a new web key.
- Skills new or updated, their `description` triggers: no new skill; `ddd-module-agents-tools-specialist` (reference;
  description already routes "the agent in Slack", about 1,020 of 1,024 characters) and `ddd-module-agents-specialist`
  (reference; description routes "checking an installation"). No description change.
- References and READMEs updated: agent-connections.md, installation-check.md (both in the change, extended in this
  pass); README needs nothing (it names `AgentInstallationCheckTestCase` only as a hook, no check list).
- Stale knowledge removed: searched skills, references, README, web docs, config and docblocks for
  `environmentVariableName`, `botTokenEnvironmentVariable`, "bot token", "is not set in this stage", "environment
  reference". Three places still said the stored name is what is read: `AgentConnectionCredentials::$environmentVariableName`
  ("the variable that holds the host secret"), the `SlackAgentConnectionAdapter` class docblock ("an environment
  variable named by the connection's credentials") and the config line — all three now say the configured variable
  wins and the stored name is the fallback. No renamed or removed symbol (additions only; the old inline text moved
  into `AgentConnectionCredentialSetsService::SYSTEM_SECRET_NOT_SET`).
- Standards (`ddd-standards`): the secret comes from the environment (`AgentConnectionsConfiguration::readEnvironmentValue()`),
  the variable's NAME is a config setting (`adapters.SLACK.botTokenEnvironmentVariable`, `config/app/AI/agentConnections.php`),
  no new env variable, no setting read from env; the warning log, the exception texts, the summary and the findings
  carry variable names, the connection id and the provider only, never a value. No token or HMAC format.
- Server messages: two new exception texts (`SYSTEM_SECRET_NOT_SET`, `SYSTEM_SECRET_NOT_SET_UNDER_EITHER_NAME`); see
  Gate.

## Trigger questions

A session given only the skill descriptions; the skill it picked:

| Question | Picked | Expected |
|---|---|---|
| Our Slack bot connection shows CONNECTED but every call fails with "The system secret of this connection (AGENT_CONNECTIONS_SLACK_BOT_TOKEN) is not set in this stage"; do we have to migrate the stored name? | ddd-module-agents-tools-specialist | ddd-module-agents-tools-specialist |
| After the update our CI test of the installation check fails with a BLOCKING `connectionSystemSecrets` finding; how do we fix the suite? | ddd-module-agents-specialist | ddd-module-agents-specialist |

## Gate

Run with `composer.json` and `web/package.json` temporarily at 2.28.4 (reverted; the release commit bumps them):

- `vendor/bin/ddd-knowledge-check release`: coverage since v2.28.3: 11 new symbols (10 members of classes the tag
  had), 11 named by the knowledge, 0 left out, 0 not named; consistency: 9287 symbols and 267 links checked, 0
  findings; OK.
- `vendor/bin/ddd-server-messages build --check`: 44 server messages, 0 problems (the two new texts are built through
  `sprintf()` of constants and are not literal messages of the manifest).
- `vendor/bin/phpunit`: 11214 tests, 65262 assertions, 478 skipped, no failures.
- `web`: unchanged since v2.28.3 (no typecheck or test run needed).
