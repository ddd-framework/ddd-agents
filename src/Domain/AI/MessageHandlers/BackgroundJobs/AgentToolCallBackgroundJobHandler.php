<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers\BackgroundJobs;

use Symfony\Component\Messenger\Stamp\DelayStamp;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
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
    /** @var int The delay before the job of a locked private conversation is tried again */
    public const int LOCKED_CONTENT_RETRY_DELAY_SECONDS = 60;

    public function __invoke(AgentToolCallBackgroundJobMessage $message): void
    {
        DDDService::instance()->raiseMemoryLimitToAtLeast('1024M');
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $this->setAuthAccountFromMessage($message);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        // the job of a private conversation whose content is locked now: dispatched again later, nothing is counted
        if ($message->aiConversationId !== null && $this->isConversationContentLocked($message->aiConversationId)) {
            $this->logSkippedForLockedConversation('AgentToolCallBackgroundJobHandler', $message->aiConversationId);
            $this->dispatchAgainLater($message);
            return;
        }
        $privateContentScopeOpenBefore = $message->aiConversationId !== null ? $this->openPrivateContentScopeOfConversation($message->aiConversationId) : null;
        try {
            /** @var AgentToolCallBackgroundJobsService $agentToolCallBackgroundJobsService */
            $agentToolCallBackgroundJobsService = DDDService::instance()->getService(AgentToolCallBackgroundJobsService::class);
            $agentToolCallBackgroundJobsService->runJobInWorker($message->agentBackgroundJobId);
        } catch (AIConversationContentLockedException $contentLocked) {
            // the content became locked during the run: never a failure, the job runs again later
            $this->logSkippedForLockedConversation('AgentToolCallBackgroundJobHandler', (int)$contentLocked->conversationId);
            $this->dispatchAgainLater($message);
        } catch (Throwable $runFailure) {
            $this->logShortException($this->getLogger(), "Background tool call of job {$message->agentBackgroundJobId}", $runFailure);
        } finally {
            $this->closePrivateContentScopeOfConversation($privateContentScopeOpenBefore);
        }
    }

    /** The same job once more after {@see LOCKED_CONTENT_RETRY_DELAY_SECONDS}; a failed dispatch is left to the reaper */
    protected function dispatchAgainLater(AgentToolCallBackgroundJobMessage $message): void
    {
        try {
            (new AgentToolCallBackgroundJobMessage($message->agentBackgroundJobId, $message->aiConversationId))
                ->dispatch([new DelayStamp(static::LOCKED_CONTENT_RETRY_DELAY_SECONDS * 1000)]);
        } catch (Throwable $dispatchFailure) {
            $this->logShortException($this->getLogger(), "Background tool call of job {$message->agentBackgroundJobId} not dispatched again", $dispatchFailure);
        }
    }
}
