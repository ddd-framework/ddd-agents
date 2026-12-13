<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTierSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Evals\AgentEvalPerformanceBudget;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunFigures;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The model cost of a run per model and per delegation tier, the share of the root's model, and the budget
 * `maxTopTierCostShare` that bounds it: a tree whose sub-agents ran on a cheaper tier sums every row at its own model's
 * cost, and the root's share is what the strong model spent.
 */
class AgentEvalRunFiguresCostPerModelAndTierTest extends UnitTestCase
{
    public function testTheTreeCostIsSplitByModelAndTierAndTheRootShareIsTheStrongModelsPart(): void
    {
        $figures = AgentEvalRunFigures::newInstance();
        $conversation = $this->conversationWithAFastChild();
        $figures->countModelCostPerModelAndTier(
            $conversation->getAllMessagesIncludingDelegations(),
            $conversation->messages,
            AgentDelegationModelTierSettings::fromSettingValues(['STRONG' => 'TEST.STRONG', 'FAST' => 'TEST.FAST'], null, null)
        );

        self::assertSame(['TEST.STRONG' => 0.3, 'TEST.FAST' => 0.02, 'TEST.OTHER' => 0.01], $figures->modelCostUsdByModelName);
        self::assertSame(['STRONG' => 0.3, 'FAST' => 0.02, AgentEvalRunFigures::UNMAPPED_TIER_KEY => 0.01], $figures->modelCostUsdByTier);
        self::assertSame(round(0.3 / 0.33, 4), $figures->topTierCostShare);
    }

    public function testARunWithoutModelCostHasNoShare(): void
    {
        $figures = AgentEvalRunFigures::newInstance();
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();
        $figures->countModelCostPerModelAndTier($conversation->messages, $conversation->messages, AgentDelegationModelTierSettings::fromSettingValues([], null, null));

        self::assertNull($figures->topTierCostShare);
        self::assertSame([], $figures->modelCostUsdByTier);
    }

    public function testTheBudgetBoundsTheTopTierCostShare(): void
    {
        $figures = AgentEvalRunFigures::newInstance();
        $figures->topTierCostShare = 0.8;

        self::assertSame(
            ['performance: topTierCostShare is 0.8, the budget allows 0.5'],
            AgentEvalPerformanceBudget::fromBudgetBlock(['maxTopTierCostShare' => 0.5])->evaluateFigures($figures)
        );
        $figures->topTierCostShare = 0.4;
        self::assertSame([], AgentEvalPerformanceBudget::fromBudgetBlock(['maxTopTierCostShare' => 0.5])->evaluateFigures($figures));
        $figures->topTierCostShare = null;
        self::assertSame([], AgentEvalPerformanceBudget::fromBudgetBlock(['maxTopTierCostShare' => 0.5])->evaluateFigures($figures), 'no model cost meets the bound');
    }

    /** A root on the strong model whose `delegate` row started a child on the fast model (and one call on an unmapped model). */
    protected function conversationWithAFastChild(): AIConversation
    {
        $childConversation = AIConversation::newInstance();
        $childConversation->messages = new AIConversationMessages();
        $childConversation->messages->add($this->modelCall('TEST.FAST', 0.015));
        $childConversation->messages->add($this->modelCall('TEST.FAST', 0.005));
        $childConversations = new AIConversations();
        $childConversations->add($childConversation);
        $delegateCallMessage = $this->modelCall('TEST.STRONG', 0.1);
        $delegateCallMessage->delegatedConversations = $childConversations;
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();
        $conversation->messages->add($this->ownerMessage());
        $conversation->messages->add($delegateCallMessage);
        $conversation->messages->add($this->modelCall('TEST.OTHER', 0.01));
        $conversation->messages->add($this->modelCall('TEST.STRONG', 0.2));
        foreach ($conversation->messages->getElements() as $index => $message) {
            $message->indexInConversation = $index;
        }
        return $conversation;
    }

    protected function ownerMessage(): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->role = AIConversationMessage::ROLE_USER;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->message = 'make it';
        return $message;
    }

    protected function modelCall(string $aiModelName, float $costInUSD): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->message = 'text';
        $message->inputTokens = 1000;
        $message->outputTokens = 10;
        $message->costInUSD = $costInUSD;
        $message->aiModelName = $aiModelName;
        return $message;
    }
}
