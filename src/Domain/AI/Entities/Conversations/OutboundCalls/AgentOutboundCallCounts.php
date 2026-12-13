<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\OutboundCalls;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Calls of outside services by service and route, keyed by both
 *
 * @property AgentOutboundCallCount[] $elements
 * @method AgentOutboundCallCount[] getElements()
 * @method AgentOutboundCallCount|null getByUniqueKey(string $uniqueKey)
 */
class AgentOutboundCallCounts extends ObjectSet
{
    /** @var int The routes per service the event payload names, the most called first */
    public const int MAX_ROUTES_PER_SERVICE_IN_PAYLOAD = 12;

    public function findByServiceAndRoute(string $serviceName, string $routeTemplate): ?AgentOutboundCallCount
    {
        return $this->getByUniqueKey(AgentOutboundCallCount::uniqueKeyStatic($serviceName . ' ' . $routeTemplate));
    }

    /**
     * Adds the calls of a route; a route already in the set (the same service and route, e.g. two providers of one
     * service) adds its calls and memo hits to it instead of replacing it
     */
    public function addCounting(AgentOutboundCallCount $agentOutboundCallCount): void
    {
        $existingCount = $this->findByServiceAndRoute($agentOutboundCallCount->serviceName, $agentOutboundCallCount->routeTemplate);
        if ($existingCount === null) {
            $countCopy = AgentOutboundCallCount::create($agentOutboundCallCount->serviceName, $agentOutboundCallCount->routeTemplate, $agentOutboundCallCount->callCount, $agentOutboundCallCount->memoHitCount);
            $this->add($countCopy);
            return;
        }
        $existingCount->callCount += $agentOutboundCallCount->callCount;
        $existingCount->memoHitCount += $agentOutboundCallCount->memoHitCount;
    }

    /**
     * The calls made since `$earlierCounts` was read in the same process: per route this reading minus the earlier
     * one; routes without a new call or memo hit are left out
     */
    public function buildDifferenceSince(AgentOutboundCallCounts $earlierCounts): AgentOutboundCallCounts
    {
        $differenceCounts = new AgentOutboundCallCounts();
        foreach ($this->getElements() as $agentOutboundCallCount) {
            $earlierCount = $earlierCounts->findByServiceAndRoute($agentOutboundCallCount->serviceName, $agentOutboundCallCount->routeTemplate);
            $callCount = max(0, $agentOutboundCallCount->callCount - ($earlierCount?->callCount ?? 0));
            $memoHitCount = max(0, $agentOutboundCallCount->memoHitCount - ($earlierCount?->memoHitCount ?? 0));
            if ($callCount === 0 && $memoHitCount === 0) {
                continue;
            }
            $differenceCount = AgentOutboundCallCount::create($agentOutboundCallCount->serviceName, $agentOutboundCallCount->routeTemplate, $callCount, $memoHitCount);
            $differenceCounts->add($differenceCount);
        }
        return $differenceCounts;
    }

    /** The calls sent over every service and route */
    public function countCalls(): int
    {
        return array_sum(array_map(static fn(AgentOutboundCallCount $agentOutboundCallCount): int => $agentOutboundCallCount->callCount, $this->getElements()));
    }

    /**
     * The counts as the `turnEnd` event carries them: per service the calls, the memo hits and the most called routes
     * (route → calls, at most {@see MAX_ROUTES_PER_SERVICE_IN_PAYLOAD}); null when nothing was called
     *
     * @return array<string, array<string, int|array<string, int>>>|null
     */
    public function toEventPayload(): ?array
    {
        $countsByService = [];
        foreach ($this->getElements() as $agentOutboundCallCount) {
            $countsByService[$agentOutboundCallCount->serviceName][] = $agentOutboundCallCount;
        }
        if ($countsByService === []) {
            return null;
        }
        $payload = [];
        foreach ($countsByService as $serviceName => $serviceCounts) {
            usort($serviceCounts, static fn(AgentOutboundCallCount $first, AgentOutboundCallCount $second): int => [$second->callCount, $first->routeTemplate] <=> [$first->callCount, $second->routeTemplate]);
            $routeCalls = [];
            foreach (array_slice($serviceCounts, 0, static::MAX_ROUTES_PER_SERVICE_IN_PAYLOAD) as $agentOutboundCallCount) {
                $routeCalls[$agentOutboundCallCount->routeTemplate] = $agentOutboundCallCount->callCount;
            }
            $payload[(string)$serviceName] = [
                'calls' => array_sum(array_map(static fn(AgentOutboundCallCount $agentOutboundCallCount): int => $agentOutboundCallCount->callCount, $serviceCounts)),
                'memoHits' => array_sum(array_map(static fn(AgentOutboundCallCount $agentOutboundCallCount): int => $agentOutboundCallCount->memoHitCount, $serviceCounts)),
                'routes' => $routeCalls,
            ];
        }
        ksort($payload);
        return $payload;
    }

    /**
     * One line per service of a `turnEnd` event's `outboundCalls` (`clouddrive: 31 calls, 12 from memo — GET /nodes/{id} ×9, …`)
     *
     * @param mixed $outboundCallsPayload the payload value as stored (null or not an array: no line)
     * @return string[]
     */
    public static function buildLinesOfEventPayload(mixed $outboundCallsPayload): array
    {
        if (!is_array($outboundCallsPayload)) {
            return [];
        }
        $lines = [];
        foreach ($outboundCallsPayload as $serviceName => $serviceCounts) {
            if (!is_array($serviceCounts)) {
                continue;
            }
            $routeTexts = [];
            foreach ((array)($serviceCounts['routes'] ?? []) as $routeTemplate => $callCount) {
                $routeTexts[] = sprintf('%s ×%d', $routeTemplate, (int)$callCount);
            }
            $lines[] = sprintf(
                '%s: %d calls, %d from memo%s',
                $serviceName,
                (int)($serviceCounts['calls'] ?? 0),
                (int)($serviceCounts['memoHits'] ?? 0),
                $routeTexts !== [] ? ' — ' . implode(', ', $routeTexts) : ''
            );
        }
        return $lines;
    }
}
