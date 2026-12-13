<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Delegation\Pictures;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnPictureTotals;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationRunEndNotification;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\DelegationResults;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use DDD\Domain\AI\Entities\Files\Images\AgentGeneratedImageFiles;
use DDD\Domain\AI\Entities\UsageLogs\AIUsageBookedCosts;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationNotificationsService;
use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Every picture result ends with the turn's picture count and cost so far, counted by the platform from the turn's own
 * rows (picture calls, set items, `delegate` tool runs of a picture tool), so the model never adds single costs up: the
 * single call counts its own files on top, a forked call gets the running total at the join, a picture run's end names
 * it unless it is the one-line item of a set that wakes once.
 */
class TurnPictureTotalsTest extends UnitTestCase
{
    public function testTheTurnCountsPicturesAndCostOfCallsSetItemsAndToolRunsOnly(): void
    {
        $turnPictureTotals = $this->buildMessages()->buildCurrentTurn()->buildPictureTotalsOfToolNames(AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES);

        // generateImages 1 saved file (1 not saved: paid, not counted) $0.050 + forked call 1 gallery picture $0.025
        // + failed editImage 0 billed 0.01 + set item 1 picture (and 1 in the scan) $0.051 + delegate tool run of
        // generateImages 1 picture $0.025
        self::assertSame(1 + 1 + 0 + 2 + 1, $turnPictureTotals->pictureCount, 'not the earlier turn, not the other sub-agent, not the search');
        self::assertEqualsWithDelta(0.05 + 0.025 + 0.01 + 0.051 + 0.025, $turnPictureTotals->costInUSD, 1e-9);
        self::assertEqualsWithDelta($turnPictureTotals->costInUSD, $this->buildMessages()->buildCurrentTurn()->getCostInUSDOfToolNames(AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES), 1e-9, 'one bookkeeping');
    }

    public function testASinglePictureResultEndsWithTheTotalsWithItsOwnFiles(): void
    {
        $conversation = new AIConversation();
        $conversation->messages = $this->buildMessages();
        $agentGeneratedImageFiles = new AgentGeneratedImageFiles();
        $agentGeneratedImageFiles->costInUSD = 0.05;
        $firstStoredFile = new AgentStoredFile();
        $firstStoredFile->state = AgentStoredFile::STATE_STORED;
        $agentGeneratedImageFiles->addStoredFile($firstStoredFile);
        $secondStoredFile = new AgentStoredFile();
        $secondStoredFile->state = AgentStoredFile::STATE_SCAN_PENDING;
        $agentGeneratedImageFiles->addStoredFile($secondStoredFile);
        $refusedStoredFile = new AgentStoredFile();
        $refusedStoredFile->state = AgentStoredFile::STATE_REFUSED;
        $agentGeneratedImageFiles->addStoredFile($refusedStoredFile);
        /** @var AgentImageGenerationMCPPackage $agentImageGenerationMCPPackage */
        $agentImageGenerationMCPPackage = self::instantiateWithoutConstructor(AgentImageGenerationMCPPackage::class);

        /** @var MCPToolResponse $mcpToolResponse */
        $mcpToolResponse = self::invokeMethod($agentImageGenerationMCPPackage, 'addTurnPictureTotalsLine', [MCPToolResponse::success('Generated 2 pictures.'), $agentGeneratedImageFiles, new AgentToolCallProvenance(conversation: $conversation)]);

        self::assertSame('Pictures of this turn so far: 7, $0.211 (every picture call, set and picture run of this turn, counted by the platform). '
            . 'When you name how many pictures were made or what they cost, name these figures; never add single costs up yourself.', end($mcpToolResponse->content)['text']);

        $forkedProvenance = new AgentToolCallProvenance(conversation: $conversation);
        $forkedProvenance->isInParallelToolCallChild = true;
        self::assertNull(self::invokeMethod($agentImageGenerationMCPPackage, 'findTurnPictureTotalsWithCall', [$agentGeneratedImageFiles, $forkedProvenance]), 'a forked call gets its totals at the join');
        self::assertNull(self::invokeMethod($agentImageGenerationMCPPackage, 'findTurnPictureTotalsWithCall', [$agentGeneratedImageFiles, new AgentToolCallProvenance()]), 'no conversation, no totals');
        $setStartTotals = self::invokeMethod($agentImageGenerationMCPPackage, 'findTurnPictureTotalsWithCall', [null, new AgentToolCallProvenance(conversation: $conversation)]);
        self::assertSame(5, $setStartTotals->pictureCount, 'a set start names the totals before its pictures');
    }

