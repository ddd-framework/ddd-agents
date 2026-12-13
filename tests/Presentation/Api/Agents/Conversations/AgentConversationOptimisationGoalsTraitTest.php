<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationModelChangeTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationOptimisationGoalsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationReadsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationWritesTrait;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationOptimisationGoalsGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationOptimisationGoalsPostRequestDto;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\OptimisationGoals\AgentOptimisationGoalsServiceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The optimisation goals of an existing conversation (`GET` / `POST /{aiConversationId}/optimisationGoals`): their own
 * trait, the read shows the goals and whether the caller may change them, the change needs the right
 * `setOptimisationGoals`, a value that is no goal is refused, and an empty list goes back to the host's default.
 */
class AgentConversationOptimisationGoalsTraitTest extends IntegrationTestCase
{
    public function testTheRoutesComeOnlyWithTheirOwnTrait(): void
    {
        $getRoute = (new ReflectionMethod(AgentConversationOptimisationGoalsTrait::class, 'getAIConversationOptimisationGoals'))->getAttributes(Get::class)[0]->newInstance();
        $postRoute = (new ReflectionMethod(AgentConversationOptimisationGoalsTrait::class, 'changeAIConversationOptimisationGoals'))->getAttributes(Post::class)[0]->newInstance();
        self::assertSame('/{aiConversationId}/optimisationGoals', $getRoute->path);
        self::assertSame('/{aiConversationId}/optimisationGoals', $postRoute->path);
        foreach ([AgentConversationReadsTrait::class, AgentConversationWritesTrait::class, AgentConversationModelChangeTrait::class] as $otherTraitClass) {
            self::assertFalse((new ReflectionClass($otherTraitClass))->hasMethod('changeAIConversationOptimisationGoals'));
        }
    }

    public function testTheReadShowsTheDefaultAndThatTheCallerMayNotChangeIt(): void
    {
        $conversationsService = new OptimisationGoalsConversationsServiceDouble();
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7);

        $responseDto = (new AgentConversationOptimisationGoalsFixtureController())->getAIConversationOptimisationGoals($this->buildGetRequest(7), $conversationsService, new AgentOptimisationGoalsServiceDouble());

        self::assertSame(['QUALITY'], $responseDto->goals);
        self::assertSame([], $responseDto->conversationGoals);
        self::assertSame(['QUALITY'], $responseDto->defaultGoals);
        self::assertSame(['COST', 'QUALITY', 'SPEED'], $responseDto->availableGoals);
        self::assertFalse($responseDto->mayChange);
    }

    public function testAnAccountWithoutTheRightIsRefusedBeforeAnythingIsWritten(): void
    {
        $conversationsService = new OptimisationGoalsConversationsServiceDouble();
        $conversation = $this->buildConversation(7);
        $conversationsService->visibleConversationsById[7] = $conversation;
        $conversationsService->writableConversationIds = [7];

        try {
            (new AgentConversationOptimisationGoalsFixtureController())->changeAIConversationOptimisationGoals($this->buildPostRequest(7, ['COST']), $conversationsService, new AgentOptimisationGoalsServiceDouble());
            self::fail('an account without setOptimisationGoals must get 403');
        } catch (ForbiddenException) {
        }
        self::assertSame([], $conversation->getOwnOptimisationGoals()->goals);
    }

    public function testAnAccountWithTheRightSetsAndClearsTheGoals(): void
    {
        $conversationsService = new OptimisationGoalsConversationsServiceDouble();
        $conversation = $this->buildConversation(7);
        $conversationsService->visibleConversationsById[7] = $conversation;
        $conversationsService->writableConversationIds = [7];
        $agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        $agentOptimisationGoalsService->holdsSetRight = true;
        $fixtureController = new AgentConversationOptimisationGoalsFixtureController();

        $responseDto = $fixtureController->changeAIConversationOptimisationGoals($this->buildPostRequest(7, ['speed', 'COST']), $conversationsService, $agentOptimisationGoalsService);
        self::assertSame(['SPEED', 'COST'], $responseDto->goals);
        self::assertSame(['SPEED', 'COST'], $responseDto->conversationGoals);
        self::assertTrue($responseDto->mayChange);

        $responseDto = $fixtureController->changeAIConversationOptimisationGoals($this->buildPostRequest(7, []), $conversationsService, $agentOptimisationGoalsService);
        self::assertSame(['QUALITY'], $responseDto->goals, 'an empty list: the host\'s default again');
        self::assertSame([], $responseDto->conversationGoals);
        self::assertSame([[7, ['SPEED', 'COST']], [7, []]], $agentOptimisationGoalsService->persistedGoals);
        $fixtureController->changeAIConversationOptimisationGoals($this->buildPostRequest(7, []), $conversationsService, $agentOptimisationGoalsService);
        self::assertCount(2, $agentOptimisationGoalsService->persistedGoals, 'the goals it runs under already: nothing is written');
    }

    public function testAValueThatIsNoGoalIsRefused(): void
    {
        $conversationsService = new OptimisationGoalsConversationsServiceDouble();
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7);
        $conversationsService->writableConversationIds = [7];
        $agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        $agentOptimisationGoalsService->holdsSetRight = true;

        $this->expectException(BadRequestException::class);
        (new AgentConversationOptimisationGoalsFixtureController())->changeAIConversationOptimisationGoals($this->buildPostRequest(7, ['COST', 'TURBO']), $conversationsService, $agentOptimisationGoalsService);
    }

    public function testAConversationTheCallerMayOnlyReadAnswersNotFoundOnAChange(): void
    {
        $conversationsService = new OptimisationGoalsConversationsServiceDouble();
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7);
        $agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        $agentOptimisationGoalsService->holdsSetRight = true;

        $this->expectException(NotFoundException::class);
        (new AgentConversationOptimisationGoalsFixtureController())->changeAIConversationOptimisationGoals($this->buildPostRequest(7, ['COST']), $conversationsService, $agentOptimisationGoalsService);
    }

    protected function buildGetRequest(int $aiConversationId): AIConversationOptimisationGoalsGetRequestDto
    {
        $requestDto = new AIConversationOptimisationGoalsGetRequestDto();
        $requestDto->aiConversationId = $aiConversationId;
        return $requestDto;
    }

    /** @param string[] $goals */
    protected function buildPostRequest(int $aiConversationId, array $goals): AIConversationOptimisationGoalsPostRequestDto
    {
        $requestDto = new AIConversationOptimisationGoalsPostRequestDto();
        $requestDto->aiConversationId = $aiConversationId;
        $requestDto->goals = $goals;
        return $requestDto;
    }

    protected function buildConversation(int $id): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = $id;
        return $conversation;
    }
}
