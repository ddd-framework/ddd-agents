<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostRequestDto;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;

/**
 * A start may name the goals the new conversation runs under (`optimisationGoals`): they ride on the run settings the
 * conversation is created with, so the first model call already runs under them; naming them needs what the goals route
 * needs (the right `setOptimisationGoals`, else 403), a value that is no goal is refused, absent or empty keeps the default.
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

    public function testAnAccountWithoutTheRightIsRefused(): void
    {
        $this->expectException(ForbiddenException::class);
        (new AgentConversationStartWithGoalsFixtureController())->runSettingsOfStart($this->buildStartRequest(['SPEED']), null);
    }

    public function testAValueThatIsNoGoalIsRefused(): void
    {
        $fixtureController = new AgentConversationStartWithGoalsFixtureController();
        $fixtureController->agentOptimisationGoalsService->holdsSetRight = true;
        $this->expectException(BadRequestException::class);
        $fixtureController->runSettingsOfStart($this->buildStartRequest(['TURBO']), null);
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
