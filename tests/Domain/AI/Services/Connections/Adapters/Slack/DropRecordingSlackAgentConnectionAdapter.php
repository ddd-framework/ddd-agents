<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Connections\Adapters\Slack;

use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;

/** The Slack adapter with the report of dropped files recorded instead of written to the issues log */
class DropRecordingSlackAgentConnectionAdapter extends SlackAgentConnectionAdapter
{
    /** @var int[][] [file count, taken file count] per report, in order */
    public static array $reportedDrops = [];

    public static function reportDroppedFilesOfEvent(array $event, int $fileCount, int $maximumFilesPerMessage): void
    {
        static::$reportedDrops[] = [$fileCount, $maximumFilesPerMessage];
    }
}
