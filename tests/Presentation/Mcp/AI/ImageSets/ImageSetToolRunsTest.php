<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI\ImageSets;

use DDD\Domain\AI\Entities\Files\Images\AgentImageSetItem;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRetriedOnceInToolRun;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationToolRunService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageSetGenerateRequestDto;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A picture set is one call with the shared description once and one short item per picture; it becomes one
 * `generateImages` tool run per item (the wave's cap, its one gallery and its notifications do the rest); a failed
 * picture run is tried once more while the run's time limit has room.
 */
class ImageSetToolRunsTest extends TestCase
{
    public function testEachItemBecomesOneToolRunWithTheSharedDescription(): void
    {
        $requestDto = new AgentImageSetGenerateRequestDto();
        $requestDto->sharedDescription = 'Flat watercolour flashcard, pastel background, no text';
        $requestDto->items = [$this->item('lion', 'a lion cub sitting'), ['label' => '', 'prompt' => 'a zebra foal']];
        $requestDto->size = 'portrait';

        $delegationTasks = AgentImageGenerationMCPPackage::buildToolRunTasksOfImageSet($requestDto);

        self::assertCount(2, $delegationTasks);
        self::assertSame('generateImages', $delegationTasks[0]['toolName']);
        self::assertSame("Flat watercolour flashcard, pastel background, no text\n\na lion cub sitting", $delegationTasks[0]['toolArguments']['prompt']);
        self::assertSame('portrait', $delegationTasks[0]['toolArguments']['size']);
        self::assertArrayNotHasKey('quality', $delegationTasks[0]['toolArguments'], 'unset values stay out');
        self::assertSame('lion', $delegationTasks[0]['label']);
        self::assertSame('picture 2', $delegationTasks[1]['label']);
    }

    public function testASetOutsideItsLimitsIsRefused(): void
    {
        $requestDto = new AgentImageSetGenerateRequestDto();
        $requestDto->sharedDescription = 'Icons';
        $requestDto->items = [$this->item('one', 'a bike')];
        $this->expectException(BadRequestException::class);
        AgentImageGenerationMCPPackage::buildToolRunTasksOfImageSet($requestDto);
    }

    public function testAnItemWithoutAPromptIsRefused(): void
    {
        $requestDto = new AgentImageSetGenerateRequestDto();
        $requestDto->sharedDescription = 'Icons';
        $requestDto->items = [$this->item('one', 'a bike'), $this->item('two', '  ')];
        $this->expectException(BadRequestException::class);
        AgentImageGenerationMCPPackage::buildToolRunTasksOfImageSet($requestDto);
    }

    public function testAFailedPictureRunIsTriedOnceMoreWhileTheTimeLimitHasRoom(): void
    {
        $retryAttributes = (new ReflectionMethod(AgentImageGenerationMCPPackage::class, 'generateImages'))->getAttributes(MCPToolRetriedOnceInToolRun::class);
        self::assertCount(1, $retryAttributes);
        $retryAttribute = $retryAttributes[0]->newInstance();

        $aIConversationDelegationToolRunService = new AIConversationDelegationToolRunService();
        self::assertSame(20, $aIConversationDelegationToolRunService->findRetryPauseSecondsWithinTheTimeLimit($retryAttribute, 5.0), 'a fast failure (rate limit)');
        self::assertNull($aIConversationDelegationToolRunService->findRetryPauseSecondsWithinTheTimeLimit($retryAttribute, 200.0), 'a timeout is not repeated');
    }

    public function testASetTheTurnCannotPayIsRefusedNamingHowManyFit(): void
    {
        self::assertNull(AgentImageGenerationMCPPackage::findRefusalOfImageSetCost(30, 0.04, 2.0), '$1.20 of $2.00');
        self::assertNull(AgentImageGenerationMCPPackage::findRefusalOfImageSetCost(30, null, 0.10), 'no price known');
        self::assertNull(AgentImageGenerationMCPPackage::findRefusalOfImageSetCost(30, 0.04, null), 'no turn');

        $refusal = (string)AgentImageGenerationMCPPackage::findRefusalOfImageSetCost(30, 0.25, 2.0);
        self::assertStringContainsString('The 30 pictures cost about $7.50; this reply has $2.00 left, enough for 8.', $refusal);
        self::assertStringContainsString('Nothing was generated', $refusal);
        self::assertStringContainsString('the most important 8', $refusal);
        self::assertStringContainsString('ask whether to go on', (string)AgentImageGenerationMCPPackage::findRefusalOfImageSetCost(30, 0.25, 0.30));
    }

    public function testAWorkingTurnBrakesAtTheWorkingTurnCapUnlessAnExplicitCapIsSet(): void
    {
        $conversation = new \DDD\Domain\AI\Entities\Conversations\AIConversation();
        self::assertSame(\DDD\Domain\AI\Entities\Conversations\Agent\AIConversationTurnBudget::WORKING_TURN_DEFAULT_MAX_COST_USD, \DDD\Domain\AI\Entities\Conversations\Agent\AIConversationTurnBudget::findCostCapOfWorkingTurn($conversation));
        $aIConversationPurpose = new \DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose();
        $aIConversationPurpose->maxTurnCostUsd = 1.3;
        self::assertSame(1.3, \DDD\Domain\AI\Entities\Conversations\Agent\AIConversationTurnBudget::findCostCapOfWorkingTurn($conversation, $aIConversationPurpose));
    }

    protected function item(string $label, string $prompt): AgentImageSetItem
    {
        $agentImageSetItem = new AgentImageSetItem();
        $agentImageSetItem->label = $label;
        $agentImageSetItem->prompt = $prompt;
        return $agentImageSetItem;
    }
}
