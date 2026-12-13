<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\OutboundCalls;

use DDD\Domain\AI\Entities\Conversations\OutboundCalls\AgentOutboundCallCount;
use DDD\Domain\AI\Entities\Conversations\OutboundCalls\AgentOutboundCallCounts;
use DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentOutboundCallCountsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The calls of outside services of a turn: the difference of the providers' counts between the run's start and its
 * end, by service and route, as the `turnEnd` event carries it and `app:agent:inspect --outbound-calls` prints it
 */
class AgentOutboundCallCountsServiceTest extends UnitTestCase
{
    public function testTheTurnCarriesTheCallsSinceTheRunStartedTheMostCalledRouteFirst(): void
    {
        $fixedProvider = new FixedAgentOutboundCallCountsProvider();
        $fixedProvider->callCountsByRoute = ['GET /nodes/{id}' => 10, 'POST /spaces/query' => 4];
        $agentOutboundCallCountsService = new AgentOutboundCallCountsService();
        $agentOutboundCallCountsService->setAgentOutboundCallCountsProviders([$fixedProvider]);
        $countsAtRunStart = $agentOutboundCallCountsService->findOutboundCallCountsOfProcess();

        $fixedProvider->callCountsByRoute = ['GET /nodes/{id}' => 13, 'POST /spaces/query' => 4, 'GET /spaces/{id}/resolve' => 5];
        $outboundCalls = $agentOutboundCallCountsService->buildOutboundCallsSinceForEvent($countsAtRunStart);

        self::assertSame(['clouddrive' => ['calls' => 8, 'memoHits' => 1, 'routes' => ['GET /spaces/{id}/resolve' => 5, 'GET /nodes/{id}' => 3]]], $outboundCalls);
        self::assertSame(
            ['clouddrive: 8 calls, 1 from memo — GET /spaces/{id}/resolve ×5, GET /nodes/{id} ×3'],
            AgentOutboundCallCounts::buildLinesOfEventPayload($outboundCalls)
        );
    }

    public function testNoReadingAtTheStartNoCallsOrAFailingProviderCarryNothing(): void
    {
        $fixedProvider = new FixedAgentOutboundCallCountsProvider();
        $fixedProvider->callCountsByRoute = ['GET /nodes/{id}' => 2];
        $agentOutboundCallCountsService = new AgentOutboundCallCountsService();
        $agentOutboundCallCountsService->setAgentOutboundCallCountsProviders([$fixedProvider]);
        self::assertNull($agentOutboundCallCountsService->buildOutboundCallsSinceForEvent(null));
        self::assertNull($agentOutboundCallCountsService->buildOutboundCallsSinceForEvent($agentOutboundCallCountsService->findOutboundCallCountsOfProcess()));
        $fixedProvider->fails = true;
        self::assertSame(0, $agentOutboundCallCountsService->findOutboundCallCountsOfProcess()->count());
        self::assertSame([], AgentOutboundCallCounts::buildLinesOfEventPayload(null));
    }

    public function testThePayloadNamesAtMostTheMostCalledRoutesButCountsAll(): void
    {
        $agentOutboundCallCounts = new AgentOutboundCallCounts();
        for ($routeNumber = 1; $routeNumber <= AgentOutboundCallCounts::MAX_ROUTES_PER_SERVICE_IN_PAYLOAD + 3; $routeNumber++) {
            $agentOutboundCallCount = AgentOutboundCallCount::create('clouddrive', 'GET /route' . $routeNumber, $routeNumber);
            $agentOutboundCallCounts->add($agentOutboundCallCount);
        }
        $payload = $agentOutboundCallCounts->toEventPayload();
        self::assertCount(AgentOutboundCallCounts::MAX_ROUTES_PER_SERVICE_IN_PAYLOAD, $payload['clouddrive']['routes']);
        self::assertSame($agentOutboundCallCounts->countCalls(), $payload['clouddrive']['calls']);
        self::assertSame('GET /route15', array_key_first($payload['clouddrive']['routes']));
    }

    public function testProvidersOfOneServiceAddUpPerRoute(): void
    {
        $firstProvider = new FixedAgentOutboundCallCountsProvider();
        $firstProvider->callCountsByRoute = ['GET /nodes/{id}' => 2];
        $secondProvider = new FixedAgentOutboundCallCountsProvider();
        $secondProvider->callCountsByRoute = ['GET /nodes/{id}' => 5, 'GET /spaces/{id}' => 1];
        $agentOutboundCallCountsService = new AgentOutboundCallCountsService();
        $agentOutboundCallCountsService->setAgentOutboundCallCountsProviders([$firstProvider, $secondProvider]);
        $agentOutboundCallCounts = $agentOutboundCallCountsService->findOutboundCallCountsOfProcess();
        self::assertSame(7, $agentOutboundCallCounts->findByServiceAndRoute('clouddrive', 'GET /nodes/{id}')?->callCount);
        self::assertSame(2, $agentOutboundCallCounts->findByServiceAndRoute('clouddrive', 'GET /nodes/{id}')?->memoHitCount);
        self::assertSame(8, $agentOutboundCallCounts->countCalls());
    }
}
