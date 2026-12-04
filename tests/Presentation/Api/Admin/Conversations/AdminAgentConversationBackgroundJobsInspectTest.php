<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectScope;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Admin\Conversations\AdminAgentConversationsInspectTrait;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationsGetRequestDto;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * The inspection's background jobs of one conversation (`GET /{aiConversationId}/backgroundJobs`): refused until the
 * application allows the inspection, 404 for a conversation outside the inspector's scope, the jobs of the inspect
 * service read with the rights lifted, none for an inspector of the answers only.
 */
class AdminAgentConversationBackgroundJobsInspectTest extends UnitTestCase
{
    public function testTheRouteServesTheBackgroundJobsOfOneConversation(): void
    {
        $route = (new ReflectionMethod(AdminAgentConversationsInspectTrait::class, 'getInspectedAgentConversationBackgroundJobs'))->getAttributes(Get::class)[0]->newInstance();
        self::assertSame('/{aiConversationId}/backgroundJobs', $route->path);
        self::assertSame('\d+', $route->requirements['aiConversationId'] ?? null);
    }

    public function testTheRouteRefusesUntilTheApplicationAllowsTheInspection(): void
    {
        $inspectService = $this->buildInspectService();
        $controller = new class {
            use AdminAgentConversationsInspectTrait;
        };

        $this->expectException(ForbiddenException::class);
        try {
            $controller->getInspectedAgentConversationBackgroundJobs($this->buildRequest(7), $inspectService);
        } finally {
            self::assertSame([], $inspectService->backgroundJobsCalls, 'nothing is read before the gate');
        }
    }

    public function testAnInspectorReadsEveryJobWithTheRightsLifted(): void
    {
        $inspectService = $this->buildInspectService();
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->id = 12;
        $agentBackgroundJob->reference = 'sandbox-7:exec-3';
        $inspectService->backgroundJobs->add($agentBackgroundJob);

        $responseDto = $this->buildAllowingController(AgentTraceOptions::DETAIL_LEVEL_STEPS)->getInspectedAgentConversationBackgroundJobs($this->buildRequest(7), $inspectService);

        self::assertCount(1, $responseDto->elements);
        self::assertSame('sandbox-7:exec-3', $responseDto->elements->first()?->reference, 'the inspection shows every field');
        self::assertSame([[7, true]], $inspectService->backgroundJobsCalls);
    }

    public function testAnInspectorOfTheAnswersOnlyGetsNoJob(): void
    {
        $inspectService = $this->buildInspectService();
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $inspectService->backgroundJobs->add($agentBackgroundJob);

        $responseDto = $this->buildAllowingController(AgentTraceOptions::DETAIL_LEVEL_RESULT)->getInspectedAgentConversationBackgroundJobs($this->buildRequest(7), $inspectService);

        self::assertCount(0, $responseDto->elements);
        self::assertSame([], $inspectService->backgroundJobsCalls);
    }

    public function testAConversationOutsideTheScopeAnswersNotFound(): void
    {
        $inspectService = $this->buildInspectService();
        $inspectService->conversation->accountId = 99;

        $this->expectException(NotFoundException::class);
        $this->buildAllowingController(AgentTraceOptions::DETAIL_LEVEL_DEBUG)->getInspectedAgentConversationBackgroundJobs($this->buildRequest(7), $inspectService);
    }

    protected function buildRequest(int $aiConversationId): AdminAgentConversationGetRequestDto
    {
        $requestDto = new AdminAgentConversationGetRequestDto();
        $requestDto->aiConversationId = $aiConversationId;
        return $requestDto;
    }

    protected function buildInspectService(): BackgroundJobsInspectServiceDouble
    {
        $inspectService = new BackgroundJobsInspectServiceDouble();
        $inspectService->conversation = AIConversation::newInstance();
        $inspectService->conversation->id = 7;
        $inspectService->conversation->accountId = 5;
        return $inspectService;
    }

    protected function buildAllowingController(string $detailLevel): object
    {
        return new class ($detailLevel) {
            use AdminAgentConversationsInspectTrait;

            public function __construct(protected string $detailLevel)
            {
            }

            protected function throwForbiddenUnlessAgentInspectAllowed(): void
            {
            }

            protected function findInspectScope(?AdminAgentConversationsGetRequestDto $requestDto): AgentInspectScope
            {
                $agentInspectScope = new AgentInspectScope();
                $agentInspectScope->accountIds = [5];
                return $agentInspectScope;
            }

            protected function buildInspectTraceOptions(?AIConversation $conversation = null): AgentTraceOptions
            {
                return AgentTraceOptions::of($this->detailLevel);
            }
        };
    }
}
