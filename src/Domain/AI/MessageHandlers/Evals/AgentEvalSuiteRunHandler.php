<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers\Evals;

use DDD\Domain\AI\MessageHandlers\AIDomainMessageHandler;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Throwable;

/**
 * Runs ONE admin-started eval run ({@see AgentEvalSuiteRunMessage}). Thin: the auth account from the message (rights
 * lifted for that step), then {@see AgentEvalSuiteRunJobsService::runClaimedRunInWorker()}: refused outside the CLI (a
 * host that does not route the message ran it in the web request: the run ends START_FAILED), the claim, the suite
 * command as a child process, a SIGTERM of the worker written as a stop request, a run the child left unclosed ended
 * ABORTED / PROCESS_LOST. Never throws: the transport has no retry.
 */
#[AsMessageHandler(fromTransport: AgentEvalSuiteRunMessage::TRANSPORT)]
class AgentEvalSuiteRunHandler extends AIDomainMessageHandler
{
    public function __invoke(AgentEvalSuiteRunMessage $message): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $this->setAuthAccountFromMessage($message);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        try {
            /** @var AgentEvalSuiteRunJobsService $agentEvalSuiteRunJobsService */
            $agentEvalSuiteRunJobsService = DDDService::instance()->getService(AgentEvalSuiteRunJobsService::class);
            $agentEvalSuiteRunJobsService->runClaimedRunInWorker($message->agentEvalSuiteRunId);
        } catch (Throwable $runFailure) {
            $this->logShortException($this->getLogger(), "Eval run {$message->agentEvalSuiteRunId}", $runFailure);
        }
    }
}
