<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Delegation\Pictures;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationAgentTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WakeMeTool;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationSubAgentPicturesGalleryService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A delegate wave of picture tool runs shows its pictures in ONE gallery of the parent once its last run ended (a
 * failed run named, pictures shown before left out); a wake-up beside running sub-agents is refused once.
 */
class SubAgentPicturesGalleryTest extends UnitTestCase
{
    public function testTheVerdictNamesThePicturesOnItsOwnLine(): void
    {
        $record = $this->buildToolRunRecord(1, DelegationSubAgentRun::STATUS_COMPLETED, "Generated 2 images.\n" . DelegationSubAgentRecord::buildPicturesLine(['drive/901', 'drive/902']));
        self::assertSame(['drive/901', 'drive/902'], $record->findPictureReferencesOfCurrentRun());
    }

    public function testOneGalleryOnceTheLastPictureRunEnded(): void
    {
        $records = new DelegationSubAgentRecords();
        $this->addRecord($records, $this->buildToolRunRecord(1, DelegationSubAgentRun::STATUS_COMPLETED, DelegationSubAgentRecord::buildPicturesLine(['drive/901'])));
        $this->addRecord($records, $this->buildToolRunRecord(2, DelegationSubAgentRun::STATUS_COMPLETED, DelegationSubAgentRecord::buildPicturesLine(['drive/902', 'drive/903'])));
        $this->addRecord($records, $this->buildToolRunRecord(3, DelegationSubAgentRun::STATUS_FAILED, 'Tool error: content rules.'));
        $galleryService = new AIConversationSubAgentPicturesGalleryService();

        $imageGalleryWidget = $galleryService->buildGalleryOfEndedPictureRuns($records, ['drive/901']);

        self::assertNotNull($imageGalleryWidget);
        self::assertSame(['drive/902', 'drive/903'], array_column($imageGalleryWidget->files, 'reference'), 'a picture shown before is left out');
        self::assertSame('2 new pictures · 1 failed', $imageGalleryWidget->title);
    }

    public function testNoGalleryWhileARunStillGoes(): void
    {
        $records = new DelegationSubAgentRecords();
        $this->addRecord($records, $this->buildToolRunRecord(1, DelegationSubAgentRun::STATUS_COMPLETED, DelegationSubAgentRecord::buildPicturesLine(['drive/901'])));
        $this->addRecord($records, $this->buildToolRunRecord(2, DelegationSubAgentRun::STATUS_RUNNING, null));
        self::assertNull((new AIConversationSubAgentPicturesGalleryService())->buildGalleryOfEndedPictureRuns($records, []));
    }

    public function testAGalleryOfTheParentCountsAsShown(): void
    {
        $widgetRows = new AIConversationMessages();
        $widgetRow = new AIConversationMessage();
        $widgetRow->indexInConversation = 7;
        $widgetRow->message = "```widget\n{\"type\":\"ImageGallery\",\"selection\":\"none\",\"files\":[{\"reference\":\"drive/901\"},{\"reference\":\"drive/902\"}]}\n```";
        $widgetRows->add($widgetRow);
        self::assertSame(['drive/901', 'drive/902'], (new AIConversationSubAgentPicturesGalleryService())->findReferencesShownInGalleries($widgetRows));
    }

    public function testAWakeUpBesideRunningSubAgentsIsRefusedOnce(): void
    {
        $refusal = WakeMeTool::findRefusalBesideRunningSubAgents(['#1 «card: lion»'], false);
        self::assertNotNull($refusal);
        self::assertStringStartsWith(WakeMeTool::REFUSAL_BESIDE_RUNNING_SUB_AGENTS_START, $refusal->text);
        self::assertStringContainsString('After delegate, end the step', $refusal->text);
        self::assertNull(WakeMeTool::findRefusalBesideRunningSubAgents(['#1 «card: lion»'], true), 'the same note again is set');
        self::assertNull(WakeMeTool::findRefusalBesideRunningSubAgents([], false));
    }

    protected function buildToolRunRecord(int $number, string $status, ?string $verdict): DelegationSubAgentRecord
    {
        $record = new DelegationSubAgentRecord();
        $record->number = $number;
        $record->label = 'card ' . $number;
        $record->task = AgentDelegationToolRunTask::forToolCall('generateImages', ['prompt' => 'a lion']);
        $run = in_array($status, DelegationSubAgentRun::UNFINISHED_STATUSES, true)
            ? DelegationSubAgentRun::queued(1, new DateTime())
            : DelegationSubAgentRun::ended(1, $status, new DateTime(), $verdict, null, null, 0.05);
        $run->status = $status;
        $record->runs->add($run);
        $record->currentRunNumber = 1;
        return $record;
    }

    protected function addRecord(DelegationSubAgentRecords $records, DelegationSubAgentRecord $record): void
    {
        $records->add($record);
    }
}