    public function testAPaidPictureThatWasNotSavedCountsInTheCostOnlyOnEveryPath(): void
    {
        $messages = new AIConversationMessages();
        $ownerRow = $this->buildOwnerMessage(1, 0);
        $messages->add($ownerRow);
        // a direct call whose saves all failed throws: a FAILED row, its booked cost stands
        $allSavesFailedRow = $this->buildToolCallRow(2, 1, 'generateImages', 0.05, 'The images were generated but none could be saved: NOT saved: disk full');
        $allSavesFailedRow->toolCall->markFailed();
        $messages->add($allSavesFailedRow);
        // a tool run whose verdict (the tool's result) lists one saved and one unsaved picture
        $toolRunRow = $this->buildSubAgentRow(3, 2, 1, null, AgentDelegationToolRunTask::forToolCall('generateImages', []), 0.05,
            "Generated 2 pictures\n- drive/5 \"a.png\" · 1 KB\n- NOT saved: disk full\n" . DelegationSubAgentRecord::buildPicturesLine(['drive/5']));
        $messages->add($toolRunRow);

        $turnPictureTotals = $messages->buildCurrentTurn()->buildPictureTotalsOfToolNames(AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES);

        self::assertSame(1, $turnPictureTotals->pictureCount, 'only the saved picture; the direct call and the run count alike');
        self::assertEqualsWithDelta(0.1, $turnPictureTotals->costInUSD, 1e-9);
        self::assertSame(1, ToolCall::countSavedFileLinesOfText("- drive/5 \"a.png\"\n- NOT saved: x\n- NOT readable (\"b.png\"): y"));
    }

    public function testEveryRunOfAContinuedSubAgentCountsItsPictures(): void
    {
        $messages = new AIConversationMessages();
        $ownerRow = $this->buildOwnerMessage(1, 0);
        $messages->add($ownerRow);
        $toolRunRow = $this->buildSubAgentRow(2, 1, 1, 'generateImageSet', AgentDelegationToolRunTask::forToolCall('generateImages', []), 0.025, DelegationSubAgentRecord::buildPicturesLine(['drive/1']));
        $secondRun = new DelegationSubAgentRun();
        $secondRun->runNumber = 2;
        $secondRun->status = DelegationSubAgentRun::STATUS_COMPLETED;
        $secondRun->costInUsd = 0.026;
        $secondRun->verdict = DelegationSubAgentRecord::buildPicturesLine(['drive/2']) . "\ndrive/3 \"c.png\"" . AgentStoredFile::SCAN_PENDING_LINE_SUFFIX;
        $toolRunRow->delegationResults->subAgent->runs->add($secondRun);
        $toolRunRow->delegationResults->subAgent->currentRunNumber = 2;
        $messages->add($toolRunRow);

        $turnPictureTotals = $messages->buildCurrentTurn()->buildPictureTotalsOfToolNames(AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES);

        self::assertSame(1 + 2, $turnPictureTotals->pictureCount, 'the first run\'s picture and the second run\'s two');
        self::assertEqualsWithDelta(0.051, $turnPictureTotals->costInUSD, 1e-9, 'as the cost counts both runs');
    }

    public function testASubAgentWithAnAgentTaskIsNotInThePictureTotals(): void
    {
        $messages = new AIConversationMessages();
        $ownerRow = $this->buildOwnerMessage(1, 0);
        $messages->add($ownerRow);
        // its runs' cost holds its model and its pictures as one sum: the documented limit
        $agentTaskRow = $this->buildSubAgentRow(2, 1, 1, null, null, 0.4, DelegationSubAgentRecord::buildPicturesLine(['drive/9']));
        $messages->add($agentTaskRow);

        $turnPictureTotals = $messages->buildCurrentTurn()->buildPictureTotalsOfToolNames(AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES);

        self::assertSame(0, $turnPictureTotals->pictureCount);
        self::assertSame(0.0, $turnPictureTotals->costInUSD);
    }

    public function testALaterTotalReplacesTheLineAndStaysLast(): void
    {
        $resultText = "Generated 1 picture\n" . AgentImageGenerationMCPPackage::buildTurnPictureTotalsLine(AIConversationTurnPictureTotals::of(1, 0.025)) . "\nThe quality was lowered.\n";

        $replacedText = AgentImageGenerationMCPPackage::replaceTurnPictureTotalsLine($resultText, AIConversationTurnPictureTotals::of(8, 0.204));

        self::assertSame(1, substr_count($replacedText, AgentImageGenerationMCPPackage::TURN_PICTURE_TOTALS_LINE_PREFIX));
        self::assertStringEndsWith("The quality was lowered.\nPictures of this turn so far: 8, \$0.204 (every picture call", substr($replacedText, 0, strpos($replacedText, ' (every picture call') + strlen(' (every picture call')));
    }

