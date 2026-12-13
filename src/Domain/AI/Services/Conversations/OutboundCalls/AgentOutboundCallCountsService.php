<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\OutboundCalls;

use DDD\Domain\AI\Entities\Conversations\OutboundCalls\AgentOutboundCallCounts;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

/**
 * The calls of outside services a turn made, by service and route: every {@see AgentOutboundCallCountsProvider} is
 * read at the start of a run ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentRun}) and at its `turnEnd` event,
 * which carries the difference as `outboundCalls` (`app:agent:inspect <id> --outbound-calls` prints it per turn).
 * Telemetry only: a provider that fails is left out (and logged), nothing here decides.
 */
class AgentOutboundCallCountsService extends Service
{
    /** @var iterable<AgentOutboundCallCountsProvider> */
    protected iterable $agentOutboundCallCountsProviders = [];

    /** @param iterable<AgentOutboundCallCountsProvider> $agentOutboundCallCountsProviders */
    #[Required]
    public function setAgentOutboundCallCountsProviders(
        #[AutowireIterator(AgentOutboundCallCountsProvider::TAG)]
        iterable $agentOutboundCallCountsProviders
    ): void {
        $this->agentOutboundCallCountsProviders = $agentOutboundCallCountsProviders;
    }

    /** The calls of this process since it started, of every provider (providers of one service name add up per route) */
    public function findOutboundCallCountsOfProcess(): AgentOutboundCallCounts
    {
        $agentOutboundCallCounts = new AgentOutboundCallCounts();
        foreach ($this->agentOutboundCallCountsProviders as $agentOutboundCallCountsProvider) {
            try {
                foreach ($agentOutboundCallCountsProvider->findOutboundCallCountsOfProcess()->getElements() as $agentOutboundCallCount) {
                    $agentOutboundCallCounts->addCounting($agentOutboundCallCount);
                }
            } catch (Throwable $throwable) {
                DDDService::instance()->getLogger()->warning('[AgentOutboundCalls] counts of a provider failed', ['provider' => $agentOutboundCallCountsProvider::class, 'reason' => $throwable->getMessage()]);
            }
        }
        return $agentOutboundCallCounts;
    }

    /**
     * The calls since `$countsAtRunStart` as the `turnEnd` event carries them ({@see AgentOutboundCallCounts::toEventPayload()});
     * null without a reading at the run's start or when nothing was called
     *
     * @return array<string, array<string, int|array<string, int>>>|null
     */
    public function buildOutboundCallsSinceForEvent(?AgentOutboundCallCounts $countsAtRunStart): ?array
    {
        if ($countsAtRunStart === null) {
            return null;
        }
        return $this->findOutboundCallCountsOfProcess()->buildDifferenceSince($countsAtRunStart)->toEventPayload();
    }

    /** The reading at the start of a run; null when it fails (the turn then carries no counts) */
    public static function readCountsAtRunStart(): ?AgentOutboundCallCounts
    {
        try {
            /** @var AgentOutboundCallCountsService $agentOutboundCallCountsService */
            $agentOutboundCallCountsService = DDDService::instance()->getService(self::class);
            return $agentOutboundCallCountsService->findOutboundCallCountsOfProcess();
        } catch (Throwable) {
            return null;
        }
    }
}
