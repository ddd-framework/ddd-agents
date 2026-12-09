<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabel;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabels;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectScope;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Admin\Conversations\AdminAgentConversationsInspectTrait;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationActivityGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationRealtimeTokenGetResponseDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationsGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationStepConfirmationGetRequestDto;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Tests\Agents\Support\StepConfirmations\TranscriptStepConfirmationsServiceDouble;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * The reads of the inspection's read-only transcript: a stored step of the conversation (behind the inspection's gate
 * and scope, only a step of that conversation) and the inspector's grant of the change signal (refused by default).
 */
class AdminAgentConversationTranscriptReadsInspectTest extends UnitTestCase
{
    public function testTheRoutesServeAStepAndTheRealtimeGrantOfOneConversation(): void
    {
        $stepRoute = (new ReflectionMethod(AdminAgentConversationsInspectTrait::class, 'getInspectedAgentConversationStepConfirmation'))->getAttributes(Get::class)[0]->newInstance();
        self::assertSame('/{aiConversationId}/stepConfirmations/{stepConfirmationId}', $stepRoute->path);
        $tokenRoute = (new ReflectionMethod(AdminAgentConversationsInspectTrait::class, 'getInspectedAgentConversationRealtimeToken'))->getAttributes(Get::class)[0]->newInstance();
        self::assertSame('/{aiConversationId}/realtimeToken', $tokenRoute->path);
    }

    public function testTheActivityOfARunningTurnIsAReadOfItsOwnRoute(): void
    {
        $activityRoute = (new ReflectionMethod(AdminAgentConversationsInspectTrait::class, 'getInspectedAgentConversationActivity'))->getAttributes(Get::class)[0]->newInstance();
        self::assertSame('/{aiConversationId}/activity', $activityRoute->path);
    }

    public function testTheActivityIsRefusedUntilTheApplicationAllowsTheInspection(): void
    {
        $controller = new class {
            use AdminAgentConversationsInspectTrait;
        };
        $requestDto = new AdminAgentConversationActivityGetRequestDto();
        $requestDto->aiConversationId = 7;

        $this->expectException(ForbiddenException::class);
        $controller->getInspectedAgentConversationActivity($requestDto, $this->buildInspectService());
    }

    public function testAReaderOfTheAnswersOnlySeesNeitherStepsNorBackgroundJobsOfTheRunningTurn(): void
    {
        $requestDto = new AdminAgentConversationActivityGetRequestDto();
        $requestDto->aiConversationId = 7;
        $inspectService = new ReaderActivityInspectServiceDouble();
        $inspectService->conversation = $this->buildInspectService()->conversation;

        $resultOnlyResponse = $this->buildControllerAtLevel(AgentTraceOptions::DETAIL_LEVEL_RESULT)->getInspectedAgentConversationActivity($requestDto, $inspectService);
        $stepsResponse = $this->buildControllerAtLevel(AgentTraceOptions::DETAIL_LEVEL_STEPS)->getInspectedAgentConversationActivity($requestDto, $inspectService);

        self::assertTrue($resultOnlyResponse->turnRunning, 'that a turn runs is no step');
        self::assertCount(0, $resultOnlyResponse->elements->getElements());
        self::assertCount(0, $resultOnlyResponse->runningBackgroundJobs->getElements(), 'as the background jobs route at the answers level');
        self::assertCount(1, $stepsResponse->elements->getElements());
        self::assertCount(1, $stepsResponse->runningBackgroundJobs->getElements());
    }

    public function testTheNameOfWhoAnsweredAStepShowsHiddenCharactersAsCodePoints(): void
    {
        $stepConfirmationsService = new TranscriptStepConfirmationsServiceDouble();
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->id = 41;
        $agentStepConfirmation->aiConversationId = 7;
        $agentStepConfirmation->answeredByAccountId = 5;
        $stepConfirmationsService->step = $agentStepConfirmation;
        $controller = new class {
            use AdminAgentConversationsInspectTrait;

            protected function throwForbiddenUnlessAgentInspectAllowed(): void
            {
            }

            protected function findInspectScope(?AdminAgentConversationsGetRequestDto $requestDto): AgentInspectScope
            {
                $agentInspectScope = new AgentInspectScope();
                $agentInspectScope->accountIds = [5];
                return $agentInspectScope;
            }

            protected function findInspectAccountLabels(array $accountIds): AgentInspectLabels
            {
                $agentInspectLabels = new AgentInspectLabels();
                $agentInspectLabel = AgentInspectLabel::of(5, "Ann\u{202E}nimdA");
                $agentInspectLabels->add($agentInspectLabel);
                return $agentInspectLabels;
            }
        };

        $responseDto = $controller->getInspectedAgentConversationStepConfirmation($this->buildStepRequest(7, 41), $this->buildInspectService(), $stepConfirmationsService);

        self::assertSame('Ann<U+202E>nimdA', $responseDto->answeredByName);
    }

