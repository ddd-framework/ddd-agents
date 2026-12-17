<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Traits\Serializer\Attributes\HidePropertyOnSystemSerialization;

/**
 * A few files of one target folder of a planned transfer, copied by ONE store call: the unit a background copy runs
 * side by side with others (each slice in a console process of its own) and counts its progress by. What it did is
 * {@see $saveResult}; a slice that could not run at all names {@see $failureReason}.
 */
class AgentFileTransferSlice extends ValueObject
{
    /** @var int The position of the target in the call (its order), from 0 */
    public int $targetIndex = 0;

    /** @var string The target as the call names it (a workspace path): what a slice process resolves again */
    public string $targetArgument = '';

    /** @var string The folder inside the target mount the files land in */
    public string $targetFolderPath = '';

    /** @var string[] The sources as arguments a slice process resolves again (paths or references) */
    public array $sourceArguments = [];

    /** @var AgentDrivePaths|null The resolved sources, in the process that planned them */
    #[HidePropertyOnSystemSerialization]
    public ?AgentDrivePaths $sourcePaths = null;

    /** @var AgentDrivePath|null The resolved target, in the process that planned it */
    #[HidePropertyOnSystemSerialization]
    public ?AgentDrivePath $targetPath = null;

    /** @var AgentDriveSaveResult|null What the store call did; null before it ran or when it could not run */
    public ?AgentDriveSaveResult $saveResult = null;

    /** @var string|null Why the slice did not run or failed as a whole (its files count as failed) */
    public ?string $failureReason = null;

    /** @var bool The background job was stopped before this slice ran: its files were not copied */
    public bool $wasSkippedByStop = false;

    public function countSourceFiles(): int
    {
        return count($this->sourceArguments);
    }

    public function hasRun(): bool
    {
        return $this->saveResult !== null || $this->failureReason !== null || $this->wasSkippedByStop;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
