<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Delegation\Pictures;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnPictureTotals;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationRunEndNotification;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\DelegationResults;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Files\Images\AgentGeneratedImageFiles;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\UsageLogs\AIUsageBookedCosts;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationNotificationsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The last picture result of a turn names what the turn's pictures cost so far — every single picture call and every
 * picture set's ended runs, nothing else and nothing of an earlier turn — so the model reports a grounded sum: a
 * single picture call's result counts its own cost on top, a picture set's summary counts the set's runs.
 */
class TurnPictureCostTotalTest extends UnitTestCase
{
    public function testTheTurnsPictureTotalSumsItsPictureCallsAndPictureSetsOnly(): void
    {
        $turnMessages = $this->buildMessages()->buildCurrentTurn();

        self::assertEqualsWithDelta(0.042 + 0.011 + 0.04 + 0.04, $turnMessages->getCostInUSDOfToolNames(AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES), 1e-9, 'not the search fee, not the other sub-agent, not the earlier turn');
    }

    public function testASinglePictureResultNamesTheTurnTotalWithItsOwnCost(): void
    {
        $conversation = new AIConversation();
        $conversation->messages = $this->buildMessages();
        $agentGeneratedImageFiles = new AgentGeneratedImageFiles();
        $agentGeneratedImageFiles->costInUSD = 0.167;
        /** @var AgentImageGenerationMCPPackage $agentImageGenerationMCPPackage */
        $agentImageGenerationMCPPackage = self::instantiateWithoutConstructor(AgentImageGenerationMCPPackage::class);

        $turnPictureCostInUSD = self::invokeMethod($agentImageGenerationMCPPackage, 'findTurnPictureCostInUSDWithCall', [$agentGeneratedImageFiles, new AgentToolCallProvenance(conversation: $conversation)]);

        self::assertEqualsWithDelta(0.133 + 0.167, (float)$turnPictureCostInUSD, 1e-9);
        self::assertSame('Pictures of this turn so far: $0.300 in all (every picture set and single picture call); when you report the cost, name this sum.', AgentImageGenerationMCPPackage::buildTurnPictureCostLine((float)$turnPictureCostInUSD));
        self::assertNull(self::invokeMethod($agentImageGenerationMCPPackage, 'findTurnPictureCostInUSDWithCall', [$agentGeneratedImageFiles, new AgentToolCallProvenance()]), 'no conversation, no total');
    }

    public function testTheSummaryOfAPictureSetNamesTheTurnTotalAndAnItemLineDoesNot(): void
    {
        $messages = $this->buildMessages();
        $setRecord = $this->findSetRecord($messages);
        /** @var AIConversationDelegationNotificationsService $aIConversationDelegationNotificationsService */
        $aIConversationDelegationNotificationsService = self::instantiateWithoutConstructor(AIConversationDelegationNotificationsService::class);

        $summaryNotification = new DelegationRunEndNotification();
        $summaryNotification->text = 'Set of `generateImageSet` ended: 2 of 2 made, total $0.08.';
        $summaryNotification->carriesSetSummary = true;
        self::invokeMethod($aIConversationDelegationNotificationsService, 'appendTurnPictureCostToSetSummary', [$summaryNotification, $setRecord, $messages]);
        self::assertStringEndsWith("\n" . AgentImageGenerationMCPPackage::buildTurnPictureTotalsLine(AIConversationTurnPictureTotals::of(0, 0.133)), $summaryNotification->text);

        $setRecord->reportsRunEndInOneLine = true;
        $setRecord->resumesParentOnlyWhenRequestEnded = true;
        $itemNotification = new DelegationRunEndNotification();
        $itemNotification->text = '#1 «card 1» done (31 s): drive/801 · $0.040';
        self::invokeMethod($aIConversationDelegationNotificationsService, 'appendTurnPictureCostToSetSummary', [$itemNotification, $setRecord, $messages]);
        self::assertSame('#1 «card 1» done (31 s): drive/801 · $0.040', $itemNotification->text, 'the one-line item of a set that wakes once: only the set\'s summary carries the totals');

        $summaryNotification->removeSetSummaryLine('Set of `generateImageSet` ended: 2 of 2 made, total $0.08.');
        self::assertFalse($summaryNotification->carriesSetSummary, 'a dropped summary takes the flag with it');
    }

    protected function buildMessages(): AIConversationMessages
    {
        $rows = [
            $this->buildOwnerMessage(1, 0),
            $this->buildToolCallRow(2, 1, 'generateImages', 5.0),
            $this->buildOwnerMessage(3, 2),
            $this->buildToolCallRow(4, 3, 'generateImages', 0.042),
            $this->buildToolCallRow(5, 4, 'editImage', 0.011),
            $this->buildToolCallRow(6, 5, 'webSearch', 0.025),
            $this->buildSubAgentRow(7, 6, 'generateImageSet', 1, 0.04),
            $this->buildSubAgentRow(8, 7, 'generateImageSet', 2, 0.04),
            $this->buildSubAgentRow(9, 8, null, 3, 0.3),
        ];
        $messages = new AIConversationMessages();
        foreach ($rows as $row) {
            $messages->add($row);
        }
        return $messages;
    }

    protected function findSetRecord(AIConversationMessages $messages): DelegationSubAgentRecord
    {
        foreach ($messages->getElements() as $message) {
            if (isset($message->delegationResults) && $message->delegationResults->subAgent?->requestedByToolName === 'generateImageSet') {
                return $message->delegationResults->subAgent;
            }
        }
        self::fail('no set record');
    }

    protected function buildOwnerMessage(int $id, int $index): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->status = AIConversationMessage::STATUS_COMPLETED;
        $message->message = 'Make the cards';
        return $message;
    }

    protected function buildToolCallRow(int $id, int $index, string $toolName, float $executionCostInUSD): AIConversationMessage
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_' . $id;
        $toolCall->name = $toolName;
        $toolCall->markCompleted();
        $bookedCosts = new AIUsageBookedCosts();
        $bookedCosts->addBookedCost('AI.TEST.' . strtoupper($toolName), $executionCostInUSD);
        $toolCall->applyExecutionCosts($bookedCosts);
        $message = new AIConversationMessage();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->status = AIConversationMessage::STATUS_COMPLETED;
        $message->message = '';
        $message->toolCall = $toolCall;
        return $message;
    }

    protected function buildSubAgentRow(int $id, int $index, ?string $requestedByToolName, int $number, float $runCostInUSD): AIConversationMessage
    {
        $message = $this->buildToolCallRow($id, $index, 'delegate', 0.0);
        $subAgentRecord = new DelegationSubAgentRecord();
        $subAgentRecord->number = $number;
        $subAgentRecord->requestedByToolName = $requestedByToolName;
        $subAgentRecord->requestedByToolCallId = $requestedByToolName !== null ? 'call_set01' : null;
        $run = new DelegationSubAgentRun();
        $run->runNumber = 1;
        $run->status = DelegationSubAgentRun::STATUS_COMPLETED;
        $run->startedAt = new DateTime('2026-12-12 10:00:00');
        $run->finishedAt = new DateTime('2026-12-12 10:00:31');
        $run->costInUsd = $runCostInUSD;
        $subAgentRecord->runs->add($run);
        $delegationResults = new DelegationResults();
        $delegationResults->subAgent = $subAgentRecord;
        $message->delegationResults = $delegationResults;
        return $message;
    }
}
