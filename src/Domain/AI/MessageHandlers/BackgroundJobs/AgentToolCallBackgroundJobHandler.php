<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers\BackgroundJobs;

use DDD\Domain\AI\MessageHandlers\AIDomainMessageHandler;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Throwable;

/**
 * Runs ONE tool call of a background job ({@see AgentToolCallBackgroundJobMessage}). Thin: the memory limit raised,
 * rights lifted for the auth step (restored in `finally`), the auth account from the message, then
 * {@see AgentToolCallBackgroundJobsService::runJobInWorker()} (it loads the job and its row past the registry cache and
 * acts as the conversation's account). Never throws, so the transport's one retry (`max_retries: 1`) only carries a redelivery (which writes no substitute outcome): a failure is logged; the job's deadline ends a
 * call the worker could not finish.
 */
#[AsMessageHandler(fromTransport: AgentToolCallBackgroundJobMessage::TRANSPORT)]
class AgentToolCallBackgroundJobHandler extends AIDomainMessageHandler
{
    public function __invoke(AgentToolCallBackgroundJobMessage $message): void
    {
        DDDService::instance()->raiseMemoryLimitToAtLeast('1024M');
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $this->setAuthAccountFromMessage($message);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        try {
            /** @var AgentToolCallBackgroundJobsService $agentToolCallBackgroundJobsService */
            $agentToolCallBackgroundJobsService = DDDService::instance()->getService(AgentToolCallBackgroundJobsService::class);
            $agentToolCallBackgroundJobsService->runJobInWorker($message->agentBackgroundJobId);
        } catch (Throwable $runFailure) {
            $this->logShortException($this->getLogger(), "Background tool call of job {$message->agentBackgroundJobId}", $runFailure);
        }
    }
}
