<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages\Delegation;

use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentDelegationRequestFromToolResult;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentSubAgentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationRunEndNotification;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Files\Images\AgentImageGenerationSettings;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A `generateImageSet` wave wakes the model ONCE: an end while another picture of the set still runs resumes nothing
 * (it waits for the turn the last end opens), the last end resumes. A setting restores one wake per picture.
 */
class PictureSetRunEndNotificationTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testATwoPictureSetWakesTheModelOnlyAtItsLastEnd(): void
    {
        $now = new DateTime('2026-12-12 10:01:00');
        $setRecords = self::buildSetRecords(AgentImageGenerationMCPPackage::buildImageSetStructuredContent(self::buildTwoPictureTasks(), false));
        $firstPicture = $setRecords->getByNumber(1);
        $secondPicture = $setRecords->getByNumber(2);
        self::assertTrue($firstPicture->resumesParentOnlyWhenRequestEnded);

        $firstPicture = $firstPicture->withRunEnded(DelegationSubAgentRun::STATUS_COMPLETED, 'Generated 1 image.', null, null, 0.04, $now);
        $setRecords = self::replaceRecord($setRecords, $firstPicture);
        $firstEnd = DelegationRunEndNotification::buildFor($firstPicture, 1, $setRecords->getUnfinished(), $setRecords, new AgentBackgroundJobs(), $now);
        self::assertFalse($firstEnd->resumesParent, 'the other picture still runs: no wake, no interim reply');

        $secondPicture = $secondPicture->withRunEnded(DelegationSubAgentRun::STATUS_FAILED, 'The provider refused the prompt.', DelegationSubAgentRun::FAILURE_REASON_CHILD_FAILED, null, 0.0, $now);
        $setRecords = self::replaceRecord($setRecords, $secondPicture);
        $lastEnd = DelegationRunEndNotification::buildFor($secondPicture, 1, $setRecords->getUnfinished(), $setRecords, new AgentBackgroundJobs(), $now);
        self::assertTrue($lastEnd->resumesParent, 'the last end of the set wakes the model, failed or not');

        $storedRecord = DelegationSubAgentRecord::fromStoredArray($firstPicture->mapToRepository());
        self::assertTrue($storedRecord->resumesParentOnlyWhenRequestEnded, 'the flag survives the record column');
    }

    public function testTwoSetsStartedInOneResponseWakeTheModelOnceWhenBothEnded(): void
    {
        $now = new DateTime('2026-12-12 10:01:00');
        $structuredContent = AgentImageGenerationMCPPackage::buildImageSetStructuredContent(self::buildTwoPictureTasks(), false);
        $records = self::buildSetRecords($structuredContent);
        $records = self::buildSetRecords($structuredContent, 'call_set02', 3, $records);
        self::assertCount(4, $records->getUnfinishedItemsOfSetsThatWake()->getElements());

        foreach ([1, 2] as $numberOfFirstSet) {
            $records = self::replaceRecord($records, $records->getByNumber($numberOfFirstSet)->withRunEnded(DelegationSubAgentRun::STATUS_COMPLETED, 'Generated 1 image.', null, null, 0.04, $now));
        }
        $lastEndOfFirstSet = DelegationRunEndNotification::buildFor($records->getByNumber(2), 1, $records->getUnfinished(), $records, new AgentBackgroundJobs(), $now);
        self::assertFalse($lastEndOfFirstSet->resumesParent, 'the other set still runs: its end holds the wake');

        $records = self::replaceRecord($records, $records->getByNumber(3)->withRunEnded(DelegationSubAgentRun::STATUS_COMPLETED, 'Generated 1 image.', null, null, 0.04, $now));
        self::assertFalse(DelegationRunEndNotification::buildFor($records->getByNumber(3), 1, $records->getUnfinished(), $records, new AgentBackgroundJobs(), $now)->resumesParent);
        $records = self::replaceRecord($records, $records->getByNumber(4)->withRunEnded(DelegationSubAgentRun::STATUS_COMPLETED, 'Generated 1 image.', null, null, 0.04, $now));
        self::assertTrue(DelegationRunEndNotification::buildFor($records->getByNumber(4), 1, $records->getUnfinished(), $records, new AgentBackgroundJobs(), $now)->resumesParent, 'the last end of both sets wakes once');
    }

    public function testWaitForSubAgentsEndsAnOwnersTurnWhileASetRuns(): void
    {
        $records = self::buildSetRecords(AgentImageGenerationMCPPackage::buildImageSetStructuredContent(self::buildTwoPictureTasks(), false));
        $waitAnswer = WaitForSubAgentsTool::answerCallWhileToolRunSetsRun($records->getUnfinishedItemsOfSetsThatWake());
        $waitToolCall = new ToolCall();
        $waitToolCall->name = WaitForSubAgentsTool::NAME;
        $waitToolCall->result = $waitAnswer->text;
        $waitToolCall->markCompleted();
        self::assertStringStartsWith('Waiting for the set: 2 items are still running', $waitAnswer->text);
        self::assertNotNull(WaitForSubAgentsTool::afterStep($waitToolCall), 'the completed call ends the turn without a text');

        $refusal = WaitForSubAgentsTool::answerCallWhileToolRunSetsRun($records->getUnfinishedItemsOfSetsThatWake(), 'The owner wrote: "stop".');
        self::assertStringStartsWith(WaitForSubAgentsTool::REFUSAL_TEXT_OWNER_WROTE_DURING_TURN, $refusal->text, 'the owner is never waited past');
    }

    public function testTheSettingRestoresOneWakePerPicture(): void
    {
        Config::overrideSettingForTest(AgentImageGenerationSettings::SETTINGS_PATH . '.wakesModelPerPictureOfSet', true);
        self::assertTrue(AgentImageGenerationSettings::fromConfig()->wakesModelPerPictureOfSet);
        self::assertFalse((require dirname(__DIR__, 7) . '/config/app/AI/agentImageGeneration.php')['wakesModelPerPictureOfSet'], 'one wake per set is the default');

        $now = new DateTime('2026-12-12 10:01:00');
        $structuredContent = AgentImageGenerationMCPPackage::buildImageSetStructuredContent(self::buildTwoPictureTasks(), true);
        self::assertArrayNotHasKey('delegationResumesParentOnlyWhenAllEnded', $structuredContent);
        $setRecords = self::buildSetRecords($structuredContent);
        $firstPicture = $setRecords->getByNumber(1)->withRunEnded(DelegationSubAgentRun::STATUS_COMPLETED, 'Generated 1 image.', null, null, 0.04, $now);
        $setRecords = self::replaceRecord($setRecords, $firstPicture);

        $firstEnd = DelegationRunEndNotification::buildFor($firstPicture, 1, $setRecords->getUnfinished(), $setRecords, new AgentBackgroundJobs(), $now);

        self::assertTrue($firstEnd->resumesParent);
        self::assertArrayNotHasKey('resumesParentOnlyWhenRequestEnded', $firstPicture->mapToRepository(), 'stored only when set');
    }

    public function testEachEndIsOneLineAndTheLastEndAddsTheSetSummary(): void
    {
        $now = new DateTime('2026-12-12 10:00:31');
        $setRecords = self::buildSetRecords(AgentImageGenerationMCPPackage::buildImageSetStructuredContent(self::buildTwoPictureTasks(), false));
        $firstPicture = $setRecords->getByNumber(1)->withRunEnded(DelegationSubAgentRun::STATUS_COMPLETED, self::buildPictureVerdict('drive/812'), null, null, 0.042, $now);
        $setRecords = self::replaceRecord($setRecords, $firstPicture);

        $firstEnd = DelegationRunEndNotification::buildFor($firstPicture, 1, $setRecords->getUnfinished(), $setRecords, new AgentBackgroundJobs(), $now);

        self::assertSame('#1 «lion» done (31 s): drive/812 · $0.042', $firstEnd->text, 'one line: no model, size, folder or gallery sentence, no "Still running" list');
        $firstPicture->getCurrentRun()->reportedToParentAt = $now; // its notifier stamped it

        $secondPicture = $setRecords->getByNumber(2)->withRunEnded(DelegationSubAgentRun::STATUS_FAILED, "The provider refused the prompt.\nNothing else.", DelegationSubAgentRun::FAILURE_REASON_CHILD_FAILED, null, 0.0, $now);
        $setRecords = self::replaceRecord($setRecords, $secondPicture);
        $lastEnd = DelegationRunEndNotification::buildFor($secondPicture, 1, $setRecords->getUnfinished(), $setRecords, new AgentBackgroundJobs(), $now);

        self::assertSame(
            "#2 «zebra» FAILED: The provider refused the prompt. Nothing else. Nothing was saved by it.\n"
            . 'Set of `generateImageSet` ended: 1 of 2 made, 1 failed (#2 «zebra»), total $0.04, in the folder drive/640. '
            . 'To use them in the sandbox or a document, copy them into the work folder first: copyFiles {"paths": ["drive/640"], "to": "work/<task>/"} — they are not in the workspace, do not search for them there; only the finished document goes to out/.',
            $lastEnd->text
        );
        self::assertStringEndsWith(
            'The gallery with 1 picture is ALREADY shown to the owner: do not promise it. Go on with the task; when you report, one short line on what was made is enough.',
            DelegationRunEndNotification::buildFor($secondPicture, 1, $setRecords->getUnfinished(), $setRecords, new AgentBackgroundJobs(), $now, 1)->text
        );
    }

    public function testASetInANamedFolderEndsWithoutACopyLine(): void
    {
        $now = new DateTime('2026-12-12 10:00:31');
        $namedFolderTasks = self::buildTwoPictureTasks();
        foreach ($namedFolderTasks as $position => $namedFolderTask) {
            $namedFolderTasks[$position]['toolArguments']['folder'] = 'work/cards/pictures';
        }
        $setRecords = self::buildSetRecords(AgentImageGenerationMCPPackage::buildImageSetStructuredContent($namedFolderTasks, false));
        foreach ([1, 2] as $number) {
            $setRecords = self::replaceRecord($setRecords, $setRecords->getByNumber($number)->withRunEnded(DelegationSubAgentRun::STATUS_COMPLETED, self::buildPictureVerdict('drive/81' . $number), null, null, 0.04, $now));
        }

        $setRecords->getByNumber(1)->getCurrentRun()->reportedToParentAt = $now; // its notifier stamped it
        $lastEnd = DelegationRunEndNotification::buildFor($setRecords->getByNumber(2), 1, $setRecords->getUnfinished(), $setRecords, new AgentBackgroundJobs(), $now);

        self::assertStringContainsString(DelegationRunEndNotification::NAMED_FOLDER_PATHS_LINE, $lastEnd->text);
        self::assertStringNotContainsString('copyFiles', $lastEnd->text, 'the start said no copy is needed; the end says the same');
    }

    public function testAPictureStillInTheScanIsNamedByItsIdAtOnce(): void
    {
        $now = new DateTime('2026-12-12 10:00:26');
        $setRecords = self::buildSetRecords(AgentImageGenerationMCPPackage::buildImageSetStructuredContent(self::buildTwoPictureTasks(), false));
        $verdictInTheScan = "Generated 1 image with gpt-image-2 (OpenAI) · 1024x1536 · quality medium · cost $0.042.\n"
            . "Saved as new files in AI images/ (folder drive/640) of the drive (kept until someone deletes them):\n"
            . 'drive/29171 "AI images/2026-12-12 lion Generated 1.png"' . AgentStoredFile::SCAN_PENDING_LINE_SUFFIX . "\n"
            . AgentImageGenerationMCPPackage::GALLERY_OF_WAVE_NOTE;
        $firstPicture = $setRecords->getByNumber(1)->withRunEnded(DelegationSubAgentRun::STATUS_COMPLETED, $verdictInTheScan, null, null, 0.042, $now);
        $setRecords = self::replaceRecord($setRecords, $firstPicture);

        $firstEnd = DelegationRunEndNotification::buildFor($firstPicture, 1, $setRecords->getUnfinished(), $setRecords, new AgentBackgroundJobs(), $now);

        self::assertSame('#1 «lion» done (26 s): drive/29171 (in the scan, readable in a moment) · $0.042', $firstEnd->text);
        self::assertStringNotContainsString('nothing to show yet', $firstEnd->text);
    }

    public function testTheDelegateRowsOfASetCarryNoArgumentsOfTheirOwn(): void
    {
        $setRecords = self::buildSetRecords(AgentImageGenerationMCPPackage::buildImageSetStructuredContent(self::buildTwoPictureTasks(), false));
        $producingToolCall = new ToolCall();
        $producingToolCall->toolCallId = 'call_set01';
        $producingToolCall->name = 'generateImageSet';
        $requests = AgentDelegationRequestFromToolResult::fromStructuredContent(
            AgentImageGenerationMCPPackage::buildImageSetStructuredContent(self::buildTwoPictureTasks(), false),
            1
        )->buildSubAgentRequests($producingToolCall);

        self::assertSame(['label' => 'lion', 'toolName' => 'generateImages', 'itemOf' => 'generateImageSet'], $requests->first()->buildDelegateCallArguments());
        self::assertSame("Watercolour\n\nA lion cub", $setRecords->getByNumber(1)->task->toolArguments['prompt'], 'the record keeps the task the run executes');
        self::assertSame('#1 «lion» queued: an item of the generateImageSet call you made, not a further order.', $setRecords->getByNumber(1)->buildAnswerTextBeforeAdmission());
    }

    public function testTheDelegateRowOfASetItemSaysItIsAnItemOfTheSetNotAFurtherOrder(): void
    {
        $setRecords = self::buildSetRecords(AgentImageGenerationMCPPackage::buildImageSetStructuredContent(self::buildTwoPictureTasks(), false));

        self::assertSame(
            '#2 «zebra» started (running): an item of the generateImageSet call you made, not a further order.',
            $setRecords->getByNumber(2)->buildSpawnAnswerText(null)
        );
    }

    public function testTheStartOfAnEightPictureSetNamesItsEightRowsAsItsItemsAndExactlyEightPictures(): void
    {
        $startText = AgentImageGenerationMCPPackage::buildImageSetStartText(8, false, []);

        self::assertStringStartsWith('8 pictures started side by side', $startText);
        self::assertStringContainsString('those 8 rows are this set\'s own items, not further orders.', $startText);
        self::assertStringContainsString('The set makes exactly 8 pictures.', $startText);
        self::assertStringContainsString('itemOf generateImageSet', $startText);
    }

    protected static function buildPictureVerdict(string $pictureReference): string
    {
        return "Generated 1 image with gpt-image-2 (OpenAI) · 1024x1536 · quality medium · cost $0.042.\n"
            . "Saved as new files in AI images/ (folder drive/640) of the drive (kept until someone deletes them):\n"
            . '- ' . $pictureReference . " \"AI images/2026-12-12 lion Generated 1.png\" · 812 KB\n"
            . AgentImageGenerationMCPPackage::GALLERY_OF_WAVE_NOTE . "\n"
            . DelegationSubAgentRecord::buildPicturesLine([$pictureReference]);
    }

    /** @return array<int, array<string, mixed>> */
    protected static function buildTwoPictureTasks(): array
    {
        return [
            ['toolName' => 'generateImages', 'toolArguments' => ['prompt' => "Watercolour\n\nA lion cub"], 'label' => 'lion'],
            ['toolName' => 'generateImages', 'toolArguments' => ['prompt' => "Watercolour\n\nA zebra foal"], 'label' => 'zebra'],
        ];
    }

    /** @param array<string, mixed> $structuredContent */
    protected static function buildSetRecords(array $structuredContent, string $producingToolCallId = 'call_set01', int $firstNumber = 1, ?DelegationSubAgentRecords $setRecords = null): DelegationSubAgentRecords
    {
        $producingToolCall = new ToolCall();
        $producingToolCall->toolCallId = $producingToolCallId;
        $producingToolCall->name = 'generateImageSet';
        $agentDelegationRequestFromToolResult = AgentDelegationRequestFromToolResult::fromStructuredContent($structuredContent, 1);
        $setRecords ??= new DelegationSubAgentRecords();
        foreach ($agentDelegationRequestFromToolResult->buildSubAgentRequests($producingToolCall)->getElements() as $position => $agentSubAgentRequest) {
            /** @var AgentSubAgentRequest $agentSubAgentRequest */
            $queuedRecord = DelegationSubAgentRecord::queued($firstNumber + $position, $agentSubAgentRequest, 900 + $firstNumber + $position, new DateTime('2026-12-12 10:00:00'));
            $setRecords->add($queuedRecord);
        }
        return $setRecords;
    }

    protected static function replaceRecord(DelegationSubAgentRecords $records, DelegationSubAgentRecord $replacingRecord): DelegationSubAgentRecords
    {
        $replacedRecords = new DelegationSubAgentRecords();
        foreach ($records->getElements() as $record) {
            $keptRecord = $record->number === $replacingRecord->number ? $replacingRecord : $record;
            $replacedRecords->add($keptRecord);
        }
        return $replacedRecords;
    }
}
