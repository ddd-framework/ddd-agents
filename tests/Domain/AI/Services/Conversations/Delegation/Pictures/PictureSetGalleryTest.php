<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Delegation\Pictures;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentDelegationRequestFromToolResult;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationRunEndNotification;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationSubAgentPicturesGalleryService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A picture set gets ONE gallery of its own, written before the summary that wakes the model (which then says the
 * gallery is already shown); a picture of a late run is added to that gallery in place, never a second gallery; the
 * wave gallery of other tool runs leaves the set out.
 */
class PictureSetGalleryTest extends UnitTestCase
{
    public function testTheSetGalleryIsNamedAfterTheSetAndWaitsForItsLastRun(): void
    {
        $galleryService = new AIConversationSubAgentPicturesGalleryService();
        $setRecords = $this->buildSetRecords([DelegationSubAgentRun::STATUS_COMPLETED, DelegationSubAgentRun::STATUS_RUNNING]);
        $setGalleryName = AIConversationSubAgentPicturesGalleryService::buildSetGalleryName('call_set01');

        self::assertSame('pictureSet:call_set01', $setGalleryName);
        self::assertNull($galleryService->buildGalleryOfEndedSet($setRecords, [], [], $setGalleryName), 'a picture still runs');

        $endedSetRecords = $this->buildSetRecords([DelegationSubAgentRun::STATUS_COMPLETED, DelegationSubAgentRun::STATUS_FAILED, DelegationSubAgentRun::STATUS_COMPLETED]);
        $imageGalleryWidget = $galleryService->buildGalleryOfEndedSet($endedSetRecords, [], [], $setGalleryName);
        self::assertNotNull($imageGalleryWidget);
        self::assertSame(['drive/801', 'drive/803'], array_column($imageGalleryWidget->files, 'reference'));
        self::assertSame($setGalleryName, $imageGalleryWidget->name);
        self::assertSame('2 new pictures · 1 failed', $imageGalleryWidget->title);

        $grownGallery = $galleryService->buildGalleryOfEndedSet($endedSetRecords, ['drive/801'], ['drive/801'], $setGalleryName);
        self::assertSame(['drive/801', 'drive/803'], array_column($grownGallery->files, 'reference'), 'a late picture joins the set gallery');
        self::assertNull($galleryService->buildGalleryOfEndedSet($endedSetRecords, ['drive/801', 'drive/803'], ['drive/801', 'drive/803'], $setGalleryName));
    }

    public function testALatePictureGrowsTheOneSetGalleryInPlace(): void
    {
        $galleryService = new AIConversationSubAgentPicturesGalleryService();
        $parentConversation = new AIConversation();
        $parentConversation->messages = new AIConversationMessages();
        $firstEndedRecords = $this->buildSetRecords([DelegationSubAgentRun::STATUS_COMPLETED, DelegationSubAgentRun::STATUS_FAILED]);

        $shownCount = $galleryService->writeGalleryOfEndedSet($parentConversation, $firstEndedRecords, $firstEndedRecords->getByNumber(2), false);

        self::assertSame(1, $shownCount);
        self::assertCount(1, $this->findGalleryRows($parentConversation));

        // the failed picture's run came back late with a picture (a continuation): the same gallery grows
        $lateRecords = $this->buildSetRecords([DelegationSubAgentRun::STATUS_COMPLETED, DelegationSubAgentRun::STATUS_COMPLETED]);
        $shownCount = $galleryService->writeGalleryOfEndedSet($parentConversation, $lateRecords, $lateRecords->getByNumber(2), false);

        self::assertSame(2, $shownCount);
        $galleryRows = $this->findGalleryRows($parentConversation);
        self::assertCount(1, $galleryRows, 'one gallery per set');
        self::assertSame(['drive/801', 'drive/802'], $galleryService->findReferencesShownInGalleries($this->wrapRows($galleryRows)));
    }

    public function testTheWaveGalleryLeavesTheSetOut(): void
    {
        $galleryService = new AIConversationSubAgentPicturesGalleryService();
        $records = $this->buildSetRecords([DelegationSubAgentRun::STATUS_COMPLETED, DelegationSubAgentRun::STATUS_RUNNING]);
        self::assertNull($galleryService->buildGalleryOfEndedPictureRuns($records, []), 'neither waited for nor shown by the wave gallery');
    }

