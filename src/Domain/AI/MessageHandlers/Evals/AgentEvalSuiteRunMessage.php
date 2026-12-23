<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers\Evals;

use DDD\Domain\AI\MessageHandlers\AgentMessengerTransports;
use DDD\Domain\Base\Entities\MessageHandlers\AppMessage;

/**
 * Runs ONE eval run started in the admin ({@see \DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService::startRun()}):
 * the worker claims the run row and runs the suite command for it as a child process
 * ({@see \DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService::runClaimedRunInWorker()}). Transport
 * {@see AgentMessengerTransports::EVAL_RUNS}: one consumer process, `max_retries: 0` (a run never starts twice: a
 * redelivery finds the row claimed and does nothing), a stop grace long enough for the running writes to finish and
 * restore. Ids on the wire only: the handler reads the selection, the cap and the harness models from the row.
 */
class AgentEvalSuiteRunMessage extends AppMessage
{
    /** @var string The transport the handler consumes */
    public const string TRANSPORT = AgentMessengerTransports::EVAL_RUNS;

    public static string $messageHandler = AgentEvalSuiteRunHandler::class;

    /** @var int The run row (`AgentEvalSuiteRuns.id`) */
    public int $agentEvalSuiteRunId;

    public function __construct(int $agentEvalSuiteRunId)
    {
        parent::__construct();
        $this->agentEvalSuiteRunId = $agentEvalSuiteRunId;
    }
}
