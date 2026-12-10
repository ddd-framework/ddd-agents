# Knowledge check 1.0.0

Version: 1.0.0
Since: v0.49.0

## Changelog entries

- **Renamed env variables** (`AI_AGENT_CONNECTIONS_*`, `AI_OPENAI_API_KEY`, `DEV_AI_AGENT_TRACE_ENABLED`,
  `DEV_AI_AGENT_EGRESS`, `APP_PUBLIC_URL`; `renames.json` kind `envVar`, `vendor/bin/ddd-renames`). —
  `ddd-module-agents-specialist` › references/installation.md (env table, host steps) and references/config-map.md
  ("Environment variables"); `ddd-module-agents-tools-specialist` › references/agent-connections.md ("Committed values
  instead of env": every secret by its new name, the carried-over encryption key); README.md; CHANGELOG host steps.
  `PUBLIC_URL` → `APP_PUBLIC_URL` is Core's rename (Core's `renames.json`), not repeated here.
- **OpenAI: one key name** (`ArgusAIAgentConversation::OPENAI_DIRECT_API_KEY_ENV_NAME`,
  `OpenAILiveVoiceProviderAdapter::DEFAULT_API_KEY_ENVIRONMENT_VARIABLE`, the voice env name stays a setting). —
  `ddd-module-agents-voice-specialist` › references/adopting-voice.md (step 1 and the key table row
  `provider.openAiLive.apiKeyEnvironmentVariable`); `ddd-module-agents-context-specialist` ›
  references/prompt-cache-and-stable-prefix.md (the server-state test arm calls OpenAI directly with `AI_OPENAI_API_KEY`);
  installation.md (provider key row).
- **Developer switches** (`DEV_AI_AGENT_TRACE_ENABLED`, `DEV_AI_AGENT_EGRESS`, `AgentEnvironmentVariables`, read raw from
  the process). — config-map.md "Environment variables" and `agentEgress.php` (`liteLlmEndpoint`);
  `ddd-module-agents-observability-specialist` › SKILL.md, references/debugging-a-turn.md,
  references/trace-and-turn-events.md.
- **Settings only, env overrides gone** (`AI.contextRetention.unloadGranularity`, `AI.agentSkills.subSkillToolDiscovery`,
  `SubSkillToolDiscovery::SETTING`, eval arms `--unload-granularity` / `--sub-skill-tool-discovery`,
  `SubSkillToolDiscovery::setModeOfThisProcess()`, `AgentEvalArmOptionsTrait::applyProcessWideEvalArms()`). —
  config-map.md (`agentSkills.php` row, "Environment variables" last paragraph); `ddd-module-agents-skills-and-purposes-specialist`
  › references/hierarchy-and-loading.md "The discovery modes"; `ddd-module-agents-context-specialist` › SKILL.md and
  references/skill-and-tool-eviction.md (`unloadGranularity` row); observability › references/console-commands.md (the
  shared eval arms: both arm constants, `AgentEvalArms::$unloadGranularity`).
- **Removed: the per-application env names** (`furtherEnvironmentVariableNames`, `getFurtherEnvironmentVariableName()`,
  `getNamesInReadOrder()`, the env constants). — no doc names them any more (checked over `.claude/`, README.md,
  AGENTS.md, src/, config/, web/, examples/, tests/); config-map.md says every other value is a setting.
