<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolRunCosts;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Purposes\BackgroundMechanicalOperationPurpose;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunFigures;
use PHPUnit\Framework\TestCase;

/**
 * A tool run (an item of a picture set) has no model call: what its call booked is recorded on a tool-call row of the
 * child, so the run's figures carry each picture's price once.
 */
class ToolRunCostReachesTheRunFiguresTest extends TestCase
{
    public function testASetOfThreePicturesCostsThreeTimesThePictureInTheRunFigures(): void
    {
        $parentConversation = $this->buildConversation('Make three flash cards.');
        $delegateCallMessage = $parentConversation->messages->first();
        $pricedToolRunService = new PricedToolRunServiceDouble();
        for ($item = 1; $item <= 3; $item++) {
            $childConversation = $this->buildConversation(BackgroundMechanicalOperationPurpose::buildOperationSeedText(
                BackgroundMechanicalOperationPurpose::OPERATION_EXECUTE_TOOL,
                'generateImages',
                ['prompt' => 'a lion, card ' . $item]
            ));
            $runState = $pricedToolRunService->runToolRunChildTurn(new AgentRun(), $childConversation);
            self::assertSame(AIConversationRunState::COMPLETED, $runState, (string)$childConversation->messages->getNewestAssistantAuthoredText());
            self::assertEqualsWithDelta(0.04, $childConversation->messages->getTotalCostUsd(), 0.000001, 'the child holds its picture\'s price');
            // stored rows have ids of their own: the in-memory children count from 1 each
            foreach ($childConversation->messages->getElements() as $position => $childMessage) {
                $childMessage->id = $item * 100 + (int)$position;
            }
            $delegateCallMessage->addDelegatedConversation($childConversation);
        }

        $agentEvalRunFigures = AgentEvalRunFigures::fromConversation($parentConversation);

        self::assertEqualsWithDelta(0.12, $agentEvalRunFigures->toolCostUsd, 0.000001);
        self::assertEqualsWithDelta(0.12, $agentEvalRunFigures->costUsd, 0.000001, 'counted once');
        self::assertEqualsWithDelta(0.0, $agentEvalRunFigures->modelCostUsd, 0.000001);
    }

    public function testBothTriesOfARetriedPictureAreCounted(): void
    {
        $pricedToolRunService = new PricedToolRunServiceDouble();
        $pricedToolRunService->failingTries = 1;
        $pricedToolRunService->retryPauseSeconds = 0;
        $childConversation = $this->buildConversation(BackgroundMechanicalOperationPurpose::buildOperationSeedText(
            BackgroundMechanicalOperationPurpose::OPERATION_EXECUTE_TOOL,
            'generateImages',
            ['prompt' => 'a zebra foal']
        ));

        $runState = $pricedToolRunService->runToolRunChildTurn(new AgentRun(), $childConversation);
            self::assertSame(AIConversationRunState::COMPLETED, $runState, (string)$childConversation->messages->getNewestAssistantAuthoredText());

        self::assertSame(2, $pricedToolRunService->executedTries);
        self::assertEqualsWithDelta(0.08, $childConversation->messages->getTotalCostUsd(), 0.000001);
        $toolCallRows = $childConversation->messages->buildToolCallHistory()->getToolCallRows();
        self::assertCount(1, $toolCallRows, 'one row for the call, its tries summed');
        self::assertSame('Generated 1 picture: work/cards/lion.png', $childConversation->messages->getNewestAssistantAuthoredText());
    }

    protected function buildConversation(string $firstMessageText): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->messages = AIConversationMessages::newInstance();
        $conversation->appendMessage(AIConversationMessage::newInstance(), AIConversationMessage::MESSAGE_TEXT, $firstMessageText, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER);
        return $conversation;
    }
}