    public function testForkedPictureCallsNameARunningTotalAtTheJoin(): void
    {
        $conversation = new AIConversation();
        $conversation->messages = new AIConversationMessages();
        $ownerRow = $this->buildOwnerMessage(1, 0);
        $conversation->messages->add($ownerRow);
        $firstForkedRow = $this->buildToolCallRow(2, 1, 'generateImages', 0.025, "Generated 1 picture\n- drive/1 \"a.png\" · 10 KB");
        $conversation->messages->add($firstForkedRow);
        // the sibling's row is still PENDING: its outcome (result, booked cost) arrives when the loop adopts it
        $secondForkedRow = $this->buildToolCallRow(3, 2, 'generateImages', 0.0, '');
        $secondForkedRow->toolCall->status = AIConversationMessage::STATUS_PENDING;
        $conversation->messages->add($secondForkedRow);
        /** @var AgentToolCallForkJoinService $agentToolCallForkJoinService */
        $agentToolCallForkJoinService = self::instantiateWithoutConstructor(AgentToolCallForkJoinService::class);

        self::invokeMethod($agentToolCallForkJoinService, 'addTurnPictureTotalsToForkedResult', [$firstForkedRow->toolCall, $conversation]);
        self::assertStringEndsWith(AgentImageGenerationMCPPackage::buildTurnPictureTotalsLine(AIConversationTurnPictureTotals::of(1, 0.025)), (string)$firstForkedRow->toolCall->result, 'the sibling not joined yet is not counted');

        $secondForkedRow->toolCall->markCompleted();
        $secondForkedRow->toolCall->result = "Generated 1 picture\n- drive/2 \"b.png\" · 10 KB";
        $secondBookedCosts = new AIUsageBookedCosts();
        $secondBookedCosts->addBookedCost('AI.TEST.GENERATEIMAGES', 0.026);
        $secondForkedRow->toolCall->applyExecutionCosts($secondBookedCosts);
        self::invokeMethod($agentToolCallForkJoinService, 'addTurnPictureTotalsToForkedResult', [$secondForkedRow->toolCall, $conversation]);
        self::assertStringEndsWith(AgentImageGenerationMCPPackage::buildTurnPictureTotalsLine(AIConversationTurnPictureTotals::of(2, 0.051)), (string)$secondForkedRow->toolCall->result, 'the last joined names the whole');

        $searchRow = $this->buildToolCallRow(4, 3, 'webSearch', 0.01, 'found');
        self::invokeMethod($agentToolCallForkJoinService, 'addTurnPictureTotalsToForkedResult', [$searchRow->toolCall, $conversation]);
        self::assertSame('found', $searchRow->toolCall->result, 'another tool names none');
    }

    public function testAPictureRunEndNamesTheTotalsUnlessItIsAOneLineItemOfASetThatWakesOnce(): void
    {
        $messages = $this->buildMessages();
        /** @var AIConversationDelegationNotificationsService $aIConversationDelegationNotificationsService */
        $aIConversationDelegationNotificationsService = self::instantiateWithoutConstructor(AIConversationDelegationNotificationsService::class);
        $expectedLine = AgentImageGenerationMCPPackage::buildTurnPictureTotalsLine($messages->buildCurrentTurn()->buildPictureTotalsOfToolNames(AgentImageGenerationMCPPackage::PICTURE_TOOL_NAMES));

        $setItemRecord = $this->findRecordNumber($messages, 1);
        $perPictureNotification = $this->buildNotification('#1 «card 1» done (31 s): drive/801 · $0.051');
        self::invokeMethod($aIConversationDelegationNotificationsService, 'appendTurnPictureCostToSetSummary', [$perPictureNotification, $setItemRecord, $messages]);
        self::assertStringEndsWith("\n" . $expectedLine, $perPictureNotification->text, 'an item that wakes the model per picture');

        $toolRunNotification = $this->buildNotification('#2 generateImages done');
        self::invokeMethod($aIConversationDelegationNotificationsService, 'appendTurnPictureCostToSetSummary', [$toolRunNotification, $this->findRecordNumber($messages, 2), $messages]);
        self::assertStringEndsWith("\n" . $expectedLine, $toolRunNotification->text, 'a delegate tool run of generateImages');

        $setItemRecord->reportsRunEndInOneLine = true;
        $setItemRecord->resumesParentOnlyWhenRequestEnded = true;
        $oneLineNotification = $this->buildNotification('#1 «card 1» done (31 s): drive/801 · $0.051');
        self::invokeMethod($aIConversationDelegationNotificationsService, 'appendTurnPictureCostToSetSummary', [$oneLineNotification, $setItemRecord, $messages]);
        self::assertSame('#1 «card 1» done (31 s): drive/801 · $0.051', $oneLineNotification->text, 'its set\'s summary names the totals');
        $oneLineNotification->carriesSetSummary = true;
        self::invokeMethod($aIConversationDelegationNotificationsService, 'appendTurnPictureCostToSetSummary', [$oneLineNotification, $setItemRecord, $messages]);
        self::assertStringEndsWith("\n" . $expectedLine, $oneLineNotification->text, 'the summary does');

        $otherNotification = $this->buildNotification('#3 research done');
        self::invokeMethod($aIConversationDelegationNotificationsService, 'appendTurnPictureCostToSetSummary', [$otherNotification, $this->findRecordNumber($messages, 3), $messages]);
        self::assertSame('#3 research done', $otherNotification->text, 'another sub-agent names none');
    }

