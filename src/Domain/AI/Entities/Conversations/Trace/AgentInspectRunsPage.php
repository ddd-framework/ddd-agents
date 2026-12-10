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

    /** @var AgentInspectRoundCounts The counted runs per round ({@see AgentInspectRun::countsAsRun()}), the filter not applied */
    public AgentInspectRoundCounts $roundCounts;

    /** @var int The counted runs of the conversation, the filter not applied: the tab's counter */
    public int $countedRunCount = 0;

    /** @var bool Whether a run of the conversation still runs, the filter not applied: the live dot of the tab's counter */
    public bool $hasRunningRun = false;

    public function __construct()
    {
        parent::__construct();
        $this->runs = new AgentInspectRuns();
        $this->roundCounts = new AgentInspectRoundCounts();
    }
}
