<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The files the drive check after a run found below its listed folders: each drive path once, in the order found.
 */
class AgentEvalListedDriveFiles extends ValueObject
{
    /** @var string[] The drive paths of the files found */
    public array $filePaths = [];

    /** @var bool[] The paths already found, keyed by path (the lookup of {@see addFilePath()}) */
    protected array $foundFilePaths = [];

    /** Adds a file's drive path once */
    public function addFilePath(string $filePath): void
    {
        if (isset($this->foundFilePaths[$filePath])) {
            return;
        }
        $this->foundFilePaths[$filePath] = true;
        $this->filePaths[] = $filePath;
    }

    public function countFilePaths(): int
    {
        return count($this->filePaths);
    }
}
