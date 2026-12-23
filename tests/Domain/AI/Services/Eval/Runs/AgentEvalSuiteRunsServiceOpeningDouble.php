<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval\Runs;

use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunsService;
use Doctrine\DBAL\Driver\PDO\Exception as PdoDriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PDOException;

/**
 * The run record without a database: the strict insert of a run either gives it an id or fails on the UNIQUE run
 * slot as the database would.
 */
class AgentEvalSuiteRunsServiceOpeningDouble extends AgentEvalSuiteRunsService
{
    /** @var bool Whether the run slot is taken (the insert fails on the UNIQUE column) */
    public bool $runSlotTaken = false;

    /** @var AgentEvalSuiteRun|null The run handed to the insert */
    public ?AgentEvalSuiteRun $openedAgentEvalSuiteRun = null;

    public function openSuiteRun(AgentEvalSuiteRun $agentEvalSuiteRun): AgentEvalSuiteRun
    {
        if ($this->runSlotTaken) {
            throw new UniqueConstraintViolationException(PdoDriverException::new(new PDOException("Duplicate entry 'default' for key 'uniq_activeRunSlot'")), null);
        }
        $agentEvalSuiteRun->id = 41;
        $this->openedAgentEvalSuiteRun = $agentEvalSuiteRun;
        return $agentEvalSuiteRun;
    }

    public function areJobColumnsAvailable(): bool
    {
        return true;
    }
}
