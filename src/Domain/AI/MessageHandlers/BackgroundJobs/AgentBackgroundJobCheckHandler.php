<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers\BackgroundJobs;

use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\MessageHandlers\AIDomainMessageHandler;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Throwable;

/**
 * Checks ONE background job ({@see AgentBackgroundJobCheckMessage}). Thin: rights lifted (restored in `finally`), the
 * auth account from the message, the job loaded without the registry cache, then
 * {@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService::checkJob()}. Never throws
 * (`max_retries: 0`): a failure is logged and the next check is scheduled in the 30 s step
 * ({@see AgentBackgroundJobsService::rescheduleCheckAfterFailure()}); a check that cannot even be rescheduled is
 * logged too, and the reaper redispatches it once it is overdue.
 */
#[AsMessageHandler(fromTransport: AgentBackgroundJobCheckMessage::TRANSPORT)]
class AgentBackgroundJobCheckHandler extends AIDomainMessageHandler
{
    public function __invoke(AgentBackgroundJobCheckMessage $message): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $agentBackgroundJob = null;
        try {
            $this->setAuthAccountFromMessage($message);
            /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
            $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
            $agentBackgroundJob = $agentBackgroundJobsService->findJobWithoutCache($message->agentBackgroundJobId);
            if (!$agentBackgroundJob instanceof AgentBackgroundJob) {
                return;
            }
            // the job of a private conversation whose content is locked now: the check moves to later, nothing is
            // counted, nothing is written
            $jobConversationId = $message->aiConversationId ?? (isset($agentBackgroundJob->rootConversationId) ? (int)$agentBackgroundJob->rootConversationId : null);
            if ($jobConversationId !== null && $this->isConversationContentLocked($jobConversationId)) {
                $this->logSkippedForLockedConversation('AgentBackgroundJobCheckHandler', $jobConversationId);
                $this->rescheduleAfterFailure($agentBackgroundJob, $message);
                return;
            }
            $privateContentScopeOpenBefore = $jobConversationId !== null ? $this->openPrivateContentScopeOfConversation($jobConversationId) : null;
            try {
                $agentBackgroundJobsService->checkJob($agentBackgroundJob, $message->expectedNextCheckAt);
            } finally {
                $this->closePrivateContentScopeOfConversation($privateContentScopeOpenBefore);
            }
        } catch (AIConversationContentLockedException $contentLocked) {
            // the content became locked during the check: never a failure, the check moves to later
            $this->logSkippedForLockedConversation('AgentBackgroundJobCheckHandler', (int)$contentLocked->conversationId);
            $this->rescheduleAfterFailure($agentBackgroundJob, $message);
        } catch (Throwable $checkFailure) {
            $this->logShortException($this->getLogger(), "Check of background job {$message->agentBackgroundJobId}", $checkFailure);
            $this->rescheduleAfterFailure($agentBackgroundJob, $message);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** The next check in the longest step after a failed one; a failure here is logged as well (the reaper catches up). */
    protected function rescheduleAfterFailure(?AgentBackgroundJob $agentBackgroundJob, AgentBackgroundJobCheckMessage $message): void
    {
        if (!$agentBackgroundJob instanceof AgentBackgroundJob) {
            return;
        }
        try {
            /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
            $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
            $agentBackgroundJobsService->rescheduleCheckAfterFailure($agentBackgroundJob, $message->expectedNextCheckAt);
        } catch (Throwable $rescheduleFailure) {
            $this->logShortException($this->getLogger(), "Reschedule of background job {$message->agentBackgroundJobId}", $rescheduleFailure);
        }
    }
}
