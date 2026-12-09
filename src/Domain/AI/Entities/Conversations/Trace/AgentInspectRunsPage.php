<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The answer of the tab of the background jobs: the runs of the conversation's background-job tools under the round
 * filter, newest first, and the counts per round (every run, the filter not applied).
 *
 * @phpstan-consistent-constructor
 */
class AgentInspectRunsPage extends ValueObject
{
    public AgentInspectRuns $runs;

    public AgentInspectRoundCounts $roundCounts;

    public function __construct()
    {
        parent::__construct();
        $this->runs = new AgentInspectRuns();
        $this->roundCounts = new AgentInspectRoundCounts();
    }
}
