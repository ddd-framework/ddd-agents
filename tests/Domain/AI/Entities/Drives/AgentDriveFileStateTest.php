<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use PHPUnit\Framework\TestCase;

/**
 * The states a store reports on a drive file: a file the scan refused (blocked, quarantined) reads as never available,
 * a pending scan as still being checked, every other state as the store wrote it.
 */
class AgentDriveFileStateTest extends TestCase
{
    public function testAFileTheScanRefusedReadsAsNeverAvailable(): void
    {
        $blockedFile = $this->buildFile(AgentDriveFile::STATE_BLOCKED);
        $quarantinedFile = $this->buildFile(AgentDriveFile::STATE_QUARANTINED);

        self::assertTrue($blockedFile->isRefusedByScan());
        self::assertTrue($quarantinedFile->isRefusedByScan());
        self::assertSame('blocked by the scan, will not be available', $blockedFile->buildStateText());
        self::assertSame('quarantined by the scan, will not be available', $quarantinedFile->buildStateText());
        self::assertSame('reports/offer.pdf · 2 KB · blocked by the scan, will not be available · drive/812', $blockedFile->buildLlmLine());
        self::assertStringNotContainsString('being checked', $quarantinedFile->buildLlmLine());
    }

    public function testAPendingScanReadsAsStillBeingChecked(): void
    {
        $pendingFile = $this->buildFile(AgentDriveFile::STATE_PENDING_SCAN);

        self::assertFalse($pendingFile->isRefusedByScan());
        self::assertSame('reports/offer.pdf · 2 KB · pending scan, still being checked · drive/812', $pendingFile->buildLlmLine());
    }

    public function testOtherStatesReadAsTheStoreWroteThemAndNoStateAddsNothing(): void
    {
        self::assertSame(AgentDriveFile::STATE_WRITTEN_BY_THIRD_PARTY, $this->buildFile(AgentDriveFile::STATE_WRITTEN_BY_THIRD_PARTY)->buildStateText());
        self::assertSame('external, read-only', $this->buildFile('external, read-only')->buildStateText());
        self::assertNull($this->buildFile(null)->buildStateText());
        self::assertNull($this->buildFile('')->buildStateText());
        self::assertSame('reports/offer.pdf · 2 KB · drive/812', $this->buildFile(null)->buildLlmLine());

        $agentDriveFiles = new AgentDriveFiles();
        $quarantinedFile = $this->buildFile(AgentDriveFile::STATE_QUARANTINED);
        $agentDriveFiles->add($quarantinedFile);
        self::assertStringContainsString('quarantined by the scan, will not be available', $agentDriveFiles->toLlmMarkdown());
    }

    public function testTheAgentsOwnMaterialWithThirdPartyContentSaysBothItsOwnerAndItsContent(): void
    {
        self::assertSame(
            'reports/offer.pdf · 2 KB · your web download of this conversation (content from the web) · drive/812',
            $this->buildFile(AgentDriveFile::STATE_OWN_WEB_DOWNLOAD)->buildLlmLine()
        );
        self::assertSame(
            'yours, made in this conversation (content written by a third party)',
            $this->buildFile(AgentDriveFile::STATE_OWN_THIRD_PARTY_CONTENT)->buildStateText()
        );
        self::assertSame(
            [AgentDriveFile::STATE_WRITTEN_BY_THIRD_PARTY, AgentDriveFile::STATE_OWN_WEB_DOWNLOAD, AgentDriveFile::STATE_OWN_THIRD_PARTY_CONTENT],
            AgentDriveFile::STATES_WITH_THIRD_PARTY_CONTENT,
            'the own states keep the content untrusted'
        );
        self::assertFalse($this->buildFile(AgentDriveFile::STATE_OWN_WEB_DOWNLOAD)->isRefusedByScan());
    }

    protected function buildFile(?string $state): AgentDriveFile
    {
        $agentDriveFile = new AgentDriveFile();
        $agentDriveFile->storeName = 'cloudDrive';
        $agentDriveFile->reference = 'drive/812';
        $agentDriveFile->path = 'reports/offer.pdf';
        $agentDriveFile->name = 'offer.pdf';
        $agentDriveFile->sizeBytes = 2048;
        $agentDriveFile->state = $state;
        return $agentDriveFile;
    }
}
