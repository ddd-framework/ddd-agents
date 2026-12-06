<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Conversations\Widgets\AttachedFilesConversationWidget;
use DDD\Domain\AI\Entities\Drives\AgentFileSourceSettings;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Tests\Agents\Support\UnitTestCase;

/** The limit of files per AttachedFiles block is the application's, and the server holds it like the composer */
class AttachedFilesLimitTest extends UnitTestCase
{
    public function testTheLimitIsConfiguredAndCappedAtTheCeiling(): void
    {
        self::assertSame(12, AgentFileSourceSettings::fromConfigNode([])->maxAttachedFiles);
        self::assertSame(5, AgentFileSourceSettings::fromConfigNode(['attachedFiles' => ['maxFiles' => 5]])->maxAttachedFiles);
        self::assertSame(AgentFileSourceSettings::MAX_ATTACHED_FILES_CEILING, AgentFileSourceSettings::fromConfigNode(['attachedFiles' => ['maxFiles' => 500]])->maxAttachedFiles);
        self::assertSame(12, AgentFileSourceSettings::fromConfigNode(['attachedFiles' => ['maxFiles' => 0]])->maxAttachedFiles, 'zero keeps the default');
    }

    public function testAMessageWithMoreFilesThanTheLimitIsRefused(): void
    {
        $maxFiles = AttachedFilesConversationWidget::getMaxFiles();
        AttachedFilesConversationWidget::requireAttachedFilesWithinLimit($this->buildMessageWithAttachedFiles($maxFiles));
        AttachedFilesConversationWidget::requireAttachedFilesWithinLimit('plain text without a block');

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage(sprintf('A message carries at most %d attached files; this one has %d.', $maxFiles, $maxFiles + 1));
        AttachedFilesConversationWidget::requireAttachedFilesWithinLimit($this->buildMessageWithAttachedFiles($maxFiles + 1));
    }

    protected function buildMessageWithAttachedFiles(int $fileCount): string
    {
        $files = [];
        for ($position = 1; $position <= $fileCount; $position++) {
            $files[] = ['reference' => 'drive/' . (800 + $position), 'name' => 'file-' . $position . '.png', 'isImage' => true];
        }
        return "Look at these\n\n```widget\n" . json_encode(['type' => 'AttachedFiles', 'files' => $files], JSON_UNESCAPED_SLASHES) . "\n```\n";
    }
}
