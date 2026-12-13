<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostResponseDto;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;

/**
 * A start may name the goals the new conversation runs under (`optimisationGoals`): they ride on the run settings the
 * conversation is created with, so the first model call already runs under them. A start never fails because of goals:
 * without the right `setOptimisationGoals` they are ignored (nothing stored, the default applies), a value that is no
 * goal is dropped, absent or empty keeps the default; the response names the goals that apply.
 */
class AgentConversationStartWithGoalsTest extends IntegrationTestCase
{
    public function testAnAccountWithTheRightStartsUnderItsGoals(): void
    {
        $fixtureController = new AgentConversationStartWithGoalsFixtureController();
        $fixtureController->agentOptimisationGoalsService->holdsSetRight = true;
        $snapshotRunSettings = RunSettings::newInstance();
        $snapshotRunSettings->storeRequestSnapshot = true;

        $runSettings = $fixtureController->runSettingsOfStart($this->buildStartRequest(['SPEED', 'COST']), $snapshotRunSettings);

        self::assertSame($snapshotRunSettings, $runSettings, 'the start\'s other run settings stay');
        self::assertSame(['SPEED', 'COST'], $runSettings->optimisationGoals);
        self::assertNotNull($runSettings->optimisationGoalsSetAt);
        self::assertTrue($runSettings->storeRequestSnapshot);
        self::assertSame(['COST'], $fixtureController->runSettingsOfStart($this->buildStartRequest(['COST']), null)?->optimisationGoals);
    }

    public function testAnAccountWithoutTheRightStartsOnTheDefaultGoalsAndNothingIsStored(): void
    {
        $fixtureController = new AgentConversationStartWithGoalsFixtureController();
        $snapshotRunSettings = RunSettings::newInstance();
        $snapshotRunSettings->storeRequestSnapshot = true;

        self::assertNull($fixtureController->runSettingsOfStart($this->buildStartRequest(['SPEED']), null), 'no run settings are made for refused goals');
        $runSettings = $fixtureController->runSettingsOfStart($this->buildStartRequest(['SPEED', 'COST']), $snapshotRunSettings);
        self::assertSame($snapshotRunSettings, $runSettings);
        self::assertEmpty($runSettings->optimisationGoals ?? null, 'nothing of the refused goals is stored');
        self::assertNull($runSettings->optimisationGoalsSetAt ?? null);
        self::assertTrue($runSettings->storeRequestSnapshot);

        $startedConversation = new AIConversation();
        self::assertSame(['QUALITY'], $fixtureController->optimisationGoalNamesOfStartedConversation($startedConversation), 'the answer names the default goals');
    }

    public function testAValueThatIsNoGoalIsDropped(): void
    {
        $fixtureController = new AgentConversationStartWithGoalsFixtureController();
        $fixtureController->agentOptimisationGoalsService->holdsSetRight = true;
        self::assertSame(['COST'], $fixtureController->runSettingsOfStart($this->buildStartRequest(['TURBO', 'COST']), null)?->optimisationGoals);
        self::assertNull($fixtureController->runSettingsOfStart($this->buildStartRequest(['TURBO']), null));
    }

    public function testTheAnswerNamesTheGoalsTheConversationStartedUnder(): void
    {
        $fixtureController = new AgentConversationStartWithGoalsFixtureController();
        $fixtureController->agentOptimisationGoalsService->holdsSetRight = true;
        $startedConversation = new AIConversation();
        $startedConversation->runSettings = $fixtureController->runSettingsOfStart($this->buildStartRequest(['SPEED', 'COST']), null);
        self::assertSame(['SPEED', 'COST'], $fixtureController->optimisationGoalNamesOfStartedConversation($startedConversation));
    }

    public function testTheAnswerCarriesTheGoalsStateTheGoalsRouteAnswers(): void
    {
        $fixtureController = new AgentConversationStartWithGoalsFixtureController();
        $fixtureController->agentOptimisationGoalsService->holdsSetRight = true;
        $startedConversation = new AIConversation();
        $startedConversation->runSettings = $fixtureController->runSettingsOfStart($this->buildStartRequest(['SPEED']), null);
        $responseDto = new AIConversationStartWithMessagePostResponseDto();
        $responseDto->aiConversation = $startedConversation;

        $fixtureController->optimisationGoalsStateOfStartedResponse($responseDto);
        self::assertSame(['SPEED'], $responseDto->conversationOptimisationGoals);
        self::assertSame(['QUALITY'], $responseDto->defaultOptimisationGoals);
        self::assertTrue($responseDto->mayChangeOptimisationGoals);

        $fixtureController->agentOptimisationGoalsService->holdsSetRight = false;
        $responseDto->aiConversation = new AIConversation();
        $fixtureController->optimisationGoalsStateOfStartedResponse($responseDto);
        self::assertSame([], $responseDto->conversationOptimisationGoals);
        self::assertFalse($responseDto->mayChangeOptimisationGoals);
    }

    public function testAStartWithoutGoalsKeepsTheDefaultAndNeedsNoRight(): void
    {
        $fixtureController = new AgentConversationStartWithGoalsFixtureController();
        self::assertNull($fixtureController->runSettingsOfStart($this->buildStartRequest(null), null));
        self::assertNull($fixtureController->runSettingsOfStart($this->buildStartRequest([]), null));
    }

    protected function buildStartRequest(?array $optimisationGoals): AIConversationStartWithMessagePostRequestDto
    {
        $requestDto = (new ReflectionClass(AIConversationStartWithMessagePostRequestDto::class))->newInstanceWithoutConstructor();
        $requestDto->optimisationGoals = $optimisationGoals;
        return $requestDto;
    }
}
