<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolRunSetsService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Integration\Conversations\DelegationTreeDatabaseTestCase;

/**
 * The set run of a picture set against the database, on both engines ({@see AgentToolRunSetsService}): ONE run claims
 * every admitted item of the set (the claim is the item's lease), starts all their provider calls at once and drives
 * each item's turn as its call settles; an item admitted while it runs is taken in the same run; a failed call is tried
 * once more without holding the others; a run after a crash takes the items whose claim went stale; once the set
 * ended the parent is resumed in the same message. The provider is a fake whose calls take 0.3 s each.
 */
class AgentToolRunSetDatabaseTest extends DelegationTreeDatabaseTestCase
{
    protected const string PRODUCING_CALL_ID = 'call_set01';

    protected ToolRunSetsServiceWithDoubles $toolRunSetsService;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        AIConversationRunClaimsService::forgetRunTokensClaimedInThisProcess();
        $this->toolRunSetsService = new ToolRunSetsServiceWithDoubles();
    }

    protected function onTearDown(): void
    {
        AIConversationRunClaimsService::forgetRunTokensClaimedInThisProcess();
        AIConversationMessagesService::forgetClaimFencedWriteStateForNewJob();
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    /**
     * The parent and `$itemCount` items of one picture set: `delegate` row 700 + n, child 800 + n in `$childRunState`
     * (IDLE = admitted, QUEUED = waiting for a slot)
     *
     * @param array<int, string> $childRunStateByNumber run state per item number; IDLE when not named
     */
    protected function insertPictureSet(int $itemCount, array $childRunStateByNumber = [], string $producingCallId = self::PRODUCING_CALL_ID, int $firstNumber = 1, ?string $folder = null): void
    {
        for ($number = $firstNumber; $number < $firstNumber + $itemCount; $number++) {
            $childRunState = $childRunStateByNumber[$number] ?? AIConversationRunState::IDLE;
            $this->insertDelegateRow(700 + $number, $number, AIConversationMessage::STATUS_RUNNING, ['subAgent' => [
                'number' => $number,
                'label' => 'picture ' . $number,
                'task' => ['kind' => AgentDelegationToolRunTask::KIND_TOOL_RUN, 'toolName' => 'generateImages', 'toolArguments' => ['prompt' => "Flat watercolour.\n\npicture {$number}", 'fileName' => 'picture ' . $number] + ($folder !== null ? ['folder' => $folder] : [])],
                'childConversationId' => 800 + $number,
                'requestedBy' => 'TOOL_RESULT',
                'requestedByToolCallId' => $producingCallId,
                'requestedByToolName' => 'generateImageSet',
                'resumesParentOnlyWhenRequestEnded' => true,
                'reportsRunEndInOneLine' => true,
                'currentRunNumber' => 1,
                'runs' => [1 => [
                    'runNumber' => 1,
                    'status' => $childRunState === AIConversationRunState::QUEUED ? DelegationSubAgentRun::STATUS_QUEUED : DelegationSubAgentRun::STATUS_RUNNING,
                    'queuedAt' => $this->formatMomentSecondsAgo(10),
                ]],
            ]]);
            $this->insertConversationOfThisEnvironment([
                'id' => 800 + $number,
                'runState' => $childRunState,
                'runToken' => $childRunState === AIConversationRunState::RUNNING ? 'token-of-a-dead-worker-' . $number : null,
                'runHeartbeatAt' => $childRunState === AIConversationRunState::RUNNING ? $this->formatMomentSecondsAgo(AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS + 60) : null,
                'purposeName' => AIConversationPurpose::BACKGROUND_MECHANICAL_OPERATION,
                'delegatedFromMessageId' => 700 + $number,
                'rootConversationId' => self::PARENT_CONVERSATION_ID,
            ]);
        }
    }

    protected function findSetOfItem(int $number): \DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentToolRunSet
    {
        $itemConversation = AIConversation::getService()->find(800 + $number, useEntityRegistrCache: false);
        $agentToolRunSet = $this->toolRunSetsService->findToolRunSetOfChild($itemConversation);
        self::assertNotNull($agentToolRunSet, 'item ' . $number . ' belongs to a set');
        return $agentToolRunSet;
    }

    public function testOneRunStartsEveryAdmittedItemsCallAtOnceAndDrivesEachTurnOnceUnderItsClaim(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(12);
        $agentToolRunSet = $this->findSetOfItem(5);
        self::assertSame(self::PARENT_CONVERSATION_ID, $agentToolRunSet->parentConversationId);
        self::assertSame(self::PRODUCING_CALL_ID, $agentToolRunSet->producingToolCallId);

        $startedAt = microtime(true);
        $this->toolRunSetsService->runToolRunSet($agentToolRunSet);
        $wallSeconds = microtime(true) - $startedAt;

        $fakeAdapter = $this->toolRunSetsService->setRunAgentImageGenerationService->fakeProviderImageGenerationService->fakeAdapter;
        fwrite(STDERR, sprintf("\n[set run] 12 pictures of %.1f s each: wall %.2f s, at most %d calls at once\n", $fakeAdapter->callSeconds, $wallSeconds, $fakeAdapter->maxCallsInFlight));
        self::assertSame(12, $fakeAdapter->startedCallCount, 'one provider call per item');
        self::assertSame(12, $fakeAdapter->maxCallsInFlight, 'every admitted item\'s call runs at once');
        self::assertLessThan(12 * $fakeAdapter->callSeconds / 2, $wallSeconds, 'the calls do not run one after the other');
        $drivenItemTurns = $this->toolRunSetsService->recordingSetRunAgentService->drivenItemTurns;
        self::assertSame(range(801, 812), array_column($drivenItemTurns, 'conversationId'), 'each item\'s turn once, in the set\'s order');
        self::assertSame(array_fill(0, 12, true), array_column($drivenItemTurns, 'heldClaim'), 'every turn runs under the claim the set run won');
        self::assertSame(array_fill(0, 12, false), array_column($drivenItemTurns, 'failed'));
        $bookings = $this->toolRunSetsService->setRunAgentImageGenerationService->fakeProviderImageGenerationService->recordingLedger->bookingCountByConversationId;
        self::assertSame(array_fill_keys(range(801, 812), 1), $bookings, 'one booked cost per item, for its own conversation');
        for ($number = 1; $number <= 12; $number++) {
            self::assertSame(AIConversationRunState::COMPLETED, $this->findStoredConversation(800 + $number)['runState']);
        }
        self::assertSame([self::PARENT_CONVERSATION_ID], $this->toolRunSetsService->recordingSetRunAgentService->resumedConversationIds, 'the parent is resumed once, in the same message');
        self::assertFalse($this->toolRunSetsService->isToolRunSetRunInThisProcess($agentToolRunSet));
    }

    public function testTheSetsPicturesLandInItsFolderUnderTheirExactNames(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(3, folder: 'work/flashcards/img');

        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));

        $storedPaths = $this->toolRunSetsService->setRunAgentImageGenerationService->countingAgentFileSinksService->storedPaths;
        sort($storedPaths);
        self::assertSame(['work/flashcards/img/picture 1.png', 'work/flashcards/img/picture 2.png', 'work/flashcards/img/picture 3.png'], $storedPaths, 'no date, no copy: the paths the start result named');
    }

    /**
     * The worker path of a set with a named folder: the item's turn asks for the folder's picture type (png) and takes
     * the call the set run started ahead instead of calling the provider again. Before, the call started ahead asked
     * for no type, the fingerprints differed, the started call was completed for its cost and dropped and every turn
     * called the provider once more: two calls and two bookings per picture, the second calls one after the other.
     */
    public function testASetWithAFolderCallsTheProviderOnceAndBooksOncePerPicture(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(6, folder: 'work/flashcards/img');

        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));

        $fakeProviderImageGenerationService = $this->toolRunSetsService->setRunAgentImageGenerationService->fakeProviderImageGenerationService;
        self::assertSame(6, $fakeProviderImageGenerationService->fakeAdapter->startedCallCount, 'one provider call per picture, started ahead');
        self::assertSame(0, $fakeProviderImageGenerationService->fakeAdapter->synchronousCallCount, 'never a second call by the item\'s turn');
        self::assertSame(6, $fakeProviderImageGenerationService->fakeAdapter->maxCallsInFlight, 'the calls run side by side');
        self::assertSame(array_fill_keys(range(801, 806), 1), $fakeProviderImageGenerationService->recordingLedger->bookingCountByConversationId, 'one booking per picture');
        self::assertSame(array_fill(0, 6, 'png'), $fakeProviderImageGenerationService->fakeAdapter->startedOutputFormats, 'the started calls ask for the type of the announced paths');
    }

    public function testTwelveLandingPicturesAreEachStoredThroughTheSinkNeverMoreAtOnceThanItsLimit(): void
    {
        $sinkWriteLimit = 4; // the drive's limit of concurrent sink writes across processes
        $this->insertParentConversation();
        $this->insertPictureSet(12);
        $fakeAdapter = $this->toolRunSetsService->setRunAgentImageGenerationService->fakeProviderImageGenerationService->fakeAdapter;
        $fakeAdapter->callSeconds = 0.2; // all twelve calls land within a few milliseconds of each other

        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));

        $countingAgentFileSinksService = $this->toolRunSetsService->setRunAgentImageGenerationService->countingAgentFileSinksService;
        self::assertSame(12, $fakeAdapter->maxCallsInFlight, 'the provider calls run side by side');
        self::assertSame(12, $countingAgentFileSinksService->storedFileCount, 'every picture is stored through the sink\'s storeFile()');
        self::assertLessThanOrEqual($sinkWriteLimit, $countingAgentFileSinksService->maxWritesInFlight);
        self::assertSame(1, $countingAgentFileSinksService->maxWritesInFlight, 'the set run stores one picture after the other');
    }

    public function testTheParentsTurnAfterTheSetStartsWithOneContactSheetOfItsPictures(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(3);
        $this->toolRunSetsService->recordingSetRunAgentService->toolRunSetsServiceOfTheOpenedTurn = $this->toolRunSetsService;
        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));

        self::assertSame([1], $this->toolRunSetsService->recordingSetRunAgentService->contactSheetsWrittenByOpenedTurns, 'the turn the set\'s end opens shows the sheet');
        $parentConversation = AIConversation::getService()->find(self::PARENT_CONVERSATION_ID, useEntityRegistrCache: false);
        $parentConversation->messages = \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages::newInstance();
        self::assertSame(0, $this->toolRunSetsService->appendContactSheetOfEndedSets(\DDD\Domain\AI\Entities\Conversations\Agent\AgentRun::forTurnEntry(), $parentConversation), 'a sheet is shown once');

        $sheetRows = $this->getDatabaseConnection()->fetchAllAssociative(
            'SELECT * FROM `' . \DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel::getTableName() . '` WHERE `aiConversationId` = ? AND `messageType` = ?',
            [self::PARENT_CONVERSATION_ID, AIConversationMessage::MESSAGE_TOOL_CALL]
        );
        $sheetToolCalls = array_values(array_filter(array_map(static fn(array $row): array => json_decode((string)$row['toolCall'], true), $sheetRows), static fn(array $toolCall): bool => ($toolCall['name'] ?? '') === 'viewImages'));
        self::assertCount(1, $sheetToolCalls);
        self::assertStringContainsString('Contact sheet of the set (3 pictures, tile k = picture k: 1 picture 1 · 2 picture 2 · 3 picture 3)', (string)$sheetToolCalls[0]['result']);
        self::assertCount(1, $sheetToolCalls[0]['imageReferences'], 'one sheet picture, re-read at every later model call');
        self::assertSame('image/jpeg', $sheetToolCalls[0]['imageReferences'][0]['mimeType'] ?? null);
    }

    public function testASheetTheSetsEndDidNotShowNeverOpensALaterTurn(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(3);
        // the resume of the set's end opens no turn in this process (the parent was taken elsewhere)
        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));

        self::assertSame([self::PARENT_CONVERSATION_ID], $this->toolRunSetsService->recordingSetRunAgentService->resumedConversationIds);
        $parentConversation = AIConversation::getService()->find(self::PARENT_CONVERSATION_ID, useEntityRegistrCache: false);
        $parentConversation->messages = \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages::newInstance();
        self::assertSame(0, $this->toolRunSetsService->appendContactSheetOfEndedSets(\DDD\Domain\AI\Entities\Conversations\Agent\AgentRun::forTurnEntry(), $parentConversation), 'a later turn of the parent in this worker shows no stale sheet');
    }

    public function testAnItemAdmittedWhileTheSetRunsIsTakenInTheSameRunAndAQueuedOneIsNot(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(4, [3 => AIConversationRunState::QUEUED, 4 => AIConversationRunState::QUEUED]);
        $this->toolRunSetsService->recordingSetRunAgentService->conversationIdAdmittedAfterTheFirstEnd = 803;

        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));

        self::assertSame([801, 802, 803], array_column($this->toolRunSetsService->recordingSetRunAgentService->drivenItemTurns, 'conversationId'));
        self::assertSame(AIConversationRunState::QUEUED, $this->findStoredConversation(804)['runState'], 'a queued item waits for its admission');
        self::assertSame([], $this->toolRunSetsService->recordingSetRunAgentService->resumedConversationIds, 'no wake while an item of the set is unfinished');
    }

    public function testAFailedCallIsTriedOnceMoreWithoutHoldingTheOtherItems(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(3);
        $fakeAdapter = $this->toolRunSetsService->setRunAgentImageGenerationService->fakeProviderImageGenerationService->fakeAdapter;
        $fakeAdapter->failingPromptPart = 'picture 2';

        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));

        self::assertSame(4, $fakeAdapter->startedCallCount, 'three calls and one more try');
        $drivenItemTurns = $this->toolRunSetsService->recordingSetRunAgentService->drivenItemTurns;
        self::assertSame([801, 803, 802], array_column($drivenItemTurns, 'conversationId'), 'the others are driven while the failed one waits for its second try');
        self::assertSame([false, false, false], array_column($drivenItemTurns, 'failed'), 'the second try delivered');
        $bookings = $this->toolRunSetsService->setRunAgentImageGenerationService->fakeProviderImageGenerationService->recordingLedger->bookingCountByConversationId;
        self::assertSame(1, $bookings[802], 'the failed first try booked nothing');
    }

    public function testARunAfterACrashTakesTheItemsWhoseClaimWentStaleAndLeavesALiveClaimAlone(): void
    {
        $this->insertParentConversation();
        // a worker died mid-set: items 1 and 2 RUNNING with a stale heartbeat, item 3 admitted but never claimed
        $this->insertPictureSet(3, [1 => AIConversationRunState::RUNNING, 2 => AIConversationRunState::RUNNING]);
        // item 4 of the set is RUNNING under a live claim of another worker
        $this->insertPictureSet(1, [], self::PRODUCING_CALL_ID, 4);
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . \DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel::getTableName() . '` SET `runState` = ?, `runToken` = ?, `runHeartbeatAt` = ? WHERE `id` = ?',
            [AIConversationRunState::RUNNING, 'live-token', $this->formatMomentSecondsAgo(5), 804]
        );
        // the reaper's resume of item 1 is a set run of its set
        $itemConversation = AIConversation::getService()->find(801, useEntityRegistrCache: false);
        $agentToolRunSet = $this->toolRunSetsService->findToolRunSetOfChild($itemConversation);

        $this->toolRunSetsService->runToolRunSet($agentToolRunSet);

        self::assertSame([801, 802, 803], array_column($this->toolRunSetsService->recordingSetRunAgentService->drivenItemTurns, 'conversationId'));
        $liveItem = $this->findStoredConversation(804);
        self::assertSame(AIConversationRunState::RUNNING, $liveItem['runState']);
        self::assertSame('live-token', $liveItem['runToken'], 'a live claim is never taken');
        self::assertSame([], $this->toolRunSetsService->recordingSetRunAgentService->resumedConversationIds, 'the set has not ended while item 4 runs');
    }

    public function testTheItemsOfAnotherCallAreAnotherSet(): void
    {
        $this->insertParentConversation();
        $this->insertPictureSet(2);
        $this->insertPictureSet(1, [], 'call_other', 3);

        $this->toolRunSetsService->runToolRunSet($this->findSetOfItem(1));

        self::assertSame([801, 802], array_column($this->toolRunSetsService->recordingSetRunAgentService->drivenItemTurns, 'conversationId'));
        self::assertSame(AIConversationRunState::IDLE, $this->findStoredConversation(803)['runState'], 'the other call\'s item is its own set');
        self::assertSame([self::PARENT_CONVERSATION_ID], $this->toolRunSetsService->recordingSetRunAgentService->resumedConversationIds, 'this set ended: its end wakes the parent');
    }
}