    public function testTheSummaryAfterTheGallerySaysItIsShownAndNoPerPictureNoteIsTheLastWord(): void
    {
        $now = new DateTime('2026-12-12 10:01:00');
        $setRecords = $this->buildSetRecords([DelegationSubAgentRun::STATUS_COMPLETED, DelegationSubAgentRun::STATUS_COMPLETED]);
        $setRecords->getByNumber(1)->getCurrentRun()->reportedToParentAt = $now;
        $lastRecord = $setRecords->getByNumber(2);
        $parentConversation = new AIConversation();
        $parentConversation->messages = new AIConversationMessages();

        $shownCount = (new AIConversationSubAgentPicturesGalleryService())->writeGalleryOfEndedSet($parentConversation, $setRecords, $lastRecord, false);
        $summary = DelegationRunEndNotification::buildFor($lastRecord, 1, new DelegationSubAgentRecords(), $setRecords, new AgentBackgroundJobs(), $now, $shownCount);

        self::assertCount(1, $this->findGalleryRows($parentConversation), 'the gallery is written before the summary is built');
        self::assertStringEndsWith('The gallery with 2 pictures is ALREADY shown to the owner: do not promise it. Go on with the task; when you report, one short line on what was made is enough.', $summary->text);
        self::assertStringNotContainsString('once every picture run ended', $summary->text, 'the per-picture gallery note never reaches the model through a set');
        self::assertStringNotContainsString('will', $summary->text);
    }

    /**
     * The records of one `generateImageSet` call, one per status; a completed item names `drive/80<n>` on its pictures line.
     *
     * @param string[] $statuses
     */
    protected function buildSetRecords(array $statuses): DelegationSubAgentRecords
    {
        $producingToolCall = new ToolCall();
        $producingToolCall->toolCallId = 'call_set01';
        $producingToolCall->name = 'generateImageSet';
        $delegationTasks = [];
        foreach (array_keys($statuses) as $position) {
            $delegationTasks[] = ['toolName' => 'generateImages', 'toolArguments' => ['prompt' => 'card ' . ($position + 1)], 'label' => 'card ' . ($position + 1)];
        }
        $agentDelegationRequestFromToolResult = AgentDelegationRequestFromToolResult::fromStructuredContent(
            AgentImageGenerationMCPPackage::buildImageSetStructuredContent($delegationTasks, false),
            1
        );
        $setRecords = new DelegationSubAgentRecords();
        foreach (array_values($agentDelegationRequestFromToolResult->buildSubAgentRequests($producingToolCall)->getElements()) as $position => $agentSubAgentRequest) {
            $number = $position + 1;
            $setRecord = DelegationSubAgentRecord::queued($number, $agentSubAgentRequest, 900 + $number, new DateTime('2026-12-12 10:00:00'));
            $status = $statuses[$position];
            if (!in_array($status, DelegationSubAgentRun::UNFINISHED_STATUSES, true)) {
                $verdict = $status === DelegationSubAgentRun::STATUS_COMPLETED
                    ? "Generated 1 image.\n" . DelegationSubAgentRecord::buildPicturesLine(['drive/80' . $number])
                    : 'The provider refused the prompt.';
                $setRecord = $setRecord->withRunEnded($status, $verdict, $status === DelegationSubAgentRun::STATUS_COMPLETED ? null : DelegationSubAgentRun::FAILURE_REASON_CHILD_FAILED, null, 0.04, new DateTime('2026-12-12 10:00:40'));
            }
            $setRecords->add($setRecord);
        }
        return $setRecords;
    }

    /** @return AIConversationMessage[] */
    protected function findGalleryRows(AIConversation $parentConversation): array
    {
        $galleryRows = [];
        foreach ($parentConversation->messages->getElements() as $message) {
            if (str_contains((string)($message->message ?? ''), 'ImageGallery')) {
                $galleryRows[] = $message;
            }
        }
        return $galleryRows;
    }

    /** @param AIConversationMessage[] $rows */
    protected function wrapRows(array $rows): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        foreach ($rows as $row) {
            $messages->add($row);
        }
        return $messages;
    }
}