    protected function buildNotification(string $text): DelegationRunEndNotification
    {
        $notification = new DelegationRunEndNotification();
        $notification->text = $text;
        return $notification;
    }

    protected function buildMessages(): AIConversationMessages
    {
        $parallelRow = $this->buildToolCallRow(5, 3, 'generateImages', 0.025, 'Shown with the pictures of the other calls.');
        $parallelRow->toolCall->galleryFileReferences = ['drive/700'];
        $failedRow = $this->buildToolCallRow(6, 4, 'editImage', 0.01, "Error\n- not a file line");
        $failedRow->toolCall->markFailed();
        $rows = [
            $this->buildOwnerMessage(1, 0),
            $this->buildToolCallRow(2, 1, 'generateImages', 5.0, "Generated\n- drive/1 \"a.png\" · 1 KB"),
            $this->buildOwnerMessage(3, 2),
            $this->buildToolCallRow(4, 3, 'generateImages', 0.05, "Generated 2 pictures\n- drive/2 \"a.png\" · 1 KB\n- NOT saved: disk full"),
            $parallelRow,
            $failedRow,
            $this->buildToolCallRow(7, 5, 'webSearch', 0.025, "- a result line"),
            $this->buildSubAgentRow(8, 6, 1, 'generateImageSet', null, 0.051, DelegationSubAgentRecord::buildPicturesLine(['drive/801']) . "\ndrive/802 \"b.png\" · in the malware scan, readable in a moment"),
            $this->buildSubAgentRow(9, 7, 2, null, AgentDelegationToolRunTask::forToolCall('generateImages', ['prompt' => 'x']), 0.025, DelegationSubAgentRecord::buildPicturesLine(['drive/803'])),
            $this->buildSubAgentRow(10, 8, 3, null, null, 0.3, DelegationSubAgentRecord::buildPicturesLine(['drive/804'])),
        ];
        $messages = new AIConversationMessages();
        foreach ($rows as $row) {
            $messages->add($row);
        }
        return $messages;
    }

    protected function findRecordNumber(AIConversationMessages $messages, int $number): DelegationSubAgentRecord
    {
        foreach ($messages->getElements() as $message) {
            if (isset($message->delegationResults) && $message->delegationResults->subAgent?->number === $number) {
                return $message->delegationResults->subAgent;
            }
        }
        self::fail('no record #' . $number);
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

    protected function buildToolCallRow(int $id, int $index, string $toolName, float $executionCostInUSD, string $result): AIConversationMessage
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_' . $id;
        $toolCall->name = $toolName;
        $toolCall->markCompleted();
        $toolCall->result = $result;
        if ($executionCostInUSD > 0.0) {
            $bookedCosts = new AIUsageBookedCosts();
            $bookedCosts->addBookedCost('AI.TEST.' . strtoupper($toolName), $executionCostInUSD);
            $toolCall->applyExecutionCosts($bookedCosts);
        }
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

    protected function buildSubAgentRow(int $id, int $index, int $number, ?string $requestedByToolName, ?AgentDelegationToolRunTask $toolRunTask, float $runCostInUSD, string $verdict): AIConversationMessage
    {
        $message = $this->buildToolCallRow($id, $index, 'delegate', 0.0, 'started');
        $subAgentRecord = new DelegationSubAgentRecord();
        $subAgentRecord->number = $number;
        $subAgentRecord->task = $toolRunTask;
        $subAgentRecord->requestedByToolName = $requestedByToolName;
        $subAgentRecord->requestedByToolCallId = $requestedByToolName !== null ? 'call_set01' : null;
        $run = new DelegationSubAgentRun();
        $run->runNumber = 1;
        $run->status = DelegationSubAgentRun::STATUS_COMPLETED;
        $run->startedAt = new DateTime('2026-12-12 10:00:00');
        $run->finishedAt = new DateTime('2026-12-12 10:00:31');
        $run->costInUsd = $runCostInUSD;
        $run->verdict = $verdict;
        $subAgentRecord->runs->add($run);
        $delegationResults = new DelegationResults();
        $delegationResults->subAgent = $subAgentRecord;
        $message->delegationResults = $delegationResults;
        return $message;
    }
}
