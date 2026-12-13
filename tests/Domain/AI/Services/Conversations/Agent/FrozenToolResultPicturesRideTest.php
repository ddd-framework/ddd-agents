<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallImageStoreService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;

/**
 * A picture result of the frozen part of a Messages-API history rides in full on every call — its text AND its picture.
 * The token budget may mark the row as stubbed; the wire keeps the frozen result whole anyway, so the picture must not
 * be left out: a call without it changes the sent history at that result (the cache reads only the system prefix, the
 * thinking blocks after it are dropped), and the next call that brings it back changes it again.
 */
class FrozenToolResultPicturesRideTest extends IntegrationTestCase
{
    protected TieredAgentToolCallImageStoreServiceDouble $storeDouble;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storeDouble = TieredAgentToolCallImageStoreServiceDouble::withTiers(false, true, null);
        $this->replaceService(AgentToolCallImageStoreService::class, $this->storeDouble);
    }

    public function testAFrozenPictureResultTheBudgetWouldStubKeepsItsPicture(): void
    {
        [$conversation, $agentModelInput] = $this->buildCallWithAPictureResultStubbedByTheBudget();
        $agentModelInput->frozenToolResultsFromMessageIndex = 0;

        (new ToolCallImagesResolvingModelCallsServiceDouble())->resolveToolCallImagesOfCall($conversation, $agentModelInput, $this->buildVisionModel());

        self::assertCount(1, $agentModelInput->getResolvedImagesForToolResult('call_picture'));
    }

    public function testOutsideAFrozenPartTheStubbedResultCarriesNoPicture(): void
    {
        [$conversation, $agentModelInput] = $this->buildCallWithAPictureResultStubbedByTheBudget();

        (new ToolCallImagesResolvingModelCallsServiceDouble())->resolveToolCallImagesOfCall($conversation, $agentModelInput, $this->buildVisionModel());

        self::assertSame([], $agentModelInput->getResolvedImagesForToolResult('call_picture'));
    }

    /** @return array{0: AIConversation, 1: AgentModelInput} */
    protected function buildCallWithAPictureResultStubbedByTheBudget(): array
    {
        $conversation = new AIConversation();
        $conversation->id = 4712;
        $toolResult = ToolPictureFixtures::buildToolResultWithPicture(null, 'the attached page');
        $this->storeDouble->storeInlineToolResultImages($toolResult, $conversation);
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_picture';
        $toolCall->name = 'viewImages';
        $toolCall->result = $toolResult->content;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->applyResultImages($toolResult);
        /** @var AIConversationMessage $pictureRow */
        $pictureRow = (new ReflectionClass(AIConversationMessage::class))->newInstanceWithoutConstructor();
        $pictureRow->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $pictureRow->indexInConversation = 3;
        $pictureRow->toolCall = $toolCall;
        $agentModelInput = new AgentModelInput();
        $agentModelInput->messages = [$pictureRow];
        $agentModelInput->toolResultIndexesStubbedByBudget = [3 => true];
        return [$conversation, $agentModelInput];
    }

    protected function buildVisionModel(): AIModel
    {
        /** @var AIModel $aiModel */
        $aiModel = (new ReflectionClass(AIModel::class))->newInstanceWithoutConstructor();
        $aiModel->hasVisionCapabilities = true;
        return $aiModel;
    }
}
