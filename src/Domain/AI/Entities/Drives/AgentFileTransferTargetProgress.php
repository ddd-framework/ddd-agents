<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/** Where the copy into ONE target of a background copy stands: its files planned, copied, refused and failed */
class AgentFileTransferTargetProgress extends ValueObject
{
    /** @var int The position of the target in the call, from 0 */
    public int $targetIndex = 0;

    /** @var string The target as the owner reads it (its workspace path) */
    public string $targetLabel = '';

    /** @var int Files (and empty folders) planned for the target */
    public int $plannedCount = 0;

    /** @var int Files written */
    public int $copiedCount = 0;

    /** @var int Files the store refused (each with its line in the result) */
    public int $refusedCount = 0;

    /** @var int Files whose slice failed as a whole or that a stop left out */
    public int $failedCount = 0;

    public function countDone(): int
    {
        return $this->copiedCount + $this->refusedCount + $this->failedCount;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->targetIndex);
    }
}
