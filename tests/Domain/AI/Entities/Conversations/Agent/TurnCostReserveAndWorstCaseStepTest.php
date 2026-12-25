<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationTurnBudget;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AILanguageModelSetting;
use DDD\Domain\AI\Entities\Models\Settings\PromptCacheWritePrice;
use DDD\Domain\AI\Entities\Models\Settings\PromptCacheWritePrices;
use DDD\Domain\AI\Entities\MCPPackages\ToolCallImageReference;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\Common\Entities\Money\MoneyAmount;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The cost cap of a turn ends with the model's report, not the template: from the reserve share the model is told
 * once to wrap up; a step whose estimate would cross the cap is the tool-less closing step; a spent cap and a crossing
 * step after the closing step stay hard stops (the loop's). The estimate is the newest measured step times a margin plus
 * the text added since; the whole context written to the cache again counts only when the cache may have expired or a
 * picture step cut is due. Observed before the cap's closing step: a cap of 8 USD, 7.57 spent at the head of the last
 * step, that step cost 3.17 — 10.74 and the template pause text. Observed with the whole-context worst case on every
 * step: a cap of 0.24 USD ended at 0.097 with about 44k tokens of context.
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

    /**
     * The observed early close: a cap of 0.24 USD, 0.097 spent with about 44k tokens of context. The whole context
     * written again would cross the cap; the steady step (the newest step's cost times the margin plus the text added
     * since) does not, and is what counts while the cache is warm and no picture cut is due.
     */
    public function testASteadyStepDoesNotCloseTheTurnAtFortyPercentOfTheCap(): void
    {
        $conversation = $this->buildConversationWithOneCall(44000, 0.03);
        $aiModel = $this->buildModel(0.005, 0.025);
        $turnBudget = $this->buildTurnBudgetWithCap(0.24);
        $contextRows = $conversation->messages->getElements();

        $steadyEstimate = AIConversationTurnBudget::estimateNextStepCostInUsd($contextRows, $aiModel, AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT, false, 1.5);
        // 0.03 × 1.5 + 1,000 added tokens (4,000 result chars + 2 argument chars) written at the input rate
        self::assertEqualsWithDelta(0.045 + 1.0 * 0.005, $steadyEstimate, 0.000001);
        self::assertFalse($turnBudget->isCostClosingStepDue($conversation, 0.097, $steadyEstimate), 'a steady step at 40 % of the cap goes on');

        $fullRewriteEstimate = AIConversationTurnBudget::estimateNextStepCostInUsd($contextRows, $aiModel, AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT, true, 1.5);
        self::assertEqualsWithDelta(46.0 * 0.005 + 1.0 * 0.025, $fullRewriteEstimate, 0.000001, 'the whole context written again');
        self::assertTrue($turnBudget->isCostClosingStepDue($conversation, 0.097, $fullRewriteEstimate), 'only a rewrite would cross the cap');
    }

    public function testWithoutAMeasuredCostTheStepIsPricedFromItsTokens(): void
    {
        $conversation = $this->buildConversationWithOneCall(44000, 0.0);
        $stampedRow = $conversation->messages->getElements()[1];
        $stampedRow->cachedInputTokens = 43000;
        $aiModel = $this->buildModel(0.005, 0.025, 0.0005);
        // 1,000 uncached input + 43,000 read + 1,000 output, times 1.5, plus 1,000 added tokens written
        self::assertEqualsWithDelta(
            (1.0 * 0.005 + 43.0 * 0.0005 + 1.0 * 0.025) * 1.5 + 1.0 * 0.005,
            AIConversationTurnBudget::estimateNextStepCostInUsd($conversation->messages->getElements(), $aiModel, AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT, false, 1.5),
            0.000001
        );
        self::assertNull(AIConversationTurnBudget::estimateNextStepCostInUsd($conversation->messages->getElements(), null, AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT, false), 'neither a measured cost nor a price');
        self::assertNull(AIConversationTurnBudget::estimateNextStepCostInUsd([$this->ownerRow(0)], $aiModel, AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT, true), 'no call yet');
    }

    public function testTheMarginIsASettingAndNeverBelowOne(): void
    {
        self::assertSame(AIConversationTurnBudget::DEFAULT_STEP_COST_ESTIMATE_MARGIN, AIConversationTurnBudget::getStepCostEstimateMargin());
        Config::overrideSettingForTest(AgentLimitSettings::TURN_COST_STEP_ESTIMATE_MARGIN, 2.0);
        self::assertSame(2.0, AIConversationTurnBudget::getStepCostEstimateMargin());
        Config::overrideSettingForTest(AgentLimitSettings::TURN_COST_STEP_ESTIMATE_MARGIN, 0.5);
        self::assertSame(1.0, AIConversationTurnBudget::getStepCostEstimateMargin());
    }

    /** A gap longer than the cache lifetime recorded for the turn counts the full rewrite, priced at that lifetime. */
    public function testAGapLongerThanTheCacheLifetimeCountsTheFullRewrite(): void
    {
        $conversation = $this->buildConversationWithOneCall(44000, 0.03);
        $stampedRow = $conversation->messages->getElements()[1];
        $requestSnapshot = new RequestSnapshot();
        $requestSnapshot->sentAt = DateTime::fromTimestamp(1_800_000_000);
        $stampedRow->requestSnapshot = $requestSnapshot;
        $contextRows = $conversation->messages->getElements();

        self::assertFalse(AIConversationTurnBudget::isPromptCacheExpiredBeforeNextStep($contextRows, AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT, 1_800_000_000 + 299));
        self::assertTrue(AIConversationTurnBudget::isPromptCacheExpiredBeforeNextStep($contextRows, AIModel::PROMPT_CACHE_WRITE_TTL_DEFAULT, 1_800_000_000 + 301), '5 minutes');
        self::assertFalse(AIConversationTurnBudget::isPromptCacheExpiredBeforeNextStep($contextRows, AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR, 1_800_000_000 + 400), 'one hour');
        self::assertTrue(AIConversationTurnBudget::isPromptCacheExpiredBeforeNextStep($contextRows, AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR, 1_800_000_000 + 3601));
        self::assertFalse(AIConversationTurnBudget::isPromptCacheExpiredBeforeNextStep([$this->ownerRow(0)], null, 1_800_000_000 + 99999), 'no call');

        $aiModel = $this->buildModel(0.005, 0.025, null, 2.0);
        self::assertEqualsWithDelta(
            46.0 * 0.005 * 2.0 + 1.0 * 0.025,
            AIConversationTurnBudget::estimateNextStepCostInUsd($contextRows, $aiModel, AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR, true, 1.5),
            0.000001,
            'the rewrite at the one-hour write price'
        );
    }

    /** A step cut of the picture retention due on the next call is known before the call: it counts the full rewrite. */
    public function testADuePictureStepCutIsKnownBeforeTheCall(): void
    {
        // results r1, r2 (2 pictures each) were read by the previous call; r3 came after it: 6 pictures > 4 → the cut
        $rows = [
            $this->ownerRow(0),
            $this->pictureResultRow(1, 'r1', 2, 0),
            $this->pictureResultRow(2, 'r2', 2, 900),
            $this->pictureResultRow(3, 'r3', 2, 0),
        ];
        self::assertTrue(AgentModelInput::isPictureStepCutDueOnNextCall($rows, 4, 4, 2));
        self::assertFalse(AgentModelInput::isPictureStepCutDueOnNextCall(array_slice($rows, 0, 3), 4, 4, 2), 'no new picture: no cut');
        self::assertFalse(AgentModelInput::isPictureStepCutDueOnNextCall($rows, 4, 10, 5), 'below the ceiling');
        self::assertFalse(AgentModelInput::isPictureStepCutDueOnNextCall([$this->ownerRow(0), $this->pictureResultRow(1, 'r1', 2, 0)], 4, 1, 1), 'no previous call');
    }

    protected function buildTurnBudgetWithCap(float $maxTurnCostUsd): AIConversationTurnBudget
    {
        $turnBudget = new AIConversationTurnBudget();
        $turnBudget->maxTurnCostUsd = $maxTurnCostUsd;
        return $turnBudget;
    }

    protected function buildConversationWithOneCall(int $inputTokens = 100000, float $costInUsd = 0.0): AIConversation
    {
        $stampedCallRow = new AIConversationMessage();
        $stampedCallRow->indexInConversation = 1;
        $stampedCallRow->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $stampedCallRow->role = AIConversationMessage::ROLE_ASSISTANT;
        $stampedCallRow->authorType = AIConversationMessage::AUTHOR_AGENT;
        $stampedCallRow->message = '';
        $stampedCallRow->inputTokens = $inputTokens;
        $stampedCallRow->outputTokens = 1000;
        $stampedCallRow->costInUSD = $costInUsd;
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

    protected function buildModel(float $inputPricePerThousandTokens, float $outputPricePerThousandTokens, ?float $cachedInputPricePerThousandTokens = null, ?float $oneHourWriteMultiplier = null): AIModel
    {
        $aiModel = new AIModel();
        $aiModel->name = 'TEST.PRICED';
        $aiLanguageModelSetting = new AILanguageModelSetting();
        $aiLanguageModelSetting->costsPer1000KInputTokens = new MoneyAmount($inputPricePerThousandTokens, 'USD');
        $aiLanguageModelSetting->costsPer1000KOutputTokens = new MoneyAmount($outputPricePerThousandTokens, 'USD');
        if ($cachedInputPricePerThousandTokens !== null) {
            $aiLanguageModelSetting->costsPer1000KCachedInputTokens = new MoneyAmount($cachedInputPricePerThousandTokens, 'USD');
        }
        if ($oneHourWriteMultiplier !== null) {
            $promptCacheWritePrices = new PromptCacheWritePrices();
            $oneHourWritePrice = new PromptCacheWritePrice(AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR, $oneHourWriteMultiplier);
            $promptCacheWritePrices->add($oneHourWritePrice);
            $aiLanguageModelSetting->promptCacheWritePrices = $promptCacheWritePrices;
        }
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

    protected function pictureResultRow(int $index, string $toolCallId, int $pictureCount, int $inputTokens): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->indexInConversation = $index;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->message = '';
        $message->inputTokens = $inputTokens;
        $toolCall = new ToolCall();
        $toolCall->toolCallId = $toolCallId;
        $toolCall->name = 'viewScreen';
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->result = 'screen';
        $toolCall->imageReferences = array_fill(0, $pictureCount, new ToolCallImageReference());
        $message->toolCall = $toolCall;
        return $message;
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
