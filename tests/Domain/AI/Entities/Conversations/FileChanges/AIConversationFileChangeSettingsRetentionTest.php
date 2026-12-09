<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeSettings;
use PHPUnit\Framework\TestCase;

class AIConversationFileChangeSettingsRetentionTest extends TestCase
{
    public function testTheRetentionIsReadFromTheConfigurationAndAMalformedValueKeepsTheDefault(): void
    {
        self::assertSame(AIConversationFileChangeSettings::DEFAULT_RETENTION_DAYS, AIConversationFileChangeSettings::fromConfigNode(null)->retentionDays);
        self::assertSame(365, AIConversationFileChangeSettings::fromConfigNode(['retentionDays' => 365])->retentionDays);
        self::assertSame(AIConversationFileChangeSettings::DEFAULT_RETENTION_DAYS, AIConversationFileChangeSettings::fromConfigNode(['retentionDays' => 0])->retentionDays);
        self::assertSame(AIConversationFileChangeSettings::DEFAULT_RETENTION_DAYS, AIConversationFileChangeSettings::fromConfigNode(['retentionDays' => '90'])->retentionDays);
    }
}
