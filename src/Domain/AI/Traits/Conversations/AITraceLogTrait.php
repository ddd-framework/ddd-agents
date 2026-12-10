<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Traits\Conversations;

use DDD\Domain\AI\Entities\Environment\AgentApplicationNames;
use DDD\Domain\AI\Entities\Environment\AgentEnvironmentVariables;
use DDD\Infrastructure\Services\DDDService;

/**
 * Universal async-trace logging for the agent's AI services + message handlers. Emits ONE greppable trace line
 * ({@see AgentApplicationNames::getTraceLinePrefix()}) per call — but ONLY when the developer switch
 * `DEV_AI_AGENT_TRACE_ENABLED` ({@see AgentEnvironmentVariables::TRACE}) is on.
 *
 * WHY THE SWITCH (different logging local vs dev/prod + the no-spam guarantee): the switch is passed ONLY for a local
 * run — inline on the command (`DEV_AI_AGENT_TRACE_ENABLED=1 php bin/console …`), so it is absent on the servers (a
 * server environment never carries a `DEV_` key). There, every `aiTrace()` call is a cheap early-return → zero output,
 * zero cost. Defense-in-depth: even if it leaked, this logs at INFO while a production monolog handler at
 * `level: error` drops it. LOCALLY each async boundary emits a structured `<prefix> <event> {context}` line — surface it
 * by running a worker in the foreground (`messenger:consume <transport> -vv`) and grepping the prefix.
 *
 * READING THE SWITCH: with PHP's `variables_order=GPCS` an inline var lands in `$_SERVER` and `getenv()` but NOT in
 * `$_ENV`, so the raw process env is read ({@see AgentEnvironmentVariables::readRawProcessValue()}); an env file is
 * never read for it. Truthy = `1` / `true`.
 *
 * USE at every async boundary — dispatch, handler entry, the decision points, persist, defer, error — so the entire
 * async path is debuggable end-to-end locally. Keep $event a short stable dotted token (`curate.received`,
 * `turn.settled`, `embedding.persisted`) and put the variable detail in $context (greppable + structured).
 */
trait AITraceLogTrait
{
    /**
     * @param array<string, mixed> $context
     */
    protected function aiTrace(string $event, array $context = []): void
    {
        if (!self::isAgentTraceEnabled()) {
            return; // local-only: the switch is passed inline for a local run — absent on dev/prod → no-op there
        }
        $suffix = $context !== []
            ? ' ' . (string)json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : '';
        DDDService::instance()->getLogger()->info(AgentApplicationNames::getTraceLinePrefix() . ' ' . $event . $suffix);
    }

    /** True when the developer switch `DEV_AI_AGENT_TRACE_ENABLED` is `1` or `true` in the raw process environment. */
    protected static function isAgentTraceEnabled(): bool
    {
        $rawValue = AgentEnvironmentVariables::readRawProcessValue(AgentEnvironmentVariables::TRACE);
        if ($rawValue === null) {
            return false;
        }
        $normalizedValue = strtolower($rawValue);
        return $normalizedValue === '1' || $normalizedValue === 'true';
    }
}
