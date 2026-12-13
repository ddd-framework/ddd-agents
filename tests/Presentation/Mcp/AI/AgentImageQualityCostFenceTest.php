<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageSetGenerateRequestDto;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Under COST as the most important goal a named picture quality above the goals' pick is lowered to it, unless the
 * owner's message of the turn asks for a quality; the result says so in one line.
 */
class AgentImageQualityCostFenceTest extends UnitTestCase
{
    public function testAMediumUnderCostIsLoweredToTheGoalsPick(): void
    {
        $package = $this->buildPackage(['COST', 'QUALITY'], 'low');

        self::assertSame('low', $this->findLoweredQuality($package, 'medium', 'Make flashcards of ten animals'));
        self::assertSame('low', $this->findLoweredQuality($package, 'HIGH', 'Make flashcards of ten animals'));
    }

    public function testTheOwnerAskingForAQualityKeepsTheNamedOne(): void
    {
        $package = $this->buildPackage(['COST'], 'low');

        self::assertNull($this->findLoweredQuality($package, 'high', 'A poster of the team, I will print it'));
        self::assertNull($this->findLoweredQuality($package, 'medium', 'Bitte in guter Qualität'));
        self::assertNull($this->findLoweredQuality($package, 'high', 'for the big screen at the fair'));
    }

    public function testNothingIsLoweredOutsideTheFence(): void
    {
        self::assertNull($this->findLoweredQuality($this->buildPackage(['SPEED', 'COST'], 'medium'), 'high', 'cards'), 'COST not first');
        self::assertNull($this->findLoweredQuality($this->buildPackage([], null), 'high', 'cards'), 'no goals');
        self::assertNull($this->findLoweredQuality($this->buildPackage(['COST'], 'low'), null, 'cards'), 'no quality named');
        self::assertNull($this->findLoweredQuality($this->buildPackage(['COST'], 'low'), 'low', 'cards'), 'not above');
        self::assertNull($this->findLoweredQuality($this->buildPackage(['COST'], 'low'), 'auto', 'cards'), 'not ranked');
    }

    public function testTheOwnerTextIsTheRowThatOpenedTheTurn(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        $conversation = $this->buildConversation('Print-ready flyer please');
        $row = $this->buildRow(2, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_AGENT, 'Making it in high quality');
        $conversation->messages->add($row);
        self::assertNull(self::invokeMethod($package, 'findPictureQualityLoweredByCostGoal', ['high', $this->buildProvenance($conversation)]));

        $laterTurn = $this->buildConversation('Print-ready flyer please');
        $row = $this->buildRow(3, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'Now three more for the newsletter');
        $laterTurn->messages->add($row);
        self::assertSame('low', self::invokeMethod($package, 'findPictureQualityLoweredByCostGoal', ['high', $this->buildProvenance($laterTurn)]));
    }

    public function testThePictureSetRunsEveryItemAtTheLoweredQualityAndSaysSo(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        $requestDto = new AgentImageSetGenerateRequestDto();
        $requestDto->sharedDescription = 'Flat watercolour flashcard';
        $requestDto->items = [['label' => 'lion', 'prompt' => 'a lion cub'], ['label' => 'zebra', 'prompt' => 'a zebra foal']];
        $requestDto->quality = 'medium';

        $mcpToolResponse = $package->generateImageSet($requestDto, $this->buildProvenance($this->buildConversation('Flashcards of animals')));

        $structuredContent = (array)$mcpToolResponse->structuredContent;
        foreach ($structuredContent['delegationTasks'] as $delegationTask) {
            self::assertSame('low', $delegationTask['toolArguments']['quality']);
        }
        $texts = array_column($mcpToolResponse->content, 'text');
        self::assertContains(sprintf(AgentImageGenerationMCPPackage::QUALITY_LOWERED_BY_COST_GOAL_LINE, 'medium', 'low'), $texts);
    }

    public function testAResultWithoutLoweringIsUnchanged(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        $mcpToolResponse = MCPToolResponse::success('Generated 1 image.');
        self::invokeMethod($package, 'addQualityLoweredLine', [$mcpToolResponse, 'medium', null]);
        self::assertCount(1, $mcpToolResponse->content);
    }

    /** @param string[] $goals */
    protected function buildPackage(array $goals, ?string $goalQuality): AgentImageGenerationMCPPackageWithFixedGoalsDouble
    {
        $package = new AgentImageGenerationMCPPackageWithFixedGoalsDouble();
        $package->goals = $goals;
        $package->goalQuality = $goalQuality;
        return $package;
    }

    protected function findLoweredQuality(AgentImageGenerationMCPPackageWithFixedGoalsDouble $package, ?string $requestedQuality, string $ownerText): ?string
    {
        return self::invokeMethod($package, 'findPictureQualityLoweredByCostGoal', [$requestedQuality, $this->buildProvenance($this->buildConversation($ownerText))]);
    }

    protected function buildConversation(string $ownerText): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();
        $row = $this->buildRow(1, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $ownerText);
        $conversation->messages->add($row);
        return $conversation;
    }

    protected function buildRow(int $indexInConversation, string $role, string $authorType, string $text): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->indexInConversation = $indexInConversation;
        $message->role = $role;
        $message->authorType = $authorType;
        $message->message = $text;
        return $message;
    }

    protected function buildProvenance(AIConversation $conversation): AgentToolCallProvenance
    {
        return AgentToolCallProvenance::forEvalHarness(null, $conversation);
    }
}
