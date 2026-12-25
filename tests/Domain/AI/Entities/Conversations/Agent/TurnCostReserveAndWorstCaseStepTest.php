<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationTurnBudget;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AILanguageModelSetting;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\Common\Entities\Money\MoneyAmount;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The cost cap of a turn ends with the model's report, not the template: from the reserve share the model is told
 * once to wrap up; a step whose worst case (the whole context written to the cache again) would cross the cap is the
 * tool-less closing step; a spent cap and a crossing step after the closing step stay hard stops (the loop's).
 * Observed before: a cap of 8 USD, 7.57 spent at the head of the last step, that step cost 3.17 — 10.74 and the
 * template pause text.
 */
class TurnCostReserveAndWorstCaseStepTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testTheReserveIsReachedFromItsShareOfTheCapUntilTheCap(): void
    {
        $turnBudget = $this->buildTurnBudgetWithCap(8.0);
        self::assertFalse($turnBudget->isCostReserveReached(6.3));
        self::assertTrue($turnBudget->isCostReserveReached(6.4), '0.8 of 8 USD');
        self::assertTrue($turnBudget->isCostReserveReached(7.57));
        self::assertFalse($turnBudget->isCostReserveReached(8.0), 'a spent cap is the hard stop, no note');
        self::assertFalse((new AIConversationTurnBudget())->isCostReserveReached(100.0), 'no cap, no reserve');
    }

    public function testTheReserveShareIsASettingAndOneSwitchesTheNoteOff(): void
    {
        Config::overrideSettingForTest(AgentLimitSettings::TURN_COST_RESERVE_SHARE, 0.5);
        self::assertTrue($this->buildTurnBudgetWithCap(8.0)->isCostReserveReached(4.0));
        Config::overrideSettingForTest(AgentLimitSettings::TURN_COST_RESERVE_SHARE, 1.0);
        self::assertFalse($this->buildTurnBudgetWithCap(8.0)->isCostReserveReached(7.9));
    }

    public function testAStepWhoseWorstCaseCrossesTheCapIsTheClosingStepOncePerTurn(): void
    {
        $conversation = $this->buildConversationWithOneCall();
        $turnBudget = $this->buildTurnBudgetWithCap(8.0);

        self::assertTrue($turnBudget->wouldStepCrossTheCostCap(7.57, 2.6));
        self::assertTrue($turnBudget->isCostClosingStepDue($conversation, 7.57, 2.6), 'the observed run: 7.57 spent, a 416k context');
        self::assertFalse($turnBudget->isCostClosingStepDue($conversation, 4.0, 2.6), 'room for the step');
        self::assertFalse($turnBudget->isCostClosingStepDue($conversation, 7.57, null), 'no estimate: only the spent cap stops');
        self::assertFalse($turnBudget->isCostClosingStepDue($conversation, 8.0, 2.6), 'a spent cap is the hard stop, no closing step');

        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->budgetClosingStepTurnInitiatorMessageIndex = 0;
        $conversation->agentWorkingState = $agentWorkingState;
        self::assertTrue(AIConversationTurnBudget::isClosingStepGrantedInCurrentTurn($conversation));
        self::assertFalse($turnBudget->isCostClosingStepDue($conversation, 7.57, 2.6), 'granted once per owner turn');
    }

    public function testTheFirstStepOfATurnIsNeverTheCostClosingStep(): void
    {
        $conversation = new AIConversation();
        $conversation->messages = $this->rows($this->ownerRow(0));
        self::assertFalse($this->buildTurnBudgetWithCap(1.0)->isCostClosingStepDue($conversation, 0.5, 2.0));
    }

    public function testTheWorstCaseWritesTheWholeContextAtTheModelsWritePrice(): void
    {
        $conversation = $this->buildConversationWithOneCall();
        $aiModel = $this->buildModel(0.005, 0.025);

        // 100,000 input + 1,000 output of the stamped call + (4,000 result chars + 2 argument chars) / 4 = 102,000 tokens
        // written at the input rate (no write multiple in the catalog entry), plus 1,000 output tokens once more
        self::assertEqualsWithDelta(
            102.0 * 0.005 + 1.0 * 0.025,
            AIConversationTurnBudget::estimateWorstCaseStepCostInUsd($conversation->messages->getElements(), $aiModel),
            0.000001
        );
        self::assertNull(AIConversationTurnBudget::estimateWorstCaseStepCostInUsd($conversation->messages->getElements(), null), 'no model');
        self::assertNull(AIConversationTurnBudget::estimateWorstCaseStepCostInUsd([$this->ownerRow(0)], $aiModel), 'no call yet');
        self::assertNull(AIConversationTurnBudget::estimateWorstCaseStepCostInUsd($conversation->messages->getElements(), new AIModel()), 'no price');
    }

    protected function buildTurnBudgetWithCap(float $maxTurnCostUsd): AIConversationTurnBudget
    {
        $turnBudget = new AIConversationTurnBudget();
        $turnBudget->maxTurnCostUsd = $maxTurnCostUsd;
        return $turnBudget;
    }

    protected function buildConversationWithOneCall(): AIConversation
    {
        $stampedCallRow = new AIConversationMessage();
        $stampedCallRow->indexInConversation = 1;
        $stampedCallRow->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $stampedCallRow->role = AIConversationMessage::ROLE_ASSISTANT;
        $stampedCallRow->authorType = AIConversationMessage::AUTHOR_AGENT;
        $stampedCallRow->message = '';
        $stampedCallRow->inputTokens = 100000;
        $stampedCallRow->outputTokens = 1000;
        $stampedCall = new ToolCall();
        $stampedCall->toolCallId = 'call_read';
        $stampedCall->name = 'readPage';
        $stampedCall->status = AIConversationMessage::STATUS_COMPLETED;
        $stampedCall->result = 'ok';
        $stampedCallRow->toolCall = $stampedCall;

        $resultRow = new AIConversationMessage();
        $resultRow->indexInConversation = 2;
        $resultRow->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $resultRow->role = AIConversationMessage::ROLE_ASSISTANT;
        $resultRow->authorType = AIConversationMessage::AUTHOR_AGENT;
        $resultRow->message = '';
        $resultCall = new ToolCall();
        $resultCall->toolCallId = 'call_read_more';
        $resultCall->name = 'readPage';
        $resultCall->status = AIConversationMessage::STATUS_COMPLETED;
        $resultCall->result = str_repeat('x', 4000);
        $resultRow->toolCall = $resultCall;

        $conversation = new AIConversation();
        $conversation->messages = $this->rows($this->ownerRow(0), $stampedCallRow, $resultRow);
        return $conversation;
    }

    protected function buildModel(float $inputPricePerThousandTokens, float $outputPricePerThousandTokens): AIModel
    {
        $aiModel = new AIModel();
        $aiModel->name = 'TEST.PRICED';
        $aiLanguageModelSetting = new AILanguageModelSetting();
        $aiLanguageModelSetting->costsPer1000KInputTokens = new MoneyAmount($inputPricePerThousandTokens, 'USD');
        $aiLanguageModelSetting->costsPer1000KOutputTokens = new MoneyAmount($outputPricePerThousandTokens, 'USD');
        $aiModel->settings = $aiLanguageModelSetting;
        return $aiModel;
    }

    protected function rows(AIConversationMessage ...$messages): AIConversationMessages
    {
        $aIConversationMessages = new AIConversationMessages();
        foreach ($messages as $message) {
            $aIConversationMessages->add($message);
        }
        return $aIConversationMessages;
    }

    protected function ownerRow(int $index): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->indexInConversation = $index;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->message = 'Build the pages.';
        return $message;
    }
}
