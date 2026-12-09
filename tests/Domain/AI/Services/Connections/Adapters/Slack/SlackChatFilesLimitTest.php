<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Connections\Adapters\Slack;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionChatFilesDroppedException;
use PHPUnit\Framework\TestCase;

/** The files of one Slack message: up to `slackMaxFilesPerMessage` are taken, every message with more is reported */
class SlackChatFilesLimitTest extends TestCase
{
    protected function tearDown(): void
    {
        DropRecordingSlackAgentConnectionAdapter::$reportedDrops = [];
        parent::tearDown();
    }

    public function testFilesBeyondTheLimitAreReportedNeverSilentlyDropped(): void
    {
        $chatFiles = DropRecordingSlackAgentConnectionAdapter::buildChatFilesOfEvent($this->buildEventWithFiles(12));

        self::assertSame(10, $chatFiles?->count(), 'the default takes 10 files of a message');
        self::assertSame([[12, 10]], DropRecordingSlackAgentConnectionAdapter::$reportedDrops, 'the two files beyond are reported');
    }

    public function testAMessageWithinTheLimitReportsNothing(): void
    {
        $chatFiles = DropRecordingSlackAgentConnectionAdapter::buildChatFilesOfEvent($this->buildEventWithFiles(10));

        self::assertSame(10, $chatFiles?->count());
        self::assertSame([], DropRecordingSlackAgentConnectionAdapter::$reportedDrops);
    }

    public function testTheReportIsItsOwnErrorGroup(): void
    {
        self::assertSame('agentConnectionChatFilesDropped', (new AgentConnectionChatFilesDroppedException('x'))->getIssuesGroupDiscriminator());
    }

    /** @return array<string, mixed> */
    protected function buildEventWithFiles(int $fileCount): array
    {
        $files = [];
        for ($fileNumber = 1; $fileNumber <= $fileCount; $fileNumber++) {
            $files[] = ['id' => sprintf('F%05d', $fileNumber), 'name' => 'file-' . $fileNumber . '.txt', 'mimetype' => 'text/plain', 'size' => 10];
        }
        return ['channel' => 'C0001', 'ts' => '1700000000.000100', 'files' => $files];
    }
}
