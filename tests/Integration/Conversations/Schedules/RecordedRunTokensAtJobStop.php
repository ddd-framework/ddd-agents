<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Schedules;

/**
 * The run tokens of the runs whose jobs are stopped, read at the moment of the stop (null = the claim is cleared).
 */
class RecordedRunTokensAtJobStop
{
    /** @var array<int, string|null> The run token of each run, in the order of the stop */
    public array $runTokens = [];

    /**
     * Records the run token of one run.
     *
     * @param string|null $runToken
     * @return void
     */
    public function recordRunToken(?string $runToken): void
    {
        $this->runTokens[] = $runToken;
    }
}