- **AgentConnections settings that lived in the env** (`adapters.GOOGLE.clientId`, `nonProductionAllowedRecipients`,
  `AgentConnectionsConfiguration::DEFAULT_CREDENTIALS_KEY_ENVIRONMENT_VARIABLE` /
  `DEFAULT_PUBLIC_BASE_URL_ENVIRONMENT_VARIABLE`). — agent-connections.md "Committed values instead of env"; the shipped
  `config/app/AI/agentConnections.php` comments.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionsConfiguration::DEFAULT_CREDENTIALS_KEY_ENVIRONMENT_VARIABLE` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsConfiguration::DEFAULT_PUBLIC_BASE_URL_ENVIRONMENT_VARIABLE` | src/Domain/AI/Entities/Connections/AgentConnectionsConfiguration.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentEvalArmOptionsTrait::ARM_SUB_SKILL_TOOL_DISCOVERY` | src/Symfony/Commands/Agents/AgentEvalArmOptionsTrait.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `AgentEvalArmOptionsTrait::ARM_UNLOAD_GRANULARITY` | src/Symfony/Commands/Agents/AgentEvalArmOptionsTrait.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `AgentEvalArms::$unloadGranularity` | src/Domain/AI/Entities/Evals/AgentEvalArms.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `ArgusAIAgentConversation::OPENAI_DIRECT_API_KEY_ENV_NAME` | src/Domain/AI/Repo/Argus/Conversations/ArgusAIAgentConversation.php | .claude/skills/ddd-module-agents-context-specialist/references/prompt-cache-and-stable-prefix.md |
| `SubSkillToolDiscovery::MODES` | src/Domain/AI/Entities/Conversations/Agent/SubSkillToolDiscovery.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `SubSkillToolDiscovery::SETTING` | src/Domain/AI/Entities/Conversations/Agent/SubSkillToolDiscovery.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/hierarchy-and-loading.md |
| `SubSkillToolDiscovery::canonicalMode()` | src/Domain/AI/Entities/Conversations/Agent/SubSkillToolDiscovery.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/hierarchy-and-loading.md |
| `SubSkillToolDiscovery::setModeOfThisProcess()` | src/Domain/AI/Entities/Conversations/Agent/SubSkillToolDiscovery.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/hierarchy-and-loading.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill and no description change. The env and settings
  questions route through `ddd-module-agents-specialist` ("config files", "checking an installation"), voice keys through
  `ddd-module-agents-voice-specialist` ("adopting voice"), eval arms through `ddd-module-agents-observability-specialist`
  ("a command is looked up, an eval case is written or run"). All ten descriptions parse as YAML, are quoted, hold no
  '#' and stay at or below 1,024 characters (1,015–1,024).
- References and READMEs updated in this pass: console-commands.md names `AgentEvalArmOptionsTrait::ARM_UNLOAD_GRANULARITY`,
  `AgentEvalArmOptionsTrait::ARM_SUB_SKILL_TOOL_DISCOVERY`, `AgentEvalArms::$unloadGranularity` and the default setting of
  the unloading arm; hierarchy-and-loading.md names `SubSkillToolDiscovery::canonicalMode()` (any case, blanks trimmed);
  agent-connections.md names both `DEFAULT_*_ENVIRONMENT_VARIABLE` constants and that the encryption key value is
  carried over unchanged; prompt-cache-and-stable-prefix.md names `ArgusAIAgentConversation::OPENAI_DIRECT_API_KEY_ENV_NAME`
  (the direct OpenAI call of the server-state test arm).
- Stale knowledge removed: none left. No doc, config, test kernel, reference kernel (`examples/reference-kernel/.env.dist`),
  CI workflow or web source reads or names an old env name (`AGENT_CONNECTIONS_*` secrets, `API_OPENAI_KEY`,
  `API_OPENAI_REALTIME_API_KEY`, `AGENT_TRACE`, `AGENT_EGRESS`, `AGENT_UNLOAD_GRANULARITY`,
  `AGENT_SUB_SKILL_TOOL_DISCOVERY`, `PUBLIC_URL`) outside CHANGELOG.md and renames.json; no reader chains two env names
  (`AgentConnectionsConfiguration::readEnvironmentValue()` reads one name from the process, then the env files;
  `AgentEnvironmentVariables::readRawProcessValue()` one name from `$_SERVER`, then `getenv()`). The removed symbols
  are named nowhere.
- renames.json: `ddd-renames validate` 88 renames, 0 problems (the version warnings vanish with the bump); every renamed
  env variable of the table is there; the dropped env names that became settings have no rename (no new name), the
  CHANGELOG host steps move them into config.
- `ddd-standards`: settings vs secrets now holds (client id and the allow-list are settings, only secrets stay env); no
  own token or HMAC format.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "We upgrade to ddd-agents 1.0; what is `AGENT_CONNECTIONS_CREDENTIALS_KEY` called now and what happens with the stored
    credentials?" → `ddd-module-agents-specialist` (installation.md) → agent-connections.md: `AI_AGENT_CONNECTIONS_ENCRYPTION_KEY`,
    carry the value over.
  - "Voice uses a different OpenAI project than the egress; which env name?" → `ddd-module-agents-voice-specialist`
    (adopting-voice.md: name it in `provider.openAiLive.apiKeyEnvironmentVariable`).
  - "How do I get the agent's trace lines locally?" → `ddd-module-agents-observability-specialist`
    (`DEV_AI_AGENT_TRACE_ENABLED=1` inline).
  - "How do I compare tool vs skill unloading in an eval now that `AGENT_UNLOAD_GRANULARITY` is gone?" →
    `ddd-module-agents-observability-specialist` (console-commands.md `--unload-granularity`).

## Merge of main

`main`'s releases up to v0.50.2 (v0.50.0, v0.50.1, v0.50.2) were merged into this branch; their knowledge passes are in their own release commits. The merged code was checked for the env names this release renames or removes.

## Merged from main

The 1.0.0 line contains the releases of main up to v0.50.3 (merged into env-cut; their own knowledge passes are in their release commits).
