<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostRequestDto;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Data written while conversations could carry optimisation goals still reads: stored run settings with the goal
 * fields hydrate without an error and without the fields (the next write of the column leaves them out), and a start
 * request of an old client that still sends `optimisationGoals` is read as if it did not (no 400).
 */
class LegacyOptimisationGoalFieldsAreIgnoredTest extends IntegrationTestCase
{
    public function testStoredRunSettingsWithGoalFieldsAreReadAndTheFieldsIgnored(): void
    {
        $storedRunSettings = json_decode((string)json_encode([
            'maxStepsPerTurn' => 12,
            'workspaceKey' => 'case-7',
            'optimisationGoals' => ['SPEED', 'COST'],
            'optimisationGoalsSetByAccountId' => 42,
            'optimisationGoalsSetAt' => '2026-11-20 10:00:00.123456',
        ]));

        $runSettings = RunSettings::newInstance();
        $runSettings->setPropertiesFromObject($storedRunSettings);

        self::assertSame(12, $runSettings->maxStepsPerTurn);
        self::assertSame('case-7', $runSettings->workspaceKey);
        self::assertFalse(property_exists($runSettings, 'optimisationGoals'));
        $writtenRunSettings = (array)$runSettings->toObject(false);
        self::assertArrayNotHasKey('optimisationGoals', $writtenRunSettings, 'the next write leaves the old fields out');
        self::assertArrayNotHasKey('optimisationGoalsSetAt', $writtenRunSettings);
    }

    public function testAStoredConversationWithGoalsInItsRunSettingsIsRead(): void
    {
        $storedConversation = json_decode((string)json_encode([
            'id' => 4711,
            'runSettings' => [
                'objectType' => RunSettings::class,
                'maxStepsPerTurn' => 8,
                'optimisationGoals' => ['QUALITY'],
                'optimisationGoalsSetAt' => '2026-11-20 10:00:00',
            ],
        ]));

        $conversation = AIConversation::newInstance();
        $conversation->setPropertiesFromObject($storedConversation);

        self::assertSame(4711, (int)$conversation->id);
        self::assertSame(8, $conversation->runSettings->maxStepsPerTurn);
    }

    public function testAnOldClientSendingGoalsInAStartRequestIsIgnored(): void
    {
        $request = Request::create('/conversations/startWithMessage', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], (string)json_encode([
            'aiConversationMessage' => ['message' => 'Make the flashcards'],
            'entryPointKey' => 'dashboard',
            'optimisationGoals' => ['SPEED', 'COST'],
        ]));
        $requestStack = DDDService::instance()->getRequestService()->getRequestStack();
        $requestStack->push($request);
        try {
            $requestDto = new AIConversationStartWithMessagePostRequestDto($requestStack);
        } finally {
            $requestStack->pop();
        }

        self::assertSame('Make the flashcards', $requestDto->aiConversationMessage->message);
        self::assertSame('dashboard', $requestDto->entryPointKey);
        self::assertFalse(property_exists($requestDto, 'optimisationGoals'));
    }
}
