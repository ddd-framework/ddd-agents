<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationModelChangeTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationReadsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationWritesTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentSelectableModelsTrait;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationModelChangePostRequestDto;
use DDD\Presentation\Base\Router\Routes\Post;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The model change of an existing conversation (`POST /{aiConversationId}/model`): it comes with its own trait, the
 * access hook refuses by default, a model must be on the picker list, and the pick is stored on the conversation.
 */
class AgentConversationModelChangeTraitTest extends IntegrationTestCase
{
    public function testTheRouteComesOnlyWithItsOwnTrait(): void
    {
        $routeMethod = new ReflectionMethod(AgentConversationModelChangeTrait::class, 'changeAIConversationModel');
        $route = $routeMethod->getAttributes(Post::class)[0]->newInstance();
        self::assertSame('/{aiConversationId}/model', $route->path);
        self::assertSame('\d+', $route->requirements['aiConversationId'] ?? null);
        foreach ([AgentConversationReadsTrait::class, AgentConversationWritesTrait::class, AgentSelectableModelsTrait::class] as $otherTraitClass) {
            self::assertFalse(
                (new ReflectionClass($otherTraitClass))->hasMethod('changeAIConversationModel'),
                'an update must not mount a new route in a controller that uses ' . $otherTraitClass
            );
        }
    }

    public function testTheAccessHookRefusesByDefaultBeforeAnythingIsRead(): void
    {
        $conversationsService = new ModelChangeConversationsServiceDouble();
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7, null);
        $modelCallsService = new ModelChangeModelCallsServiceDouble();
        $modelCallsService->selectableModelNames = ['VENDOR.MODEL_A'];

        $this->expectException(ForbiddenException::class);
        try {
            (new AgentConversationModelChangeDefaultFixtureController())->changeAIConversationModel($this->buildRequest(7, 'VENDOR.MODEL_A'), $conversationsService, $modelCallsService);
        } finally {
            self::assertSame([], $conversationsService->persistedModelNames);
        }
    }

    public function testTheApplicationsGateRefusesFirst(): void
    {
        $fixtureController = new AgentConversationModelChangeFixtureController();
        $fixtureController->refusesAccess = true;
        $conversationsService = new ModelChangeConversationsServiceDouble();
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7, null);

        $this->expectException(ForbiddenException::class);
        $fixtureController->changeAIConversationModel($this->buildRequest(7, 'VENDOR.MODEL_A'), $conversationsService, new ModelChangeModelCallsServiceDouble());
    }

    public function testAModelOfThePickerListIsStoredOnTheConversation(): void
    {
        $conversationsService = new ModelChangeConversationsServiceDouble();
        $conversation = $this->buildConversation(7, 'VENDOR.MODEL_A');
        $conversationsService->visibleConversationsById[7] = $conversation;
        $modelCallsService = new ModelChangeModelCallsServiceDouble();
        $modelCallsService->selectableModelNames = ['VENDOR.MODEL_A', 'VENDOR.MODEL_B'];

        $responseDto = (new AgentConversationModelChangeFixtureController())->changeAIConversationModel($this->buildRequest(7, 'VENDOR.MODEL_B'), $conversationsService, $modelCallsService);

        self::assertSame(7, $responseDto->aiConversationId);
        self::assertSame('VENDOR.MODEL_B', $responseDto->aiModelName);
        self::assertSame('VENDOR.MODEL_B', $conversation->aiModelNameOverride);
        self::assertSame(['VENDOR.MODEL_B'], $conversationsService->persistedModelNames);
    }

    public function testTheModelTheConversationRunsOnAlreadyWritesNothing(): void
    {
        $conversationsService = new ModelChangeConversationsServiceDouble();
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7, 'VENDOR.MODEL_A');
        $modelCallsService = new ModelChangeModelCallsServiceDouble();
        $modelCallsService->selectableModelNames = ['VENDOR.MODEL_A'];

        $responseDto = (new AgentConversationModelChangeFixtureController())->changeAIConversationModel($this->buildRequest(7, 'VENDOR.MODEL_A'), $conversationsService, $modelCallsService);

        self::assertSame('VENDOR.MODEL_A', $responseDto->aiModelName);
        self::assertSame([], $conversationsService->persistedModelNames);
    }

    public function testAModelOffThePickerListIsRefused(): void
    {
        $conversationsService = new ModelChangeConversationsServiceDouble();
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7, null);
        $modelCallsService = new ModelChangeModelCallsServiceDouble();
        $modelCallsService->selectableModelNames = ['VENDOR.MODEL_A'];

        foreach (['VENDOR.MODEL_X', '  '] as $aiModelName) {
            try {
                (new AgentConversationModelChangeFixtureController())->changeAIConversationModel($this->buildRequest(7, $aiModelName), $conversationsService, $modelCallsService);
                self::fail('"' . $aiModelName . '" must answer 400');
            } catch (BadRequestException) {
            }
        }
        self::assertSame([], $conversationsService->persistedModelNames);
    }

    public function testAConversationTheCallerDoesNotSeeAnswersNotFound(): void
    {
        $modelCallsService = new ModelChangeModelCallsServiceDouble();
        $modelCallsService->selectableModelNames = ['VENDOR.MODEL_A'];

        $this->expectException(NotFoundException::class);
        (new AgentConversationModelChangeFixtureController())->changeAIConversationModel($this->buildRequest(8, 'VENDOR.MODEL_A'), new ModelChangeConversationsServiceDouble(), $modelCallsService);
    }

    protected function buildRequest(int $aiConversationId, string $aiModelName): AIConversationModelChangePostRequestDto
    {
        $requestDto = new AIConversationModelChangePostRequestDto();
        $requestDto->aiConversationId = $aiConversationId;
        $requestDto->aiModelName = $aiModelName;
        return $requestDto;
    }

    protected function buildConversation(int $id, ?string $aiModelNameOverride): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = $id;
        $conversation->aiModelNameOverride = $aiModelNameOverride;
        return $conversation;
    }
}
