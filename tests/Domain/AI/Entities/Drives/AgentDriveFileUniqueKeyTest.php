<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use PHPUnit\Framework\TestCase;

/** Hits of one store with the same reference are one file; hits without a reference stay apart by their path */
class AgentDriveFileUniqueKeyTest extends TestCase
{
    public function testFilesWithoutAReferenceDoNotCollapseAndTheSameReferenceIsOneFile(): void
    {
        $agentDriveFiles = new AgentDriveFiles();
        $files = [
            $this->buildFile('cloudDrive', '', 'reports/a.md'),
            $this->buildFile('cloudDrive', '', 'reports/b.md'),
            $this->buildFile('cloudDrive', 'drive/7', 'reports/c.md'),
            $this->buildFile('cloudDrive', 'drive/7', 'reports/c.md'),
            $this->buildFile('external', 'drive/7', 'drivespaces/Sales/c.md'),
        ];
        $agentDriveFiles->add(...$files);
        self::assertSame(4, $agentDriveFiles->count());
    }

    protected function buildFile(string $storeName, string $reference, string $path): AgentDriveFile
    {
        $agentDriveFile = new AgentDriveFile();
        $agentDriveFile->storeName = $storeName;
        $agentDriveFile->reference = $reference;
        $agentDriveFile->path = $path;
        $agentDriveFile->name = basename($path);
        return $agentDriveFile;
    }
}
