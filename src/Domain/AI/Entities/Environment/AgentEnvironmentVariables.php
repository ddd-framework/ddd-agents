<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Environment;

/**
 * The developer switches of the agent core: per-process environment variables (`DEV_` names) a developer sets inline
 * for one process (`DEV_AI_AGENT_TRACE_ENABLED=1 bin/console …`). A server environment never sets them, and they are
 * no settings: everything else the core reads is a setting in `config/app/AI/` or a secret in the environment.
 *
 * Read raw from the process environment ({@see readRawProcessValue()}): an inline variable lands in `$_SERVER` and
 * `getenv()`, not in `$_ENV`, and an env file never carries a developer switch.
 */
class AgentEnvironmentVariables
{
    /** `litellm`: routes this process's agent model calls through the configured LiteLLM proxy endpoint (test only). */
    public const string EGRESS = 'DEV_AI_AGENT_EGRESS';

    /** `1` / `true`: writes the agent's trace lines to the log (local runs). */
    public const string TRACE = 'DEV_AI_AGENT_TRACE_ENABLED';

    /**
     * The value of a developer switch in the raw process environment (`$_SERVER`, then `getenv()`); null when it is
     * not set or empty.
     */
    public static function readRawProcessValue(string $environmentVariableName): ?string
    {
        $rawValue = $_SERVER[$environmentVariableName] ?? null;
        if ($rawValue === null) {
            $shellValue = getenv($environmentVariableName);
            $rawValue = $shellValue === false ? null : $shellValue;
        }
        return is_scalar($rawValue) && (string)$rawValue !== '' ? (string)$rawValue : null;
    }
}
