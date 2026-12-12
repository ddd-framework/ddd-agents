<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages\Delegation;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentDelegationRequestFromToolResult;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentSubAgentRequest;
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

    /** @return array<int, array<string, mixed>> */
    protected static function buildTwoPictureTasks(): array
    {
        return [
            ['toolName' => 'generateImages', 'toolArguments' => ['prompt' => "Watercolour\n\nA lion cub"], 'label' => 'lion'],
            ['toolName' => 'generateImages', 'toolArguments' => ['prompt' => "Watercolour\n\nA zebra foal"], 'label' => 'zebra'],
        ];
    }

    /** @param array<string, mixed> $structuredContent */
    protected static function buildSetRecords(array $structuredContent): DelegationSubAgentRecords
    {
        $producingToolCall = new ToolCall();
        $producingToolCall->toolCallId = 'call_set01';
        $producingToolCall->name = 'generateImageSet';
        $agentDelegationRequestFromToolResult = AgentDelegationRequestFromToolResult::fromStructuredContent($structuredContent, 1);
        $setRecords = new DelegationSubAgentRecords();
        foreach ($agentDelegationRequestFromToolResult->buildSubAgentRequests($producingToolCall)->getElements() as $position => $agentSubAgentRequest) {
            /** @var AgentSubAgentRequest $agentSubAgentRequest */
            $queuedRecord = DelegationSubAgentRecord::queued($position + 1, $agentSubAgentRequest, 900 + $position, new DateTime('2026-12-12 10:00:00'));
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
