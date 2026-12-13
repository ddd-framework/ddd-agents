<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\OutboundCalls;

use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

/**
 * Tells every {@see AgentProcessReadCachesInvalidator} that the outside services may have changed outside this
 * process: at the start of each step of a turn and after the forked tool calls of a step joined. A failing invalidator
 * is logged and the others still run; the turn never fails on it.
 */
class AgentProcessReadCachesService extends Service
{
    /** @var string A step of a turn starts (sub-agents, background jobs, tool runs in other workers may have written) */
    public const string REASON_STEP_START = 'stepStart';

    /** @var string The parallel tool calls of a step ran in child processes and joined */
    public const string REASON_FORKED_TOOL_CALLS_JOINED = 'forkedToolCallsJoined';

    /** @var iterable<AgentProcessReadCachesInvalidator> */
    protected iterable $agentProcessReadCachesInvalidators = [];

    /** @param iterable<AgentProcessReadCachesInvalidator> $agentProcessReadCachesInvalidators */
    #[Required]
    public function setAgentProcessReadCachesInvalidators(
        #[AutowireIterator(AgentProcessReadCachesInvalidator::TAG)]
        iterable $agentProcessReadCachesInvalidators
    ): void {
        $this->agentProcessReadCachesInvalidators = $agentProcessReadCachesInvalidators;
    }

    /** Every invalidator forgets its caches; a failure is logged, never thrown */
    public function forgetProcessReadCaches(string $reason): void
    {
        foreach ($this->agentProcessReadCachesInvalidators as $agentProcessReadCachesInvalidator) {
            try {
                $agentProcessReadCachesInvalidator->forgetProcessReadCaches($reason);
            } catch (Throwable $throwable) {
                DDDService::instance()->getLogger()->warning('[AgentProcessReadCaches] an invalidator failed', ['invalidator' => $agentProcessReadCachesInvalidator::class, 'reason' => $reason, 'error' => $throwable->getMessage()]);
            }
        }
    }

    /** {@see forgetProcessReadCaches()} through the container; nothing when the service cannot be built */
    public static function forgetProcessReadCachesWithoutThrowing(string $reason): void
    {
        try {
            /** @var AgentProcessReadCachesService $agentProcessReadCachesService */
            $agentProcessReadCachesService = DDDService::instance()->getService(self::class);
            $agentProcessReadCachesService->forgetProcessReadCaches($reason);
        } catch (Throwable) {
        }
    }
}
