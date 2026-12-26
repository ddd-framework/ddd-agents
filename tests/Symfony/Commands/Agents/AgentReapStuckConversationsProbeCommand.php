<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents;

use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationNotificationsService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationDelegationBatchesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Voice\AgentVoiceCallsService;
use DDD\Symfony\Commands\Agents\AgentReapStuckConversationsCommand;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The reaper with its services handed in and its dispatch recorded instead of sent: the methods overridden are the
 * command's own accessors (the background-job services answer an empty pass), its dispatch and the channel-session hook (which records its turn in the pass log, throws
 * when the test asks for it, and then runs the module's own sweep as an application's override does).
 */
class AgentReapStuckConversationsProbeCommand extends AgentReapStuckConversationsCommand
{
    /** The conversations of these tests are open: no row is read for the private mark */
    protected function skipsLockedConversation(int $conversationId, string $passName, OutputInterface $output): bool
    {
        return false;
    }

    /** @var string The name of the probe; its own, so it never meets the real command */
    public const string PROBE_COMMAND_NAME = 'app:test:reap-probe';

    public const string CHANNEL_SESSIONS_FAILURE_MESSAGE = 'the channel provider is down';

    public bool $channelSessionsSweepThrows = false;

    /** @var string[] The purposes the settle pass sweeps */
    public array $purposeNamesClosedWithoutAnOwnerTurn = [];

    /** @var AgentVoiceCallsService|null The voice calls service of the stale voice-call sweep; null = the container's */
    public ?AgentVoiceCallsService $agentVoiceCallsServiceDouble = null;

    public function __construct(
        protected RecoveryPassLog $recoveryPassLog,
        protected ReaperConversationsServiceDouble $conversationsServiceDouble,
        protected ReaperDelegationBatchesServiceDouble $delegationBatchesServiceDouble,
        protected ReaperSettlingAgentServiceDouble $agentServiceDouble,
        protected ReaperDelegationNotificationsServiceDouble $delegationNotificationsServiceDouble
    ) {
        parent::__construct(self::PROBE_COMMAND_NAME);
    }

    protected function closeStaleChannelSessions(AIConversationsService $aIConversationsService, OutputInterface $output): void
    {
        $this->recoveryPassLog->record('channel-sessions');
        if ($this->channelSessionsSweepThrows) {
            throw new RuntimeException(self::CHANNEL_SESSIONS_FAILURE_MESSAGE);
        }
        parent::closeStaleChannelSessions($aIConversationsService, $output);
    }

    protected function getAgentVoiceCallsService(): AgentVoiceCallsService
    {
        return $this->agentVoiceCallsServiceDouble ?? parent::getAgentVoiceCallsService();
    }

    protected function dispatchResumeOfConversation(int $conversationId): void
    {
        $this->recoveryPassLog->record("resume:{$conversationId}");
    }

    protected function dispatchDisplaySummaryOfConversation(int $conversationId): void
    {
        $this->recoveryPassLog->record("summary:{$conversationId}");
    }

    protected function getPurposeNamesClosedWithoutAnOwnerTurn(): array
    {
        return $this->purposeNamesClosedWithoutAnOwnerTurn;
    }

    protected function getAgentStepConfirmationsService(): AgentStepConfirmationsService
    {
        // no database in the probe: the step sweep finds nothing to expire
        return new class extends AgentStepConfirmationsService {
            public function sweepSteps(): array
            {
                return [0, 0];
            }
        };
    }

    protected function getAgentBackgroundJobsService(): AgentBackgroundJobsService
    {
        // no database in the probe: no background job is overdue or past its deadline
        return new class extends AgentBackgroundJobsService {
            public function redispatchOverdueChecks(): int
            {
                return 0;
            }

            public function endJobsPastDeadline(): int
            {
                return 0;
            }
        };
    }

    protected function getAgentToolCallBackgroundJobsService(): AgentToolCallBackgroundJobsService
    {
        // no database in the probe: no tool-call outcome was left lying
        return new class extends AgentToolCallBackgroundJobsService {
            public function detachOutcomesLeftLying(): int
            {
                return 0;
            }
        };
    }

    protected function getAgentBackgroundJobNotificationsService(): AgentBackgroundJobNotificationsService
    {
        // no database in the probe: no background-job report is lost
        return new class extends AgentBackgroundJobNotificationsService {
            public function notifyUnreportedJobEnds(): int
            {
                return 0;
            }
        };
    }

    protected function getAIConversationsService(): AIConversationsService
    {
        return $this->conversationsServiceDouble;
    }

    protected function getAIConversationDelegationBatchesService(): AIConversationDelegationBatchesService
    {
        return $this->delegationBatchesServiceDouble;
    }

    protected function getAIConversationAgentService(): AIConversationAgentService
    {
        return $this->agentServiceDouble;
    }

    protected function getAIConversationDelegationNotificationsService(): AIConversationDelegationNotificationsService
    {
        return $this->delegationNotificationsServiceDouble;
    }
}
