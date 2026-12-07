<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\StepConfirmations;

use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;

/** The step confirmations repository over a given stored `targetText` column, to check the merge of a preview write without a database */
class StoredRowDBAgentStepConfirmation extends DBAgentStepConfirmation
{
    /** @var mixed The `targetText` column of the stored row */
    public mixed $storedTargetText = null;

    /** @var array<int, int|string> The rows whose stored column was read */
    public array $readRowIds = [];

    protected function findStoredTargetTextOfRow(int|string $id): mixed
    {
        $this->readRowIds[] = $id;
        return $this->storedTargetText;
    }
}