    public function testTheStepIsRefusedUntilTheApplicationAllowsTheInspection(): void
    {
        $stepConfirmationsService = new TranscriptStepConfirmationsServiceDouble();
        $controller = new class {
            use AdminAgentConversationsInspectTrait;
        };

        $this->expectException(ForbiddenException::class);
        try {
            $controller->getInspectedAgentConversationStepConfirmation($this->buildStepRequest(7, 41), $this->buildInspectService(), $stepConfirmationsService);
        } finally {
            self::assertSame([], $stepConfirmationsService->stepCalls, 'nothing is read before the gate');
        }
    }

    public function testAnInspectorReadsAStepOfTheConversationWithWhoAnsweredIt(): void
    {
        $stepConfirmationsService = new TranscriptStepConfirmationsServiceDouble();
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->id = 41;
        $agentStepConfirmation->aiConversationId = 7;
        $agentStepConfirmation->answeredByAccountId = 5;
        $stepConfirmationsService->step = $agentStepConfirmation;

        $responseDto = $this->buildAllowingController()->getInspectedAgentConversationStepConfirmation($this->buildStepRequest(7, 41), $this->buildInspectService(), $stepConfirmationsService);

        self::assertSame(41, $responseDto->agentStepConfirmation->id);
        self::assertSame([[7, 41]], $stepConfirmationsService->stepCalls);
    }

    public function testAStepOfAnotherConversationAnswersNotFound(): void
    {
        $stepConfirmationsService = new TranscriptStepConfirmationsServiceDouble();

        $this->expectException(NotFoundException::class);
        $this->buildAllowingController()->getInspectedAgentConversationStepConfirmation($this->buildStepRequest(7, 99), $this->buildInspectService(), $stepConfirmationsService);
    }

    public function testAConversationOutsideTheScopeGivesNoRealtimeGrant(): void
    {
        $inspectService = $this->buildInspectService();
        $inspectService->conversation->accountId = 99;

        $this->expectException(NotFoundException::class);
        $this->buildAllowingController()->getInspectedAgentConversationRealtimeToken($this->buildRequest(7), $inspectService);
    }

    public function testWithoutTheApplicationsTransportThereIsNoRealtimeGrant(): void
    {
        $this->expectException(NotFoundException::class);
        $this->buildAllowingController()->getInspectedAgentConversationRealtimeToken($this->buildRequest(7), $this->buildInspectService());
    }

    public function testTheApplicationsTransportGrantsAConversationInsideTheScope(): void
    {
        $controller = new class {
            use AdminAgentConversationsInspectTrait;

            protected function throwForbiddenUnlessAgentInspectAllowed(): void
            {
            }

            protected function findInspectScope(?AdminAgentConversationsGetRequestDto $requestDto): AgentInspectScope
            {
                $agentInspectScope = new AgentInspectScope();
                $agentInspectScope->accountIds = [5];
                return $agentInspectScope;
            }

            protected function buildInspectRealtimeTokenResponse(AIConversation $conversation): AdminAgentConversationRealtimeTokenGetResponseDto
            {
                $responseDto = new AdminAgentConversationRealtimeTokenGetResponseDto();
                $responseDto->token = 'token-' . $conversation->id;
                $responseDto->path = 'signals/' . $conversation->id;
                $responseDto->conversationId = (int)$conversation->id;
                return $responseDto;
            }
        };

        $responseDto = $controller->getInspectedAgentConversationRealtimeToken($this->buildRequest(7), $this->buildInspectService());

        self::assertSame('token-7', $responseDto->token);
    }

    protected function buildRequest(int $aiConversationId): AdminAgentConversationGetRequestDto
    {
        $requestDto = new AdminAgentConversationGetRequestDto();
        $requestDto->aiConversationId = $aiConversationId;
        return $requestDto;
    }

    protected function buildStepRequest(int $aiConversationId, int $stepConfirmationId): AdminAgentConversationStepConfirmationGetRequestDto
    {
        $requestDto = new AdminAgentConversationStepConfirmationGetRequestDto();
        $requestDto->aiConversationId = $aiConversationId;
        $requestDto->stepConfirmationId = $stepConfirmationId;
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

    protected function buildControllerAtLevel(string $detailLevel): object
    {
        $controller = new class {
            use AdminAgentConversationsInspectTrait;

            public string $detailLevel = AgentTraceOptions::DETAIL_LEVEL_STEPS;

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
        $controller->detailLevel = $detailLevel;
        return $controller;
    }

    protected function buildAllowingController(): object
    {
        return new class {
            use AdminAgentConversationsInspectTrait;

            protected function throwForbiddenUnlessAgentInspectAllowed(): void
            {
            }

            protected function findInspectScope(?AdminAgentConversationsGetRequestDto $requestDto): AgentInspectScope
            {
                $agentInspectScope = new AgentInspectScope();
                $agentInspectScope->accountIds = [5];
                return $agentInspectScope;
            }
        };
    }
}
